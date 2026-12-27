<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/store.php';

function check(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException("Failed: $label");
    }
    echo "PASS $label\n";
}

function client(): CurlHandle
{
    $client = curl_init();
    curl_setopt_array($client, [CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 5, CURLOPT_PROXY => '']);
    return $client;
}

function http(CurlHandle $client, string $path, int $expected = 200, array $fields = []): string
{
    curl_setopt($client, CURLOPT_URL, 'http://127.0.0.1:18921/' . $path);
    if ($fields) {
        curl_setopt($client, CURLOPT_POSTFIELDS, http_build_query($fields));
    } else {
        curl_setopt($client, CURLOPT_HTTPGET, true);
    }
    $page = curl_exec($client);
    $status = curl_getinfo($client, CURLINFO_RESPONSE_CODE);
    if ($status !== $expected || $page === false) {
        throw new RuntimeException("$path expected $expected, got $status");
    }
    return $page;
}

function post(CurlHandle $client, array $data, int $code = 303): string
{
    $page = http($client, '');
    if (!preg_match('/name="csrf" value="([^"]+)"/', $page, $match)) {
        throw new RuntimeException('Missing token');
    }
    return http($client, '', $code, $data + ['csrf' => $match[1]]);
}

$dir = sys_get_temp_dir() . '/subscription-test-' . bin2hex(random_bytes(8));
putenv("DATA_DIR=$dir");
$db = database();
$password = bin2hex(random_bytes(16));
$server = null;
try {
    foreach (['alex' => 'member', 'sam' => 'member', 'lee' => 'manager'] as $name => $role) {
        query($db, 'INSERT INTO users(name,hash,role) VALUES(?,?,?)',
            [$name, password_hash($password, PASSWORD_DEFAULT), $role]);
    }
    $server = proc_open([PHP_BINARY,'-S','127.0.0.1:18921','-t',dirname(__DIR__) . '/public'],
        [1 => ['file', "$dir/test.log", 'a'], 2 => ['file', "$dir/test.log", 'a']], $pipes);
    for ($i = 0; $i < 60; $i++) {
        usleep(50000);
        if (!proc_get_status($server)['running']) {
            throw new RuntimeException('Test server could not start');
        }
        $socket = @fsockopen('127.0.0.1', 18921);
        if ($socket) {
            fclose($socket);
            break;
        }
    }
    $a = client();
    $b = client();
    $m = client();
    check(str_contains(http($a, '?export=csv'), 'Sign in'), 'anonymous access');
    http($a, '', 403, ['action' => 'Request']);
    post($a, ['name' => 'alex', 'password' => 'incorrect'], 422);
    foreach ([[$a,'alex'],[$b,'sam'],[$m,'lee']] as [$client,$name]) {
        post($client, ['name' => $name, 'password' => $password]);
    }
    check(str_contains(http($m, ''), 'Team subscriptions'), 'login and CSRF');
    $request = ['action'=>'Request','product'=>'=Example <b>','reason'=>'Research',
        'cycle'=>'Monthly','price'=>'12.35','currency'=>'USD'];
    post($a, ['price'=>'-5'] + $request, 422);
    post($a, $request);
    check(str_contains(http($a, '?id=1'), '&lt;b&gt;'), 'escaped product and valid amount');
    http($b, '?id=1', 404);
    $approve = ['action'=>'Approve','id'=>1,'version'=>0];
    post($b, $approve, 422);
    post($a, $approve, 422);
    check(!str_contains(http($b, '?export=csv'), 'Example'), 'member isolation');
    check(str_contains(http($m, '?export=csv'), "'=Example"), 'CSV text protection');
    post($m, $approve);
    post($m, $approve, 422);
    $purchase = ['action'=>'Purchase','id'=>1,'version'=>1,'due'=>date('Y-m-d', strtotime('+10 days'))];
    post($m, ['due'=>'2020-02-31'] + $purchase, 422);
    post($m, $purchase);
    post($m, $purchase, 422);
    check(str_contains(http($a, '?filter=Due'), 'USD 148.20'), 'annualized cost and renewal window');
    check((int)$db->query('SELECT COUNT(*) FROM charges')->fetchColumn() === 1, 'no duplicate charge');
    $renew = ['action'=>'Renew','version'=>2] + $purchase;
    post($m, $renew, 422);
    post($m, ['due'=>date('Y-m-d', strtotime('+45 days'))] + $renew);
    check(str_contains(http($a, ''), 'Unsettled 24.70'), 'renewal ledger');
    $settle = ['action'=>'Settle','charge'=>1,'id'=>1,'version'=>3];
    post($a, $settle, 422);
    post($m, $settle);
    post($m, ['version'=>4] + $settle, 422);
    check(str_contains(http($a, ''), 'Unsettled 12.35'), 'settlement once only');
    post($m, ['action'=>'Cancel','id'=>1,'version'=>4]);
    check(str_contains(http($a, '?id=1'), 'Canceled'), 'cancel retains history');
    post($m, $request);
    post($m, ['id'=>2] + $approve, 422);
    post($m, ['action'=>'Withdraw','id'=>2,'version'=>0]);
    check(str_contains(http($m, '?id=2'), 'Withdrawn'), 'manager self-approval blocked');
    post($b, $request);
    post($m, ['action'=>'Decline','id'=>3,'version'=>0,'note'=>'Duplicate plan']);
    check(str_contains(http($b, '?id=3'), 'Duplicate plan'), 'decline reason');
    post($a, ['action'=>'Logout']);
    check(str_contains(http($a, ''), 'Sign in'), 'sign out');
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    unset($db);
    foreach (glob("$dir/*") as $file) {
        unlink($file);
    }
    rmdir($dir);
}
