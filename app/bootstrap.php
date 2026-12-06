<?php

declare(strict_types=1);

const PROJECT_DIR = __DIR__ . '/..';
const SHORT_CODE = '[A-Za-z0-9]{8}';
const LINK_VALIDITY_DAY = 86400;
const LINK_SCHEMA_VERSION = 3;

function dataDirectory(): string
{
    $custom = getenv('SHORTLINK_DATA_DIR');
    return $custom === false || $custom === '' ? PROJECT_DIR . '/var' : $custom;
}

function database(bool $create = false): PDO
{
    if (!extension_loaded('pdo_sqlite')) {
        throw new RuntimeException('PHP extension pdo_sqlite is required.');
    }

    $directory = dataDirectory();
    if ($create && !is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create the private data directory.');
    }

    $path = $directory . '/shortlink.sqlite';
    if (!$create && !is_file($path)) {
        throw new RuntimeException('Site has not been initialized.');
    }

    $db = new PDO('sqlite:' . $path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec('PRAGMA busy_timeout = 5000');

    if ($create) {
        return $db;
    }
    if ((int) $db->query('PRAGMA user_version')->fetchColumn() < LINK_SCHEMA_VERSION) {
        $db->exec('BEGIN IMMEDIATE');
        try {
            migrateLinks($db);
            $db->exec('COMMIT');
        } catch (Throwable $error) {
            $db->exec('ROLLBACK');
            throw $error;
        }
    }

    purgeExpiredDailyLinks($db);
    return $db;
}

function migrateLinks(PDO $db): void
{
    $version = (int) $db->query('PRAGMA user_version')->fetchColumn();
    if ($version < 1) {
        $db->exec('ALTER TABLE links ADD COLUMN expires_at INTEGER');
    }
    if ($version < 2) {
        $db->exec('CREATE INDEX IF NOT EXISTS links_by_expiration ON links (expires_at) WHERE expires_at IS NOT NULL');
    }
    if ($version < 3) {
        $db->exec('ALTER TABLE links ADD COLUMN management_key TEXT');
        $db->exec('CREATE INDEX links_by_management ON links (management_key, created_at DESC, code DESC)
            WHERE management_key IS NOT NULL');
        $db->exec('PRAGMA user_version = ' . LINK_SCHEMA_VERSION);
    }
}

function purgeExpiredDailyLinks(PDO $db): void
{
    $condition = 'expires_at <= ? AND (expires_at = created_at + ? OR management_key IS NOT NULL)';
    $arguments = [time(), LINK_VALIDITY_DAY];
    $check = $db->prepare('SELECT 1 FROM links WHERE ' . $condition . ' LIMIT 1');
    $check->execute($arguments);
    $hasExpired = $check->fetchColumn() !== false;
    $check->closeCursor();
    if ($hasExpired) {
        $db->prepare('DELETE FROM links WHERE ' . $condition)->execute($arguments);
    }
}

function siteSettings(PDO $db): array
{
    $site = $db->query('SELECT origin, username, password_hash FROM site WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
    if ($site === false) {
        throw new RuntimeException('Site has not been initialized.');
    }

    return $site;
}

function startSiteSession(string $name, string $path, string $origin): void
{
    session_name($name);
    session_cache_limiter('');
    session_start([
        'cookie_path' => $path,
        'cookie_secure' => strtolower((string) parse_url($origin, PHP_URL_SCHEME)) === 'https',
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
        'use_only_cookies' => true,
    ]);
}

function allowLoginAttempt(PDO $db, string $address): bool
{
    $now = time();
    $db->prepare('DELETE FROM login_attempts WHERE expires_at <= ?')->execute([$now]);
    $query = $db->prepare('INSERT INTO login_attempts (address, attempts, expires_at) VALUES (?, 1, ?)
        ON CONFLICT(address) DO UPDATE SET attempts = MIN(login_attempts.attempts + 1, 9) RETURNING attempts');
    $query->execute([$address, $now + 900]);
    $allowed = (int) $query->fetchColumn() <= 8;
    $query->closeCursor();
    return $allowed;
}

function field(array $values, string $key): string
{
    return is_string($values[$key] ?? null) ? $values[$key] : '';
}

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function urlParts(string $url): ?array
{
    if ($url === '' || strlen($url) > 4096 || str_contains($url, '\\')
        || preg_match('/[\x00-\x20\x7f]|%(?![0-9a-f]{2})/i', $url)
        || filter_var($url, FILTER_VALIDATE_URL) === false) {
        return null;
    }

    $parts = parse_url($url);
    if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
        || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
        || (isset($parts['port']) && $parts['port'] < 1)) {
        return null;
    }

    return $parts;
}

function siteOrigin(string $value): ?string
{
    $parts = urlParts($value);
    if ($parts === null || !in_array($parts['path'] ?? '', ['', '/'], true)
        || isset($parts['query']) || isset($parts['fragment'])) {
        return null;
    }

    return rtrim($value, '/');
}

function externalTarget(string $value, string $origin): ?string
{
    $value = trim($value, ' ');
    $parts = urlParts($value);
    if ($parts === null) {
        return null;
    }

    $ownHost = strtolower(rtrim((string) parse_url($origin, PHP_URL_HOST), '.'));
    return strtolower(rtrim($parts['host'], '.')) === $ownHost ? null : $value;
}

function findLink(PDO $db, string $code): ?array
{
    $query = $db->prepare('SELECT code, target, enabled, created_at, expires_at FROM links WHERE code = ?');
    $query->execute([$code]);
    $link = $query->fetch(PDO::FETCH_ASSOC);
    return $link === false ? null : $link;
}

function linkExpired(array $link): bool
{
    return $link['expires_at'] !== null && (int) $link['expires_at'] <= time();
}

function createLink(PDO $db, string $target, bool $validForDay = false, ?string $managementKey = null): string
{
    $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
    $createdAt = time();
    $expiresAt = $validForDay || $managementKey !== null ? $createdAt + LINK_VALIDITY_DAY : null;
    $insert = $db->prepare('INSERT INTO links (code, target, created_at, expires_at, management_key) VALUES (?, ?, ?, ?, ?)
        ON CONFLICT(code) DO NOTHING');
    for ($attempt = 0; $attempt < 8; $attempt++) {
        $code = '';
        for ($position = 0; $position < 8; $position++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $insert->execute([$code, $target, $createdAt, $expiresAt, $managementKey]);
        if ($insert->rowCount() === 1) {
            return $code;
        }
    }

    throw new RuntimeException('Repeated short code collision.');
}

function shortUrl(array $site, string $code): string
{
    return $site['origin'] . '/s/' . $code;
}

function redirect(string $destination, int $status = 303): never
{
    header('Location: ' . $destination, true, $status);
    exit;
}

function respondForMethods(string $method, string ...$allowed): void
{
    if (!in_array($method, $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        visitorMessage(405, '无法打开页面', '请通过浏览器打开这个页面。');
    }
}
