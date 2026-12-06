<?php

declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$origin = siteOrigin($argv[1] ?? '');
$username = $argv[2] ?? 'admin';
if ($argc < 2 || $argc > 3 || $origin === null || !preg_match('/^[a-zA-Z0-9_.-]{1,48}$/D', $username)) {
    fwrite(STDERR, "Usage: php bin/setup.php https://your-short-domain.example [username]\nSupply the password on stdin.\n");
    exit(2);
}

$password = rtrim((string) fgets(STDIN, 512), "\r\n");
if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
    fwrite(STDERR, "Use a password between 12 and 72 bytes.\n");
    exit(2);
}

try {
    umask(0077);
    $db = database(create: true);
    $db->beginTransaction();
    $db->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS site (
            id INTEGER PRIMARY KEY CHECK (id = 1),
            origin TEXT NOT NULL,
            username TEXT NOT NULL,
            password_hash TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS links (
            code TEXT PRIMARY KEY NOT NULL,
            target TEXT NOT NULL,
            enabled INTEGER NOT NULL DEFAULT 1 CHECK (enabled IN (0, 1)),
            created_at INTEGER NOT NULL
        );
        CREATE INDEX IF NOT EXISTS links_by_created ON links (created_at DESC, code DESC);
        CREATE TABLE IF NOT EXISTS login_attempts (
            address TEXT PRIMARY KEY NOT NULL,
            attempts INTEGER NOT NULL,
            expires_at INTEGER NOT NULL
        );
        SQL);
    migrateLinks($db);

    $query = $db->prepare('INSERT INTO site (id, origin, username, password_hash) VALUES (1, ?, ?, ?)
        ON CONFLICT(id) DO NOTHING');
    $query->execute([$origin, $username, password_hash($password, PASSWORD_DEFAULT)]);
    $created = $query->rowCount() === 1;
    $db->commit();

    if (!$created) {
        fwrite(STDERR, "This site already has an administrator and a short link origin.\n");
        exit(1);
    }

    fwrite(STDOUT, "Initialized. Admin URL: {$origin}/admin/\n");
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
