<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/store.php';

ini_set('display_errors', '0');
ini_set('session.use_strict_mode', '1');
session_name('subscription_session');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict',
    'secure' => getenv('HTTPS_ONLY') === '1']);
session_start();
header("Content-Security-Policy: default-src 'self'; script-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

function h(mixed $text): string
{
    return htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(int $id = 0): never
{
    header('Location: /' . ($id ? '?id=' . $id : ''), true, 303);
    exit;
}

function token(): string
{
    return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">';
}

function hiddenFields(array $item): string
{
    return token() . '<input type="hidden" name="id" value="' . (int)$item['id']
        . '"><input type="hidden" name="version" value="' . (int)$item['version'] . '">';
}

function money(int $value): string
{
    return number_format($value / 100, 2, '.', '');
}

function download(array $items): never
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="subscriptions.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID','Product','Owner','Status','Currency','Price','Cycle','Next renewal','Unsettled'], ',', '"', '');
    foreach ($items as $row) {
        $product = $row['product'];
        if (preg_match('/^[\s\p{Z}]*[=+@-]/u', $product)) {
            $product = "'" . $product;
        }
        fputcsv($out, [$row['id'], $product, $row['name'], $row['state'], $row['currency'],
            money($row['cents']), $row['cycle'], $row['state'] === 'Active' ? $row['due'] : '',
            money($row['outstanding'])], ',', '"', '');
    }
    exit;
}

$db = database();
if (time() - ($_SESSION['seen'] ?? time()) > 1800) {
    $_SESSION = [];
    session_regenerate_id(true);
}
$_SESSION['seen'] = time();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$user = query($db, 'SELECT id,name,role FROM users WHERE id=?', [$_SESSION['uid'] ?? 0])->fetch();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        http_response_code(403);
        exit('Session changed. Reload the page.');
    }
    try {
        if (!$user) {
            $login = query($db, 'SELECT * FROM users WHERE name=?', [field($_POST, 'name', 40)])->fetch();
            $password = $_POST['password'] ?? null;
            if (!$login || !is_string($password) || strlen($password) > 72 || !password_verify($password, $login['hash'])) {
                usleep(300000);
                throw new DomainException('Check your username and password.');
            }
            session_regenerate_id(true);
            $_SESSION = ['uid' => $login['id']];
            redirect();
        }
        if (($_POST['action'] ?? '') === 'Logout') {
            $_SESSION = [];
            session_destroy();
            redirect();
        }
        $id = recordChange($db, $user, $_POST);
        $_SESSION['notice'] = 'Changes saved.';
        redirect($id);
    } catch (DomainException $invalid) {
        http_response_code(422);
        $error = $invalid->getMessage();
    }
}
$notice = $_SESSION['notice'] ?? '';
unset($_SESSION['notice']);
$items = $user ? overview($db, $user) : [];
if ($user && isset($_GET['export'])) {
    download($items);
}
$today = date('Y-m-d');
$cutoff = date('Y-m-d', strtotime('+30 days'));
$filter = is_string($_GET['filter'] ?? null) ? $_GET['filter'] : '';
$current = null;
$totals = [];
$counts = ['All' => count($items), 'Pending' => 0, 'Approved' => 0, 'Active' => 0, 'Due' => 0, 'Unsettled' => 0];
$visible = [];
foreach ($items as $item) {
    if ((string)$item['id'] === ($_GET['id'] ?? '')) {
        $current = $item;
    }
    $active = $item['state'] === 'Active';
    $soon = $active && $item['due'] <= $cutoff;
    $counts['Due'] += (int)$soon;
    $counts['Unsettled'] += (int)($item['outstanding'] > 0);
    if (isset($counts[$item['state']])) {
        $counts[$item['state']]++;
    }
    if ($active) {
        $key = $item['currency'];
        $totals[$key] = ($totals[$key] ?? 0) + $item['cents'] * ($item['cycle'] === 'Monthly' ? 12 : 1);
    }
    if (!$filter || $filter === 'All' || $filter === $item['state'] || ($filter === 'Due' && $soon)
        || ($filter === 'Unsettled' && $item['outstanding'])) {
        $visible[] = $item;
    }
}
if ($user && isset($_GET['id']) && !$current) {
    http_response_code(404);
    exit('Record not found.');
}
require dirname(__DIR__) . '/src/page.php';
