#!/usr/bin/env bash
# NetPilot uninstaller — removes services, files and helper users created by install.sh.
set -Eeuo pipefail

if [ "${1:-}" = "-h" ] || [ "${1:-}" = "--help" ]; then
    cat <<'USAGE'
用法：
  sudo bash uninstall.sh          交互确认后卸载
  sudo bash uninstall.sh --yes    跳过确认直接卸载

说明：
  * 会删除节点密钥、客户端、管理员密码、面板证书、程序文件、systemd 单元与专用用户。
  * 不会卸载 nginx / PHP 等系统软件包，也不会删除云安全组或 ufw/firewalld 中已经放行的端口规则。
  * 只会删除 NetPilot 自己的 /usr/local/bin/netpilot-xray 与 /usr/local/bin/netpilot-ctl，不会动其它服务的 /usr/local/bin/xray。
USAGE
    exit 0
fi

[ "$(id -u)" -eq 0 ] || { echo "请使用 root 运行：sudo bash uninstall.sh" >&2; exit 1; }

if [ "${1:-}" != "--yes" ]; then
    echo "即将卸载 NetPilot，并删除以下内容："
    echo "  - systemd 单元：netpilot-xray / netpilot-web / netpilot-maintenance"
    echo "  - 目录：/etc/netpilot、/var/lib/netpilot、/var/lib/netpilot-nginx、/var/www/netpilot、/usr/share/netpilot"
    echo "  - 程序：/usr/local/bin/netpilot-ctl、/usr/local/bin/netpilot-xray"
    echo "  - 面板专用 PHP-FPM pool 与 sudoers 规则"
    echo "  - 专用系统用户：netpilot-xray、netpilot-web、netpilot-php"
    echo
    printf '确认卸载？此操作不可恢复 [y/N] '
    answer=""
    read -r answer || true
    case "$answer" in
        y|Y|yes|YES) ;;
        *) echo "已取消。"; exit 0 ;;
    esac
fi

echo "停止并禁用 NetPilot 服务..."
systemctl disable --now netpilot-maintenance.timer netpilot-web.service netpilot-xray.service >/dev/null 2>&1 || true
systemctl stop netpilot-maintenance.service >/dev/null 2>&1 || true
rm -f -- /etc/systemd/system/netpilot-xray.service \
         /etc/systemd/system/netpilot-web.service \
         /etc/systemd/system/netpilot-maintenance.service \
         /etc/systemd/system/netpilot-maintenance.timer

echo "移除 sudoers 规则与 PHP-FPM pool..."
rm -f -- /etc/sudoers.d/netpilot
for pool in /etc/php/*/fpm/pool.d/netpilot.conf /etc/php-fpm.d/netpilot.conf; do
    if [ -f "$pool" ]; then rm -f -- "$pool"; fi
done

systemctl daemon-reload >/dev/null 2>&1 || true
echo "重新加载 PHP-FPM..."
for unit in $(systemctl list-unit-files 'php*-fpm.service' --no-legend 2>/dev/null | awk '{print $1}'); do
    systemctl try-restart "$unit" >/dev/null 2>&1 || true
done

echo "移除程序、配置、状态与证书..."
rm -rf -- /etc/netpilot /var/lib/netpilot /var/lib/netpilot-nginx /var/www/netpilot /usr/share/netpilot
rm -f -- /usr/local/bin/netpilot-ctl /usr/local/bin/netpilot-xray

echo "移除专用系统用户与组..."
for user in netpilot-xray netpilot-web netpilot-php; do
    if id -u "$user" >/dev/null 2>&1; then
        userdel "$user" >/dev/null 2>&1 || true
    fi
done
for group in netpilot-xray netpilot-web netpilot; do
    if getent group "$group" >/dev/null 2>&1; then
        groupdel "$group" >/dev/null 2>&1 || true
    fi
done

echo
echo "NetPilot 已卸载。"
echo "提示：ufw / firewalld 以及云厂商安全组中曾经放行的端口规则未被自动删除，请按需手动清理。"
echo "提示：nginx、PHP 等系统软件包保持原样，未做卸载。"
