<?php
/** @var array $state */
/** @var array $status */
/** @var array|null $activeFirst */
/** @var string|null $primaryLink */
/** @var array $flashes */
$page = 'dashboard';
$pageTitle = '节点总览';
$node = $state['node'];
$clients = $state['clients'];
$activeCount = count(np_active_client_ids($state));
$totalClients = count($clients);
$limitedCount = $totalClients - $activeCount;
$totalUp = 0;
$totalDown = 0;
foreach ($clients as $client) {
    $totalUp += (int) $client['used_up'];
    $totalDown += (int) $client['used_down'];
}
$totalUsed = $totalUp + $totalDown;
$isOnline = !empty($status['active']);
$nodeHost = np_host_for_url((string) $node['public_host']);
$panelUrl = np_admin_url($state);
require __DIR__ . '/partials/header.php';
?>
<div class="page-head">
    <div>
        <span class="eyebrow">NODE OVERVIEW</span>
        <h1>节点总览</h1>
        <p class="page-sub">查看服务状态，复制主节点链接，或直接扫码导入小火箭。</p>
    </div>
    <div class="page-actions">
        <form method="post" action="?page=dashboard" data-confirm="重启会让所有客户端短暂断线并自动重连，确定继续吗？">
            <input type="hidden" name="csrf" value="<?= np_h(np_csrf()) ?>">
            <input type="hidden" name="action" value="restart">
            <button type="submit" class="btn btn-ghost"><?= np_icon('refresh', 17) ?><span>重启节点</span></button>
        </form>
        <a class="btn btn-primary" href="?page=clients&amp;new=1"><?= np_icon('plus', 17) ?><span>新增客户端</span></a>
    </div>
</div>

<section class="stat-grid" aria-label="节点概况">
    <article class="panel stat-card">
        <div class="stat-top">
            <span class="stat-label">服务状态</span>
            <span class="stat-icon<?= $isOnline ? ' is-online' : ' is-offline' ?>"><?= np_icon('activity', 19) ?></span>
        </div>
        <div class="stat-value">
            <span class="status-dot<?= $isOnline ? ' is-online' : ' is-offline' ?>"></span>
            <span><?= $isOnline ? '在线运行' : '当前离线' ?></span>
        </div>
        <div class="stat-foot"><?= $isOnline ? '已稳定运行 ' . np_h(np_human_duration($status['uptime'])) : 'Xray 服务未处于运行状态' ?></div>
    </article>
    <article class="panel stat-card">
        <div class="stat-top">
            <span class="stat-label">公网地址</span>
            <span class="stat-icon"><?= np_icon('globe', 19) ?></span>
        </div>
        <div class="stat-value stat-value-mono"><?= np_h($nodeHost) ?></div>
        <div class="stat-foot">TCP 端口 <strong><?= (int) $node['port'] ?></strong> · REALITY <strong>443</strong></div>
    </article>
    <article class="panel stat-card">
        <div class="stat-top">
            <span class="stat-label">可用客户端</span>
            <span class="stat-icon"><?= np_icon('users', 19) ?></span>
        </div>
        <div class="stat-value"><?= $activeCount ?><span class="stat-value-sub">/ <?= $totalClients ?> 个</span></div>
        <div class="stat-foot"><?= $limitedCount > 0 ? $limitedCount . ' 个已停用、到期或超出配额' : '所有客户端均处于可用状态' ?></div>
    </article>
    <article class="panel stat-card">
        <div class="stat-top">
            <span class="stat-label">累计流量</span>
            <span class="stat-icon"><?= np_icon('gauge', 19) ?></span>
        </div>
        <div class="stat-value"><?= np_h(np_format_bytes((float) $totalUsed)) ?></div>
        <div class="stat-foot">上行 <?= np_h(np_format_bytes((float) $totalUp)) ?> · 下行 <?= np_h(np_format_bytes((float) $totalDown)) ?></div>
    </article>
</section>

<?php if (!$isOnline): ?>
    <div class="callout callout-warn">
        <span class="callout-icon"><?= np_icon('alert', 20) ?></span>
        <div>
            <strong>节点核心当前未检测到运行</strong>
            <p>客户端会暂时无法连接。可先尝试「重启节点」；如仍失败，请查看服务器终端中的 <code>journalctl -u netpilot-xray -n 60 --no-pager</code>。</p>
        </div>
    </div>
<?php endif; ?>

<section class="panel hero-panel">
    <div class="hero-main">
        <div class="split-head">
            <span class="eyebrow">PRIMARY ENDPOINT</span>
            <span class="proto-badge"><i></i> VLESS · REALITY · Vision</span>
        </div>
        <h2 class="hero-title">主节点链接</h2>
        <p class="hero-desc">复制下方链接，或生成二维码后用 Shadowrocket（小火箭）扫描导入。连接成功后，网页与 App 流量会从这台服务器的网络出口访问互联网。</p>

        <?php if ($primaryLink !== null && $activeFirst !== null): ?>
            <div class="link-box">
                <code id="primary-link"><?= np_h($primaryLink) ?></code>
            </div>
            <div class="button-row">
                <button type="button" class="btn btn-primary" data-copy-target="#primary-link"><?= np_icon('copy', 17) ?><span>复制链接</span></button>
                <button type="button" class="btn btn-ghost" data-qr-link="<?= np_h($primaryLink) ?>" data-qr-title="<?= np_h($activeFirst['name']) ?>"><?= np_icon('qr', 17) ?><span>显示二维码</span></button>
                <a class="btn btn-text" href="?page=clients">管理全部客户端 <span aria-hidden="true">→</span></a>
            </div>
            <div class="facts-grid">
                <div class="fact"><span>服务器</span><strong class="mono"><?= np_h($node['public_host']) ?></strong></div>
                <div class="fact"><span>端口</span><strong class="mono"><?= (int) $node['port'] ?> / TCP</strong></div>
                <div class="fact"><span>伪装域名</span><strong class="mono"><?= np_h($node['sni_host']) ?></strong></div>
                <div class="fact"><span>流控</span><strong>xtls-rprx-vision</strong></div>
                <div class="fact"><span>指纹</span><strong>Chrome</strong></div>
            </div>
        <?php else: ?>
            <div class="empty-inline">
                <span class="empty-inline-icon"><?= np_icon('link', 24) ?></span>
                <div>
                    <strong>当前没有可用的节点链接</strong>
                    <p>所有客户端都被停用、已到期或已超出流量配额。新增或恢复一个客户端后，这里会自动出现可用链接。</p>
                </div>
                <a class="btn btn-primary" href="?page=clients">前往客户端管理</a>
            </div>
        <?php endif; ?>
    </div>

    <aside class="hero-aside">
        <div class="aside-head">
            <h3>运行信息</h3>
            <span class="live-tag"><i></i> LIVE</span>
        </div>
        <dl class="info-list">
            <div><dt>核心版本</dt><dd>Xray <?= np_h($state['meta']['xray_version'] ?: '—') ?></dd></div>
            <div><dt>内存占用</dt><dd><?= $isOnline && $status['memory'] > 0 ? np_h(np_format_bytes((float) $status['memory'])) : '—' ?></dd></div>
            <div><dt>自动拉起次数</dt><dd><?= (int) $status['restarts'] ?> 次</dd></div>
            <div><dt>流量同步时间</dt><dd><?= !empty($state['meta']['last_sync']) ? np_h(date('H:i:s', (int) $state['meta']['last_sync'])) : '等待首次同步' ?></dd></div>
        </dl>
        <div class="aside-divider"></div>
        <div class="aside-panel-url">
            <span>管理面板入口</span>
            <a href="<?= np_h($panelUrl) ?>" class="mono" target="_blank" rel="noopener"><?= np_h($panelUrl) ?></a>
        </div>
    </aside>
</section>

<div class="lower-grid">
    <section class="panel usage-panel">
        <div class="section-head">
            <div>
                <span class="eyebrow">CLIENT USAGE</span>
                <h3>客户端流量</h3>
            </div>
            <a class="btn btn-ghost btn-sm" href="?page=clients">全部客户端 <?= np_icon('link', 15) ?></a>
        </div>
        <?php if (!empty($clients)): ?>
            <div class="usage-list">
                <?php foreach (array_slice($clients, 0, 5) as $client):
                    $clientStatus = np_client_state($client);
                    $used = np_client_used($client);
                    $quota = (int) $client['quota_bytes'];
                    $percent = np_percent($used, $quota);
                    ?>
                    <div class="usage-row">
                        <div class="usage-client">
                            <span class="avatar avatar-sm"><?= np_h(np_client_avatar((string) $client['name'])) ?></span>
                            <span class="usage-name">
                                <strong><?= np_h($client['name']) ?></strong>
                                <span class="pill pill-<?= np_h($clientStatus) ?>"><i></i><?= np_h(np_client_label($clientStatus)) ?></span>
                            </span>
                        </div>
                        <div class="usage-bar">
                            <div class="progress<?= $percent !== null && $percent >= 90 ? ' is-danger' : '' ?>">
                                <span style="width: <?= $percent === null ? '0' : np_h(number_format($percent, 1, '.', '')) ?>%"></span>
                            </div>
                            <div class="usage-numbers">
                                <span><?= np_h(np_format_bytes((float) $used)) ?></span>
                                <span><?= $quota > 0 ? '上限 ' . np_h(np_format_bytes((float) $quota)) : '不限流量' ?></span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if ($totalClients > 5): ?>
                <p class="panel-note">仅显示前 5 个客户端，其余 <?= $totalClients - 5 ?> 个请在客户端页查看。</p>
            <?php endif; ?>
        <?php else: ?>
            <div class="empty-state empty-state-sm">
                <span class="empty-icon"><?= np_icon('users', 26) ?></span>
                <strong>还没有客户端</strong>
                <p>添加一个客户端后，就能在这里查看它的流量使用情况。</p>
                <a class="btn btn-primary btn-sm" href="?page=clients&amp;new=1"><?= np_icon('plus', 15) ?><span>新增客户端</span></a>
            </div>
        <?php endif; ?>
    </section>

    <section class="tips-column" aria-label="使用提示">
        <article class="tip-card">
            <span class="tip-icon tip-icon-green"><?= np_icon('shield', 19) ?></span>
            <div><strong>安全组与防火墙</strong><p>请确保云厂商安全组放行 TCP <code><?= (int) $node['port'] ?></code>（节点）和 TCP <code><?= (int) $node['panel_port'] ?></code>（面板）。</p></div>
        </article>
        <article class="tip-card">
            <span class="tip-icon tip-icon-blue"><?= np_icon('refresh', 19) ?></span>
            <div><strong>自动保活</strong><p>systemd 会在核心异常退出后 3 秒自动重启；服务器重启后节点也会自动上线。</p></div>
        </article>
        <article class="tip-card">
            <span class="tip-icon tip-icon-amber"><?= np_icon('qr', 19) ?></span>
            <div><strong>导入小火箭</strong><p>复制 VLESS 链接后打开 Shadowrocket，App 会自动识别剪贴板中的节点；也可以点击二维码后扫码导入。</p></div>
        </article>
    </section>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
