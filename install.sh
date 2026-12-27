#!/usr/bin/env bash
# NetPilot installer — self-hosted VLESS-Reality node + PHP control panel
# Supported: Debian/Ubuntu and RHEL-family distributions with systemd.
set -Eeuo pipefail

NP_VERSION="1.0.0"
XRAY_VERSION_DEFAULT="v26.12.22"
SNI_CANDIDATES=("www.cloudflare.com" "www.amazon.com" "www.yahoo.com" "www.microsoft.com" "www.apple.com")

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
XRAY_VERSION="${XRAY_VERSION:-$XRAY_VERSION_DEFAULT}"
NODE_PORT_INPUT="${NODE_PORT:-}"
PANEL_PORT_INPUT="${PANEL_PORT:-}"
SNI_HOST_INPUT="${SNI_HOST:-}"
NODE_NAME_INPUT="${NODE_NAME:-}"
PUBLIC_HOST_INPUT="${PUBLIC_HOST:-}"
LISTEN_INPUT="${LISTEN_ADDR:-}"

if [ -t 1 ]; then
    C_RESET=$'\033[0m'; C_CYAN=$'\033[36m'; C_GREEN=$'\033[32m'; C_AMBER=$'\033[33m'; C_YELLOW=$'\033[33m'; C_RED=$'\033[31m'; C_BOLD=$'\033[1m'; C_DIM=$'\033[2m'
else
    C_RESET=""; C_CYAN=""; C_GREEN=""; C_AMBER=""; C_YELLOW=""; C_RED=""; C_BOLD=""; C_DIM=""
fi
say()  { printf '%s▸%s %s\n' "$C_CYAN" "$C_RESET" "$*"; }
ok()   { printf '%s✓%s %s\n' "$C_GREEN" "$C_RESET" "$*"; }
warn() { printf '%s!%s %s\n' "$C_AMBER" "$C_RESET" "$*" >&2; }
die()  { printf '%s✗ %s%s\n' "$C_RED" "$*" "$C_RESET" >&2; exit 1; }

usage() {
    cat <<'USAGE'
NetPilot 一键安装脚本

用法：
  sudo bash install.sh

可选环境变量（仅首次安装时生效）：
  NODE_PORT=443              节点监听端口（默认自动选择 443 或空闲端口）
  PANEL_PORT=8443            面板 HTTPS 端口（默认自动选择 8443 或空闲端口）
  SNI_HOST=www.cloudflare.com 伪装域名，必须是脚本支持的预设之一
  NODE_NAME="我的节点"        节点与默认客户端名称
  PUBLIC_HOST=1.2.3.4        公网 IP 或域名（默认自动探测；NAT 服务器需手动指定）
  LISTEN_ADDR=0.0.0.0        节点监听地址，IPv6-only 服务器可设为 ::
  XRAY_VERSION=v26.12.22     Xray-core 版本（自定义版本需同时提供 XRAY_SHA256）
  XRAY_SHA256=<sha256>       自定义版本的压缩包校验值
  XRAY_ZIP=/path/xray.zip    使用本地已下载的 Xray 压缩包（离线/下载失败时）
  XRAY_FORCE=1               即使已安装同版本也强制重新下载（配合 XRAY_ZIP 或换源）

示例：
  sudo bash install.sh
  sudo NODE_PORT=8443 PANEL_PORT=9443 SNI_HOST=www.amazon.com bash install.sh

说明：
  * 重复运行脚本会保留节点密钥、客户端、管理员密码和端口设置，只刷新程序与配置。
  * 需要 systemd；需要 root 权限；需要服务器能访问 GitHub（或使用 XRAY_ZIP 离线包）。
USAGE
}

case "${1:-}" in
    -h|--help) usage; exit 0 ;;
    --version) echo "NetPilot ${NP_VERSION}"; exit 0 ;;
    "") ;;
    *) die "未知参数：$1（使用 --help 查看用法）" ;;
esac

[ "$(id -u)" -eq 0 ] || die "请使用 root 运行：sudo bash install.sh"
[ -d /run/systemd/system ] || die "未检测到正在运行的 systemd。本项目需要 systemd 来保活和管理服务，无法在普通容器或非 systemd 系统中安装。"
command -v systemctl >/dev/null 2>&1 || die "找不到 systemctl"

if [ -r /etc/os-release ]; then
    # shellcheck disable=SC1091
    . /etc/os-release
fi
OS_ID="${ID:-}"
OS_LIKE="${ID_LIKE:-}"
case " ${OS_ID} ${OS_LIKE} " in
    *" debian "*|*" ubuntu "*) PKG_MANAGER="apt" ;;
    *" rhel "*|*" fedora "*|*" centos "*|*" rocky "*|*" almalinux "*) PKG_MANAGER="dnf" ;;
    *) die "暂不支持当前系统（${OS_ID:-unknown}）。支持 Debian/Ubuntu 与 RHEL/Rocky/Alma/Fedora。" ;;
esac

ARCH="$(uname -m)"
case "$ARCH" in
    x86_64|amd64)
        XRAY_ASSET="Xray-linux-64.zip"
        XRAY_SHA256_DEFAULT="70d9c5eaee8950b117c1a00ee118ae1e65d3bfd4217c7447a4b37b0cb9d7d34e"
        ;;
    aarch64|arm64)
        XRAY_ASSET="Xray-linux-arm64-v8a.zip"
        XRAY_SHA256_DEFAULT="8285bb6947cd549abdee391ec022860bdf1230a410b4fc57bd2ecbedbe9c4bd6"
        ;;
    armv7l|armv7)
        XRAY_ASSET="Xray-linux-arm32-v7a.zip"
        XRAY_SHA256_DEFAULT="e3cc6a228c80c19083cb5a4499d84c060bfa27f8273af22ef88a74ca0aa3cfe6"
        ;;
    *) die "暂不支持 CPU 架构：${ARCH}（支持 x86_64、aarch64、armv7l）" ;;
esac
if [ "$XRAY_VERSION" = "$XRAY_VERSION_DEFAULT" ]; then
    XRAY_EXPECTED_SHA256="$XRAY_SHA256_DEFAULT"
else
    XRAY_EXPECTED_SHA256="${XRAY_SHA256:-}"
fi

for required in lib/NetPilot.php bin/netpilot-ctl panel/app/bootstrap.php panel/app/cron.php panel/app/views/login.php panel/public/index.php panel/public/assets/app.css panel/public/assets/app.js panel/public/assets/qrcode.min.js panel/public/assets/favicon.svg; do
    [ -f "${SCRIPT_DIR}/${required}" ] || die "项目文件不完整，缺少：${required}。请完整上传 netpilot 目录后再运行。"
done

if [ -z "${XRAY_VERSION##*[!A-Za-z0-9._-]*}" ] || [ -z "$XRAY_VERSION" ]; then
    die "XRAY_VERSION 格式无效"
fi

TMP_DIR="$(mktemp -d /tmp/netpilot-install.XXXXXX)"
cleanup() { rm -rf -- "${TMP_DIR:-}"; }
trap cleanup EXIT

STATE_DIR="/var/lib/netpilot"
STATE_FILE="${STATE_DIR}/state.json"
LOCK_FILE="${STATE_DIR}/state.lock"
PANEL_CONFIG="/etc/netpilot/panel.php"
XRAY_CONFIG="/etc/netpilot/xray.json"
# Use a NetPilot-specific filename so an existing Xray installation used by
# another service at /usr/local/bin/xray is left untouched.
XRAY_BIN="/usr/local/bin/netpilot-xray"
CTL_BIN="/usr/local/bin/netpilot-ctl"
NGINX_CONF="/etc/netpilot/nginx.conf"
WEB_ROOT="/var/www/netpilot/public"
APP_ROOT="/usr/share/netpilot"
NODE_NAME_DEFAULT="NetPilot-$(uname -n | cut -d. -f1 | tr -cd 'A-Za-z0-9_-' | cut -c1-22)"
[ -n "${NODE_NAME_DEFAULT#NetPilot-}" ] || NODE_NAME_DEFAULT="NetPilot-Node"

printf '\n%sNetPilot%s %s · 自托管 VLESS-Reality 节点安装程序\n\n' "$C_BOLD" "$C_RESET" "$NP_VERSION"
say "系统：${PRETTY_NAME:-${OS_ID:-Linux}}（${ARCH}），包管理器：${PKG_MANAGER}"

install_packages() {
    if [ "$PKG_MANAGER" = "apt" ]; then
        export DEBIAN_FRONTEND=noninteractive
        apt-get update -qq
        apt-get install -y -qq --no-install-recommends \
            ca-certificates curl unzip openssl iproute2 sudo nginx php-cli php-fpm >/dev/null
    else
        dnf install -y -q \
            ca-certificates curl unzip openssl iproute sudo nginx php-cli php-fpm \
            policycoreutils policycoreutils-python-utils >/dev/null
    fi
}

say "安装基础组件（nginx、PHP-FPM、curl、openssl 等）..."
if ! install_packages; then
    warn "软件包安装命令返回非零，检查关键组件是否仍然可用..."
fi
[ -x /usr/sbin/nginx ] || [ -x /usr/bin/nginx ] || die "nginx 安装失败，请检查网络与系统软件源后重试"
command -v php >/dev/null 2>&1 || die "PHP CLI 安装失败，请检查软件源"
command -v curl >/dev/null 2>&1 || die "curl 安装失败"
command -v openssl >/dev/null 2>&1 || die "openssl 安装失败"
command -v ss >/dev/null 2>&1 || die "iproute2/ss 安装失败"
ok "基础组件就绪：$(php -r 'echo "PHP ".PHP_VERSION;')"

PHP_BIN="$(command -v php)"
if ! "$PHP_BIN" -r 'exit(version_compare(PHP_VERSION, "7.4.0", ">=") ? 0 : 1);'; then
    die "PHP 版本过低（当前 $("$PHP_BIN" -r 'echo PHP_VERSION;')），NetPilot 需要 PHP 7.4 或更高版本。RHEL 系可先启用较新的 php 模块（如 dnf module enable php:8.2）后重试。"
fi
if [ "$("$PHP_BIN" -r 'echo PHP_INT_SIZE;')" -lt 8 ]; then
    die "NetPilot 的流量配额与统计需要 64 位 PHP（PHP_INT_SIZE=8）；当前 PHP 为 32 位，请使用 x86_64 / aarch64 系统或切换到 64 位 PHP。"
fi
PHP_VER="$("$PHP_BIN" -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
NGINX_BIN="$(command -v nginx 2>/dev/null || true)"
[ -n "$NGINX_BIN" ] || NGINX_BIN="/usr/sbin/nginx"
[ -x "$NGINX_BIN" ] || die "找不到 nginx 可执行文件"
SUDO_BIN="$(command -v sudo 2>/dev/null || true)"
[ -n "$SUDO_BIN" ] || SUDO_BIN="/usr/bin/sudo"
[ -x "$SUDO_BIN" ] || die "找不到 sudo"
CURL_BIN="$(command -v curl)"
SYSTEMCTL_BIN="$(command -v systemctl)"

FPM_BIN=""
for candidate in "/usr/sbin/php-fpm${PHP_VER}" "$(command -v php-fpm 2>/dev/null || true)" "/usr/sbin/php-fpm"; do
    if [ -n "$candidate" ] && [ -x "$candidate" ]; then FPM_BIN="$candidate"; break; fi
done
[ -n "$FPM_BIN" ] || die "找不到 php-fpm，请确认已安装 php-fpm 软件包"

FPM_SERVICE=""
for svc in "php${PHP_VER}-fpm" "php-fpm" "php-fpm${PHP_VER}"; do
    unit_files="$(systemctl list-unit-files "${svc}.service" --no-legend 2>/dev/null || true)"
    if [ -n "$unit_files" ]; then FPM_SERVICE="$svc"; break; fi
done
[ -n "$FPM_SERVICE" ] || die "找不到 PHP-FPM 的 systemd 服务"

FPM_POOL_DIR=""
if [ -d "/etc/php/${PHP_VER}/fpm/pool.d" ]; then
    FPM_POOL_DIR="/etc/php/${PHP_VER}/fpm/pool.d"
elif [ -d "/etc/php-fpm.d" ]; then
    FPM_POOL_DIR="/etc/php-fpm.d"
else
    for candidate in /etc/php/*/fpm/pool.d; do
        if [ -d "$candidate" ]; then FPM_POOL_DIR="$candidate"; break; fi
    done
fi
[ -n "$FPM_POOL_DIR" ] || die "找不到 PHP-FPM 的 pool 配置目录"
FPM_POOL_FILE="${FPM_POOL_DIR}/netpilot.conf"
VISUDO_BIN="$(command -v visudo 2>/dev/null || true)"
[ -n "$VISUDO_BIN" ] || VISUDO_BIN="/usr/sbin/visudo"
ok "PHP-FPM：${FPM_SERVICE}.service（${FPM_BIN}）"

port_in_use() {
    ss -H -ltn 2>/dev/null | awk -v p="$1" '{n=split($4,a,":"); gsub(/[^0-9]/,"",a[n]); if (a[n]==p) f=1} END{exit !f}'
}

random_free_port() {
    local min="$1" max="$2"; shift 2
    local used=("$@") candidate u skip i
    for ((i = 0; i < 100; i++)); do
        if command -v shuf >/dev/null 2>&1; then
            candidate="$(shuf -i "${min}-${max}" -n 1)"
        else
            candidate=$((min + RANDOM % (max - min + 1)))
        fi
        skip=0
        for u in "${used[@]:-}"; do
            if [ -n "$u" ] && [ "$u" = "$candidate" ]; then skip=1; break; fi
        done
        [ "$skip" -eq 1 ] && continue
        if ! port_in_use "$candidate"; then echo "$candidate"; return 0; fi
    done
    return 1
}

valid_port() {
    [[ "${1:-}" =~ ^[0-9]{1,5}$ ]] && [ "$1" -ge 1 ] && [ "$1" -le 65535 ]
}

ipv4_is_private() {
    local a b c d
    IFS=. read -r a b c d <<<"${1:-}"
    : "$c" "$d"
    [ "$a" -eq 10 ] && return 0
    [ "$a" -eq 127 ] && return 0
    [ "$a" -eq 0 ] && return 0
    [ "$a" -eq 169 ] && [ "$b" -eq 254 ] && return 0
    [ "$a" -eq 172 ] && [ "$b" -ge 16 ] && [ "$b" -le 31 ] && return 0
    [ "$a" -eq 192 ] && [ "$b" -eq 168 ] && return 0
    [ "$a" -eq 100 ] && [ "$b" -ge 64 ] && [ "$b" -le 127 ] && return 0
    return 1
}

detect_public_ip() {
    local url ip src
    for url in "https://api.ipify.org" "https://ipv4.icanhazip.com" "https://ifconfig.me/ip" "https://ip.sb"; do
        ip="$(curl -4 -fsS --connect-timeout 5 --max-time 8 "$url" 2>/dev/null | tr -d '[:space:]' || true)"
        if [[ "$ip" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]]; then printf '%s\n' "$ip"; return 0; fi
    done
    # Fallback: source address of the default IPv4 route (may reveal NAT).
    src="$(ip -4 route get 1.1.1.1 2>/dev/null | sed -n 's/.* src \([0-9.]*\).*/\1/p' || true)"
    src="${src%%$'\n'*}"
    if [[ "$src" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]] && ! ipv4_is_private "$src"; then printf '%s\n' "$src"; return 0; fi
    for url in "https://api6.ipify.org" "https://ipv6.icanhazip.com" "https://ifconfig.me/ip"; do
        ip="$(curl -6 -fsS --connect-timeout 5 --max-time 8 "$url" 2>/dev/null | tr -d '[:space:]' || true)"
        if [[ "$ip" == *:* ]] && [[ "$ip" =~ ^[0-9A-Fa-f:]+$ ]]; then printf '%s\n' "$ip"; return 0; fi
    done
    return 1
}

select_sni() {
    if [ -n "$SNI_HOST_INPUT" ]; then
        local allowed
        for allowed in "${SNI_CANDIDATES[@]}"; do
            if [ "$allowed" = "$SNI_HOST_INPUT" ]; then printf '%s\n' "$allowed"; return 0; fi
        done
        return 1
    fi
    local host probe
    for host in "${SNI_CANDIDATES[@]}"; do
        probe="$(printf '\n' | timeout 7 openssl s_client -connect "${host}:443" -servername "$host" -tls1_3 -alpn h2 2>/dev/null || true)"
        if grep -q 'TLSv1.3' <<<"$probe"; then printf '%s\n' "$host"; return 0; fi
    done
    printf '%s\n' "www.cloudflare.com"
}

validate_text() {
    "$PHP_BIN" -r 'require $argv[1]; exit(np_valid_text($argv[2], (int)$argv[3]) ? 0 : 1);' "${SCRIPT_DIR}/lib/NetPilot.php" "$1" "$2"
}
validate_host() {
    "$PHP_BIN" -r 'require $argv[1]; exit(np_valid_host($argv[2]) ? 0 : 1);' "${SCRIPT_DIR}/lib/NetPilot.php" "$1"
}

FRESH_INSTALL=1
echo
if [ -f "$STATE_FILE" ]; then
    FRESH_INSTALL=0
    say "检测到已有安装，读取并保留节点密钥、客户端、管理员密码与端口设置..."
    mapfile -t EXISTING_STATE < <("$PHP_BIN" -r '
        $s = json_decode((string) @file_get_contents($argv[1]), true);
        if (!is_array($s) || !isset($s["node"]["port"], $s["node"]["panel_port"], $s["node"]["api_port"], $s["node"]["sni_host"], $s["node"]["public_host"], $s["node"]["name"], $s["node"]["listen"], $s["admin"]["password_hash"])) { exit(1); }
        echo $s["node"]["port"], "\n", $s["node"]["panel_port"], "\n", $s["node"]["api_port"], "\n", $s["node"]["sni_host"], "\n", $s["node"]["public_host"], "\n", $s["node"]["name"], "\n", $s["node"]["listen"], "\n", ($s["admin"]["must_change"] ? "1" : "0"), "\n";
    ' "$STATE_FILE" 2>/dev/null)
    if [ "${#EXISTING_STATE[@]}" -lt 8 ] || [ -z "${EXISTING_STATE[0]:-}" ] || [ -z "${EXISTING_STATE[7]:-}" ]; then
        die "已有状态文件无法解析（${STATE_FILE}）。请先备份该文件，或修复后重试。"
    fi
    NODE_PORT="${EXISTING_STATE[0]}"
    PANEL_PORT="${EXISTING_STATE[1]}"
    API_PORT="${EXISTING_STATE[2]}"
    SNI_HOST="${EXISTING_STATE[3]}"
    PUBLIC_HOST="${EXISTING_STATE[4]}"
    NODE_NAME="${EXISTING_STATE[5]}"
    LISTEN_ADDR="${EXISTING_STATE[6]}"
    for p in "$NODE_PORT" "$PANEL_PORT" "$API_PORT"; do valid_port "$p" || die "已有状态中的端口无效：${p}"; done
    ok "保留节点「${NODE_NAME}」：${PUBLIC_HOST}:${NODE_PORT}，面板端口 ${PANEL_PORT}"
else
    if [ -n "$PUBLIC_HOST_INPUT" ]; then
        PUBLIC_HOST="$PUBLIC_HOST_INPUT"
        validate_host "$PUBLIC_HOST" || die "PUBLIC_HOST 格式无效：${PUBLIC_HOST}"
        DETECTED_IP=""
    else
        say "探测服务器公网 IP..."
        DETECTED_IP="$(detect_public_ip || true)"
        [ -n "$DETECTED_IP" ] || die "无法自动探测公网 IP。请显式指定：PUBLIC_HOST=你的公网IP sudo -E bash install.sh"
        PUBLIC_HOST="$DETECTED_IP"
    fi
    if [ -n "$NODE_NAME_INPUT" ]; then
        NODE_NAME="$NODE_NAME_INPUT"
        validate_text "$NODE_NAME" 48 || die "NODE_NAME 需为 1–48 个字符，且首尾不能有空格"
    else
        NODE_NAME="$NODE_NAME_DEFAULT"
    fi
    if [ -n "$LISTEN_INPUT" ]; then
        [ "$LISTEN_INPUT" = "0.0.0.0" ] || [ "$LISTEN_INPUT" = "::" ] || die "LISTEN_ADDR 只能是 0.0.0.0 或 ::"
        LISTEN_ADDR="$LISTEN_INPUT"
    elif [[ "$PUBLIC_HOST" == *:* ]] && [[ "$PUBLIC_HOST" =~ ^[0-9A-Fa-f:]+$ ]]; then
        LISTEN_ADDR="::"
    else
        LISTEN_ADDR="0.0.0.0"
    fi
    if [[ "$PUBLIC_HOST" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]]; then
        if [ -n "${DETECTED_IP:-}" ] && [ "$PUBLIC_HOST" != "$DETECTED_IP" ]; then
            warn "PUBLIC_HOST 与自动探测到的公网 IP（${DETECTED_IP}）不同；如服务器位于 NAT 后，请确认端口已做映射。"
        elif [ -z "${PUBLIC_HOST_INPUT:-}" ]; then
            LOCAL_EGRESS="$(ip -4 route get 1.1.1.1 2>/dev/null | sed -n 's/.* src \([0-9.]*\).*/\1/p' || true)"
            LOCAL_EGRESS="${LOCAL_EGRESS%%$'\n'*}"
            if [ -n "$LOCAL_EGRESS" ] && [ "$LOCAL_EGRESS" != "$PUBLIC_HOST" ]; then
                warn "公网 IP（${PUBLIC_HOST}）与本机出口地址（${LOCAL_EGRESS}）不同，可能是 NAT 服务器；只有在云厂商完成端口映射后节点才能被外网访问。"
            fi
        fi
    fi

    if [ -n "$NODE_PORT_INPUT" ]; then
        valid_port "$NODE_PORT_INPUT" || die "NODE_PORT 无效：${NODE_PORT_INPUT}"
        port_in_use "$NODE_PORT_INPUT" && die "端口 ${NODE_PORT_INPUT} 已被占用，请更换 NODE_PORT"
        NODE_PORT="$NODE_PORT_INPUT"
    elif ! port_in_use 443; then
        NODE_PORT=443
    else
        NODE_PORT="$(random_free_port 20000 60000)" || die "无法自动选择空闲的节点端口，请通过 NODE_PORT 指定"
        warn "TCP 443 已被其他程序占用，节点端口自动改用 ${NODE_PORT}。"
    fi

    if [ -n "$PANEL_PORT_INPUT" ]; then
        valid_port "$PANEL_PORT_INPUT" || die "PANEL_PORT 无效：${PANEL_PORT_INPUT}"
        [ "$PANEL_PORT_INPUT" != "$NODE_PORT" ] || die "PANEL_PORT 不能与 NODE_PORT 相同"
        port_in_use "$PANEL_PORT_INPUT" && die "端口 ${PANEL_PORT_INPUT} 已被占用，请更换 PANEL_PORT"
        PANEL_PORT="$PANEL_PORT_INPUT"
    elif [ "$NODE_PORT" != "8443" ] && ! port_in_use 8443; then
        PANEL_PORT=8443
    else
        PANEL_PORT="$(random_free_port 18000 29999 "$NODE_PORT")" || die "无法自动选择空闲的面板端口，请通过 PANEL_PORT 指定"
        warn "TCP 8443 不可用，面板端口自动改用 ${PANEL_PORT}。"
    fi

    if [ "$NODE_PORT" != "10085" ] && [ "$PANEL_PORT" != "10085" ] && ! port_in_use 10085; then
        API_PORT=10085
    else
        API_PORT="$(random_free_port 30000 39999 "$NODE_PORT" "$PANEL_PORT")" || die "无法自动选择内部 API 端口"
    fi

    SNI_HOST="$(select_sni || true)"
    [ -n "$SNI_HOST" ] || die "SNI_HOST 无效：${SNI_HOST_INPUT}。可选：${SNI_CANDIDATES[*]}"
    SNI_PROBE="$(printf '\n' | timeout 7 openssl s_client -connect "${SNI_HOST}:443" -servername "$SNI_HOST" -tls1_3 2>/dev/null || true)"
    if ! grep -q 'TLSv1.3' <<<"$SNI_PROBE"; then
        warn "当前服务器无法验证 ${SNI_HOST} 的 TLS 1.3 握手（可能被网络策略拦截）；请尽量选择可直连的 SNI。"
    fi
    ok "节点端口 ${NODE_PORT}/TCP，面板端口 ${PANEL_PORT}/TCP，内部 API 端口 ${API_PORT}，SNI ${SNI_HOST}"
fi

if [ -n "$SNI_HOST_INPUT" ] && [ "$FRESH_INSTALL" -eq 0 ] && [ "$SNI_HOST_INPUT" != "$SNI_HOST" ]; then
    warn "已有安装保留现有 SNI（${SNI_HOST}）；如需切换，请在面板「节点设置」中修改。"
fi

# ---------------------------------------------------------------------------
# Xray-core
# ---------------------------------------------------------------------------
say "准备 Xray-core ${XRAY_VERSION}..."
download_xray() {
    local installed="" zip="" url
    if [ -x "$XRAY_BIN" ] && [ "${XRAY_FORCE:-0}" != "1" ]; then
        installed="$("$XRAY_BIN" version 2>/dev/null | sed -n '1p' || true)"
        if grep -Fq "${XRAY_VERSION#v}" <<<"$installed"; then
            ok "已安装 Xray：${installed}"; return 0
        fi
    fi
    if [ -n "${XRAY_ZIP:-}" ]; then
        [ -f "$XRAY_ZIP" ] || die "XRAY_ZIP 指定的文件不存在：${XRAY_ZIP}"
        zip="$XRAY_ZIP"
        say "使用本地 Xray 压缩包：${zip}"
    else
        local url_direct="https://github.com/XTLS/Xray-core/releases/download/${XRAY_VERSION}/${XRAY_ASSET}"
        local url_mirror="https://gh-proxy.com/https://github.com/XTLS/Xray-core/releases/download/${XRAY_VERSION}/${XRAY_ASSET}"
        mkdir -p "$TMP_DIR/xray-download"
        for url in "$url_direct" "$url_mirror"; do
            say "下载 ${XRAY_ASSET}（${url%%//*}//...）..."
            rm -f "$TMP_DIR/xray-download/xray.zip"
            if curl -fL --connect-timeout 12 --max-time 900 --retry 2 --retry-delay 2 -o "$TMP_DIR/xray-download/xray.zip" "$url" 2>/dev/null && [ -s "$TMP_DIR/xray-download/xray.zip" ]; then
                zip="$TMP_DIR/xray-download/xray.zip"; break
            fi
            warn "该下载源失败，尝试下一个..."
        done
        [ -n "$zip" ] || die "无法下载 Xray-core。可手动下载 ${XRAY_ASSET} 后执行：XRAY_ZIP=/路径/${XRAY_ASSET} sudo -E bash install.sh"
    fi
    if [ -n "$XRAY_EXPECTED_SHA256" ]; then
        local actual
        actual="$(sha256sum "$zip" | awk '{print $1}')"
        if [ "$actual" != "$XRAY_EXPECTED_SHA256" ]; then
            die "Xray 压缩包 SHA256 校验失败（期望 ${XRAY_EXPECTED_SHA256}，实际 ${actual}）。请重新下载或检查 XRAY_ZIP。"
        fi
        ok "Xray 压缩包 SHA256 校验通过"
    else
        warn "自定义版本未提供 XRAY_SHA256，跳过压缩包完整性校验。"
    fi
    mkdir -p "$TMP_DIR/xray-extract"
    unzip -o -q "$zip" xray -d "$TMP_DIR/xray-extract" || die "解压 Xray 压缩包失败（文件可能损坏）"
    [ -s "$TMP_DIR/xray-extract/xray" ] || die "Xray 压缩包中找不到 xray 可执行文件"
    install -m 0755 -o root -g root "$TMP_DIR/xray-extract/xray" "$XRAY_BIN"
    ok "Xray 已安装：$("$XRAY_BIN" version 2>/dev/null | sed -n '1p')"
}
download_xray
XRAY_INSTALLED_VERSION="$("$XRAY_BIN" version 2>/dev/null | sed -n 's/^[^0-9]*\([0-9][0-9A-Za-z._-]*\).*/\1/p' | sed -n '1p' || true)"
[ -n "$XRAY_INSTALLED_VERSION" ] || XRAY_INSTALLED_VERSION="${XRAY_VERSION#v}"

# ---------------------------------------------------------------------------
# System users and directories
# ---------------------------------------------------------------------------
say "创建隔离的运行用户与目录..."
NOLOGIN_BIN="$(command -v nologin 2>/dev/null || true)"
[ -n "$NOLOGIN_BIN" ] || NOLOGIN_BIN="/usr/sbin/nologin"
ensure_group() { getent group "$1" >/dev/null 2>&1 || groupadd --system "$1"; }
ensure_user() {
    local name="$1" group="$2"
    ensure_group "$group"
    if ! id -u "$name" >/dev/null 2>&1; then
        useradd --system --no-create-home --shell "$NOLOGIN_BIN" --gid "$group" "$name"
    fi
}
ensure_group netpilot
ensure_group netpilot-xray
ensure_user netpilot-php netpilot
ensure_user netpilot-web netpilot-web
ensure_user netpilot-xray netpilot-xray

install -d -m 0755 -o root -g root "$APP_ROOT" "$APP_ROOT/lib" "$APP_ROOT/panel" "$APP_ROOT/panel/views" "$APP_ROOT/panel/views/partials"
install -d -m 0755 -o root -g root /var/www/netpilot "$WEB_ROOT" "$WEB_ROOT/assets"
install -d -m 0755 -o root -g root /etc/netpilot
install -d -m 0700 -o root -g root /etc/netpilot/tls
install -d -m 2770 -o root -g netpilot "$STATE_DIR"
install -d -m 0700 -o netpilot-php -g netpilot "${STATE_DIR}/sessions"
install -d -m 0700 -o netpilot-web -g netpilot-web /var/lib/netpilot-nginx
for sub in client_body proxy fastcgi uwsgi scgi; do
install -d -m 0700 -o netpilot-web -g netpilot-web "/var/lib/netpilot-nginx/${sub}"
done
# /etc/netpilot must stay traversable by the unprivileged xray user (its config
# is group-readable by netpilot-xray). Secrets remain protected by file modes:
# xray.json 0640 root:netpilot-xray, panel.php 0640 root:netpilot, tls/ 0700.
chown root:root /etc/netpilot
chmod 0755 /etc/netpilot

# ---------------------------------------------------------------------------
# Deploy project files
# ---------------------------------------------------------------------------
say "部署面板程序与资源..."
install -m 0644 -o root -g root "${SCRIPT_DIR}/lib/NetPilot.php" "$APP_ROOT/lib/NetPilot.php"
install -m 0644 -o root -g root "${SCRIPT_DIR}"/panel/app/*.php "$APP_ROOT/panel/"
install -m 0644 -o root -g root "${SCRIPT_DIR}"/panel/app/views/*.php "$APP_ROOT/panel/views/"
install -m 0644 -o root -g root "${SCRIPT_DIR}"/panel/app/views/partials/*.php "$APP_ROOT/panel/views/partials/"
install -m 0644 -o root -g root "${SCRIPT_DIR}"/panel/public/*.php "$WEB_ROOT/"
install -m 0644 -o root -g root "${SCRIPT_DIR}"/panel/public/assets/* "$WEB_ROOT/assets/"
install -m 0755 -o root -g root "${SCRIPT_DIR}/bin/netpilot-ctl" "$CTL_BIN"
chmod 0755 "$APP_ROOT" "$APP_ROOT/lib" "$APP_ROOT/panel" "$APP_ROOT/panel/views" "$APP_ROOT/panel/views/partials" /var/www/netpilot "$WEB_ROOT" "$WEB_ROOT/assets"

cat > "$PANEL_CONFIG" <<EOF
<?php
// Generated by NetPilot install.sh — safe to edit paths if you know what you are doing.
return [
    'timezone' => 'Asia/Shanghai',
    'state_file' => '${STATE_FILE}',
    'lock_file' => '${LOCK_FILE}',
    'session_dir' => '${STATE_DIR}/sessions',
    'ctl_path' => '${CTL_BIN}',
    'xray_bin' => '${XRAY_BIN}',
    'xray_config' => '${XRAY_CONFIG}',
    'xray_service' => 'netpilot-xray',
    'api_host' => '127.0.0.1',
    'sudo_bin' => '${SUDO_BIN}',
    'systemctl_bin' => '${SYSTEMCTL_BIN}',
    'curl_bin' => '${CURL_BIN}',
];
EOF
chown root:netpilot "$PANEL_CONFIG"
chmod 0640 "$PANEL_CONFIG"
if [ -f "$STATE_FILE" ]; then
    chown root:netpilot "$STATE_FILE" 2>/dev/null || true
    chmod 0660 "$STATE_FILE"
fi

# ---------------------------------------------------------------------------
# TLS certificate for the panel (self-signed)
# ---------------------------------------------------------------------------
TLS_CERT="/etc/netpilot/tls/panel.crt"
TLS_KEY="/etc/netpilot/tls/panel.key"
if [ ! -s "$TLS_CERT" ] || [ ! -s "$TLS_KEY" ]; then
    SAN="IP:127.0.0.1,DNS:localhost"
    if [[ "$PUBLIC_HOST" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]] || { [[ "$PUBLIC_HOST" == *:* ]] && [[ "$PUBLIC_HOST" =~ ^[0-9A-Fa-f:]+$ ]]; }; then
        SAN="${SAN},IP:${PUBLIC_HOST}"
    elif validate_host "$PUBLIC_HOST"; then
        SAN="${SAN},DNS:${PUBLIC_HOST}"
    fi
    openssl req -x509 -newkey rsa:2048 -sha256 -days 3650 -nodes \
        -keyout "$TLS_KEY" -out "$TLS_CERT" -subj "/CN=NetPilot Panel" \
        -addext "subjectAltName=${SAN}" >/dev/null 2>&1 || die "生成面板自签名证书失败"
    chown root:root "$TLS_KEY" "$TLS_CERT"
    chmod 0600 "$TLS_KEY"
    chmod 0644 "$TLS_CERT"
    ok "已生成面板自签名 TLS 证书（有效期 10 年）"
else
    ok "沿用已有面板 TLS 证书"
fi

# ---------------------------------------------------------------------------
# PHP-FPM pool
# ---------------------------------------------------------------------------
say "配置 PHP-FPM 专用池..."
# Remove a pool left behind by a previous PHP minor version, so two FPM
# versions never compete for /run/netpilot-php.sock.
for old_pool in /etc/php/*/fpm/pool.d/netpilot.conf /etc/php-fpm.d/netpilot.conf; do
    if [ -f "$old_pool" ] && [ "$old_pool" != "$FPM_POOL_FILE" ]; then
        rm -f -- "$old_pool"
    fi
done
cat > "$FPM_POOL_FILE" <<'FPM_EOF'
[netpilot]
user = netpilot-php
group = netpilot

listen = /run/netpilot-php.sock
listen.owner = netpilot-web
listen.group = netpilot-web
listen.mode = 0660

pm = dynamic
pm.max_children = 8
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 3
pm.max_requests = 500
request_terminate_timeout = 75s
catch_workers_output = yes
security.limit_extensions = .php

php_admin_flag[log_errors] = on
php_admin_flag[display_errors] = off
php_admin_value[session.save_path] = /var/lib/netpilot/sessions
FPM_EOF
chown root:root "$FPM_POOL_FILE"
chmod 0644 "$FPM_POOL_FILE"
FPM_TEST_OUTPUT="$("$FPM_BIN" -t 2>&1)" || { printf '%s\n' "$FPM_TEST_OUTPUT" >&2; die "PHP-FPM 配置测试失败（${FPM_POOL_FILE}）"; }
ok "PHP-FPM 配置测试通过"

# ---------------------------------------------------------------------------
# Dedicated Nginx instance (own config, listens only on panel port)
# ---------------------------------------------------------------------------
say "配置独立 Nginx 面板服务（TCP ${PANEL_PORT}）..."
cat > "$NGINX_CONF" <<'NGINX_EOF'
user netpilot-web netpilot-web;
worker_processes auto;
pid /run/netpilot-nginx.pid;
error_log stderr warn;

events {
    worker_connections 512;
}

http {
    types {
        text/html html htm;
        text/css css;
        application/javascript js;
        application/json json;
        image/svg+xml svg;
        image/png png;
        image/x-icon ico;
        font/woff2 woff2;
    }
    default_type application/octet-stream;
    sendfile on;
    tcp_nopush on;
    keepalive_timeout 30;
    server_tokens off;
    client_max_body_size 1m;

    client_body_temp_path /var/lib/netpilot-nginx/client_body;
    proxy_temp_path /var/lib/netpilot-nginx/proxy;
    fastcgi_temp_path /var/lib/netpilot-nginx/fastcgi;
    uwsgi_temp_path /var/lib/netpilot-nginx/uwsgi;
    scgi_temp_path /var/lib/netpilot-nginx/scgi;
    access_log off;

    server {
        listen __PANEL_PORT__ ssl;
        __NGINX_LISTEN_IPV6__
        server_name _;
        root /var/www/netpilot/public;
        index index.php;

        ssl_certificate /etc/netpilot/tls/panel.crt;
        ssl_certificate_key /etc/netpilot/tls/panel.key;
        ssl_protocols TLSv1.2 TLSv1.3;
        ssl_prefer_server_ciphers off;
        ssl_session_cache shared:NetPilotSSL:10m;
        ssl_session_timeout 1d;
        ssl_session_tickets off;

        add_header X-Content-Type-Options nosniff always;
        add_header X-Frame-Options DENY always;
        add_header Referrer-Policy no-referrer always;

        location /assets/ {
            try_files $uri =404;
            expires 1h;
            add_header Cache-Control "public, max-age=3600";
        }

        location / {
            try_files $uri $uri/ /index.php?$query_string;
        }

        location ~ \.php$ {
            try_files $uri =404;
            include /etc/nginx/fastcgi_params;
            fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
            fastcgi_param HTTPS on;
            fastcgi_param HTTP_PROXY "";
            fastcgi_pass unix:/run/netpilot-php.sock;
            fastcgi_read_timeout 75s;
        }

        location ~ /\. {
            deny all;
        }

        location = /favicon.ico {
            return 302 /assets/favicon.svg;
        }
    }
}
NGINX_EOF
sed -i "s/__PANEL_PORT__/${PANEL_PORT}/g" "$NGINX_CONF"
# Listen on IPv6 as well when the kernel has IPv6 enabled. This keeps the
# panel reachable at https://[IPv6]:port on dual-stack and IPv6-only hosts.
if [ -s /proc/net/if_inet6 ]; then
    sed -i "s|__NGINX_LISTEN_IPV6__|listen [::]:${PANEL_PORT} ssl;|" "$NGINX_CONF"
else
    sed -i "/__NGINX_LISTEN_IPV6__/d" "$NGINX_CONF"
fi
chown root:root "$NGINX_CONF"
chmod 0644 "$NGINX_CONF"
NGINX_TEST_OUTPUT="$("$NGINX_BIN" -t -c "$NGINX_CONF" 2>&1)" || { printf '%s\n' "$NGINX_TEST_OUTPUT" >&2; die "Nginx 配置测试失败（${NGINX_CONF}）"; }
ok "Nginx 配置测试通过"

# ---------------------------------------------------------------------------
# systemd units
# ---------------------------------------------------------------------------
say "写入 systemd 服务（自动保活）..."
cat > /etc/systemd/system/netpilot-xray.service <<'UNIT_EOF'
[Unit]
Description=NetPilot Xray Core (VLESS-Reality)
Documentation=https://xtls.github.io/
After=network-online.target nss-lookup.target
Wants=network-online.target
StartLimitIntervalSec=0

[Service]
Type=simple
User=netpilot-xray
Group=netpilot-xray
ExecStart=/usr/local/bin/netpilot-xray run -c /etc/netpilot/xray.json
Restart=always
RestartSec=3
LimitNOFILE=1048576
UMask=0077
AmbientCapabilities=CAP_NET_BIND_SERVICE
CapabilityBoundingSet=CAP_NET_BIND_SERVICE
NoNewPrivileges=true
ProtectSystem=strict
ProtectHome=true
PrivateTmp=true
ProtectKernelTunables=true
ProtectKernelModules=true
ProtectControlGroups=true
RestrictAddressFamilies=AF_INET AF_INET6 AF_UNIX
RestrictNamespaces=true
LockPersonality=true

[Install]
WantedBy=multi-user.target
UNIT_EOF

cat > /etc/systemd/system/netpilot-web.service <<UNIT_EOF
[Unit]
Description=NetPilot Panel Web (dedicated Nginx)
After=network.target ${FPM_SERVICE}.service
Wants=${FPM_SERVICE}.service
StartLimitIntervalSec=0

[Service]
Type=simple
ExecStartPre=${NGINX_BIN} -t -q -c ${NGINX_CONF}
ExecStart=${NGINX_BIN} -c ${NGINX_CONF} -g "daemon off;"
Restart=always
RestartSec=3
LimitNOFILE=4096

[Install]
WantedBy=multi-user.target
UNIT_EOF

cat > /etc/systemd/system/netpilot-maintenance.service <<UNIT_EOF
[Unit]
Description=NetPilot maintenance (traffic sync, quota and expiry enforcement)
After=netpilot-xray.service

[Service]
Type=oneshot
User=netpilot-php
Group=netpilot
ExecStart=${PHP_BIN} ${APP_ROOT}/panel/cron.php
UNIT_EOF

cat > /etc/systemd/system/netpilot-maintenance.timer <<'UNIT_EOF'
[Unit]
Description=Run NetPilot maintenance every minute

[Timer]
OnBootSec=45s
OnUnitActiveSec=60s
AccuracySec=5s
Unit=netpilot-maintenance.service

[Install]
WantedBy=timers.target
UNIT_EOF
chmod 0644 /etc/systemd/system/netpilot-xray.service /etc/systemd/system/netpilot-web.service /etc/systemd/system/netpilot-maintenance.service /etc/systemd/system/netpilot-maintenance.timer

# Sudoers: the panel user may only call apply/restart via the helper.
cat > "$TMP_DIR/netpilot.sudoers" <<'SUDO_EOF'
Defaults:netpilot-php !requiretty
netpilot-php ALL=(root) NOPASSWD: /usr/local/bin/netpilot-ctl apply, /usr/local/bin/netpilot-ctl restart
SUDO_EOF
if [ -x "$VISUDO_BIN" ]; then
    "$VISUDO_BIN" -cf "$TMP_DIR/netpilot.sudoers" >/dev/null || die "sudoers 规则校验失败"
fi
install -m 0440 -o root -g root "$TMP_DIR/netpilot.sudoers" /etc/sudoers.d/netpilot
ok "systemd 单元与受限 sudo 规则已写入"

# ---------------------------------------------------------------------------
# SELinux (best effort, RHEL family)
# ---------------------------------------------------------------------------
setup_selinux() {
    command -v getenforce >/dev/null 2>&1 || return 0
    [ "$(getenforce 2>/dev/null || true)" = "Enforcing" ] || return 0
    local semanage_bin restorecon_bin
    semanage_bin="$(command -v semanage 2>/dev/null || true)"
    restorecon_bin="$(command -v restorecon 2>/dev/null || true)"
    if [ -z "$semanage_bin" ] || [ -z "$restorecon_bin" ]; then
        warn "检测到 SELinux Enforcing，但缺少 semanage/restorecon；如面板出现 403/500，请安装 policycoreutils-python-utils 并参考 README 的 SELinux 说明。"
        return 0
    fi
    local ctx_type ctx_path
    set_ctx() {
        ctx_type="$1"; ctx_path="$2"
        "$semanage_bin" fcontext -a -t "$ctx_type" "$ctx_path" >/dev/null 2>&1 || "$semanage_bin" fcontext -m -t "$ctx_type" "$ctx_path" >/dev/null 2>&1 || true
    }
    set_ctx httpd_sys_content_t '/usr/share/netpilot(/.*)?'
    set_ctx httpd_sys_content_t '/var/www/netpilot(/.*)?'
    set_ctx httpd_sys_content_t '/etc/netpilot/panel\.php'
    set_ctx httpd_sys_rw_content_t '/var/lib/netpilot(/.*)?'
    set_ctx httpd_sys_rw_content_t '/var/lib/netpilot-nginx(/.*)?'
    set_ctx httpd_var_run_t '/run/netpilot-php\.sock'
    set_ctx bin_t '/usr/local/bin/netpilot-xray'
    set_ctx bin_t '/usr/local/bin/netpilot-ctl'
    "$restorecon_bin" -R /usr/share/netpilot /var/www/netpilot /var/lib/netpilot /var/lib/netpilot-nginx /etc/netpilot /usr/local/bin/netpilot-xray /usr/local/bin/netpilot-ctl >/dev/null 2>&1 || true
    SELINUX_CONFIGURED=1
    ok "已为 NetPilot 目录与套接字配置 SELinux 文件上下文"
}
SELINUX_CONFIGURED=0
setup_selinux

# ---------------------------------------------------------------------------
# Initialize state, apply Xray config, start services
# ---------------------------------------------------------------------------
systemctl daemon-reload
if ! systemctl enable netpilot-xray.service netpilot-web.service netpilot-maintenance.timer >/dev/null; then
    die "systemd 服务启用失败（开机自启未配置成功）"
fi
say "启动 PHP-FPM（${FPM_SERVICE}）..."
if ! systemctl restart "${FPM_SERVICE}.service"; then
    journalctl -u "${FPM_SERVICE}.service" -n 30 --no-pager -o cat >&2 || true
    die "PHP-FPM 启动失败"
fi
socket_ready=0
for _ in $(seq 1 30); do
    if [ -S /run/netpilot-php.sock ]; then socket_ready=1; break; fi
    sleep 0.2
done
[ "$socket_ready" -eq 1 ] || { journalctl -u "${FPM_SERVICE}.service" -n 30 --no-pager -o cat >&2 || true; die "PHP-FPM 未创建套接字 /run/netpilot-php.sock"; }
if [ "$SELINUX_CONFIGURED" -eq 1 ]; then restorecon /run/netpilot-php.sock >/dev/null 2>&1 || true; fi
ok "PHP-FPM 已就绪"

ADMIN_PASSWORD=""
if [ "$FRESH_INSTALL" -eq 1 ]; then
    say "初始化节点密钥、管理员账号与首个客户端..."
    ADMIN_PASSWORD="$("$PHP_BIN" -r 'require $argv[1]; echo np_generate_password(20);' "${SCRIPT_DIR}/lib/NetPilot.php")"
    INIT_OUTPUT="$(
        NP_ADMIN_PASSWORD="$ADMIN_PASSWORD" \
        NP_NODE_NAME="$NODE_NAME" \
        NP_PUBLIC_HOST="$PUBLIC_HOST" \
        NP_PORT="$NODE_PORT" \
        NP_SNI_HOST="$SNI_HOST" \
        NP_LISTEN="$LISTEN_ADDR" \
        NP_API_PORT="$API_PORT" \
        NP_PANEL_PORT="$PANEL_PORT" \
        NP_XRAY_VERSION="$XRAY_INSTALLED_VERSION" \
        "$CTL_BIN" init
    )" || { printf '%s\n' "$INIT_OUTPUT" >&2; die "初始化节点状态失败"; }
    if ! grep -q '"ok":true' <<<"$INIT_OUTPUT"; then printf '%s\n' "$INIT_OUTPUT" >&2; die "初始化节点状态失败"; fi
    chown root:netpilot "$STATE_FILE"
    chmod 0660 "$STATE_FILE"
    ok "节点状态已初始化"
else
    say "保留已有节点状态与管理员密码（如需重置密码：sudo netpilot-ctl reset-password）"
fi

say "校验并应用 Xray 配置，启动节点核心..."
APPLY_OUTPUT="$("$CTL_BIN" apply)" || { printf '%s\n' "$APPLY_OUTPUT" >&2; journalctl -u netpilot-xray.service -n 40 --no-pager -o cat >&2 || true; die "节点配置应用失败，请根据上面的错误信息排查"; }
if ! grep -q '"ok":true' <<<"$APPLY_OUTPUT"; then printf '%s\n' "$APPLY_OUTPUT" >&2; die "节点配置应用失败"; fi
ok "Xray 已启动并监听 TCP ${NODE_PORT}"
printf '%s\n' "$APPLY_OUTPUT" | "$PHP_BIN" -r '
    $d = json_decode(stream_get_contents(STDIN), true);
    foreach (($d["warnings"] ?? []) as $w) { fwrite(STDERR, "! ".$w."\n"); }
' || true

say "启动面板 Web 服务（TCP ${PANEL_PORT}）..."
if ! systemctl restart netpilot-web.service; then
    journalctl -u netpilot-web.service -n 40 --no-pager -o cat >&2 || true
    die "面板 Web 服务启动失败"
fi
if ! systemctl start netpilot-maintenance.timer >/dev/null 2>&1; then
    warn "维护定时器启动失败：流量配额与到期检查可能不会自动执行。请检查 systemctl status netpilot-maintenance.timer。"
fi
if [ "$LISTEN_ADDR" = "::" ]; then LOCAL_PANEL_HOST="[::1]"; else LOCAL_PANEL_HOST="127.0.0.1"; fi
panel_http="000"
for _ in $(seq 1 25); do
    panel_http="$(curl -k -sS --noproxy '*' -o /dev/null -w '%{http_code}' --connect-timeout 3 --max-time 6 "https://${LOCAL_PANEL_HOST}:${PANEL_PORT}/?page=login" 2>/dev/null || true)"
    if [ "$panel_http" = "200" ]; then break; fi
    sleep 0.3
done
if [ "$panel_http" != "200" ]; then
    echo "---- netpilot-web log ----" >&2
    journalctl -u netpilot-web.service -n 30 --no-pager -o cat >&2 || true
    echo "---- ${FPM_SERVICE} log ----" >&2
    journalctl -u "${FPM_SERVICE}.service" -n 30 --no-pager -o cat >&2 || true
    die "面板本地自检失败（HTTP ${panel_http}）。请查看上面的日志。"
fi
ok "面板 HTTPS 服务已就绪"

echo
say "运行端到端自检（本地客户端 → 你的节点 → 外网）..."
SELFTEST_OUTPUT="$("$CTL_BIN" selftest 2>&1 || true)"
SELFTEST_OK=0
if grep -q '"ok":true' <<<"$SELFTEST_OUTPUT"; then
    SELFTEST_OK=1
    SELFTEST_EXIT_IP="$(printf '%s\n' "$SELFTEST_OUTPUT" | "$PHP_BIN" -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["exit_ip"] ?? "";')"
    ok "自检通过：已通过节点访问外网，出口 IP 为 ${SELFTEST_EXIT_IP:-未知}"
else
    warn "端到端自检未通过（不影响已启动的服务）。这通常是服务器无法直连外网测试站点，或 SNI 目标被拦截。"
    printf '%s\n' "$SELFTEST_OUTPUT" | "$PHP_BIN" -r '$d=json_decode(stream_get_contents(STDIN),true); if (is_array($d)) { echo "  ".($d["error"] ?? "")."\n"; }' >&2 || true
    warn "请在手机导入链接后测试；如无法上网，查看 journalctl -u netpilot-xray -n 60 --no-pager。"
fi

echo
printf '%s================================================================%s\n' "$C_BOLD" "$C_RESET"
printf '  %sNetPilot %s 安装完成%s\n' "$C_GREEN" "$NP_VERSION" "$C_RESET"
printf '%s================================================================%s\n\n' "$C_BOLD" "$C_RESET"
"$CTL_BIN" info || true
echo
if [ "$FRESH_INSTALL" -eq 1 ]; then
    printf '  %s管理员账号：%sadmin\n' "$C_BOLD" "$C_RESET"
    printf '  %s管理员初始密码：%s%s%s\n' "$C_BOLD" "$C_YELLOW" "$ADMIN_PASSWORD" "$C_RESET"
    printf '  %s（密码只显示这一次，首次登录后会要求立即修改）%s\n' "$C_DIM" "$C_RESET"
else
    printf '  已保留原有管理员密码；如忘记密码，请在服务器终端执行：sudo netpilot-ctl reset-password\n'
fi
echo
printf '  %s下一步：%s\n' "$C_BOLD" "$C_RESET"
printf '  1. 登录面板：https://%s:%s/ （自签名证书，浏览器首次会提示风险，确认是自己的服务器后继续）\n' "$( "$PHP_BIN" -r 'require $argv[1]; echo np_host_for_url($argv[2]);' "${SCRIPT_DIR}/lib/NetPilot.php" "$PUBLIC_HOST" )" "$PANEL_PORT"
printf '  2. 在云厂商安全组 / 防火墙中放行 TCP %s（节点）和 TCP %s（面板）\n' "$NODE_PORT" "$PANEL_PORT"
printf '  3. 复制上面的 vless:// 链接，打开 Shadowrocket（小火箭），App 会自动识别剪贴板内容；或在面板里点「显示二维码」扫码导入。\n'
printf '  4. 打开连接开关并允许添加 VPN 配置，然后访问任意网站验证出口。修改端口/SNI 后请重新导入链接。\n'
echo
printf '  %s常用命令：%s\n' "$C_BOLD" "$C_RESET"
printf '    systemctl status netpilot-xray        查看节点核心状态\n'
printf '    journalctl -u netpilot-xray -n 60 -f  查看节点日志\n'
printf '    systemctl status netpilot-web         查看面板 Web 状态\n'
printf '    sudo netpilot-ctl reset-password      重置管理员密码\n'
printf '    sudo bash uninstall.sh                卸载（会要求确认）\n'
echo
if [ "$SELFTEST_OK" -eq 0 ]; then
    printf '  %s注意：安装脚本的端到端自检未通过，请优先按上面提示排查后再导入使用。%s\n\n' "$C_AMBER" "$C_RESET"
fi
printf '  %s提示：自签名面板证书仅用于加密登录，浏览器仍会提示不受信任；建议在安全组中限制面板端口的来源 IP。%s\n' "$C_DIM" "$C_RESET"
printf '\n'
exit 0
