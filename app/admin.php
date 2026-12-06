<?php

declare(strict_types=1);

use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

function adminSession(array $site): void
{
    startSiteSession('TZAdmin', '/admin', $site['origin']);

    if (isset($_SESSION['last_seen']) && $_SESSION['last_seen'] < time() - 1800) {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    if (isset($_SESSION['last_seen'])) {
        $_SESSION['last_seen'] = time();
    }
}

function checkCsrf(): void
{
    if (!hash_equals($_SESSION['csrf'], field($_POST, 'csrf'))) {
        visitorMessage(403, '页面已过期', '请回到原页面刷新后重试。', '/admin/', '返回后台');
    }
}

function adminLogin(PDO $db, array $site): never
{
    checkCsrf();
    $username = field($_POST, 'username');
    $password = field($_POST, 'password');
    $address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    if (!allowLoginAttempt($db, $address)) {
        header('Retry-After: 900');
        http_response_code(429);
        renderLogin('尝试次数过多，请稍后再试。', $username);
        exit;
    }

    if (strlen($password) > 72 || !password_verify($password, $site['password_hash']) || $username !== $site['username']) {
        http_response_code(401);
        renderLogin('账号或密码有误，请核对后重试。', $username);
        exit;
    }

    $db->prepare('DELETE FROM login_attempts WHERE address = ?')->execute([$address]);
    session_regenerate_id(true);
    $_SESSION = ['last_seen' => time(), 'csrf' => bin2hex(random_bytes(32))];
    redirect('/admin/');
}

function adminLogout(): never
{
    $_SESSION = [];
    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 3600,
        'path' => $cookie['path'],
        'secure' => $cookie['secure'],
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_destroy();
    redirect('/admin/');
}

function adminQr(PDO $db, array $site, string $code): never
{
    if (findLink($db, $code) === null) {
        visitorMessage(404, '链接不存在', '请核对短链接后重试。', '/admin/', '返回后台');
    }

    require_once PROJECT_DIR . '/vendor/autoload.php';
    $options = new QROptions([
        'outputInterface' => QRGdImagePNG::class,
        'outputBase64' => false,
        'scale' => 12,
        'quietzoneSize' => 4,
        'eccLevel' => 'M',
        'imageTransparent' => false,
    ]);
    $png = (new QRCode($options))->render(shortUrl($site, $code));
    $disposition = field($_GET, 'download') === '1' ? 'attachment' : 'inline';
    header('Content-Type: image/png');
    header('Content-Disposition: ' . $disposition . '; filename="shortlink-' . $code . '.png"');
    header('Content-Length: ' . strlen($png));
    echo $png;
    exit;
}

function dashboard(
    PDO $db,
    array $site,
    string $problem = '',
    ?string $submitted = null,
    string $submittedCode = '',
    string $validity = 'permanent'
): void {
    $editCode = $submitted === null ? field($_GET, 'edit') : $submittedCode;
    $resultCode = $submitted === null ? field($_GET, 'link') : '';
    $editing = $editCode === '' ? null : findLink($db, $editCode);
    $selected = $resultCode === '' ? null : findLink($db, $resultCode);
    if (($editCode !== '' && $editing === null) || ($resultCode !== '' && $selected === null)) {
        visitorMessage(404, '链接不存在', '请从后台列表重新打开。', '/admin/', '返回后台');
    }

    $size = 20;
    $total = (int) $db->query('SELECT COUNT(*) FROM links')->fetchColumn();
    $pageCount = max(1, (int) ceil($total / $size));
    $page = min($pageCount, max(1, (int) field($_GET, 'page')));
    $query = $db->prepare('SELECT code, target, enabled, created_at, expires_at FROM links
        ORDER BY created_at DESC, code DESC LIMIT ? OFFSET ?');
    $query->bindValue(1, $size, PDO::PARAM_INT);
    $query->bindValue(2, ($page - 1) * $size, PDO::PARAM_INT);
    $query->execute();
    $links = $query->fetchAll(PDO::FETCH_ASSOC);
    renderDashboard($site, $editing, $selected, $links, $page, $pageCount, $total, $problem, $submitted, $validity);
}

function handleAdmin(PDO $db, array $site, string $path, string $method): void
{
    header("Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; object-src 'none'; form-action 'self'");
    adminSession($site);
    $qr = preg_match('#^/admin/qr/(' . SHORT_CODE . ')\.png$#D', $path, $match) === 1;
    if ($qr) {
        respondForMethods($method, 'GET', 'HEAD');
        if (!isset($_SESSION['last_seen'])) {
            redirect('/admin/');
        }
        session_write_close();
        adminQr($db, $site, $match[1]);
    }

    respondForMethods($method, 'GET', 'HEAD', 'POST');
    $action = field($_POST, 'action');
    if (!isset($_SESSION['last_seen'])) {
        if ($method === 'POST' && $action === 'login') {
            adminLogin($db, $site);
        }
        if ($method === 'POST') {
            redirect('/admin/');
        }
        renderLogin();
        return;
    }

    if ($method !== 'POST') {
        dashboard($db, $site);
        return;
    }

    checkCsrf();
    if ($action === 'logout') {
        adminLogout();
    }

    $code = field($_POST, 'code');
    if (in_array($action, ['edit', 'enable', 'disable'], true)) {
        $link = findLink($db, $code);
        if ($link === null) {
            visitorMessage(404, '链接不存在', '请从后台列表重新打开。', '/admin/', '返回后台');
        }
        if ($action === 'enable' && linkExpired($link)) {
            visitorMessage(410, '链接已过期', '请新建链接后再分享。', '/admin/', '返回后台');
        }
    }

    if ($action === 'create' || $action === 'edit') {
        $validity = array_key_exists('validity', $_POST) ? field($_POST, 'validity') : 'permanent';
        if ($action === 'create' && !in_array($validity, ['permanent', 'day'], true)) {
            visitorMessage(422, '有效期无效', '请选择永久有效或一天有效。', '/admin/', '返回后台');
        }
        $submitted = field($_POST, 'target');
        $target = externalTarget($submitted, $site['origin']);
        if ($target === null) {
            http_response_code(422);
            dashboard($db, $site, '请输入以 http:// 或 https:// 开头的有效外部网址。', $submitted, $action === 'edit' ? $code : '', $validity);
            return;
        }
        if ($action === 'create') {
            $code = createLink($db, $target, $validity === 'day');
        } else {
            $db->prepare('UPDATE links SET target = ? WHERE code = ?')->execute([$target, $code]);
        }
        $_SESSION['notice'] = $action === 'create' ? '短链接已生成。' : '目标网址已更新。';
        redirect('/admin/?link=' . $code);
    }

    if ($action === 'enable' || $action === 'disable') {
        $db->prepare('UPDATE links SET enabled = ? WHERE code = ?')
            ->execute([$action === 'enable' ? 1 : 0, $code]);
        $_SESSION['notice'] = $action === 'enable' ? '链接已恢复。' : '链接已停用。';
        redirect('/admin/?link=' . $code);
    }

    visitorMessage(400, '操作无效', '请从后台重新操作。', '/admin/', '返回后台');
}
