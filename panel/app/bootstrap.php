<?php
declare(strict_types=1);

/**
 * NetPilot panel bootstrap: configuration, session, security headers and shared helpers.
 */

if (!defined('NP_CONFIG')) {
    $configFile = getenv('NP_CONFIG_FILE') ?: '/etc/netpilot/panel.php';
    $libFile = getenv('NP_LIB_FILE') ?: '/usr/share/netpilot/lib/NetPilot.php';
    if (!is_file($configFile) || !is_file($libFile)) {
        http_response_code(500);
        exit('NetPilot 面板尚未完成安装。');
    }
    /** @var array<string,mixed> $config */
    $config = require $configFile;
    require_once $libFile;
    define('NP_CONFIG', $config);
}

date_default_timezone_set((string) (NP_CONFIG['timezone'] ?? 'Asia/Shanghai'));
error_reporting(E_ALL);

if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header("Permissions-Policy: camera=(), microphone=(), geolocation=()");
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    $sessionDir = (string) (NP_CONFIG['session_dir'] ?? (dirname((string) NP_CONFIG['state_file']) . '/sessions'));
    if (is_dir($sessionDir) && is_writable($sessionDir)) {
        ini_set('session.save_path', $sessionDir);
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    session_name('netpilot_session');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/stats.php';

function np_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function np_redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function np_is_logged_in(): bool
{
    return !empty($_SESSION['np_admin']);
}

function np_require_login(): void
{
    if (!np_is_logged_in()) {
        np_redirect('?page=login');
    }
}

/**
 * @param string $type success|error|info|warning
 */
function np_flash(string $type, string $message): void
{
    if (!isset($_SESSION['np_flash']) || !is_array($_SESSION['np_flash'])) {
        $_SESSION['np_flash'] = [];
    }
    $_SESSION['np_flash'][] = ['type' => $type, 'message' => $message];
}

function np_take_flashes(): array
{
    $flashes = $_SESSION['np_flash'] ?? [];
    unset($_SESSION['np_flash']);
    return is_array($flashes) ? $flashes : [];
}

function np_csrf(): string
{
    if (empty($_SESSION['np_csrf']) || !is_string($_SESSION['np_csrf'])) {
        $_SESSION['np_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['np_csrf'];
}

function np_csrf_ok(): bool
{
    $token = $_POST['csrf'] ?? '';
    return is_string($token) && !empty($_SESSION['np_csrf']) && is_string($_SESSION['np_csrf'])
        && hash_equals($_SESSION['np_csrf'], $token);
}

function np_admin_url(array $state): string
{
    $host = np_host_for_url((string) $state['node']['public_host']);
    return 'https://' . $host . ':' . (int) $state['node']['panel_port'] . '/';
}

function np_first_active_client(array $state): ?array
{
    foreach ($state['clients'] as $client) {
        if (np_client_state($client) === 'active') {
            return $client;
        }
    }
    return null;
}

function np_client_avatar(string $name): string
{
    $trimmed = trim($name);
    if ($trimmed === '') {
        return 'N';
    }
    return function_exists('mb_substr') ? mb_substr($trimmed, 0, 1, 'UTF-8') : strtoupper(substr($trimmed, 0, 1));
}

function np_expiry_text(?int $timestamp): string
{
    if ($timestamp === null) {
        return '永久有效';
    }
    return date('Y-m-d H:i', $timestamp);
}

function np_percent(int $used, int $quota): ?float
{
    if ($quota <= 0) {
        return null;
    }
    return min(100.0, max(0.0, $used / $quota * 100));
}

function np_icon(string $name, int $size = 20): string
{
    $paths = [
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'settings' => '<path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'copy' => '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
        'qr' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM21 14v3M14 21h3M20 20h1v1h-1z"/>',
        'plus' => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
        'refresh' => '<polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/>',
        'power' => '<path d="M18.36 6.64a9 9 0 1 1-12.73 0"/><line x1="12" y1="2" x2="12" y2="12"/>',
        'trash' => '<polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>',
        'reset' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><polyline points="3 3 3 8 8 8"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'gauge' => '<path d="M12 14l4-4"/><path d="M3.34 19a10 10 0 1 1 17.32 0"/>',
        'globe' => '<circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
        'server' => '<rect x="2" y="3" width="20" height="8" rx="2"/><rect x="2" y="13" width="20" height="8" rx="2"/><line x1="6" y1="7" x2="6.01" y2="7"/><line x1="6" y1="17" x2="6.01" y2="17"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/>',
        'close' => '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
        'eye' => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
        'check' => '<polyline points="20 6 9 17 4 12"/>',
        'alert' => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>',
        'edit' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'key' => '<circle cx="7.5" cy="15.5" r="5.5"/><path d="M21 2l-9.6 9.6M15.5 7.5l3 3L22 7l-3-3"/>',
        'link' => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
        'activity' => '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
        'card' => '<rect x="1" y="4" width="22" height="16" rx="3"/><line x1="1" y1="10" x2="23" y2="10"/>',
    ];
    $body = $paths[$name] ?? $paths['grid'];
    return '<svg class="icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
}

function np_logo_svg(int $size = 36): string
{
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 48 48" fill="none" aria-hidden="true">'
        . '<defs><linearGradient id="np-logo-grad" x1="6" y1="6" x2="42" y2="42" gradientUnits="userSpaceOnUse">'
        . '<stop stop-color="#5eead4"/><stop offset="1" stop-color="#38bdf8"/></linearGradient></defs>'
        . '<rect x="2" y="2" width="44" height="44" rx="14" fill="#0c211c" stroke="url(#np-logo-grad)" stroke-opacity=".45"/>'
        . '<path d="M12 31.5 35 13l-7.5 21-5.2-8.2L12 31.5Z" fill="url(#np-logo-grad)"/>'
        . '<path d="m22.3 25.8 4.4-4.4" stroke="#04211b" stroke-width="2.2" stroke-linecap="round"/>'
        . '</svg>';
}
