<?php
/** @var string $fatalMessage */
?>
<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <meta name="robots" content="noindex, nofollow">
    <title>面板暂时不可用 · NetPilot</title>
    <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
    <link rel="stylesheet" href="/assets/app.css?v=1.0.0">
</head>
<body class="auth" data-page="error">
    <div class="ambient ambient-a" aria-hidden="true"></div>
    <div class="ambient ambient-b" aria-hidden="true"></div>
    <main class="error-wrap">
        <section class="auth-card error-card">
            <span class="empty-icon"><?= np_icon('alert', 28) ?></span>
            <span class="eyebrow">PANEL ERROR</span>
            <h1>面板暂时不可用</h1>
            <p class="auth-sub">读取节点状态或连接管理助手时出现问题。请稍后刷新页面，或在服务器终端检查服务日志。</p>
            <pre class="error-detail"><?= np_h($fatalMessage) ?></pre>
            <div class="button-row">
                <a class="btn btn-primary" href="?page=dashboard">重新加载</a>
                <a class="btn btn-ghost" href="?page=login">返回登录</a>
            </div>
            <p class="qr-hint">常用排查命令：<code>journalctl -u netpilot-xray -n 60 --no-pager</code></p>
        </section>
    </main>
</body>
</html>
