<?php
declare(strict_types=1);

date_default_timezone_set('UTC');

function database(): PDO
{
    $dir = getenv('DATA_DIR') ?: dirname(__DIR__) . '/var';
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Cannot create data directory.');
    }
    $db = new PDO('sqlite:' . $dir . '/subscriptions.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 5000');
    $db->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY, name TEXT UNIQUE COLLATE NOCASE NOT NULL,
            hash TEXT NOT NULL, role TEXT NOT NULL CHECK(role IN ('member','manager'))
        );
        CREATE TABLE IF NOT EXISTS subscriptions (
            id INTEGER PRIMARY KEY, owner INTEGER NOT NULL REFERENCES users,
            product TEXT NOT NULL, reason TEXT NOT NULL, cents INTEGER NOT NULL CHECK(cents > 0),
            currency TEXT NOT NULL, cycle TEXT NOT NULL, due TEXT,
            state TEXT NOT NULL DEFAULT 'Pending', version INTEGER NOT NULL DEFAULT 0
        );
        CREATE TABLE IF NOT EXISTS charges (
            id INTEGER PRIMARY KEY, subscription INTEGER NOT NULL REFERENCES subscriptions,
            cents INTEGER NOT NULL, booked TEXT DEFAULT CURRENT_TIMESTAMP, settled TEXT
        );
        CREATE TABLE IF NOT EXISTS history (
            id INTEGER PRIMARY KEY, subscription INTEGER NOT NULL REFERENCES subscriptions,
            actor INTEGER NOT NULL REFERENCES users, action TEXT NOT NULL,
            note TEXT NOT NULL, created TEXT DEFAULT CURRENT_TIMESTAMP
        );
        CREATE INDEX IF NOT EXISTS charge_lookup ON charges(subscription);
        CREATE INDEX IF NOT EXISTS history_lookup ON history(subscription);
        SQL);
    return $db;
}

function query(PDO $db, string $sql, array $params = []): PDOStatement
{
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function field(array $data, string $key, int $max, bool $required = true): string
{
    $value = $data[$key] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')
        || mb_strlen($value) > $max || preg_match('/[\x00-\x1F\x7F]/', $value)
        || ($required && trim($value) === '')) {
        throw new DomainException("Check the $key field (maximum $max characters).");
    }
    return trim($value);
}

function amount(string $price): int
{
    if (!preg_match('/^([0-9]{1,7})(?:\.([0-9]{1,2}))?$/D', $price, $parts)) {
        throw new DomainException('Use a price such as 19.95, up to 9999999.99.');
    }
    $cents = (int)$parts[1] * 100 + (int)str_pad($parts[2] ?? '', 2, '0');
    if ($cents < 1) {
        throw new DomainException('The amount must be positive.');
    }
    return $cents;
}

function options(array $item, array $user): array
{
    $own = $item['owner'] === $user['id'];
    $allowed = $own && $item['state'] === 'Pending' ? ['Withdraw'] : [];
    if ($user['role'] !== 'manager' || $own) {
        return $allowed;
    }
    return match ($item['state']) {
        'Pending' => ['Approve', 'Decline'],
        'Approved' => ['Purchase', 'Cancel'],
        'Active' => ['Renew', 'Cancel'],
        default => [],
    };
}

function recordChange(PDO $db, array $user, array $data): int
{
    $db->exec('BEGIN IMMEDIATE');
    try {
        $id = applyChange($db, $user, $data);
        $db->exec('COMMIT');
        return $id;
    } catch (Throwable $error) {
        $db->exec('ROLLBACK');
        throw $error;
    }
}

function applyChange(PDO $db, array $user, array $data): int
{
    $action = field($data, 'action', 16);
    $note = field($data, 'note', 240, $action === 'Decline');
    if ($action === 'Request') {
        $currency = field($data, 'currency', 3);
        $cycle = field($data, 'cycle', 7);
        if (!in_array($currency, ['USD','EUR','GBP','CAD','AUD'], true)
            || !in_array($cycle, ['Monthly','Annual'], true)) {
            throw new DomainException('Select a supported currency and billing cycle.');
        }
        query($db, 'INSERT INTO subscriptions(owner, product, reason, cents, currency, cycle)
                    VALUES(?,?,?,?,?,?)', [$user['id'], field($data, 'product', 80),
            field($data, 'reason', 240), amount(field($data, 'price', 10)), $currency, $cycle]);
        $id = (int)$db->lastInsertId();
    } else {
        $id = filter_var($data['id'] ?? '', FILTER_VALIDATE_INT);
        $item = query($db, 'SELECT * FROM subscriptions WHERE id=?', [$id])->fetch();
        if (!$item || ($data['version'] ?? null) !== (string)$item['version']) {
            throw new DomainException('Record unavailable or changed. Reload and try again.');
        }
        $due = $item['due'];
        $state = $item['state'];
        if ($action === 'Settle') {
            if ($user['role'] !== 'manager' || $item['owner'] === $user['id']) {
                throw new DomainException('A different manager must settle this charge.');
            }
            $charge = field($data, 'charge', 18);
            if (!ctype_digit($charge) || query($db, 'UPDATE charges SET settled=CURRENT_TIMESTAMP
                WHERE id=? AND subscription=? AND settled IS NULL', [$charge, $id])->rowCount() !== 1) {
                throw new DomainException('Charge unavailable or already settled.');
            }
            $note = "Charge #$charge. " . $note;
        } else {
            if (!in_array($action, options($item, $user), true)) {
                throw new DomainException('This action is not available.');
            }
            $state = match ($action) {
                'Approve' => 'Approved', 'Decline' => 'Declined',
                'Withdraw' => 'Withdrawn', 'Cancel' => 'Canceled',
                'Purchase', 'Renew' => 'Active',
            };
            if ($state === 'Active') {
                $due = field($data, 'due', 10);
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $due);
                if (!$date || $date->format('Y-m-d') !== $due || $due <= max(date('Y-m-d'), $item['due'] ?? '')) {
                    throw new DomainException('Choose a valid future date after the previous renewal date.');
                }
                query($db, 'INSERT INTO charges(subscription,cents) VALUES(?,?)', [$id, $item['cents']]);
                $note = 'Charge #' . $db->lastInsertId() . ". Next renewal $due. " . $note;
            }
        }
        query($db, 'UPDATE subscriptions SET state=?, due=?, version=version+1 WHERE id=?',
            [$state, $due, $id]);
    }
    query($db, 'INSERT INTO history(subscription,actor,action,note) VALUES(?,?,?,?)',
        [$id, $user['id'], $action, $note]);
    return $id;
}

function overview(PDO $db, array $user): array
{
    $filter = $user['role'] === 'manager' ? '' : 'WHERE s.owner=?';
    return query($db, "SELECT s.*, u.name,
        COALESCE((SELECT SUM(cents) FROM charges WHERE subscription=s.id AND settled IS NULL),0) AS outstanding
        FROM subscriptions s JOIN users u ON u.id=s.owner $filter
        ORDER BY CASE s.state WHEN 'Pending' THEN 0 WHEN 'Approved' THEN 1 WHEN 'Active' THEN 2 ELSE 3 END,
        s.due, s.id DESC", $filter ? [$user['id']] : [])->fetchAll();
}
