<?php
declare(strict_types=1);

/**
 * NetPilot maintenance job (systemd timer, once per minute).
 *
 * 1. Sync per-client traffic counters from Xray.
 * 2. If a client has just expired or exceeded its quota, apply the config
 *    without that client. Unchanged configs are left alone so Xray is never
 *    restarted unnecessarily.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$appFile = getenv('NP_PANEL_APP') ?: '/usr/share/netpilot/panel/bootstrap.php';
if (!is_file($appFile)) {
    fwrite(STDERR, "NetPilot panel app not found\n");
    exit(1);
}
require $appFile;

try {
    $state = np_sync_stats(true);
    $active = np_active_client_ids($state);
    $applied = array_values(array_unique(array_map('intval', (array) ($state['runtime']['applied'] ?? []))));
    sort($applied, SORT_NUMERIC);
    if ($active === $applied) {
        exit(0);
    }
    $result = np_ctl_action('apply');
    if (empty($result['ok'])) {
        fwrite(STDERR, 'NetPilot maintenance apply failed: ' . (string) ($result['error'] ?? 'unknown error') . "\n");
        exit(1);
    }
    np_with_lock((string) NP_CONFIG['lock_file'], static function () use ($active): void {
        $statePath = (string) NP_CONFIG['state_file'];
        $latest = np_state_load($statePath);
        $latest['runtime']['applied'] = $active;
        np_state_save($statePath, $latest);
    });
    fwrite(STDOUT, 'NetPilot maintenance applied active clients: ' . implode(',', $active) . "\n");
} catch (Throwable $e) {
    fwrite(STDERR, 'NetPilot maintenance error: ' . $e->getMessage() . "\n");
    exit(1);
}
