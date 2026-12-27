<?php
/** @var array $state */
/** @var array $status */
/** @var array $flashes */
$page = 'settings';
$pageTitle = '节点设置';
$node = $state['node'];
$mustChange = !empty($state['admin']['must_change']);
$panelUrl = np_admin_url($state);
$sniPresets = np_sni_presets();
require __DIR__ . '/partials/header.php';
?>
<div class="page-head">
    <div>
        <span class="eyebrow">NODE SETTINGS</span>
        <h1>节点设置</h1>
        <p class="page-sub">调整节点地址、端口与伪装域名，或更新管理面板的登录密码。</p>
    </div>
</div>

<?php if ($mustChange): ?>
    <div class="callout callout-warn">
        <span class="callout-icon"><?= np_icon('shield', 20) ?></span>
        <div>
            <strong>请先设置新的管理员密码</strong>
            <p>当前仍在使用安装脚本生成的初始密码。请在右侧「管理员安全」中修改密码，完成后即可正常使用面板的全部功能。</p>
        </div>
    </div>
<?php endif; ?>

<div class="settings-grid">
    <div class="settings-column">
        <section class="panel form-panel">
            <div class="section-head">
                <div>
                    <span class="eyebrow">ENDPOINT</span>
                    <h3>节点与连接</h3>
                </div>
                <span class="section-icon"><?= np_icon('globe', 20) ?></span>
            </div>
            <form method="post" action="?page=settings" class="form-stack" autocomplete="off">
                <input type="hidden" name="csrf" value="<?= np_h(np_csrf()) ?>">
                <input type="hidden" name="action" value="settings_update">
                <label class="field">
                    <span class="field-label">节点名称</span>
                    <input class="input" type="text" name="node_name" value="<?= np_h($node['name']) ?>" required maxlength="48">
                    <span class="field-help">用于面板显示和默认客户端名称，最多 48 个字符。</span>
                </label>
                <label class="field">
                    <span class="field-label">公网地址</span>
                    <input class="input mono" type="text" name="public_host" value="<?= np_h($node['public_host']) ?>" required maxlength="253" spellcheck="false" autocapitalize="none">
                    <span class="field-help">生成节点链接和面板入口时使用。填写公网 IPv4、IPv6（不带方括号）或已解析到本机的域名；不要包含 <code>http://</code> 或端口。</span>
                </label>
                <div class="field-row">
                    <label class="field">
                        <span class="field-label">节点端口</span>
                        <input class="input mono" type="number" name="port" value="<?= (int) $node['port'] ?>" min="1" max="65535" step="1" required>
                        <span class="field-help">优先使用 443；修改后请记得在云安全组放行新端口。</span>
                    </label>
                    <label class="field">
                        <span class="field-label">伪装域名（SNI）</span>
                        <select class="input select" name="sni_host" required>
                            <?php foreach ($sniPresets as $host => $label): ?>
                                <option value="<?= np_h($host) ?>"<?= $node['sni_host'] === $host ? ' selected' : '' ?>><?= np_h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span class="field-help">选择支持 TLS 1.3 的常见站点，保持默认即可。</span>
                    </label>
                </div>
                <div class="callout callout-info callout-compact">
                    <span class="callout-icon"><?= np_icon('alert', 18) ?></span>
                    <div><p>保存后会先用 Xray 自检新配置，再重启核心；如果新端口无法监听，会自动回滚到原配置。修改端口或伪装域名后，请重新复制或扫码导入客户端链接。</p></div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><?= np_icon('check', 17) ?><span>保存并应用</span></button>
                </div>
            </form>
        </section>

        <section class="panel info-panel">
            <div class="section-head">
                <div>
                    <span class="eyebrow">RUNTIME</span>
                    <h3>运行信息</h3>
                </div>
                <span class="pill pill-<?= !empty($status['active']) ? 'active' : 'disabled' ?>"><i></i><?= !empty($status['active']) ? '核心在线' : '核心离线' ?></span>
            </div>
            <dl class="info-grid">
                <div><dt>Xray 版本</dt><dd><?= np_h($state['meta']['xray_version'] ?: '—') ?></dd></div>
                <div><dt>管理入口</dt><dd><a class="mono" href="<?= np_h($panelUrl) ?>" target="_blank" rel="noopener"><?= np_h($panelUrl) ?></a></dd></div>
                <div><dt>内部 API</dt><dd class="mono">127.0.0.1:<?= (int) $node['api_port'] ?></dd></div>
                <div><dt>核心配置</dt><dd class="mono">/etc/netpilot/xray.json</dd></div>
                <div><dt>安装时间</dt><dd><?= np_h(date('Y-m-d H:i', (int) $state['meta']['installed_at'])) ?></dd></div>
                <div><dt>上次流量同步</dt><dd><?= !empty($state['meta']['last_sync']) ? np_h(date('Y-m-d H:i:s', (int) $state['meta']['last_sync'])) : '等待首次同步' ?></dd></div>
            </dl>
        </section>
    </div>

    <div class="settings-column">
        <section class="panel form-panel">
            <div class="section-head">
                <div>
                    <span class="eyebrow">ADMIN SECURITY</span>
                    <h3>管理员安全</h3>
                </div>
                <span class="section-icon"><?= np_icon('shield', 20) ?></span>
            </div>
            <form method="post" action="?page=settings" class="form-stack" autocomplete="off">
                <input type="hidden" name="csrf" value="<?= np_h(np_csrf()) ?>">
                <input type="hidden" name="action" value="password_update">
                <label class="field">
                    <span class="field-label">当前密码</span>
                    <span class="input-wrap">
                        <input class="input has-trailing" type="password" name="current_password" required maxlength="128" autocomplete="current-password" placeholder="输入当前使用的密码">
                        <button type="button" class="input-trailing" data-toggle-password aria-label="显示或隐藏密码"><?= np_icon('eye', 18) ?></button>
                    </span>
                </label>
                <label class="field">
                    <span class="field-label">新密码</span>
                    <span class="input-wrap">
                        <input class="input has-trailing" type="password" name="new_password" required minlength="10" maxlength="128" autocomplete="new-password" placeholder="至少 10 位，建议使用随机密码">
                        <button type="button" class="input-trailing" data-toggle-password aria-label="显示或隐藏密码"><?= np_icon('eye', 18) ?></button>
                    </span>
                </label>
                <label class="field">
                    <span class="field-label">确认新密码</span>
                    <span class="input-wrap">
                        <input class="input has-trailing" type="password" name="confirm_password" required minlength="10" maxlength="128" autocomplete="new-password" placeholder="再次输入新密码">
                        <button type="button" class="input-trailing" data-toggle-password aria-label="显示或隐藏密码"><?= np_icon('eye', 18) ?></button>
                    </span>
                    <span class="field-help">密码长度 10–128 位；修改后下次登录请使用新密码。</span>
                </label>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><?= np_icon('key', 17) ?><span>更新登录密码</span></button>
                </div>
            </form>
        </section>

        <section class="panel note-panel">
            <div class="section-head">
                <div>
                    <span class="eyebrow">GOOD TO KNOW</span>
                    <h3>使用提示</h3>
                </div>
                <span class="section-icon"><?= np_icon('card', 20) ?></span>
            </div>
            <ul class="bullet-list">
                <li><strong>面板证书为自签名证书。</strong>浏览器首次打开时会提示“连接不是私密连接”，确认地址是自己的服务器后再选择继续访问即可。</li>
                <li><strong>管理入口建议限制来源 IP。</strong>在云安全组中只放行你自己的常用 IP 访问 TCP <code><?= (int) $node['panel_port'] ?></code>，节点端口则需要对客户端网络开放。</li>
                <li><strong>客户端链接即凭证。</strong>拿到链接的人都能使用节点，请勿公开分享；怀疑泄露时删除该客户端并重新创建。</li>
                <li><strong>更换公网 IP 或迁移服务器后</strong>，请在这里更新公网地址，并重新导入客户端链接。</li>
            </ul>
        </section>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
