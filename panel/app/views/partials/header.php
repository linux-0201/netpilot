<?php
/** @var string $page */
/** @var string $pageTitle */
/** @var array $flashes */
/** @var array $state */
$autoModal = (string) ($autoModal ?? '');
$nodeName = (string) $state['node']['name'];
$nodeHost = np_host_for_url((string) $state['node']['public_host']);
$navItems = [
    'dashboard' => ['label' => '节点总览', 'icon' => 'grid'],
    'clients' => ['label' => '客户端', 'icon' => 'users'],
    'settings' => ['label' => '节点设置', 'icon' => 'settings'],
];
?>
<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <meta name="robots" content="noindex, nofollow">
    <title><?= np_h($pageTitle) ?> · <?= np_h($nodeName) ?> · NetPilot</title>
    <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
    <link rel="stylesheet" href="/assets/app.css?v=1.0.0">
</head>
<body class="app" data-page="<?= np_h($page) ?>" data-auto-modal="<?= np_h($autoModal) ?>">
    <div class="ambient ambient-a" aria-hidden="true"></div>
    <div class="ambient ambient-b" aria-hidden="true"></div>
    <div class="grid-overlay" aria-hidden="true"></div>
    <div class="shell">
        <aside class="sidebar">
            <a class="brand" href="?page=dashboard" aria-label="NetPilot 首页">
                <span class="brand-mark"><?= np_logo_svg(38) ?></span>
                <span class="brand-text"><strong>NetPilot</strong><small>NODE CONSOLE</small></span>
            </a>
            <nav class="nav" aria-label="主导航">
                <?php foreach ($navItems as $key => $item): ?>
                    <a class="nav-item<?= $page === $key ? ' is-active' : '' ?>" href="?page=<?= np_h($key) ?>"<?= $page === $key ? ' aria-current="page"' : '' ?>>
                        <?= np_icon($item['icon'], 19) ?><span><?= np_h($item['label']) ?></span>
                        <?php if ($page === $key): ?><i class="nav-glow" aria-hidden="true"></i><?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            <div class="sidebar-spacer"></div>
            <div class="sidebar-tip">
                <span class="sidebar-tip-icon"><?= np_icon('shield', 16) ?></span>
                <p>systemd 守护进程会在核心异常退出后自动拉起节点。</p>
            </div>
            <div class="sidebar-foot">
                <div class="node-mini">
                    <span class="node-mini-icon"><?= np_icon('server', 18) ?></span>
                    <span class="node-mini-text">
                        <strong title="<?= np_h($nodeName) ?>"><?= np_h($nodeName) ?></strong>
                        <small><?= np_h($nodeHost) ?>:<?= (int) $state['node']['port'] ?></small>
                    </span>
                </div>
                <form method="post" action="?page=<?= np_h($page) ?>" class="logout-form">
                    <input type="hidden" name="csrf" value="<?= np_h(np_csrf()) ?>">
                    <input type="hidden" name="action" value="logout">
                    <button type="submit" class="logout-btn"><?= np_icon('logout', 17) ?><span>退出登录</span></button>
                </form>
            </div>
        </aside>

        <div class="main-wrap">
            <main class="main">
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
