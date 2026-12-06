<?php

declare(strict_types=1);

ini_set('display_errors', '0');

require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/views.php';
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/home.php';
require __DIR__ . '/../app/manage.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; object-src 'none'");

$path = explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($path === '/' || $path === '/manage/') {
        respondForMethods($method, 'GET', 'HEAD', 'POST');
        header("Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; object-src 'none'; form-action 'self'");
        $db = database();
        $site = siteSettings($db);
        if ($path === '/') {
            handleHome($db, $site, $method);
        } else {
            handleManager($db, $site, $method);
        }
        exit;
    }

    if ($path === '/admin' || $path === '/manage') {
        respondForMethods($method, 'GET', 'HEAD');
        redirect($path . '/', 308);
    }

    if ($path === '/admin/' || preg_match('#^/admin/qr/' . SHORT_CODE . '\.png$#D', $path) === 1) {
        $db = database();
        handleAdmin($db, siteSettings($db), $path, $method);
        exit;
    }

    if (preg_match('#^/s/(' . SHORT_CODE . ')$#D', $path, $match) === 1) {
        respondForMethods($method, 'GET', 'HEAD', 'POST');
        $link = findLink(database(), $match[1]);
        if ($link === null) {
            visitorMessage(404, '链接不存在', '请向分享者索取正确的链接。');
        }
        if (linkExpired($link)) {
            visitorMessage(410, '链接已过期', '请向分享者索取新的链接。');
        }
        if (!(bool) $link['enabled']) {
            visitorMessage(410, '链接已停用', '请向分享者确认新的访问方式。');
        }
        if ($method === 'POST') {
            redirect($link['target']);
        }
        renderVisitor($link);
        exit;
    }

    visitorMessage(404, '页面不存在', '请核对地址后重试。');
} catch (Throwable $error) {
    error_log($error->getMessage());
    visitorMessage(503, '服务暂不可用', '请稍后重试，或联系站点管理员。');
}
