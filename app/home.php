<?php

declare(strict_types=1);

function startPublicSession(array $site): void
{
    startSiteSession('TZPublic', '/', $site['origin']);
    $_SESSION['home_csrf'] ??= bin2hex(random_bytes(32));
}

function checkPublicCsrf(string $returnPath, string $returnLabel): void
{
    if (!hash_equals($_SESSION['home_csrf'], field($_POST, 'csrf'))) {
        visitorMessage(403, '页面已过期', '请重新打开页面后提交。', $returnPath, $returnLabel);
    }
}

function handleHome(PDO $db, array $site, string $method): void
{
    startPublicSession($site);
    if ($method === 'POST') {
        checkPublicCsrf('/', '返回首页');

        $submitted = field($_POST, 'target');
        $target = externalTarget($submitted, $site['origin']);
        if ($target === null) {
            http_response_code(422);
            renderHome($site, submitted: $submitted, problem: '请输入以 http:// 或 https:// 开头的有效外部网址。');
            return;
        }

        $password = field($_POST, 'management_password');
        if ($password !== '' && !validManagementPassword($password)) {
            http_response_code(422);
            renderHome($site, submitted: $submitted, problem: '管理密码需要 8–128 个字符。', problemField: 'management_password');
            return;
        }

        $managementKey = $password === '' ? null : linkManagementKey($db, $password);
        $code = createLink($db, $target, validForDay: true, managementKey: $managementKey);
        $recentlyCreated = $_SESSION['home_links'] ?? [];
        $recentlyCreated[$code] = true;
        $_SESSION['home_links'] = array_slice($recentlyCreated, -20, null, true);
        redirect('/?link=' . $code);
    }

    $code = field($_GET, 'link');
    $link = isset($_SESSION['home_links'][$code]) ? findLink($db, $code) : null;
    renderHome($site, $link);
}
