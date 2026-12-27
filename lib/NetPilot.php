<?php
declare(strict_types=1);

/**
 * NetPilot shared library.
 *
 * Used by the PHP panel, the privileged helper and the maintenance job.
 * No third-party PHP dependencies are required.
 */

const NP_STATE_VERSION = 1;
const NP_MAX_CLIENTS = 100;

function np_sni_presets(): array
{
    return [
        'www.cloudflare.com' => 'Cloudflare · www.cloudflare.com（推荐）',
        'www.amazon.com' => 'Amazon · www.amazon.com',
        'www.yahoo.com' => 'Yahoo · www.yahoo.com',
        'www.microsoft.com' => 'Microsoft · www.microsoft.com',
        'www.apple.com' => 'Apple · www.apple.com',
    ];
}

function np_valid_host(string $host): bool
{
    if ($host === '' || strlen($host) > 253) {
        return false;
    }
    if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return true;
    }
    if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        return true;
    }
    return (bool) preg_match(
        '/^(?=.{1,253}$)(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)(?:\.(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?))+$/',
        $host
    );
}

function np_is_ipv6(string $host): bool
{
    return (bool) filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6);
}

function np_host_for_url(string $host): string
{
    return np_is_ipv6($host) ? '[' . $host . ']' : $host;
}

function np_valid_text(string $value, int $maxLength): bool
{
    if ($value === '' || trim($value) !== $value) {
        return false;
    }
    if (preg_match('/[\x00-\x1F\x7F]/', $value)) {
        return false;
    }
    if (function_exists('mb_strlen')) {
        if (!mb_check_encoding($value, 'UTF-8')) {
            return false;
        }
        return mb_strlen($value, 'UTF-8') <= $maxLength;
    }
    return strlen($value) <= $maxLength;
}

function np_uuid(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    $hex = bin2hex($bytes);
    return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4)
        . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
}

function np_sid(): string
{
    return bin2hex(random_bytes(8));
}

function np_generate_password(int $length = 20): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    $max = strlen($alphabet) - 1;
    $password = '';
    for ($i = 0; $i < $length; $i++) {
        $password .= $alphabet[random_int(0, $max)];
    }
    return $password;
}

function np_client_state(array $client, ?int $now = null): string
{
    $now = $now ?? time();
    if (empty($client['enabled'])) {
        return 'disabled';
    }
    if (!empty($client['expires_at']) && (int) $client['expires_at'] <= $now) {
        return 'expired';
    }
    $quota = (int) ($client['quota_bytes'] ?? 0);
    if ($quota > 0 && np_client_used($client) >= $quota) {
        return 'quota';
    }
    return 'active';
}

function np_client_used(array $client): int
{
    return (int) ($client['used_up'] ?? 0) + (int) ($client['used_down'] ?? 0);
}

function np_active_client_ids(array $state): array
{
    $ids = [];
    foreach (($state['clients'] ?? []) as $client) {
        if (np_client_state($client) === 'active') {
            $ids[] = (int) $client['id'];
        }
    }
    sort($ids, SORT_NUMERIC);
    return array_values(array_unique($ids));
}

function np_client_label(string $status): string
{
    return [
        'active' => '运行中',
        'disabled' => '已停用',
        'expired' => '已到期',
        'quota' => '流量已用尽',
    ][$status] ?? '未知';
}

function np_format_bytes(float $bytes): string
{
    if ($bytes < 0) {
        $bytes = 0;
    }
    $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
    $index = 0;
    while ($bytes >= 1024 && $index < count($units) - 1) {
        $bytes /= 1024;
        $index++;
    }
    if ($index === 0) {
        return (string) (int) round($bytes) . ' B';
    }
    return number_format($bytes, 2, '.', '') . ' ' . $units[$index];
}

function np_default_state(array $options): array
{
    $now = time();
    $name = (string) ($options['node_name'] ?? 'NetPilot');
    $state = [
        'version' => NP_STATE_VERSION,
        'node' => [
            'name' => $name,
            'port' => (int) ($options['port'] ?? 443),
            'sni_host' => (string) ($options['sni_host'] ?? 'www.cloudflare.com'),
            'public_host' => (string) ($options['public_host'] ?? ''),
            'listen' => (string) ($options['listen'] ?? '0.0.0.0'),
            'reality_private_key' => (string) ($options['private_key'] ?? ''),
            'reality_public_key' => (string) ($options['public_key'] ?? ''),
            'api_port' => (int) ($options['api_port'] ?? 10085),
            'panel_port' => (int) ($options['panel_port'] ?? 8443),
        ],
        'admin' => [
            'username' => (string) ($options['admin_username'] ?? 'admin'),
            'password_hash' => (string) ($options['password_hash'] ?? ''),
            'must_change' => (bool) ($options['must_change'] ?? true),
        ],
        'clients' => [
            [
                'id' => 1,
                'name' => $name,
                'uuid' => np_uuid(),
                'sid' => np_sid(),
                'enabled' => true,
                'quota_bytes' => 0,
                'expires_at' => null,
                'used_up' => 0,
                'used_down' => 0,
                'counter_up' => 0,
                'counter_down' => 0,
                'created_at' => $now,
            ],
        ],
        'runtime' => [
            'applied' => [1],
        ],
        'meta' => [
            'installed_at' => $now,
            'last_sync' => 0,
            'xray_version' => (string) ($options['xray_version'] ?? ''),
        ],
    ];
    return $state;
}

function np_validate_state(array $state, ?string &$error = null): bool
{
    $fail = static function (string $message) use (&$error): bool {
        $error = $message;
        return false;
    };
    $error = null;

    if (!isset($state['node']) || !is_array($state['node'])) {
        return $fail('节点配置缺失');
    }
    $node = $state['node'];
    $nodeText = $node['name'] ?? null;
    if (!is_string($nodeText) || !np_valid_text($nodeText, 48)) {
        return $fail('节点名称长度需为 1–48 个字符');
    }
    $port = $node['port'] ?? null;
    if (!is_int($port) || $port < 1 || $port > 65535) {
        return $fail('节点端口无效');
    }
    $apiPort = $node['api_port'] ?? null;
    $panelPort = $node['panel_port'] ?? null;
    if (!is_int($apiPort) || $apiPort < 1024 || $apiPort > 65535) {
        return $fail('内部 API 端口无效');
    }
    if (!is_int($panelPort) || $panelPort < 1 || $panelPort > 65535) {
        return $fail('面板端口无效');
    }
    if (count(array_unique([$port, $apiPort, $panelPort])) !== 3) {
        return $fail('节点端口、面板端口和内部 API 端口不能相同');
    }
    $sni = $node['sni_host'] ?? null;
    if (!is_string($sni) || !array_key_exists($sni, np_sni_presets())) {
        return $fail('伪装域名不在允许的预设列表中');
    }
    $publicHost = $node['public_host'] ?? null;
    if (!is_string($publicHost) || !np_valid_host($publicHost)) {
        return $fail('公网地址格式无效');
    }
    $listen = $node['listen'] ?? null;
    if (!in_array($listen, ['0.0.0.0', '::'], true)) {
        return $fail('监听地址无效');
    }
    foreach (['reality_private_key', 'reality_public_key'] as $keyName) {
        $key = $node[$keyName] ?? null;
        if (!is_string($key) || !preg_match('/^[A-Za-z0-9_-]{43}$/', $key)) {
            return $fail('REALITY 密钥格式无效');
        }
    }
    if (!isset($state['admin']) || !is_array($state['admin'])) {
        return $fail('管理员配置缺失');
    }
    $admin = $state['admin'];
    if (!is_string($admin['username'] ?? null) || !preg_match('/^[A-Za-z0-9_.-]{3,32}$/', $admin['username'])) {
        return $fail('管理员用户名无效');
    }
    if (!is_string($admin['password_hash'] ?? null) || strlen($admin['password_hash']) < 20) {
        return $fail('管理员密码哈希无效');
    }
    if (!isset($state['clients']) || !is_array($state['clients'])) {
        return $fail('客户端列表缺失');
    }
    if (count($state['clients']) > NP_MAX_CLIENTS) {
        return $fail('客户端数量超过上限 ' . NP_MAX_CLIENTS);
    }

    $ids = [];
    $uuids = [];
    $sids = [];
    foreach ($state['clients'] as $client) {
        if (!is_array($client)) {
            return $fail('客户端数据无效');
        }
        $id = $client['id'] ?? null;
        if (!is_int($id) || $id < 1) {
            return $fail('客户端 ID 无效');
        }
        if (isset($ids[$id])) {
            return $fail('客户端 ID 重复');
        }
        $ids[$id] = true;
        $name = $client['name'] ?? null;
        if (!is_string($name) || !np_valid_text($name, 48)) {
            return $fail('客户端名称长度需为 1–48 个字符');
        }
        $uuid = $client['uuid'] ?? null;
        if (!is_string($uuid) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $uuid)) {
            return $fail('客户端 UUID 无效');
        }
        $uuid = strtolower($uuid);
        if (isset($uuids[$uuid])) {
            return $fail('客户端 UUID 重复');
        }
        $uuids[$uuid] = true;
        $sid = $client['sid'] ?? null;
        if (!is_string($sid) || !preg_match('/^(?:[0-9a-f]{2}){1,8}$/', $sid)) {
            return $fail('客户端 Short ID 无效');
        }
        if (isset($sids[$sid])) {
            return $fail('客户端 Short ID 重复');
        }
        $sids[$sid] = true;
        if (!is_bool($client['enabled'] ?? null)) {
            return $fail('客户端启用状态无效');
        }
        $quota = $client['quota_bytes'] ?? null;
        if (!is_int($quota) || $quota < 0) {
            return $fail('客户端流量配额无效');
        }
        $expires = $client['expires_at'] ?? null;
        if ($expires !== null && (!is_int($expires) || $expires <= 0)) {
            return $fail('客户端到期时间无效');
        }
        foreach (['used_up', 'used_down', 'counter_up', 'counter_down'] as $counterName) {
            $counter = $client[$counterName] ?? null;
            if (!is_int($counter) || $counter < 0) {
                return $fail('客户端流量计数无效');
            }
        }
        if (!is_int($client['created_at'] ?? null) || $client['created_at'] <= 0) {
            return $fail('客户端创建时间无效');
        }
    }

    if (isset($state['runtime']) && !is_array($state['runtime'])) {
        return $fail('运行时数据无效');
    }
    return true;
}

function np_private_cidrs(): array
{
    return [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8',
        '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24',
        '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24',
        '224.0.0.0/4', '240.0.0.0/4',
        '::/128', '::1/128', 'fc00::/7', 'fe80::/10', 'ff00::/8', '2001:db8::/32',
    ];
}

function np_build_xray_config(array $state): array
{
    $node = $state['node'];
    $clients = [];
    $shortIds = [];
    foreach ($state['clients'] as $client) {
        if (np_client_state($client) !== 'active') {
            continue;
        }
        $clients[] = [
            'id' => $client['uuid'],
            'email' => 'u' . (int) $client['id'],
            'flow' => 'xtls-rprx-vision',
            'level' => 0,
        ];
        $shortIds[] = $client['sid'];
    }
    $shortIds = array_values(array_unique($shortIds));
    if ($shortIds === []) {
        $shortIds = [''];
    }

    return [
        'log' => [
            'loglevel' => 'warning',
            'access' => 'none',
            'dnsLog' => false,
        ],
        'stats' => new stdClass(),
        'api' => [
            'tag' => 'api',
            'services' => ['StatsService', 'HandlerService', 'LoggerService'],
        ],
        'policy' => [
            // Xray expects this map as a JSON object with a string key "0".
            'levels' => (object) [
                '0' => [
                    'statsUserUplink' => true,
                    'statsUserDownlink' => true,
                ],
            ],
            'system' => [
                'statsInboundUplink' => true,
                'statsInboundDownlink' => true,
            ],
        ],
        'inbounds' => [
            [
                'tag' => 'api',
                'listen' => '127.0.0.1',
                'port' => $node['api_port'],
                'protocol' => 'dokodemo-door',
                'settings' => [
                    'address' => '127.0.0.1',
                    'port' => $node['api_port'],
                    'network' => 'tcp',
                ],
            ],
            [
                'tag' => 'vless-in',
                'listen' => $node['listen'],
                'port' => $node['port'],
                'protocol' => 'vless',
                'settings' => [
                    'clients' => $clients,
                    'decryption' => 'none',
                ],
                'streamSettings' => [
                    'network' => 'tcp',
                    'security' => 'reality',
                    'realitySettings' => [
                        'show' => false,
                        'target' => $node['sni_host'] . ':443',
                        'xver' => 0,
                        'serverNames' => [$node['sni_host']],
                        'privateKey' => $node['reality_private_key'],
                        'shortIds' => $shortIds,
                    ],
                ],
                'sniffing' => [
                    'enabled' => true,
                    'destOverride' => ['http', 'tls', 'quic'],
                    'routeOnly' => true,
                ],
            ],
        ],
        'outbounds' => [
            [
                'tag' => 'direct',
                'protocol' => 'freedom',
                'settings' => [
                    // Xray-core >= 26.11.9 applies this firewall to the direct
                    // outbound; blocked targets never reach the server's LAN.
                    'firewall' => [
                        [
                            'action' => 'block',
                            'ip' => np_private_cidrs(),
                            'logLevel' => 'none',
                        ],
                    ],
                ],
            ],
        ],
        'routing' => [
            'domainStrategy' => 'IPIfNonMatch',
            'rules' => [
                [
                    'type' => 'field',
                    'inboundTag' => ['api'],
                    'outboundTag' => 'api',
                ],
            ],
        ],
    ];
}

function np_build_link(array $state, array $client): string
{
    $node = $state['node'];
    $query = http_build_query([
        'encryption' => 'none',
        'flow' => 'xtls-rprx-vision',
        'security' => 'reality',
        'sni' => $node['sni_host'],
        'fp' => 'chrome',
        'pbk' => $node['reality_public_key'],
        'sid' => $client['sid'],
        'spx' => '/',
        'type' => 'tcp',
        'headerType' => 'none',
    ], '', '&', PHP_QUERY_RFC3986);
    $name = (string) $client['name'];
    return 'vless://' . $client['uuid'] . '@' . np_host_for_url($node['public_host']) . ':' . (int) $node['port']
        . '?' . $query . '#' . rawurlencode($name);
}

function np_build_client_config(array $state, array $client, int $socksPort = 10808, string $serverAddress = '127.0.0.1'): array
{
    $node = $state['node'];
    return [
        'log' => ['loglevel' => 'warning'],
        'inbounds' => [
            [
                'tag' => 'socks-in',
                'listen' => '127.0.0.1',
                'port' => $socksPort,
                'protocol' => 'socks',
                'settings' => [
                    'auth' => 'noauth',
                    'udp' => true,
                ],
            ],
        ],
        'outbounds' => [
            [
                'tag' => 'proxy',
                'protocol' => 'vless',
                'settings' => [
                    // Xray-core >= 26.11.9 uses the flat VLESS outbound shape;
                    // the old "vnext" form is rejected by v26.12.22.
                    'address' => $serverAddress,
                    'port' => (int) $node['port'],
                    'id' => $client['uuid'],
                    'encryption' => 'none',
                    'flow' => 'xtls-rprx-vision',
                    'level' => 0,
                ],
                'streamSettings' => [
                    'network' => 'tcp',
                    'security' => 'reality',
                    'realitySettings' => [
                        'serverName' => $node['sni_host'],
                        'fingerprint' => 'chrome',
                        'publicKey' => $node['reality_public_key'],
                        'shortId' => $client['sid'],
                        'spiderX' => '/',
                    ],
                ],
            ],
        ],
    ];
}

function np_read_json_file(string $path): ?array
{
    if (!is_file($path) || !is_readable($path)) {
        return null;
    }
    $raw = @file_get_contents($path);
    if ($raw === false || $raw === '') {
        return null;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

function np_state_load(string $path): array
{
    $state = np_read_json_file($path);
    if ($state === null) {
        throw new RuntimeException('无法读取状态文件：' . $path);
    }
    $error = null;
    if (!np_validate_state($state, $error)) {
        throw new RuntimeException('状态文件校验失败：' . (string) $error);
    }
    if (!isset($state['runtime']) || !is_array($state['runtime'])) {
        $state['runtime'] = [];
    }
    if (!isset($state['runtime']['applied']) || !is_array($state['runtime']['applied'])) {
        $state['runtime']['applied'] = np_active_client_ids($state);
    }
    return $state;
}

function np_state_save(string $path, array $state): void
{
    $error = null;
    if (!np_validate_state($state, $error)) {
        throw new RuntimeException('拒绝写入无效状态：' . (string) $error);
    }
    $dir = dirname($path);
    $tmp = tempnam($dir, '.state-');
    if ($tmp === false) {
        throw new RuntimeException('无法在状态目录创建临时文件：' . $dir);
    }
    $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        @unlink($tmp);
        throw new RuntimeException('状态序列化失败');
    }
    $ok = file_put_contents($tmp, $json . "\n", LOCK_EX);
    if ($ok === false) {
        @unlink($tmp);
        throw new RuntimeException('写入临时状态文件失败');
    }
    @chmod($tmp, 0660);
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        throw new RuntimeException('替换状态文件失败');
    }
    @chmod($path, 0660);
}

/**
 * Run $callback while holding an exclusive advisory lock.
 *
 * @template T
 * @param callable():T $callback
 * @return T
 */
function np_with_lock(string $lockFile, callable $callback)
{
    $isNew = !file_exists($lockFile);
    $handle = @fopen($lockFile, 'c');
    if ($handle === false) {
        throw new RuntimeException('无法打开锁文件：' . $lockFile);
    }
    if ($isNew) {
        @chmod($lockFile, 0660);
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            @chgrp($lockFile, 'netpilot');
        }
    }
    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        throw new RuntimeException('无法获取状态锁');
    }
    try {
        return $callback();
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

/**
 * Run a command without a shell and capture its output.
 *
 * @param string[] $argv
 * @return array{code:?int,stdout:string,stderr:string,timed_out:bool}
 */
function np_run_command(array $argv, float $timeout = 15.0, ?string $stdin = null): array
{
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $process = @proc_open($argv, $descriptors, $pipes);
    if (!is_resource($process)) {
        return ['code' => 127, 'stdout' => '', 'stderr' => '无法启动命令：' . implode(' ', $argv), 'timed_out' => false];
    }
    if ($stdin !== null) {
        @fwrite($pipes[0], $stdin);
    }
    @fclose($pipes[0]);
    @stream_set_blocking($pipes[1], false);
    @stream_set_blocking($pipes[2], false);

    $stdout = '';
    $stderr = '';
    $exitCode = null;
    $timedOut = false;
    $deadline = microtime(true) + $timeout;
    while (true) {
        $status = proc_get_status($process);
        if (!$status['running']) {
            $exitCode = $status['exitcode'];
            break;
        }
        $read = [$pipes[1], $pipes[2]];
        $write = null;
        $except = null;
        $changed = @stream_select($read, $write, $except, 0, 200000);
        if ($changed === false) {
            usleep(20000);
        } elseif ($changed > 0) {
            foreach ($read as $stream) {
                $chunk = fread($stream, 65536);
                if ($chunk !== false && $chunk !== '') {
                    if ($stream === $pipes[1]) {
                        $stdout .= $chunk;
                    } else {
                        $stderr .= $chunk;
                    }
                }
            }
        }
        if (microtime(true) > $deadline) {
            $timedOut = true;
            proc_terminate($process, 15);
            usleep(150000);
            $status = proc_get_status($process);
            if ($status['running']) {
                proc_terminate($process, 9);
            }
            $exitCode = -1;
            break;
        }
    }
    $stdout .= (string) @stream_get_contents($pipes[1]);
    $stderr .= (string) @stream_get_contents($pipes[2]);
    @fclose($pipes[1]);
    @fclose($pipes[2]);
    $closeCode = proc_close($process);
    if ($exitCode === null || $exitCode < 0) {
        $exitCode = $closeCode;
    }
    return ['code' => $exitCode, 'stdout' => $stdout, 'stderr' => $stderr, 'timed_out' => $timedOut];
}
