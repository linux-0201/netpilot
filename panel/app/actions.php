<?php
declare(strict_types=1);

if (!defined('NP_CONFIG')) {
    exit;
}

/* --------------------------------------------------------------------------
 * Login throttling
 * ----------------------------------------------------------------------- */

function np_login_attempt_file(): string
{
    return dirname((string) NP_CONFIG['state_file']) . '/login_attempts.json';
}

function np_login_key(): string
{
    return hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
}

function np_login_blocked(): bool
{
    $attempts = np_read_json_file(np_login_attempt_file());
    if ($attempts === null) {
        return false;
    }
    $entry = $attempts[np_login_key()] ?? null;
    if (!is_array($entry)) {
        return false;
    }
    $first = (int) ($entry['first'] ?? 0);
    $count = (int) ($entry['count'] ?? 0);
    return $first > 0 && (time() - $first) < 600 && $count >= 8;
}

function np_login_record_failure(): void
{
    $file = np_login_attempt_file();
    $lock = $file . '.lock';
    try {
        np_with_lock($lock, static function () use ($file): void {
            $attempts = np_read_json_file($file) ?? [];
            $now = time();
            foreach ($attempts as $key => $entry) {
                if (!is_array($entry) || ($now - (int) ($entry['first'] ?? 0)) >= 600) {
                    unset($attempts[$key]);
                }
            }
            $key = np_login_key();
            $entry = $attempts[$key] ?? ['count' => 0, 'first' => $now];
            $entry['count'] = (int) $entry['count'] + 1;
            $attempts[$key] = $entry;
            $tmp = tempnam(dirname($file), '.login-');
            if ($tmp !== false) {
                if (file_put_contents($tmp, json_encode($attempts)) !== false) {
                    @chmod($tmp, 0660);
                    @rename($tmp, $file);
                } else {
                    @unlink($tmp);
                }
            }
        });
    } catch (Throwable $e) {
        error_log('NetPilot login throttle error: ' . $e->getMessage());
    }
}

function np_login_clear(): void
{
    $file = np_login_attempt_file();
    if (!is_file($file)) {
        return;
    }
    try {
        np_with_lock($file . '.lock', static function () use ($file): void {
            $attempts = np_read_json_file($file) ?? [];
            unset($attempts[np_login_key()]);
            $tmp = tempnam(dirname($file), '.login-');
            if ($tmp !== false) {
                if (file_put_contents($tmp, json_encode($attempts)) !== false) {
                    @chmod($tmp, 0660);
                    @rename($tmp, $file);
                } else {
                    @unlink($tmp);
                }
            }
        });
    } catch (Throwable $e) {
        error_log('NetPilot login clear error: ' . $e->getMessage());
    }
}

/* --------------------------------------------------------------------------
 * Authentication
 * ----------------------------------------------------------------------- */

function np_action_login(): void
{
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    if (np_login_blocked()) {
        np_flash('error', '尝试次数过多，请 10 分钟后再试。');
        np_redirect('?page=login');
    }
    try {
        $state = np_state_load((string) NP_CONFIG['state_file']);
    } catch (Throwable $e) {
        np_flash('error', '面板暂时不可用，请稍后再试。');
        np_redirect('?page=login');
    }
    $admin = $state['admin'];
    $passwordOk = password_verify($password, (string) $admin['password_hash']);
    $userOk = hash_equals((string) $admin['username'], $username);
    if (!$passwordOk || !$userOk) {
        np_login_record_failure();
        np_flash('error', '用户名或密码错误，请重新输入。');
        np_redirect('?page=login');
    }
    np_login_clear();
    session_regenerate_id(true);
    $_SESSION['np_admin'] = true;
    $_SESSION['np_login_at'] = time();
    $_SESSION['np_csrf'] = bin2hex(random_bytes(32));
    if (!empty($admin['must_change'])) {
        np_flash('info', '首次登录，请先设置一个新的管理员密码。');
        np_redirect('?page=settings');
    }
    np_flash('success', '登录成功，欢迎回来。');
    np_redirect('?page=dashboard');
}

function np_action_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
    header('Location: ?page=login');
    exit;
}

/* --------------------------------------------------------------------------
 * Input parsing helpers
 * ----------------------------------------------------------------------- */

function np_parse_quota_bytes(string $raw): ?int
{
    $raw = trim($raw);
    if ($raw === '' || !preg_match('/^\d{1,6}(?:\.\d{1,3})?$/', $raw)) {
        return null;
    }
    $gb = (float) $raw;
    if ($gb < 0 || $gb > 102400) {
        return null;
    }
    return (int) round($gb * 1073741824);
}

function np_parse_days(string $raw, int $max = 3650): ?int
{
    $raw = trim($raw);
    if ($raw === '' || !preg_match('/^\d{1,4}$/', $raw)) {
        return null;
    }
    $days = (int) $raw;
    return ($days >= 0 && $days <= $max) ? $days : null;
}

function np_find_client_index(array $state, int $id): ?int
{
    foreach ($state['clients'] as $index => $client) {
        if ((int) $client['id'] === $id) {
            return (int) $index;
        }
    }
    return null;
}

function np_flash_apply_result(array $result, string $successMessage): void
{
    if (!empty($result['ok'])) {
        np_flash('success', $successMessage);
        foreach (($result['warnings'] ?? []) as $warning) {
            np_flash('warning', (string) $warning);
        }
    } else {
        np_flash('error', '操作未生效：' . (string) ($result['error'] ?? '节点配置应用失败'));
    }
}

function np_action_context(string $redirectPage): array
{
    try {
        return np_sync_stats(true);
    } catch (Throwable $e) {
        np_flash('error', '读取节点状态失败：' . $e->getMessage());
        np_redirect('?page=' . $redirectPage);
    }
    return [];
}

/* --------------------------------------------------------------------------
 * Client management
 * ----------------------------------------------------------------------- */

function np_action_client_add(): void
{
    $name = trim((string) ($_POST['name'] ?? ''));
    $quota = np_parse_quota_bytes((string) ($_POST['quota_gb'] ?? '0'));
    $days = np_parse_days((string) ($_POST['expiry_days'] ?? '0'));
    if (!np_valid_text($name, 48)) {
        np_flash('error', '客户端名称需为 1–48 个字符，且首尾不能有空格。');
        np_redirect('?page=clients');
    }
    if ($quota === null) {
        np_flash('error', '流量配额格式无效：请输入 0–102400 之间的数字（GB），0 表示不限。');
        np_redirect('?page=clients');
    }
    if ($days === null) {
        np_flash('error', '有效期格式无效：请输入 0–3650 之间的整数天数，0 表示永久。');
        np_redirect('?page=clients');
    }
    $state = np_action_context('clients');
    if (count($state['clients']) >= NP_MAX_CLIENTS) {
        np_flash('error', '客户端数量已达到上限 ' . NP_MAX_CLIENTS . ' 个。');
        np_redirect('?page=clients');
    }
    $old = $state;
    $nextId = 1;
    $usedIds = [];
    $usedUuids = [];
    $usedSids = [];
    foreach ($state['clients'] as $client) {
        $usedIds[(int) $client['id']] = true;
        $usedUuids[strtolower((string) $client['uuid'])] = true;
        $usedSids[(string) $client['sid']] = true;
        $nextId = max($nextId, (int) $client['id'] + 1);
    }
    do {
        $uuid = np_uuid();
    } while (isset($usedUuids[$uuid]));
    do {
        $sid = np_sid();
    } while (isset($usedSids[$sid]));
    $now = time();
    $state['clients'][] = [
        'id' => $nextId,
        'name' => $name,
        'uuid' => $uuid,
        'sid' => $sid,
        'enabled' => true,
        'quota_bytes' => $quota,
        'expires_at' => $days > 0 ? $now + $days * 86400 : null,
        'used_up' => 0,
        'used_down' => 0,
        'counter_up' => 0,
        'counter_down' => 0,
        'created_at' => $now,
    ];
    $result = np_apply_transition($old, $state);
    np_flash_apply_result($result, '客户端「' . $name . '」已创建，链接可以复制或扫码导入。');
    np_redirect('?page=clients');
}

function np_action_client_toggle(): void
{
    $id = (int) ($_POST['id'] ?? 0);
    $state = np_action_context('clients');
    $index = np_find_client_index($state, $id);
    if ($index === null) {
        np_flash('error', '客户端不存在或已被删除。');
        np_redirect('?page=clients');
    }
    $old = $state;
    $state['clients'][$index]['enabled'] = !$state['clients'][$index]['enabled'];
    $client = $state['clients'][$index];
    $result = np_apply_transition($old, $state);
    if (!empty($result['ok'])) {
        $clientState = np_client_state($client);
        if (!$client['enabled']) {
            np_flash('success', '客户端「' . $client['name'] . '」已停用，现有连接将断开。');
        } elseif ($clientState === 'active') {
            np_flash('success', '客户端「' . $client['name'] . '」已启用。');
        } else {
            np_flash('info', '已更新开关，但该客户端当前状态为「' . np_client_label($clientState) . '」，请续期或重置流量后再使用。');
        }
        foreach (($result['warnings'] ?? []) as $warning) {
            np_flash('warning', (string) $warning);
        }
    } else {
        np_flash('error', '操作未生效：' . (string) ($result['error'] ?? '节点配置应用失败'));
    }
    np_redirect('?page=clients');
}

function np_action_client_delete(): void
{
    $id = (int) ($_POST['id'] ?? 0);
    $state = np_action_context('clients');
    $index = np_find_client_index($state, $id);
    if ($index === null) {
        np_flash('error', '客户端不存在或已被删除。');
        np_redirect('?page=clients');
    }
    $old = $state;
    $name = (string) $state['clients'][$index]['name'];
    array_splice($state['clients'], $index, 1);
    $result = np_apply_transition($old, $state);
    np_flash_apply_result($result, '客户端「' . $name . '」已删除，旧链接立即失效。');
    np_redirect('?page=clients');
}

function np_action_client_reset(): void
{
    $id = (int) ($_POST['id'] ?? 0);
    $state = np_action_context('clients');
    $index = np_find_client_index($state, $id);
    if ($index === null) {
        np_flash('error', '客户端不存在或已被删除。');
        np_redirect('?page=clients');
    }
    $old = $state;
    // Keep live counters so already-counted traffic is not added a second time.
    $state['clients'][$index]['used_up'] = 0;
    $state['clients'][$index]['used_down'] = 0;
    $name = (string) $state['clients'][$index]['name'];
    $result = np_apply_transition($old, $state);
    np_flash_apply_result($result, '客户端「' . $name . '」的累计流量已清零。');
    np_redirect('?page=clients');
}

function np_action_client_renew(): void
{
    $id = (int) ($_POST['id'] ?? 0);
    $days = np_parse_days((string) ($_POST['days'] ?? '30')) ?? 0;
    if ($days < 1 || $days > 3650) {
        np_flash('error', '续期天数需为 1–3650 的整数。');
        np_redirect('?page=clients');
    }
    $state = np_action_context('clients');
    $index = np_find_client_index($state, $id);
    if ($index === null) {
        np_flash('error', '客户端不存在或已被删除。');
        np_redirect('?page=clients');
    }
    $old = $state;
    $current = $state['clients'][$index]['expires_at'];
    $base = max(time(), $current !== null ? (int) $current : 0);
    $state['clients'][$index]['expires_at'] = $base + $days * 86400;
    $name = (string) $state['clients'][$index]['name'];
    $result = np_apply_transition($old, $state);
    np_flash_apply_result($result, '客户端「' . $name . '」已续期 ' . $days . ' 天，新到期时间：' . np_expiry_text((int) $state['clients'][$index]['expires_at']) . '。');
    np_redirect('?page=clients');
}

function np_action_client_quota(): void
{
    $id = (int) ($_POST['id'] ?? 0);
    $quota = np_parse_quota_bytes((string) ($_POST['quota_gb'] ?? ''));
    if ($quota === null) {
        np_flash('error', '流量配额格式无效：请输入 0–102400 之间的数字（GB），0 表示不限。');
        np_redirect('?page=clients');
    }
    $state = np_action_context('clients');
    $index = np_find_client_index($state, $id);
    if ($index === null) {
        np_flash('error', '客户端不存在或已被删除。');
        np_redirect('?page=clients');
    }
    $old = $state;
    $state['clients'][$index]['quota_bytes'] = $quota;
    $name = (string) $state['clients'][$index]['name'];
    $result = np_apply_transition($old, $state);
    $quotaText = $quota === 0 ? '不限流量' : np_format_bytes((float) $quota);
    np_flash_apply_result($result, '客户端「' . $name . '」的流量配额已调整为 ' . $quotaText . '。');
    np_redirect('?page=clients');
}

/* --------------------------------------------------------------------------
 * Settings
 * ----------------------------------------------------------------------- */

function np_action_settings_update(): void
{
    $name = trim((string) ($_POST['node_name'] ?? ''));
    $sni = trim((string) ($_POST['sni_host'] ?? ''));
    $portRaw = trim((string) ($_POST['port'] ?? ''));
    $publicHost = trim((string) ($_POST['public_host'] ?? ''));
    if (strlen($publicHost) > 1 && $publicHost[0] === '[' && substr($publicHost, -1) === ']') {
        $publicHost = substr($publicHost, 1, -1);
    }
    if (!np_valid_text($name, 48)) {
        np_flash('error', '节点名称需为 1–48 个字符，且首尾不能有空格。');
        np_redirect('?page=settings');
    }
    if (!array_key_exists($sni, np_sni_presets())) {
        np_flash('error', '请选择一个受支持的伪装域名。');
        np_redirect('?page=settings');
    }
    if (!preg_match('/^\d{1,5}$/', $portRaw) || (int) $portRaw < 1 || (int) $portRaw > 65535) {
        np_flash('error', '节点端口需为 1–65535 之间的整数。');
        np_redirect('?page=settings');
    }
    if (!np_valid_host($publicHost)) {
        np_flash('error', '公网地址格式无效：请填写公网 IPv4、IPv6（无需方括号）或域名，不要包含 http:// 或端口。');
        np_redirect('?page=settings');
    }
    $state = np_action_context('settings');
    $port = (int) $portRaw;
    if ($port === (int) $state['node']['panel_port'] || $port === (int) $state['node']['api_port']) {
        np_flash('error', '节点端口不能与面板端口或内部 API 端口相同。');
        np_redirect('?page=settings');
    }
    $old = $state;
    $state['node']['name'] = $name;
    $state['node']['sni_host'] = $sni;
    $state['node']['port'] = $port;
    $state['node']['public_host'] = $publicHost;
    $result = np_apply_transition($old, $state);
    if (!empty($result['ok'])) {
        np_flash('success', '节点设置已保存并生效。端口或伪装域名变化后，请重新复制或扫码导入客户端链接。');
        foreach (($result['warnings'] ?? []) as $warning) {
            np_flash('warning', (string) $warning);
        }
    } else {
        np_flash('error', '设置未生效，已恢复原配置：' . (string) ($result['error'] ?? '节点配置应用失败'));
    }
    np_redirect('?page=settings');
}

function np_action_password_update(): void
{
    $current = (string) ($_POST['current_password'] ?? '');
    $new = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');
    try {
        $state = np_state_load((string) NP_CONFIG['state_file']);
    } catch (Throwable $e) {
        np_flash('error', '读取管理员配置失败，请稍后再试。');
        np_redirect('?page=settings');
    }
    if (!password_verify($current, (string) $state['admin']['password_hash'])) {
        np_flash('error', '当前密码不正确。');
        np_redirect('?page=settings');
    }
    if (strlen($new) < 10 || strlen($new) > 128) {
        np_flash('error', '新密码长度需为 10–128 个字符。');
        np_redirect('?page=settings');
    }
    if (preg_match('/[\x00-\x1F\x7F]/', $new)) {
        np_flash('error', '新密码不能包含控制字符。');
        np_redirect('?page=settings');
    }
    if ($new !== $confirm) {
        np_flash('error', '两次输入的新密码不一致。');
        np_redirect('?page=settings');
    }
    if (hash_equals($current, $new)) {
        np_flash('error', '新密码不能与当前密码相同。');
        np_redirect('?page=settings');
    }
    try {
        np_with_lock((string) NP_CONFIG['lock_file'], static function () use ($new): void {
            $statePath = (string) NP_CONFIG['state_file'];
            $state = np_state_load($statePath);
            $state['admin']['password_hash'] = password_hash($new, PASSWORD_DEFAULT);
            $state['admin']['must_change'] = false;
            np_state_save($statePath, $state);
        });
    } catch (Throwable $e) {
        np_flash('error', '密码更新失败：' . $e->getMessage());
        np_redirect('?page=settings');
    }
    $_SESSION['np_csrf'] = bin2hex(random_bytes(32));
    np_flash('success', '管理员密码已更新，下次登录请使用新密码。');
    np_redirect('?page=settings');
}

function np_action_restart(): void
{
    $result = np_ctl_action('restart');
    if (!empty($result['ok'])) {
        np_flash('success', '节点服务已重启并恢复监听。已有连接会自动重连。');
    } else {
        np_flash('error', '重启失败：' . (string) ($result['error'] ?? '未知错误'));
    }
    np_redirect('?page=dashboard');
}
