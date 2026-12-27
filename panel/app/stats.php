<?php
declare(strict_types=1);

if (!defined('NP_CONFIG')) {
    exit;
}

/**
 * Pull per-user counters from the local Xray Stats API and roll them into
 * durable totals stored in state.json. Xray counters reset when the core
 * restarts; a decrease is therefore treated as a reset rather than an error.
 *
 * @return array<string,array{uplink?:int,downlink?:int}>|null null when the API is unreachable
 */
function np_query_xray_stats(array $state): ?array
{
    $bin = (string) NP_CONFIG['xray_bin'];
    $host = (string) (NP_CONFIG['api_host'] ?? '127.0.0.1');
    $port = (int) $state['node']['api_port'];
    $result = np_run_command(
        [$bin, 'api', 'statsquery', '--server=' . $host . ':' . $port, '-pattern', 'user>>>'],
        7.0
    );
    if ($result['code'] !== 0) {
        return null;
    }
    $output = trim($result['stdout']);
    $start = strpos($output, '{');
    $end = strrpos($output, '}');
    if ($start === false || $end === false || $end <= $start) {
        return null;
    }
    $data = json_decode(substr($output, $start, $end - $start + 1), true);
    if (!is_array($data)) {
        return null;
    }
    $map = [];
    $stats = $data['stat'] ?? [];
    if (!is_array($stats)) {
        return [];
    }
    foreach ($stats as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $name = (string) ($entry['name'] ?? '');
        $value = $entry['value'] ?? 0;
        if (!preg_match('/^user>>>u(\d+)>>>traffic>>>(uplink|downlink)$/', $name, $matches)) {
            continue;
        }
        $numeric = is_numeric($value) ? (int) $value : 0;
        $map[(int) $matches[1]][$matches[2]] = max(0, $numeric);
    }
    return $map;
}

function np_sync_stats(bool $force = false): array
{
    $statePath = (string) NP_CONFIG['state_file'];
    $state = np_state_load($statePath);
    if (!$force && !empty($state['meta']['last_sync']) && (time() - (int) $state['meta']['last_sync']) < 2) {
        return $state;
    }
    $map = np_query_xray_stats($state);
    if ($map === null) {
        return $state;
    }
    return np_with_lock((string) NP_CONFIG['lock_file'], static function () use ($statePath, $map): array {
        $fresh = np_state_load($statePath);
        foreach ($fresh['clients'] as &$client) {
            $id = (int) $client['id'];
            $up = (int) ($map[$id]['uplink'] ?? 0);
            $down = (int) ($map[$id]['downlink'] ?? 0);
            $previousUp = (int) $client['counter_up'];
            $previousDown = (int) $client['counter_down'];
            $deltaUp = $up >= $previousUp ? $up - $previousUp : $up;
            $deltaDown = $down >= $previousDown ? $down - $previousDown : $down;
            $client['used_up'] = (int) $client['used_up'] + max(0, $deltaUp);
            $client['used_down'] = (int) $client['used_down'] + max(0, $deltaDown);
            $client['counter_up'] = $up;
            $client['counter_down'] = $down;
        }
        unset($client);
        $fresh['meta']['last_sync'] = time();
        np_state_save($statePath, $fresh);
        return $fresh;
    });
}

/**
 * Call the root-owned helper through the narrowly scoped sudoers rule.
 *
 * @return array<string,mixed>
 */
function np_ctl_action(string $action): array
{
    if (!in_array($action, ['apply', 'restart'], true)) {
        return ['ok' => false, 'error' => '不允许的助手操作'];
    }
    $sudo = (string) (NP_CONFIG['sudo_bin'] ?? '/usr/bin/sudo');
    $result = np_run_command([$sudo, '-n', (string) NP_CONFIG['ctl_path'], $action], $action === 'apply' ? 55.0 : 40.0);
    $output = trim($result['stdout']);
    $start = strpos($output, '{');
    $end = strrpos($output, '}');
    $data = null;
    if ($start !== false && $end !== false && $end > $start) {
        $decoded = json_decode(substr($output, $start, $end - $start + 1), true);
        if (is_array($decoded)) {
            $data = $decoded;
        }
    }
    if (is_array($data) && array_key_exists('ok', $data)) {
        if (empty($data['ok']) && empty($data['error'])) {
            $data['error'] = '节点操作失败';
        }
        $data['warnings'] = is_array($data['warnings'] ?? null) ? $data['warnings'] : [];
        return $data;
    }
    $detail = trim($result['stderr'] . "\n" . $output);
    if ($result['timed_out']) {
        $detail = '操作超时';
    } elseif ($detail === '') {
        $detail = '退出码 ' . (string) $result['code'];
    }
    return ['ok' => false, 'error' => '管理助手返回异常：' . $detail];
}

/**
 * Persist a candidate state, apply it, and either mark it applied or roll the
 * state back so the panel never claims a change that the core rejected.
 *
 * @return array<string,mixed>
 */
function np_apply_transition(array $oldState, array $newState): array
{
    $statePath = (string) NP_CONFIG['state_file'];
    $lockPath = (string) NP_CONFIG['lock_file'];
    try {
        np_with_lock($lockPath, static function () use ($statePath, $newState): void {
            np_state_save($statePath, $newState);
        });
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => '保存状态失败：' . $e->getMessage(), 'warnings' => []];
    }
    $result = np_ctl_action('apply');
    if (!empty($result['ok'])) {
        try {
            np_with_lock($lockPath, static function () use ($statePath, $newState): void {
                $latest = np_state_load($statePath);
                $latest['runtime']['applied'] = np_active_client_ids($newState);
                np_state_save($statePath, $latest);
            });
        } catch (Throwable $e) {
            $result['warnings'][] = '配置已生效，但运行时标记更新失败：' . $e->getMessage();
        }
        return $result;
    }
    try {
        np_with_lock($lockPath, static function () use ($statePath, $oldState): void {
            $latest = np_state_load($statePath);
            $restored = $oldState;
            $restored['runtime'] = $latest['runtime'] ?? $oldState['runtime'];
            np_state_save($statePath, $restored);
        });
    } catch (Throwable $e) {
        $result['error'] = (string) ($result['error'] ?? '节点操作失败') . '；回滚状态失败：' . $e->getMessage();
    }
    return $result;
}

/**
 * Read the systemd unit state without needing root.
 *
 * @return array{active:bool,state:string,sub_state:string,pid:int,memory:int,restarts:int,uptime:?int}
 */
function np_collect_status(): array
{
    $status = [
        'active' => false,
        'state' => 'unknown',
        'sub_state' => '',
        'pid' => 0,
        'memory' => 0,
        'restarts' => 0,
        'uptime' => null,
    ];
    $systemctl = (string) (NP_CONFIG['systemctl_bin'] ?? 'systemctl');
    $result = np_run_command([
        $systemctl,
        'show',
        (string) NP_CONFIG['xray_service'],
        '--property=ActiveState,SubState,MainPID,MemoryCurrent,ActiveEnterTimestamp,NRestarts',
    ], 5.0);
    if ($result['code'] !== 0) {
        return $status;
    }
    $props = [];
    foreach (preg_split('/\R/', $result['stdout']) ?: [] as $line) {
        $pos = strpos($line, '=');
        if ($pos !== false) {
            $props[substr($line, 0, $pos)] = substr($line, $pos + 1);
        }
    }
    $status['state'] = (string) ($props['ActiveState'] ?? 'unknown');
    $status['sub_state'] = (string) ($props['SubState'] ?? '');
    $status['active'] = $status['state'] === 'active';
    $status['pid'] = (int) ($props['MainPID'] ?? 0);
    $memory = (string) ($props['MemoryCurrent'] ?? '0');
    $status['memory'] = ctype_digit($memory) ? (int) $memory : 0;
    $status['restarts'] = (int) ($props['NRestarts'] ?? 0);
    $entered = (string) ($props['ActiveEnterTimestamp'] ?? '');
    if ($status['active'] && $entered !== '') {
        $timestamp = strtotime($entered);
        if ($timestamp !== false) {
            $status['uptime'] = max(0, time() - $timestamp);
        }
    }
    return $status;
}

function np_human_duration(?int $seconds): string
{
    if ($seconds === null) {
        return '—';
    }
    if ($seconds < 60) {
        return '不足 1 分钟';
    }
    $days = intdiv($seconds, 86400);
    $hours = intdiv($seconds % 86400, 3600);
    $minutes = intdiv($seconds % 3600, 60);
    if ($days > 0) {
        return $days . ' 天 ' . $hours . ' 小时';
    }
    if ($hours > 0) {
        return $hours . ' 小时 ' . $minutes . ' 分钟';
    }
    return $minutes . ' 分钟';
}
