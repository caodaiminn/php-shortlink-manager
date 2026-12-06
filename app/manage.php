<?php

declare(strict_types=1);

const MANAGER_RENEWAL_DAYS = ['1', '7', '30'];

function validManagementPassword(string $password): bool
{
    return strlen($password) <= 512 && !str_contains($password, "\0")
        && mb_check_encoding($password, 'UTF-8')
        && mb_strlen($password, 'UTF-8') >= 8 && mb_strlen($password, 'UTF-8') <= 128;
}

function linkManagementKey(PDO $db, string $password): string
{
    $mask = umask(0077);
    try {
        $file = fopen(dataDirectory() . '/link-management.key', 'c+b');
    } finally {
        umask($mask);
    }
    if ($file === false) {
        throw new RuntimeException('Could not open the link management key.');
    }

    try {
        if (!flock($file, LOCK_EX)) {
            throw new RuntimeException('Could not lock the link management key.');
        }
        $secret = stream_get_contents($file);
        if ($secret === '') {
            if ($db->query('SELECT 1 FROM links WHERE management_key IS NOT NULL LIMIT 1')->fetchColumn() !== false) {
                throw new RuntimeException('The existing link management key is missing.');
            }

            $secret = random_bytes(32);
            if (fwrite($file, $secret) !== 32 || !fflush($file)) {
                throw new RuntimeException('Could not save the link management key.');
            }
        }
        if ($secret === false || strlen($secret) !== 32) {
            throw new RuntimeException('The link management key is invalid.');
        }
    } finally {
        fclose($file);
    }

    return hash_pbkdf2('sha256', $password, $secret, 600_000);
}

function managerLogin(PDO $db): void
{
    $password = field($_POST, 'management_password');
    if (!validManagementPassword($password)) {
        http_response_code(422);
        renderManagerLogin('管理密码需要 8–128 个字符。');
        return;
    }

    $address = 'manage:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    if (!allowLoginAttempt($db, $address)) {
        header('Retry-After: 900');
        http_response_code(429);
        renderManagerLogin('尝试次数过多，请稍后再试。');
        return;
    }

    $key = linkManagementKey($db, $password);
    $query = $db->prepare('SELECT 1 FROM links WHERE management_key = ? AND expires_at > ? LIMIT 1');
    $query->execute([$key, time()]);
    if ($query->fetchColumn() === false) {
        http_response_code(401);
        renderManagerLogin('该管理密码下没有可管理的链接，请核对密码。');
        return;
    }

    session_regenerate_id(true);
    $_SESSION['home_csrf'] = bin2hex(random_bytes(32));
    $_SESSION['manager_key'] = $key;
    unset($_SESSION['manager_notice']);
    redirect('/manage/');
}

function handleManager(PDO $db, array $site, string $method): void
{
    startPublicSession($site);
    $key = field($_SESSION, 'manager_key');

    if ($method === 'POST') {
        checkPublicCsrf('/manage/', '返回管理页');
        $action = field($_POST, 'action');
        if ($action === 'login') {
            managerLogin($db);
            return;
        }
        if ($key === '') {
            redirect('/manage/');
        }
        if ($action === 'logout') {
            unset($_SESSION['manager_key'], $_SESSION['manager_notice']);
            session_regenerate_id(true);
            $_SESSION['home_csrf'] = bin2hex(random_bytes(32));
            redirect('/manage/');
        }
        if ($action === 'extend') {
            $days = array_key_exists('days', $_POST) ? field($_POST, 'days') : MANAGER_RENEWAL_DAYS[0];
            if (!in_array($days, MANAGER_RENEWAL_DAYS, true)) {
                visitorMessage(422, '续期时长无效', '请选择 1 天、7 天或 30 天。', '/manage/', '返回管理页');
            }

            $query = $db->prepare("UPDATE links SET expires_at = expires_at + ?
                WHERE code = ? AND management_key = ? AND expires_at > CAST(strftime('%s', 'now') AS INTEGER)");
            $query->execute([(int) $days * LINK_VALIDITY_DAY, field($_POST, 'code'), $key]);
            if ($query->rowCount() !== 1) {
                visitorMessage(404, '链接不可续期', '请在管理列表中选择尚未到期的链接。', '/manage/', '返回管理页');
            }

            $_SESSION['manager_notice'] = '已延长 ' . $days . ' 天。';
            redirect('/manage/?page=' . max(1, (int) field($_POST, 'page')));
        }

        visitorMessage(400, '操作无效', '请从管理页重新操作。', '/manage/', '返回管理页');
    }

    if ($key === '') {
        renderManagerLogin();
        return;
    }

    $now = time();
    $size = 20;
    $count = $db->prepare('SELECT COUNT(*) FROM links WHERE management_key = ? AND expires_at > ?');
    $count->execute([$key, $now]);
    $total = (int) $count->fetchColumn();
    $pageCount = max(1, (int) ceil($total / $size));
    $page = min($pageCount, max(1, (int) field($_GET, 'page')));
    $query = $db->prepare('SELECT code, target, enabled, expires_at FROM links
        WHERE management_key = ? AND expires_at > ? ORDER BY created_at DESC, code DESC LIMIT ? OFFSET ?');
    $query->execute([$key, $now, $size, ($page - 1) * $size]);
    renderManagerList($site, $query->fetchAll(PDO::FETCH_ASSOC), $page, $pageCount, $total);
}
