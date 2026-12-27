<?php
declare(strict_types=1);

/**
 * NetPilot panel front controller (also works behind the bundled Nginx vhost).
 */

$appFile = getenv('NP_PANEL_APP') ?: '/usr/share/netpilot/panel/bootstrap.php';
if (!is_file($appFile)) {
    http_response_code(500);
    exit('NetPilot 面板应用文件缺失，请重新运行安装脚本。');
}
require $appFile;
require_once dirname($appFile) . '/actions.php';
/** @var array<string,mixed> $config */
$config = NP_CONFIG;
$views = dirname($appFile) . '/views';

$allowedPages = ['login', 'dashboard', 'clients', 'settings'];
$page = (string) ($_GET['page'] ?? '');
if (!in_array($page, $allowedPages, true)) {
    $page = np_is_logged_in() ? 'dashboard' : 'login';
}

$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

if (!np_is_logged_in()) {
    if ($page !== 'login') {
        np_redirect('?page=login');
    }
    if ($isPost) {
        if (!np_csrf_ok()) {
            np_flash('error', '页面已过期，请刷新后重试。');
            np_redirect('?page=login');
        }
        if (($_POST['action'] ?? '') === 'login') {
            np_action_login();
        }
        np_flash('error', '请先登录管理面板。');
        np_redirect('?page=login');
    }
    $flashes = np_take_flashes();
    require $views . '/login.php';
    exit;
}

if ($page === 'login') {
    np_redirect('?page=dashboard');
}

if ($isPost) {
    if (!np_csrf_ok()) {
        np_flash('error', '会话已过期，请重新提交。');
        np_redirect('?page=' . $page);
    }
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'logout') {
        np_action_logout();
    }
    $actions = [
        'restart' => 'np_action_restart',
        'client_add' => 'np_action_client_add',
        'client_toggle' => 'np_action_client_toggle',
        'client_delete' => 'np_action_client_delete',
        'client_reset' => 'np_action_client_reset',
        'client_renew' => 'np_action_client_renew',
        'client_quota' => 'np_action_client_quota',
        'settings_update' => 'np_action_settings_update',
        'password_update' => 'np_action_password_update',
    ];
    if (!isset($actions[$action])) {
        np_flash('error', '未知操作，请刷新页面后重试。');
        np_redirect('?page=' . $page);
    }
    $actions[$action]();
    exit;
}

try {
    $state = np_sync_stats();
    $flashes = np_take_flashes();
    if (!empty($state['admin']['must_change']) && $page !== 'settings') {
        np_flash('info', '请先设置新的管理员密码。');
        np_redirect('?page=settings');
    }
    $status = np_collect_status();
    if ($page === 'dashboard') {
        $activeFirst = np_first_active_client($state);
        $primaryLink = $activeFirst !== null ? np_build_link($state, $activeFirst) : null;
    } elseif ($page === 'clients') {
        $autoModal = isset($_GET['new']) ? 'client-modal' : '';
    }
} catch (Throwable $e) {
    http_response_code(500);
    $fatalMessage = $e->getMessage();
    require $views . '/error.php';
    exit;
}

require $views . '/' . $page . '.php';
