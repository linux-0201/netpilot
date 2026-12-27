<?php
declare(strict_types=1);

/**
 * Dependency-free unit tests for the shared NetPilot library.
 * Run with: php tests/test_lib.php
 */

require __DIR__ . '/../lib/NetPilot.php';

$failures = 0;
$checks = 0;

function check(bool $condition, string $label): void
{
    global $failures, $checks;
    $checks++;
    if (!$condition) {
        $failures++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

$private = str_repeat('A', 43);
$public = str_repeat('B', 43);
$state = np_default_state([
    'node_name' => '测试节点',
    'port' => 8443,
    'sni_host' => 'www.microsoft.com',
    'public_host' => '203.0.113.10',
    'listen' => '0.0.0.0',
    'private_key' => $private,
    'public_key' => $public,
    'api_port' => 10085,
    'panel_port' => 8443 + 1000,
    'password_hash' => password_hash('correct horse battery', PASSWORD_DEFAULT),
    'xray_version' => '26.12.22',
]);

$error = null;
check(np_validate_state($state, $error), 'default state validates: ' . (string) $error);
check(count($state['clients']) === 1, 'default state contains one client');
check($state['clients'][0]['enabled'] === true, 'first client is enabled');
check(np_client_state($state['clients'][0]) === 'active', 'first client is active');
check((bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $state['clients'][0]['uuid']), 'UUID is v4');
check((bool) preg_match('/^(?:[0-9a-f]{2}){8}$/', $state['clients'][0]['sid']), 'short id is 16 hex chars');

$link = np_build_link($state, $state['clients'][0]);
$parts = parse_url($link);
check(str_starts_with($link, 'vless://'), 'link uses vless scheme');
check(($parts['scheme'] ?? '') === 'vless', 'parse_url scheme');
check(($parts['user'] ?? '') === $state['clients'][0]['uuid'], 'link contains client UUID');
check(($parts['host'] ?? '') === '203.0.113.10', 'link contains public host');
check(($parts['port'] ?? 0) === 8443, 'link contains node port');
parse_str($parts['query'] ?? '', $query);
check(($query['encryption'] ?? '') === 'none', 'link encryption=none');
check(($query['flow'] ?? '') === 'xtls-rprx-vision', 'link flow=vision');
check(($query['security'] ?? '') === 'reality', 'link security=reality');
check(($query['sni'] ?? '') === 'www.microsoft.com', 'link sni');
check(($query['fp'] ?? '') === 'chrome', 'link fingerprint');
check(($query['pbk'] ?? '') === $public, 'link public key');
check(($query['sid'] ?? '') === $state['clients'][0]['sid'], 'link short id');
check(($query['spx'] ?? '') === '/', 'link spiderX');
check(($query['type'] ?? '') === 'tcp', 'link type=tcp');
check(($query['headerType'] ?? '') === 'none', 'link headerType=none');
check(urldecode($parts['fragment'] ?? '') === '测试节点', 'link fragment is URL-encoded client name');

// IPv6 host formatting
$ipv6State = $state;
$ipv6State['node']['public_host'] = '2001:db8::10';
check(np_validate_state($ipv6State), 'IPv6 public host validates');
$ipv6Link = np_build_link($ipv6State, $ipv6State['clients'][0]);
check(str_contains($ipv6Link, '@[2001:db8::10]:8443?'), 'IPv6 host is bracketed in link');

// Client state matrix
$now = 1700000000;
$client = $state['clients'][0];
check(np_client_state($client, $now) === 'active', 'status active');
$client['enabled'] = false;
check(np_client_state($client, $now) === 'disabled', 'status disabled');
$client['enabled'] = true;
$client['expires_at'] = $now;
check(np_client_state($client, $now) === 'expired', 'status expired at boundary');
$client['expires_at'] = $now + 60;
$client['quota_bytes'] = 100;
$client['used_up'] = 40;
$client['used_down'] = 60;
check(np_client_state($client, $now) === 'quota', 'status quota at boundary');
$client['used_down'] = 59;
check(np_client_state($client, $now) === 'active', 'status active below quota');

// Config generation filters inactive clients
$configState = $state;
$configState['clients'][] = [
    'id' => 2, 'name' => 'disabled', 'uuid' => np_uuid(), 'sid' => 'aabbccdd', 'enabled' => false,
    'quota_bytes' => 0, 'expires_at' => null, 'used_up' => 0, 'used_down' => 0,
    'counter_up' => 0, 'counter_down' => 0, 'created_at' => time(),
];
$configState['clients'][] = [
    'id' => 3, 'name' => 'expired', 'uuid' => np_uuid(), 'sid' => '11223344', 'enabled' => true,
    'quota_bytes' => 0, 'expires_at' => time() - 10, 'used_up' => 0, 'used_down' => 0,
    'counter_up' => 0, 'counter_down' => 0, 'created_at' => time(),
];
$configState['clients'][] = [
    'id' => 4, 'name' => 'over quota', 'uuid' => np_uuid(), 'sid' => '55667788', 'enabled' => true,
    'quota_bytes' => 100, 'expires_at' => null, 'used_up' => 100, 'used_down' => 0,
    'counter_up' => 0, 'counter_down' => 0, 'created_at' => time(),
];
check(np_validate_state($configState, $error), 'multi-client state validates: ' . (string) $error);
check(np_active_client_ids($configState) === [1], 'only client #1 is active');
$xray = np_build_xray_config($configState);
$inbound = $xray['inbounds'][1];
check($inbound['protocol'] === 'vless', 'inbound protocol vless');
check($inbound['port'] === 8443, 'inbound port');
check($inbound['listen'] === '0.0.0.0', 'inbound listen');
check(count($inbound['settings']['clients']) === 1, 'inactive clients are excluded from Xray config');
check($inbound['settings']['clients'][0]['email'] === 'u1', 'client email u1 for stats');
check($inbound['settings']['clients'][0]['flow'] === 'xtls-rprx-vision', 'client flow vision');
$reality = $inbound['streamSettings']['realitySettings'];
check($reality['target'] === 'www.microsoft.com:443', 'reality target');
check($reality['serverNames'] === ['www.microsoft.com'], 'reality serverNames');
check($reality['privateKey'] === $private, 'reality private key included');
check($reality['shortIds'] === [$state['clients'][0]['sid']], 'only active short id included');
check($xray['inbounds'][0]['tag'] === 'api', 'API inbound present');
check($xray['inbounds'][0]['listen'] === '127.0.0.1', 'API inbound loopback only');
check($xray['inbounds'][0]['port'] === 10085, 'API inbound port');
check($xray['api']['tag'] === 'api', 'API tag');
$levels = (array) $xray['policy']['levels'];
check($levels['0']['statsUserUplink'] === true, 'per-user uplink stats enabled');
check($levels['0']['statsUserDownlink'] === true, 'per-user downlink stats enabled');
check(str_contains((string) json_encode($xray), '"levels":{"0":{'), 'policy levels is a JSON object keyed by level');
check($xray['routing']['domainStrategy'] === 'IPIfNonMatch', 'routing resolves domains before matching');
check($xray['routing']['rules'][0]['outboundTag'] === 'api', 'API routing rule present');
check(count($xray['routing']['rules']) === 1, 'only the API routing rule is needed');
check(count($xray['outbounds']) === 1 && $xray['outbounds'][0]['protocol'] === 'freedom', 'single freedom direct outbound');
$firewall = $xray['outbounds'][0]['settings']['firewall'];
check($firewall[0]['action'] === 'block', 'freedom firewall blocks private targets');
check(in_array('127.0.0.0/8', $firewall[0]['ip'], true), 'loopback in blocked CIDRs');
check(in_array('fc00::/7', $firewall[0]['ip'], true), 'IPv6 ULA in blocked CIDRs');
check(!in_array('1.1.1.1/32', $firewall[0]['ip'], true), 'public IP not blocked');
$json = json_encode($xray);
check(is_string($json) && str_contains($json, '"stats":{}'), 'stats serializes as an object');

// No active clients still yields a valid config and blank short id
$emptyState = $state;
$emptyState['clients'][0]['enabled'] = false;
$emptyXray = np_build_xray_config($emptyState);
check($emptyXray['inbounds'][1]['settings']['clients'] === [], 'no active clients means empty client list');
check($emptyXray['inbounds'][1]['streamSettings']['realitySettings']['shortIds'] === [''], 'fallback short id when none active');

// Client-side config used by the installer self-test
$clientConfig = np_build_client_config($state, $state['clients'][0], 18080, '127.0.0.1');
$out = $clientConfig['outbounds'][0];
check($out['protocol'] === 'vless', 'client config protocol');
check($out['settings']['address'] === '127.0.0.1', 'client config flat address');
check($out['settings']['port'] === 8443, 'client config flat port');
check($out['settings']['id'] === $state['clients'][0]['uuid'], 'client config flat id uuid');
check(!isset($out['settings']['vnext']), 'client config does not use removed vnext shape');
check($out['streamSettings']['realitySettings']['publicKey'] === $public, 'client config public key');
check($out['streamSettings']['realitySettings']['shortId'] === $state['clients'][0]['sid'], 'client config short id');
check($clientConfig['inbounds'][0]['port'] === 18080, 'client config socks port');

// Validation rejects unsafe / malformed mutations
$badCases = [
    'missing node' => static function (array $s): array { unset($s['node']); return $s; },
    'node name empty' => static function (array $s): array { $s['node']['name'] = ''; return $s; },
    'node name control char' => static function (array $s): array { $s['node']['name'] = "bad\nname"; return $s; },
    'port zero' => static function (array $s): array { $s['node']['port'] = 0; return $s; },
    'port too big' => static function (array $s): array { $s['node']['port'] = 70000; return $s; },
    'port string' => static function (array $s): array { $s['node']['port'] = '8443'; return $s; },
    'port collision' => static function (array $s): array { $s['node']['port'] = $s['node']['api_port']; return $s; },
    'panel port collision' => static function (array $s): array { $s['node']['panel_port'] = $s['node']['api_port']; return $s; },
    'unknown sni' => static function (array $s): array { $s['node']['sni_host'] = 'evil.example'; return $s; },
    'bad public host' => static function (array $s): array { $s['node']['public_host'] = 'http://example.com'; return $s; },
    'bad listen' => static function (array $s): array { $s['node']['listen'] = '1.2.3.4'; return $s; },
    'short private key' => static function (array $s): array { $s['node']['reality_private_key'] = 'abc'; return $s; },
    'bad password hash' => static function (array $s): array { $s['admin']['password_hash'] = 'x'; return $s; },
    'bad uuid' => static function (array $s): array { $s['clients'][0]['uuid'] = 'not-a-uuid'; return $s; },
    'bad sid' => static function (array $s): array { $s['clients'][0]['sid'] = 'xyz'; return $s; },
    'negative quota' => static function (array $s): array { $s['clients'][0]['quota_bytes'] = -1; return $s; },
    'negative used' => static function (array $s): array { $s['clients'][0]['used_up'] = -5; return $s; },
    'string enabled' => static function (array $s): array { $s['clients'][0]['enabled'] = 'yes'; return $s; },
];
foreach ($badCases as $label => $mutator) {
    $bad = $mutator($state);
    check(!np_validate_state($bad, $why), 'rejects invalid state: ' . $label);
}
$dupe = $state;
$dupe['clients'][] = $dupe['clients'][0];
check(!np_validate_state($dupe, $why), 'rejects duplicate client id/uuid/sid');

// Formatting and password helpers
check(np_format_bytes(0) === '0 B', 'format 0 bytes');
check(np_format_bytes(1023) === '1023 B', 'format bytes');
check(np_format_bytes(1024) === '1.00 KB', 'format KB');
check(np_format_bytes(1024 * 1024 * 1024) === '1.00 GB', 'format GB');
check(np_format_bytes(1536 * 1024 * 1024) === '1.50 GB', 'format fractional GB');
$password = np_generate_password(20);
check(strlen($password) === 20, 'generated password length');
check($password !== np_generate_password(20), 'generated passwords differ');
$hash = password_hash($password, PASSWORD_DEFAULT);
check(password_verify($password, $hash), 'password_hash round trip');
check(hash_equals(np_uuid(), np_uuid()) === false, 'uuids are random');
check(np_valid_host('example.com') && np_valid_host('203.0.113.7') && np_valid_host('2001:db8::1'), 'valid hosts accepted');
check(!np_valid_host('localhost') && !np_valid_host('bad host') && !np_valid_host('-bad.example.com'), 'invalid hosts rejected');

echo "NetPilot lib tests: {$checks} checks, {$failures} failures\n";
exit($failures === 0 ? 0 : 1);
