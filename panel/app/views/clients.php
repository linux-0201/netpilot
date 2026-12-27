<?php
/** @var array $state */
/** @var array $flashes */
$page = 'clients';
$pageTitle = '客户端';
$clients = $state['clients'];
$activeCount = count(np_active_client_ids($state));
$totalClients = count($clients);
$totalUsed = 0;
foreach ($clients as $client) {
    $totalUsed += np_client_used($client);
}
$autoModal = isset($_GET['new']) ? 'client-modal' : '';
require __DIR__ . '/partials/header.php';
?>
<div class="page-head">
    <div>
        <span class="eyebrow">CLIENT ACCESS</span>
        <h1>客户端与链接</h1>
        <p class="page-sub">每个客户端都有独立 UUID 与 Short ID，可单独停用、限额、续期或删除。</p>
    </div>
    <div class="page-actions">
        <button type="button" class="btn btn-primary" data-open-modal="client-modal"><?= np_icon('plus', 17) ?><span>新增客户端</span></button>
    </div>
</div>

<div class="mini-summary">
    <span><i class="mini-dot is-online"></i>可用 <strong><?= $activeCount ?></strong></span>
    <span><i class="mini-dot"></i>总数 <strong><?= $totalClients ?></strong></span>
    <span>累计流量 <strong><?= np_h(np_format_bytes((float) $totalUsed)) ?></strong></span>
    <span>最近同步 <strong><?= !empty($state['meta']['last_sync']) ? np_h(date('H:i:s', (int) $state['meta']['last_sync'])) : '—' ?></strong></span>
</div>

<?php if (empty($clients)): ?>
    <section class="panel empty-state">
        <span class="empty-icon"><?= np_icon('users', 30) ?></span>
        <h2>还没有客户端</h2>
        <p>创建第一个客户端后，你会得到一条专属的 <code>vless://</code> 链接和二维码，可直接导入小火箭。</p>
        <button type="button" class="btn btn-primary" data-open-modal="client-modal"><?= np_icon('plus', 17) ?><span>创建第一个客户端</span></button>
    </section>
<?php else: ?>
    <section class="client-grid" aria-label="客户端列表">
        <?php foreach ($clients as $client):
            $clientStatus = np_client_state($client);
            $statusLabel = np_client_label($clientStatus);
            $used = np_client_used($client);
            $quota = (int) $client['quota_bytes'];
            $remaining = $quota > 0 ? max(0, $quota - $used) : null;
            $percent = np_percent($used, $quota);
            $link = np_build_link($state, $client);
            $linkId = 'client-link-' . (int) $client['id'];
            $quotaGb = $quota > 0 ? rtrim(rtrim(number_format($quota / 1073741824, 3, '.', ''), '0'), '.') : '0';
            ?>
            <article class="panel client-card client-<?= np_h($clientStatus) ?>">
                <div class="client-head">
                    <div class="client-ident">
                        <span class="avatar"><?= np_h(np_client_avatar((string) $client['name'])) ?></span>
                        <div class="client-title">
                            <h3><?= np_h($client['name']) ?></h3>
                            <div class="client-meta">
                                <span class="pill pill-<?= np_h($clientStatus) ?>"><i></i><?= np_h($statusLabel) ?></span>
                                <span class="dim">#<?= (int) $client['id'] ?> · 创建于 <?= np_h(date('Y-m-d', (int) $client['created_at'])) ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="client-tools">
                        <button type="button" class="icon-btn" data-copy-target="#<?= np_h($linkId) ?>" title="复制节点链接" aria-label="复制 <?= np_h($client['name']) ?> 的节点链接"><?= np_icon('copy', 17) ?></button>
                        <button type="button" class="icon-btn" data-qr-link="<?= np_h($link) ?>" data-qr-title="<?= np_h($client['name']) ?>" title="显示导入二维码" aria-label="显示 <?= np_h($client['name']) ?> 的导入二维码"><?= np_icon('qr', 17) ?></button>
                    </div>
                </div>

                <div class="link-mini" title="<?= np_h($link) ?>">
                    <code id="<?= np_h($linkId) ?>"><?= np_h($link) ?></code>
                </div>

                <div class="usage-block">
                    <div class="usage-head">
                        <span>已用流量</span>
                        <strong><?= np_h(np_format_bytes((float) $used)) ?> <span class="dim">/ <?= $quota > 0 ? np_h(np_format_bytes((float) $quota)) : '不限' ?></span></strong>
                    </div>
                    <div class="progress<?= $percent !== null && $percent >= 90 ? ' is-danger' : '' ?>" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $percent === null ? '0' : np_h(number_format($percent, 1, '.', '')) ?>">
                        <span style="width: <?= $percent === null ? '0' : np_h(number_format($percent, 1, '.', '')) ?>%"></span>
                    </div>
                    <div class="usage-sub">
                        <?php if ($percent !== null): ?>
                            <span>已使用 <?= np_h(number_format($percent, 1, '.', '')) ?>%</span>
                            <span>剩余 <?= np_h(np_format_bytes((float) $remaining)) ?></span>
                        <?php else: ?>
                            <span>未设置流量上限</span>
                            <span>上行 <?= np_h(np_format_bytes((float) $client['used_up'])) ?> · 下行 <?= np_h(np_format_bytes((float) $client['used_down'])) ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <dl class="client-facts">
                    <div><dt>有效期至</dt><dd><?= np_h(np_expiry_text($client['expires_at'])) ?></dd></div>
                    <div><dt>上行 / 下行</dt><dd><?= np_h(np_format_bytes((float) $client['used_up'])) ?> / <?= np_h(np_format_bytes((float) $client['used_down'])) ?></dd></div>
                </dl>

                <div class="client-actions">
                    <form method="post" action="?page=clients">
                        <input type="hidden" name="csrf" value="<?= np_h(np_csrf()) ?>">
                        <input type="hidden" name="action" value="client_toggle">
                        <input type="hidden" name="id" value="<?= (int) $client['id'] ?>">
                        <button type="submit" class="chip-btn"><?= np_icon('power', 15) ?><span><?= !empty($client['enabled']) ? '停用' : '启用' ?></span></button>
                    </form>
                    <form method="post" action="?page=clients" data-confirm="确定要清零「<?= np_h($client['name']) ?>」的累计流量吗？当前连接不会中断。">
                        <input type="hidden" name="csrf" value="<?= np_h(np_csrf()) ?>">
                        <input type="hidden" name="action" value="client_reset">
                        <input type="hidden" name="id" value="<?= (int) $client['id'] ?>">
                        <button type="submit" class="chip-btn"><?= np_icon('reset', 15) ?><span>重置流量</span></button>
                    </form>
                    <form method="post" action="?page=clients" data-prompt="输入要续期的天数（1–3650）：" data-prompt-default="30" data-prompt-target="#renew-days-<?= (int) $client['id'] ?>">
                        <input type="hidden" name="csrf" value="<?= np_h(np_csrf()) ?>">
                        <input type="hidden" name="action" value="client_renew">
                        <input type="hidden" name="id" value="<?= (int) $client['id'] ?>">
                        <input type="hidden" name="days" id="renew-days-<?= (int) $client['id'] ?>" value="30">
                        <button type="submit" class="chip-btn"><?= np_icon('calendar', 15) ?><span>续期</span></button>
                    </form>
                    <form method="post" action="?page=clients" data-prompt="输入新的流量上限（GB，0 表示不限）：" data-prompt-default="<?= np_h($quotaGb) ?>" data-prompt-target="#quota-gb-<?= (int) $client['id'] ?>">
                        <input type="hidden" name="csrf" value="<?= np_h(np_csrf()) ?>">
                        <input type="hidden" name="action" value="client_quota">
                        <input type="hidden" name="id" value="<?= (int) $client['id'] ?>">
                        <input type="hidden" name="quota_gb" id="quota-gb-<?= (int) $client['id'] ?>" value="<?= np_h($quotaGb) ?>">
                        <button type="submit" class="chip-btn"><?= np_icon('gauge', 15) ?><span>调整配额</span></button>
                    </form>
                    <form method="post" action="?page=clients" data-confirm="删除后旧链接会立即失效，且无法恢复。确定删除客户端「<?= np_h($client['name']) ?>」吗？">
                        <input type="hidden" name="csrf" value="<?= np_h(np_csrf()) ?>">
                        <input type="hidden" name="action" value="client_delete">
                        <input type="hidden" name="id" value="<?= (int) $client['id'] ?>">
                        <button type="submit" class="chip-btn chip-danger"><?= np_icon('trash', 15) ?><span>删除</span></button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
    <p class="panel-note panel-note-center">新增、停用、删除或调整配额会校验配置并重启 Xray，连接通常会在 1–2 秒内自动恢复。</p>
<?php endif; ?>

<div class="modal" id="client-modal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="client-modal-title">
    <div class="modal-backdrop" data-close-modal></div>
    <div class="modal-card modal-form" role="document">
        <button type="button" class="modal-close" data-close-modal aria-label="关闭新增客户端窗口"><?= np_icon('close', 20) ?></button>
        <span class="eyebrow">NEW CLIENT</span>
        <h2 id="client-modal-title">新增客户端</h2>
        <p class="modal-desc">创建后会生成一条独立的节点链接和二维码，可单独停用、限额或删除。</p>
        <form method="post" action="?page=clients" class="form-stack">
            <input type="hidden" name="csrf" value="<?= np_h(np_csrf()) ?>">
            <input type="hidden" name="action" value="client_add">
            <label class="field">
                <span class="field-label">客户端名称</span>
                <input class="input" type="text" name="name" required maxlength="48" placeholder="例如：我的 iPhone" autocomplete="off">
                <span class="field-help">会显示在小火箭的节点名称中，最多 48 个字符。</span>
            </label>
            <div class="field-row">
                <label class="field">
                    <span class="field-label">流量上限（GB）</span>
                    <input class="input" type="number" name="quota_gb" min="0" max="102400" step="0.01" value="0" required>
                    <span class="field-help">填 0 表示不限流量。</span>
                </label>
                <label class="field">
                    <span class="field-label">有效期（天）</span>
                    <input class="input" type="number" name="expiry_days" min="0" max="3650" step="1" value="0" required>
                    <span class="field-help">填 0 表示永久有效。</span>
                </label>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-ghost" data-close-modal>取消</button>
                <button type="submit" class="btn btn-primary"><?= np_icon('plus', 17) ?><span>创建并生成链接</span></button>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
