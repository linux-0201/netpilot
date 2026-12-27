<?php
/** @var array $flashes */
?>
<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <meta name="robots" content="noindex, nofollow">
    <title>登录 · NetPilot</title>
    <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
    <link rel="stylesheet" href="/assets/app.css?v=1.0.0">
</head>
<body class="auth" data-page="login">
    <div class="ambient ambient-a" aria-hidden="true"></div>
    <div class="ambient ambient-b" aria-hidden="true"></div>
    <div class="grid-overlay" aria-hidden="true"></div>

    <main class="auth-wrap">
        <section class="auth-brand">
            <div class="brand brand-lg">
                <span class="brand-mark"><?= np_logo_svg(46) ?></span>
                <span class="brand-text"><strong>NetPilot</strong><small>NODE CONSOLE</small></span>
            </div>
            <span class="eyebrow">SELF-HOSTED EDGE NODE</span>
            <h1>你的服务器，<br><span class="grad-text">你的网络出口。</span></h1>
            <p class="auth-lead">在一台 Linux 服务器上部署私人节点，把链接或二维码导入小火箭，再用这个面板管理客户端、流量配额与端口。</p>
            <ul class="auth-points">
                <li>
                    <span class="point-icon"><?= np_icon('shield', 19) ?></span>
                    <span><strong>VLESS · REALITY · Vision</strong><small>无需购买域名或证书，自带伪装与抗主动探测</small></span>
                </li>
                <li>
                    <span class="point-icon"><?= np_icon('activity', 19) ?></span>
                    <span><strong>systemd 自动保活</strong><small>核心异常退出自动拉起，服务器重启后自动恢复</small></span>
                </li>
                <li>
                    <span class="point-icon"><?= np_icon('users', 19) ?></span>
                    <span><strong>细粒度节点管理</strong><small>独立客户端链接、流量限额、到期时间与二维码</small></span>
                </li>
            </ul>
        </section>

        <section class="auth-card">
            <span class="eyebrow">ADMIN ACCESS</span>
            <h2>登录管理面板</h2>
            <p class="auth-sub">使用安装脚本在终端输出的管理员账号和初始密码。</p>

            <?php if (!empty($flashes)): ?>
                <div class="flash-stack" role="status" aria-live="polite">
                    <?php foreach ($flashes as $flash):
                        $type = in_array($flash['type'] ?? '', ['success', 'error', 'warning', 'info'], true) ? $flash['type'] : 'info';
                        $flashIcon = ['success' => 'check', 'error' => 'alert', 'warning' => 'alert', 'info' => 'shield'][$type];
                        ?>
                        <div class="flash flash-<?= np_h($type) ?>">
                            <span class="flash-icon"><?= np_icon($flashIcon, 18) ?></span>
                            <span><?= np_h($flash['message'] ?? '') ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="post" action="?page=login" class="form-stack" autocomplete="on">
                <input type="hidden" name="csrf" value="<?= np_h(np_csrf()) ?>">
                <input type="hidden" name="action" value="login">
                <label class="field">
                    <span class="field-label">管理员账号</span>
                    <span class="input-wrap">
                        <span class="input-icon"><?= np_icon('users', 18) ?></span>
                        <input class="input has-icon" type="text" name="username" value="admin" required maxlength="32" autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="admin">
                    </span>
                </label>
                <label class="field">
                    <span class="field-label">登录密码</span>
                    <span class="input-wrap">
                        <span class="input-icon"><?= np_icon('key', 18) ?></span>
                        <input class="input has-icon has-trailing" type="password" name="password" required maxlength="128" autocomplete="current-password" placeholder="输入终端中显示的初始密码" autofocus>
                        <button type="button" class="input-trailing" data-toggle-password aria-label="显示或隐藏密码"><?= np_icon('eye', 18) ?></button>
                    </span>
                </label>
                <button type="submit" class="btn btn-primary btn-lg btn-full">
                    <span>进入控制台</span><span class="btn-arrow" aria-hidden="true">→</span>
                </button>
            </form>

            <div class="auth-note">
                <span><?= np_icon('shield', 17) ?></span>
                <p>登录与配置请求全程使用 HTTPS 加密。连续输错 8 次密码将临时限制该 IP 访问 10 分钟。</p>
            </div>
        </section>
    </main>

    <footer class="auth-foot">
        <span>NetPilot · Self-hosted control panel</span>
        <span>VLESS <i></i> REALITY <i></i> Vision</span>
    </footer>
    <script src="/assets/app.js?v=1.0.0"></script>
</body>
</html>
