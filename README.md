# NetPilot — 自托管 VLESS-Reality 节点 + PHP 管理面板

把整个目录上传到一台 Linux 服务器，运行一次 `sudo bash install.sh`，脚本会自动完成：

- 安装并配置 **Xray-core**（VLESS + XTLS-Reality + Vision），默认监听 TCP **443**，不需要购买域名或申请证书；
- 生成 X25519 密钥、首个客户端 UUID / Short ID，以及一条可直接导入 **Shadowrocket（小火箭）** 的 `vless://` 链接；
- 写入 systemd 服务：核心异常退出 3 秒后自动拉起，服务器重启后自动上线；
- 部署一个独立的 **Nginx + PHP-FPM 管理面板**（PHP 7.4+，无数据库、无 Composer、无外部 CDN）；
- 配置每分钟运行的流量同步与配额/到期检查任务；
- 最后做一次**端到端自检**：用本机临时客户端经你的节点访问外网，确认“客户端 → 服务器 → 互联网”链路真的能通。

> 数据面使用成熟的开源核心 [Xray-core](https://github.com/XTLS/Xray-core)，加密与传输协议不是本项目自创。本项目自己实现的是部署脚本、保活、特权边界、流量统计与 PHP 管理面板，这样比手写加密协议可靠得多。

## 面板预览（功能）

| 页面 | 能做什么 |
| --- | --- |
| 节点总览 | 查看核心在线状态、运行时间、内存、自动拉起次数、公网地址、累计流量；复制主节点链接、显示二维码、重启节点 |
| 客户端 | 新增客户端；每个客户端独立复制链接 / 二维码；启用、停用、删除；调整流量配额（GB，0 = 不限）；续期（天数）；清零累计流量；查看到期时间、上下行流量 |
| 节点设置 | 修改节点名称、公网地址（IP 或域名）、端口、伪装域名（SNI 预设）；修改管理员密码；查看运行信息 |

面板是深色响应式界面，手机浏览器也可以打开；首次登录会强制要求修改安装脚本生成的初始密码。

## 1. 环境要求

- **系统**：Debian 11/12/13、Ubuntu 20.04/22.04/24.04 推荐；Rocky / Alma / CentOS Stream 9+ / Fedora 等 RHEL 系做了适配，但 SELinux 需要按实际环境核对（见“已知边界”）。需要 **PHP 7.4+**（PHP 8.x 最佳；仓库附带的测试脚本需要 PHP 8.0+）。
- **systemd**（脚本不支持非 systemd 容器、OpenVZ 旧版等）。
- **root 权限**；建议至少 512 MB 内存、100 MB 可用磁盘。
- **CPU 架构**：x86_64、aarch64（64 位；面板的流量配额与统计需要 64 位 PHP，32 位 armv7l 用户态会在安装时被明确拦截）。
- **服务器外网**：安装时需要能访问 GitHub 下载 Xray-core（脚本内置 `gh-proxy.com` 镜像回退；也可用本地压缩包离线安装）。服务器要能访问所选 SNI 站点（默认 `www.cloudflare.com:443`）。
- **端口**：默认节点 `443/TCP`、面板 `8443/TCP`，被占用时会自动改用随机空闲端口，并在安装结束时打印。
- **云安全组 / 防火墙**：脚本会尝试对已启用的 `ufw` 或 `firewalld` 自动放行端口；直接使用 `iptables` / `nftables` 的服务器需要你自行添加放行规则。**云厂商的安全组必须手动放行**，否则外网仍然连不上：
  - 节点端口 TCP `443`（或脚本打印的节点端口）——对客户端所在网络开放；
  - 面板端口 TCP `8443`（或脚本打印的面板端口）——建议只对你自己的常用 IP 开放。

## 2. 快速开始

把整个 `netpilot` 目录上传到服务器（例如 `/root/netpilot`），然后：

```bash
cd /root/netpilot
sudo bash install.sh
```

安装成功后，终端会打印类似内容：

```text
节点名称: NetPilot-你的主机名
节点地址: 203.0.113.24:443
伪装域名: www.cloudflare.com
面板地址: https://203.0.113.24:8443/
管理员账号: admin
节点链接: vless://........@203.0.113.24:443?encryption=none&flow=xtls-rprx-vision&security=reality&sni=www.cloudflare.com&fp=chrome&pbk=...&sid=...&spx=%2F&type=tcp&headerType=none#...

管理员账号：admin
管理员初始密码：XXXXXXXXXXXXXXXXXXXX
（密码只显示这一次，首次登录后会要求立即修改）
```

请保存好管理员密码与 `vless://` 链接。忘记密码可在服务器上执行：

```bash
sudo netpilot-ctl reset-password
```

### 常用安装参数（仅首次安装时生效）

参数写在 `sudo` 后面、`bash` 前面：

```bash
# 指定节点端口 8443、面板端口 9443、伪装域名用 Amazon
sudo NODE_PORT=8443 PANEL_PORT=9443 SNI_HOST=www.amazon.com bash install.sh

# 服务器在 NAT 后面，或自动探测的公网 IP 不对时，手动指定公网地址
sudo PUBLIC_HOST=203.0.113.24 bash install.sh

# 指定节点名称（支持中文）
sudo NODE_NAME="我的私人节点" bash install.sh

# 仅 IPv6 的服务器
sudo PUBLIC_HOST=2001:db8::24 LISTEN_ADDR=:: bash install.sh

# GitHub 下载太慢时，先在别的机器下载 Xray-linux-64.zip 再上传
sudo XRAY_ZIP=/root/Xray-linux-64.zip bash install.sh
```

支持的 `SNI_HOST`：`www.cloudflare.com`（默认）、`www.amazon.com`、`www.yahoo.com`、`www.microsoft.com`、`www.apple.com`。脚本会自动测试并选择第一个能从本机完成 TLS 1.3 握手的站点；Xray 对 Microsoft / Apple 目标会给出“可能更容易被封锁”的提示，所以默认使用 Cloudflare，并在面板中保留 Microsoft / Apple 作为备选。

如果第一次安装中途失败后需要重新指定 `PUBLIC_HOST` 等参数：先运行 `sudo bash uninstall.sh` 清理，或登录面板在“节点设置”里修改公网地址（面板可能暂时无法用新地址访问时，先通过旧地址登录）。

重复运行 `sudo bash install.sh` 是安全的：会保留节点密钥、客户端、管理员密码与端口设置，只刷新程序和服务配置，并重新应用配置。

## 3. 导入小火箭并使用

1. 在 iPhone / iPad 上安装 **Shadowrocket**。要使用 VLESS + REALITY + Vision，请更新到较新的版本（REALITY 支持从 **2.2.31** 左右开始；版本过老会在导入或连接时报错）。
2. 导入方式二选一：
   - **链接**：复制终端或面板里的 `vless://...` 链接，打开小火箭，App 会自动识别剪贴板中的节点；或点右上角 `+` → 类型选 `VLESS` → 从剪贴板导入。
   - **二维码**：在面板“节点总览”点“显示二维码”，用小火箭右上角扫码导入；每个客户端卡片右上角也有二维码按钮。
3. 导入后检查节点类型是 **VLESS**、传输 **TCP**、TLS 安全类型 **REALITY**、流控 **xtls-rprx-vision**、指纹 **Chrome**（这些字段链接里都带了，一般无需手改）。
4. 选中该节点，打开顶部连接开关；iOS 首次会弹窗请求添加 VPN 配置，允许即可。
5. 连接后访问任意查 IP 的网站，显示的应该是你服务器的公网 IP——这表示流量已经走服务器的网络出口。

> 面板修改端口或伪装域名后，旧链接会失效，请重新复制或扫码导入。只调整配额或续期不会改变链接的地址部分（UUID/Short ID 不变），但保存修改仍会触发一次核心重启。

## 4. 登录 Web 管理面板

浏览器打开终端打印的 `https://公网地址:8443/`。

- 证书是安装时生成的自签名证书，浏览器会提示“连接不是私密连接 / 证书不受信任”。确认地址确实是你的服务器后，选择“高级 → 继续访问”即可；登录和配置传输仍然经过 TLS 加密。
- 管理员账号 `admin`，初始密码在安装结束时打印一次；首次登录后必须在“节点设置 → 管理员安全”修改为至少 10 位的新密码。
- 连续输错密码 8 次会限制该 IP 10 分钟。
- 建议在云安全组里把面板端口限制为你自己的 IP；不要把面板端口暴露给所有人。

### 客户端管理说明

- **新增客户端**：填写名称、流量上限（GB，0 = 不限）、有效期（天，0 = 永久）。创建后会生成独立的 UUID 与 Short ID，并立即生效。
- **流量配额**：每当累计已用流量（上行 + 下行）达到配额，维护任务会在下一次运行（最多约 1 分钟）时把该客户端从核心配置中移除。此时在面板里点“调整配额”调大上限，或“重置流量”，即可重新可用。
- **到期**：超过有效期后同样由维护任务停用；点“续期”并输入天数即可延长（从原到期时间与当前时间中较晚者开始累加）。
- **启用 / 停用**：停用会让现有连接断开；重新启用一个已到期或超配额的客户端并不会绕过限制，还需要续期 / 重置 / 调大配额。
- **删除**：旧链接立即失效，无法恢复。
- 修改客户端或节点设置时，助手会先校验新配置再重启 Xray；若新配置无法启动，会**自动回滚**到上一份配置，面板里显示失败原因，不会把坏配置留在线上。正常情况下重启会带来 1–2 秒短暂断流，客户端会自动重连；没有改动时不会重启。

### 流量统计怎么来的

面板不读取也不记录你访问的网站。Xray 核心启用 Stats API，只按客户端累计上行 / 下行字节数，API 只监听 `127.0.0.1:10085`（或自动选择的内部端口）。维护定时器每分钟把计数器增量写入状态文件，因此：

- 服务器重启核心后，计数器会从 0 重新累计；面板用差值累加，不会重复计费；
- 维护任务由 systemd timer 驱动，不是标准 cron；
- 从“刚超过配额”到“真正断开”最多约 1 分钟延迟。

## 5. 保活与失败恢复

`netpilot-xray.service` 的关键配置：

```ini
Restart=always
RestartSec=3
LimitNOFILE=1048576
AmbientCapabilities=CAP_NET_BIND_SERVICE
```

Xray 以无登录权限的 `netpilot-xray` 用户运行，只授予绑定低位端口所需的 `CAP_NET_BIND_SERVICE`，不是 root；服务已 `enable`，开机自动启动。

服务单元设置了 `StartLimitIntervalSec=0`，不会因为短时间内多次启动失败而放弃自动拉起；面板 Web 服务同样使用 `Restart=always`。

面板 Web 使用独立的 `netpilot-web.service`（独立 Nginx 配置、独立 PID / 临时目录，只监听面板端口，不碰系统原有的 80/443 站点），`Restart=always`。PHP-FPM 使用一个专用 pool（`netpilot-php` 用户）。

配置变更的容错流程：面板或维护任务 → 保存候选状态 → `netpilot-ctl apply` 校验 JSON 与字段 → `xray run -test` 自检 → 重启 Xray 并等待端口可连接 → 成功才标记为已应用；任何一步失败都会恢复备份配置并回滚状态。

## 6. 常用运维命令

```bash
# 查看状态
systemctl status netpilot-xray --no-pager
systemctl status netpilot-web --no-pager
systemctl status netpilot-maintenance.timer --no-pager

# 实时日志（按 Ctrl+C 退出）
journalctl -u netpilot-xray -n 60 -f
journalctl -u netpilot-web -n 40 --no-pager

# 查看节点信息与首个可用链接
sudo netpilot-ctl info
sudo netpilot-ctl info --json

# 手动重启节点（会短暂断流）
sudo netpilot-ctl restart

# 重新校验、应用配置并重启
sudo netpilot-ctl apply

# 手动做一次端到端自检
sudo netpilot-ctl selftest

# 重置管理员密码（新密码会打印在终端，首次登录后仍需修改）
sudo netpilot-ctl reset-password

# 端口监听检查（把 443 / 8443 换成实际端口）
ss -ltnp | grep -E ':(443|8443)\b'

# 备份节点状态（包含密钥、客户端与密码哈希，注意保密）
sudo cp -a /var/lib/netpilot/state.json /root/netpilot-state-$(date +%F).json
```

### 更新 / 重装 / 更换 Xray 版本

- 重新上传项目后再次运行 `sudo bash install.sh` 即可刷新面板与 `netpilot-ctl`、重新生成配置；状态与客户端保留。
- 默认安装的是脚本内置校验值的 **Xray-core v26.12.22**。当前生成的服务端配置（`policy.levels` 对象、freedom `firewall`）与自检客户端配置（扁平 VLESS 出站）按 26.11.9+ / v26.12.22 的格式编写；自定义更旧的版本需要自行调整配置。要升级/切换版本，可显式传入版本和 SHA256（SHA256 可在 release 的 `.dgst` 文件里找到）：

```bash
sudo XRAY_VERSION=v26.12.22 XRAY_SHA256=70d9c5eaee8950b117c1a00ee118ae1e65d3bfd4217c7447a4b37b0cb9d7d34e bash install.sh
```

  x86_64 的 SHA256 是上面这一串；aarch64 是 `8285bb6947cd549abdee391ec022860bdf1230a410b4fc57bd2ecbedbe9c4bd6`。不要混用不同架构的校验值。
- 也可以在安装时加 `XRAY_FORCE=1` 强制重新下载当前版本。

## 7. 故障排查

### 小火箭显示超时 / 无法连接

按顺序排查：

1. **云安全组**：节点端口 TCP 是否对你当前网络放行？这是最常见的原因。`ufw`、`firewalld` 中规则是否生效？
2. **核心是否在跑、端口是否在监听**：
   ```bash
   systemctl is-active netpilot-xray
   sudo netpilot-ctl selftest
   sudo ss -ltnp | grep ':443'
   ```
   自检失败时看 `journalctl -u netpilot-xray -n 80 --no-pager`。常见是服务器访问不到所选 SNI 站点，换一个预设 SNI（面板“节点设置”）或换端口重试。
3. **端口被运营商 / 网络封锁**：把节点端口改成 443 以外的高位端口，例如 8443、2053、2087（面板或首次安装 `NODE_PORT`），并在安全组同步放行。
4. **小火箭版本太旧**：升级 Shadowrocket；导入后确认流控为 `xtls-rprx-vision`、安全类型为 `REALITY`、指纹为 `Chrome`。
5. **链接过期**：在面板重新复制 / 扫码；核对链接里的地址、端口、UUID、`pbk`、`sid`、`sni` 与服务端信息（`sudo netpilot-ctl info`）一致。
6. 确认手机系统时间准确（误差过大可能影响 TLS 握手）。

### 面板打不开

```bash
systemctl status netpilot-web --no-pager
journalctl -u netpilot-web -n 50 --no-pager
systemctl status 'php*-fpm' --no-pager 2>/dev/null || true
sudo ss -ltnp | grep ':8443'
```

- 浏览器提示证书风险是自签名证书的正常现象；如果你用了域名，可以后续把 `/etc/netpilot/tls/panel.crt` 与 `panel.key` 换成可信证书后 `systemctl restart netpilot-web`。
- 面板端口没在云安全组放行是最常见原因。
- 若 RHEL 系开启 SELinux 且面板返回 403/500/无法连接套接字，先看 `sudo ausearch -m avc -ts recent` 或 `sudo journalctl -u netpilot-web -n 50`；可在 `/etc/selinux/config` 临时设为 permissive 重启验证是否为 SELinux 策略问题，再按实际策略调整。建议优先使用 Debian/Ubuntu。

### 保存设置或新增客户端失败

- 面板提示“操作未生效：...”时会自动恢复旧状态。按错误信息排查：端口被占用（换端口）、SNI 目标不可达（换预设）、配置校验失败（看 `journalctl -u netpilot-xray -n 50`）。
- 检查特权助手是否正常（只允许 `apply` / `restart`）：
  ```bash
  sudo -u netpilot-php sudo -n /usr/local/bin/netpilot-ctl restart
  sudo cat /etc/sudoers.d/netpilot
  ```
  最后一条应只有 `netpilot-php ... NOPASSWD: /usr/local/bin/netpilot-ctl apply, /usr/local/bin/netpilot-ctl restart`。
- 权限排查：`/var/lib/netpilot/state.json`、`state.lock` 应为 `root:netpilot 0660`（状态文件写入后属主可能是 `netpilot-php`，同组可读写即可）；`/run/netpilot-php.sock` 应为 `netpilot-web:netpilot-web 0660`。

### 配额 / 到期没有立即生效

设计上最多延迟约 1 分钟（维护定时器周期）。确认定时器在运行：

```bash
systemctl list-timers netpilot-maintenance.timer --no-pager
journalctl -u netpilot-maintenance.service -n 20 --no-pager
```

### 安装时 443 被占用 / 端口冲突

脚本会自动改用随机空闲端口并在结尾打印；`PUBLIC_HOST` 探测不到时用 `sudo PUBLIC_HOST=IP bash install.sh` 指定。脚本不会杀掉占用 443 的已有网站或服务。

### 服务器在 NAT 后面

自动探测到的是出口 IP；如果它与 VPS 实际分配的公网 IP 不同，需要在云厂商控制台把节点端口和面板端口做端口映射（DNAT），并在安装时用 `PUBLIC_HOST` 指定外部可达地址。否则客户端链接里的地址无法路由到你的服务器，这不是脚本能代劳的。

## 8. 已知边界与安全说明

- **不保证“零网络错误”**。任何节点都受服务器线路、云安全组、运营商封锁、目标 SNI 可达性、客户端版本与本地网络影响。本脚本通过端口自动回退、配置校验、自动回滚、systemd 自动重启和安装时端到端自检来尽量减少常见失败，但无法代替你选择一个网络可达的服务器与端口。
- **数据面是 Xray-core 上游**：使用前请自行确认所在地区关于网络工具使用的规定；请勿用于侵害他人网络、发送垃圾信息、攻击目标或违反云服务商条款的用途。被滥用的服务器可能被云厂商封禁。
- **面板是自签名 HTTPS**：提供传输加密，但不是由公共 CA 验证的身份；在公共 Wi-Fi 下首次访问请核对服务器 IP。条件允许时用安全组把面板端口限制为固定 IP，或改用可信证书。
- **配置文件权限**：Xray 私钥在 `/etc/netpilot/xray.json`（`root:netpilot-xray 0640`），整个状态文件在 `/var/lib/netpilot`（`root:netpilot`）；`netpilot-php` 用户可读取状态，这是面板管理客户端所必需的。不要把 shell 给不可信用户。
- **特权边界**：`netpilot-php` 只能通过 sudoers 调用 `/usr/local/bin/netpilot-ctl apply` 与 `restart`；`reset-password`、`init`、`selftest`、`info` 等命令不在 sudoers 规则里，只能由 root 在终端执行。助手会校验所有输入后再写 Xray 配置，但面板以 `netpilot-php` 身份运行，请保持服务器与依赖包更新。
- **默认屏蔽私有地址**：直连出站（freedom）的 `firewall` 规则把回环、RFC1918 私网、链路本地、组播和 IPv6 ULA 等目标拦截，避免客户端借节点访问服务器所在内网；Xray 26.x 对 VLESS 入站还有一层默认私有地址保护，仍建议把服务器放在干净的网络分区。
- **RHEL 系 / SELinux**：脚本会尝试安装 `policycoreutils-python-utils` 并为目录与 PHP-FPM 套接字设置上下文；不同发行版的策略差异较大，属于尽力适配。Debian/Ubuntu 是主要支持与推荐路径。
- **系统软件包**：脚本会安装 `nginx`、`php-cli`、`php-fpm`、`curl`、`unzip`、`openssl`、`sudo` 等；使用 RHEL 系时还会安装 `policycoreutils` 相关包。脚本只使用 NetPilot 专用的 `/usr/local/bin/netpilot-xray`，不会覆盖或重启其它服务已有的 `/usr/local/bin/xray`。不安装 Docker、数据库或面板类第三方脚本。
- **重装不会重置密码**：初始密码只在首次安装时打印一次。如果丢失且无法登录，用 root 执行 `sudo netpilot-ctl reset-password`。

## 9. 目录结构

```text
netpilot/
├── install.sh                    一键安装、保活、初始化、自检
├── uninstall.sh                  卸载（会先确认）
├── README.md
├── LICENSE
├── THIRD_PARTY_NOTICES.md       二维码库等第三方许可说明
├── bin/
│   └── netpilot-ctl              特权助手（PHP CLI，经 sudo 仅允许 apply/restart）
├── lib/
│   └── NetPilot.php              共享库：状态校验、链接生成、Xray 配置、锁、命令执行
├── panel/
│   ├── app/
│   │   ├── bootstrap.php         配置、会话、安全响应头、视图辅助函数
│   │   ├── stats.php             流量同步、助手调用、回滚、运行状态
│   │   ├── actions.php           登录节流、客户端/设置/密码的业务处理
│   │   ├── cron.php              每分钟维护：同步流量、应用到期/配额变更
│   │   └── views/                登录、总览、客户端、设置、错误页与布局 partials
│   └── public/
│       ├── index.php             前端控制器
│       └── assets/               手写 CSS、原生 JS、本地二维码库、SVG 图标
├── tests/
│   └── test_lib.php              不依赖第三方库的单元测试
└── （systemd / Nginx / PHP-FPM / sudoers 模板直接写在 install.sh 内）
```

部署后的位置：

| 路径 | 内容 |
| --- | --- |
| `/usr/local/bin/netpilot-xray` | NetPilot 专用的 Xray-core 二进制（不覆盖已有的 `/usr/local/bin/xray`） |
| `/usr/local/bin/netpilot-ctl` | 特权助手 |
| `/etc/netpilot/` | `panel.php`、`xray.json`、`nginx.conf`、`tls/` |
| `/var/lib/netpilot/` | `state.json`、锁、会话、登录节流记录 |
| `/usr/share/netpilot/` | 共享库与面板应用 |
| `/var/www/netpilot/public/` | Web 根目录（仅入口与静态资源） |
| `/var/lib/netpilot-nginx/` | 独立 Nginx 实例的临时目录 |

## 10. 卸载

```bash
cd /root/netpilot
sudo bash uninstall.sh          # 会交互确认
# 或
sudo bash uninstall.sh --yes
```

会停止并删除 NetPilot 的 systemd 单元、独立 Nginx / PHP-FPM 配置、sudoers 规则、程序、状态、密钥、证书、专用用户以及 `/usr/local/bin/netpilot-xray`。它不会动其它服务使用的 `/usr/local/bin/xray`，**不会**卸载系统软件包，也**不会**自动删除 ufw / firewalld / 云安全组里已放行的端口规则，请按需手动清理。

## 11. 许可与第三方

- 本项目代码：MIT License，见 [LICENSE](LICENSE)。
- 下载并运行的 [Xray-core](https://github.com/XTLS/Xray-core) 采用其自身许可（MPL-2.0），本项目不重新分发 Xray 二进制，安装时从官方 release 下载并用脚本内置 SHA256 校验。
- 前端二维码库 `qrcode.min.js` 来自 [davidshimjs/qrcodejs](https://github.com/davidshimjs/qrcodejs)（MIT），已随项目本地打包，不依赖 CDN；许可文本见 [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md)。
- Shadowrocket（小火箭）是第三方 iOS 应用，与本项目无关联；其界面和功能请以你安装的版本为准。

## 12. 本地测试

在 Windows 的 PHP 8.2 + Xray-core v26.12.22（Windows 版）环境运行过：

```bash
php -l <所有 PHP 文件>
php tests/test_lib.php
```

- `tests/test_lib.php`：97 项检查，覆盖状态校验、链接生成、Xray 配置生成、客户端状态矩阵、配额/到期过滤与拒绝不安全输入；
- ShellCheck（WASM 版 v0.12.0）静态检查 `install.sh`、`uninstall.sh`；
- 本地 PHP 8.2 内置服务器 + 模拟 sudo 助手：走通登录、概览/客户端/设置页面、新增/停用/调额/续期/重置/删除客户端、非法输入拒绝、CSRF 与登录跳转；
- 真实 Xray 配置校验：`xray run -test -c` 对生成的服务端配置与自检客户端配置均返回 `Configuration OK`；
- 真实本地隧道测试：在同一台机器上启动 Xray 服务端与客户端，经 SOCKS 代理访问外网测试端点成功（`www.gstatic.com/generate_204` 返回 204，`api.ipify.org` 在 Microsoft SNI 的测试中返回出口 IP），`xray api statsquery` 返回按用户统计的上/下行计数器，面板的 `np_sync_stats()` 正确累加且重复同步不重复计数；访问本机回环地址被 freedom 的防火墙规则拦截；默认 Cloudflare SNI 下 `netpilot-ctl selftest` 返回了真实的出口 IP。

**没有在真实 Linux 云服务器上执行过 `install.sh` 的 systemd / Nginx / PHP-FPM / 防火墙 / SELinux 集成路径**（本地环境没有可用的 Linux 系统）。这些部分按 Debian/Ubuntu 与 RHEL 系的常规布局编写并做了静态检查；首次部署时请按安装脚本输出的自检结果和“故障排查”一节确认。Xray 自检与真实隧道测试的前提是运行环境能访问外网测试站点；在无法直连这些站点的服务器上，自检失败会给出提示而不会中止已启动的服务。
