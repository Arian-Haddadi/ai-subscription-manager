<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/store.php';

[, $name, $role] = array_pad($argv, 3, '');
if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{1,39}$/D', $name)
    || !in_array($role, ['member','manager'], true)) {
    exit("Usage: php bin/user.php USERNAME member|manager\n");
}
if (PHP_OS_FAMILY === 'Windows' || !stream_isatty(STDIN)) {
    fwrite(STDERR, "Use an interactive Linux terminal or docker exec -it.\n");
    exit(1);
}
fwrite(STDERR, 'New password (12-72 bytes): ');
system('stty -echo', $status);
if ($status !== 0) {
    exit(1);
}
try {
    $password = rtrim((string)fgets(STDIN), "\r\n");
} finally {
    system('stty echo');
    fwrite(STDERR, "\n");
}
if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
    fwrite(STDERR, "Invalid password length or character.\n");
    exit(1);
}
$stmt = query(database(), 'INSERT INTO users(name,hash,role) VALUES(?,?,?) ON CONFLICT(name) DO NOTHING',
    [$name, password_hash($password, PASSWORD_DEFAULT), $role]);
if (!$stmt->rowCount()) {
    fwrite(STDERR, "Username already exists.\n");
    exit(1);
}
echo "User created.\n";
