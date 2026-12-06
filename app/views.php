<?php

declare(strict_types=1);

function pageStart(string $title, string $page, bool $signedIn = false): void
{
    header('Content-Type: text/html; charset=UTF-8');
    ?>
<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= escape($title) ?> · 活码与短链接</title>
    <link rel="stylesheet" href="/assets/site.css">
    <?php if ($signedIn || $page === 'home'): ?><script src="/assets/admin.js" defer></script><?php endif; ?>
</head>
<body class="<?= escape($page) ?>-page">
    <header class="site-header">
        <div class="container top-bar">
            <a class="brand" href="<?= $signedIn ? '/admin/' : '/' ?>">
                <span class="brand-mark" aria-hidden="true"></span>
                <span>活码与短链接</span>
            </a>
            <?php if ($signedIn): ?>
                <form method="post" action="/admin/">
                    <?= hiddenFields('logout') ?>
                    <button class="nav-button" type="submit">退出登录</button>
                </form>
            <?php endif; ?>
        </div>
    </header>
    <?php
}

function pageEnd(): void
{
    ?>
</body>
</html>
    <?php
}

function hiddenFields(string $action, string $code = '', ?string $csrf = null): string
{
    $fields = '<input type="hidden" name="csrf" value="' . escape($csrf ?? $_SESSION['csrf']) . '">'
        . '<input type="hidden" name="action" value="' . escape($action) . '">';
    if ($code !== '') {
        $fields .= '<input type="hidden" name="code" value="' . escape($code) . '">';
    }
    return $fields;
}

function visitorMessage(int $status, string $title, string $message, string $href = '', string $label = ''): never
{
    http_response_code($status);
    pageStart($title, 'visitor');
    ?>
    <main class="narrow">
        <section class="visitor-panel">
            <h1><?= escape($title) ?></h1>
            <p><?= escape($message) ?></p>
            <?php if ($href !== ''): ?>
                <a class="button secondary" href="<?= escape($href) ?>"><?= escape($label) ?></a>
            <?php endif; ?>
        </section>
    </main>
    <?php
    pageEnd();
    exit;
}

function renderVisitor(array $link): void
{
    $target = parse_url($link['target']);
    $host = $target['host'] . (isset($target['port']) ? ':' . $target['port'] : '');
    pageStart('继续访问外部网站', 'visitor');
    ?>
    <main class="narrow">
        <section class="visitor-panel">
            <h1>继续访问外部网站</h1>
            <dl class="destination">
                <dt>目标域名</dt>
                <dd dir="ltr"><?= escape($host) ?></dd>
            </dl>
            <form method="post" action="/s/<?= escape($link['code']) ?>">
                <button class="button primary full-width" type="submit">继续访问</button>
            </form>
        </section>
    </main>
    <?php
    pageEnd();
}

function renderLogin(string $problem = '', string $username = ''): void
{
    pageStart('管理员登录', 'login');
    ?>
    <main class="narrow">
        <section class="visitor-panel">
            <h1>管理员登录</h1>
            <?php if ($problem !== ''): ?>
                <p class="error" role="alert" id="login-error"><?= escape($problem) ?></p>
            <?php endif; ?>
            <form class="login-form" method="post" action="/admin/">
                <?= hiddenFields('login') ?>
                <div class="field">
                    <label for="username">账号</label>
                    <input id="username" name="username" value="<?= escape($username) ?>" required
                        maxlength="48" autocomplete="username"
                        <?= $problem === '' ? '' : 'aria-describedby="login-error"' ?>>
                </div>
                <div class="field">
                    <label for="password">密码</label>
                    <input id="password" name="password" type="password" required
                        maxlength="72" autocomplete="current-password"
                        <?= $problem === '' ? '' : 'aria-describedby="login-error"' ?>>
                </div>
                <button class="button primary full-width" type="submit">登录</button>
            </form>
        </section>
    </main>
    <?php
    pageEnd();
}

function renderHome(
    array $site,
    ?array $link = null,
    string $submitted = '',
    string $problem = '',
    string $problemField = 'target'
): void {
    $invalidTarget = $problem !== '' && $problemField === 'target';
    $invalidPassword = $problem !== '' && $problemField === 'management_password';
    pageStart('短链接生成器', 'home');
    ?>
    <main class="container home">
        <div class="home-heading">
            <h1>短链接生成器</h1>
            <p>免登录生成，短链接初始有效期为 24 小时。</p>
        </div>
        <form class="editor" method="post" action="/">
            <input type="hidden" name="csrf" value="<?= escape($_SESSION['home_csrf']) ?>">
            <div class="editor-fields create-fields">
                <div class="field">
                    <label for="target">目标网址</label>
                    <input type="url" id="target" name="target" value="<?= escape($submitted) ?>" required
                        maxlength="4096" placeholder="https://example.com/page" autocomplete="off"
                        spellcheck="false" dir="ltr"
                        <?= $invalidTarget ? 'aria-invalid="true" aria-describedby="home-error"' : '' ?>>
                </div>
                <div class="field">
                    <label for="management-password">管理密码（选填）</label>
                    <input type="password" id="management-password" name="management_password"
                        minlength="8" maxlength="128" autocomplete="new-password" placeholder="至少 8 个字符"
                        aria-describedby="management-help<?= $invalidPassword ? ' home-error' : '' ?>"
                        <?= $invalidPassword ? 'aria-invalid="true"' : '' ?>>
                </div>
                <button class="button primary" type="submit">生成短链接</button>
            </div>
            <?php if ($problem !== ''): ?>
                <p class="error" id="home-error" role="alert"><?= escape($problem) ?></p>
            <?php endif; ?>
            <p class="validity-note management-help" id="management-help">相同管理密码共用一个列表，登录后可延长链接有效期。</p>
        </form>

        <?php if ($link !== null): ?>
            <section class="result home-result" aria-labelledby="home-result-title">
                <div class="result-heading">
                    <h2 id="home-result-title">你的短链接</h2>
                    <?php linkBadge($link); ?>
                </div>
                <?php renderShareInput(shortUrl($site, $link['code'])); ?>
                <p class="validity-note"><?php renderLinkValidity($link); ?></p>
                <p class="copy-feedback" data-copy-status aria-live="polite"></p>
            </section>
        <?php endif; ?>

        <nav class="home-login home-links" aria-label="链接管理">
            <a href="/manage/">管理我的链接</a>
            <span>需要永久链接？<a href="/admin/">登录后台</a></span>
        </nav>
    </main>
    <?php
    pageEnd();
}

function renderManagerLogin(string $problem = ''): void
{
    pageStart('管理短链接', 'manager');
    ?>
    <main class="narrow">
        <section class="visitor-panel">
            <h1>管理短链接</h1>
            <p>输入生成链接时设置的管理密码，查看同一密码下的未到期链接。</p>
            <form class="login-form" method="post" action="/manage/">
                <?= hiddenFields('login', csrf: $_SESSION['home_csrf']) ?>
                <div class="field">
                    <label for="management-password">管理密码</label>
                    <input type="password" id="management-password" name="management_password"
                        required minlength="8" maxlength="128" autocomplete="current-password"
                        <?= $problem === '' ? '' : 'aria-invalid="true" aria-describedby="manage-error"' ?>>
                    <?php if ($problem !== ''): ?>
                        <p class="error" id="manage-error" role="alert"><?= escape($problem) ?></p>
                    <?php endif; ?>
                </div>
                <button class="button primary full-width" type="submit">登录管理</button>
            </form>
        </section>
    </main>
    <?php
    pageEnd();
}

function renderManagerList(array $site, array $links, int $page, int $pageCount, int $total): void
{
    $notice = $_SESSION['manager_notice'] ?? '';
    unset($_SESSION['manager_notice']);
    pageStart('我的短链接', 'manager');
    ?>
    <main class="container dashboard">
        <div class="dashboard-heading manager-heading">
            <div>
                <h1>我的短链接</h1>
                <p>续期从链接当前的到期时间算起。</p>
            </div>
            <form method="post" action="/manage/">
                <?= hiddenFields('logout', csrf: $_SESSION['home_csrf']) ?>
                <button type="submit" class="button secondary">退出管理</button>
            </form>
        </div>
        <?php if ($notice !== ''): ?>
            <p class="notice" role="status"><?= escape($notice) ?></p>
        <?php endif; ?>
        <section class="link-list" aria-labelledby="manager-links-title">
            <div class="list-heading">
                <h2 id="manager-links-title">链接列表</h2>
                <span><?= $total ?> 条链接</span>
            </div>
            <?php if ($links === []): ?>
                <p class="empty">这个管理密码下暂时没有未到期的链接。<a href="/">去新建链接</a></p>
            <?php else: ?>
                <div class="link-list-header" aria-hidden="true"><span>链接与到期时间</span><span>状态</span><span>操作</span></div>
                <ul class="link-rows">
                    <?php foreach ($links as $link): ?>
                        <li class="link-row">
                            <div class="link-text">
                                <a href="/s/<?= escape($link['code']) ?>" target="_blank" rel="noopener" dir="ltr"><?= escape(shortUrl($site, $link['code'])) ?></a>
                                <span class="link-target" dir="ltr"><?= escape($link['target']) ?></span>
                                <span class="validity-note"><?php renderLinkValidity($link); ?></span>
                            </div>
                            <div class="link-status"><?php linkBadge($link); ?></div>
                            <div class="row-actions">
                                <form class="manager-renewal" method="post" action="/manage/">
                                    <?= hiddenFields('extend', $link['code'], $_SESSION['home_csrf']) ?>
                                    <input type="hidden" name="page" value="<?= $page ?>">
                                    <select name="days" aria-label="延长天数">
                                        <?php foreach (MANAGER_RENEWAL_DAYS as $days): ?>
                                            <option value="<?= escape($days) ?>"><?= escape($days) ?> 天</option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button class="button secondary" type="submit">延长</button>
                                </form>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php renderLinkPagination($page, $pageCount); ?>
            <?php endif; ?>
        </section>
    </main>
    <?php
    pageEnd();
}

function linkBadge(array $link): void
{
    if (linkExpired($link)) {
        ?><span class="status expired">已过期</span><?php
    } elseif ((bool) $link['enabled']) {
        ?><span class="status enabled">已启用</span><?php
    } else {
        ?><span class="status disabled">已停用</span><?php
    }
}

function renderLinkValidity(array $link): void
{
    if ($link['expires_at'] === null) {
        echo '永久有效';
        return;
    }

    $expires = (new DateTimeImmutable('@' . $link['expires_at']))->setTimezone(new DateTimeZone('Asia/Shanghai'));
    ?>到期时间 <time datetime="<?= escape($expires->format(DATE_ATOM)) ?>"><?= escape($expires->format('Y-m-d H:i:s')) ?></time><?php
}

function renderDashboard(
    array $site,
    ?array $editing,
    ?array $selected,
    array $links,
    int $page,
    int $pageCount,
    int $total,
    string $problem,
    ?string $submitted,
    string $validity
): void {
    $notice = $_SESSION['notice'] ?? '';
    unset($_SESSION['notice']);
    $target = $submitted ?? $editing['target'] ?? '';
    pageStart('短链接生成器', 'admin', signedIn: true);
    ?>
    <main class="container dashboard">
        <div class="dashboard-heading">
            <h1>短链接生成器</h1>
            <p>把外部网址变成可分享的短链接和二维码。</p>
        </div>

        <section class="editor" aria-labelledby="editor-title">
            <div class="editor-heading">
                <h2 id="editor-title"><?= $editing === null ? '新建链接' : '编辑目标网址' ?></h2>
                <?php if ($editing !== null): ?>
                    <a class="nav-button" href="/admin/?link=<?= escape($editing['code']) ?>">取消编辑</a>
                <?php endif; ?>
            </div>
            <form method="post" action="/admin/">
                <?= hiddenFields($editing === null ? 'create' : 'edit', $editing['code'] ?? '') ?>
                <div class="editor-fields<?= $editing === null ? ' create-fields' : '' ?>">
                    <div class="field">
                        <label for="target">目标网址</label>
                        <input type="url" id="target" name="target" value="<?= escape($target) ?>" required
                            maxlength="4096" placeholder="https://example.com/page" autocomplete="off"
                            spellcheck="false" dir="ltr"
                            <?= $problem === '' ? '' : 'aria-invalid="true" aria-describedby="target-error"' ?>>
                    </div>
                    <?php if ($editing === null): ?>
                        <div class="field">
                            <label for="validity">有效期</label>
                            <select id="validity" name="validity">
                                <option value="permanent"<?= $validity === 'permanent' ? ' selected' : '' ?>>永久有效</option>
                                <option value="day"<?= $validity === 'day' ? ' selected' : '' ?>>一天有效</option>
                            </select>
                        </div>
                    <?php endif; ?>
                    <button class="button primary" type="submit"><?= $editing === null ? '生成短链接' : '保存目标网址' ?></button>
                </div>
                <?php if ($problem !== ''): ?>
                    <p class="error" id="target-error" role="alert"><?= escape($problem) ?></p>
                <?php endif; ?>
            </form>
        </section>

        <?php if ($notice !== ''): ?>
            <p class="notice" role="status"><?= escape($notice) ?></p>
        <?php endif; ?>
        <?php if ($selected !== null): ?>
            <?php renderResult($site, $selected); ?>
        <?php endif; ?>

        <section class="link-list" aria-labelledby="links-title">
            <div class="list-heading">
                <h2 id="links-title">链接列表</h2>
                <span><?= $total ?> 条链接</span>
            </div>
            <?php if ($links === []): ?>
                <p class="empty">还没有短链接。填写上方的网址即可创建。</p>
            <?php else: ?>
                <?php renderLinkList($site, $links); ?>
                <?php renderLinkPagination($page, $pageCount); ?>
            <?php endif; ?>
        </section>
    </main>
    <?php
    pageEnd();
}

function renderLinkPagination(int $page, int $pageCount): void
{
    if ($pageCount <= 1) {
        return;
    }
    ?>
    <nav class="pagination" aria-label="链接列表分页">
        <?php if ($page > 1): ?><a class="button secondary" href="?page=<?= $page - 1 ?>">上一页</a><?php endif; ?>
        <span>第 <?= $page ?> / <?= $pageCount ?> 页</span>
        <?php if ($page < $pageCount): ?><a class="button secondary" href="?page=<?= $page + 1 ?>">下一页</a><?php endif; ?>
    </nav>
    <?php
}

function renderResult(array $site, array $link): void
{
    $url = shortUrl($site, $link['code']);
    $qr = '/admin/qr/' . $link['code'] . '.png';
    ?>
    <section class="result" aria-labelledby="result-title">
        <div class="result-info">
            <div class="result-heading">
                <h2 id="result-title">分享链接</h2>
                <?php linkBadge($link); ?>
            </div>
            <?php renderShareInput($url); ?>
            <p class="validity-note"><?php renderLinkValidity($link); ?></p>
            <div class="result-actions">
                <a class="button secondary" href="<?= escape('/s/' . $link['code']) ?>" target="_blank" rel="noopener">预览访问页</a>
                <a class="button secondary" href="<?= escape($qr) ?>?download=1">下载二维码</a>
            </div>
            <p class="copy-feedback" data-copy-status aria-live="polite"></p>
        </div>
        <img class="qr" src="<?= escape($qr) ?>" alt="短链接二维码" width="148" height="148">
    </section>
    <?php
}

function renderShareInput(string $url): void
{
    ?>
    <label for="share-url">短链接</label>
    <div class="share-fields">
        <input id="share-url" value="<?= escape($url) ?>" readonly dir="ltr">
        <button class="button secondary" data-copy="share-url" type="button" hidden>复制链接</button>
    </div>
    <?php
}

function renderLinkList(array $site, array $links): void
{
    ?>
    <div class="link-list-header" aria-hidden="true">
        <span>链接与目标网址</span>
        <span>状态</span>
        <span>操作</span>
    </div>
    <ul class="link-rows">
        <?php foreach ($links as $link): ?>
            <?php
            $code = $link['code'];
            $url = shortUrl($site, $code);
            $created = (new DateTimeImmutable('@' . $link['created_at']))->setTimezone(new DateTimeZone('Asia/Shanghai'));
            ?>
            <li class="link-row">
                <div class="link-text">
                    <a href="/s/<?= escape($code) ?>" target="_blank" rel="noopener" dir="ltr"><?= escape($url) ?></a>
                    <span class="link-target" dir="ltr"><?= escape($link['target']) ?></span>
                    <time datetime="<?= escape($created->format(DATE_ATOM)) ?>"><?= escape($created->format('Y-m-d H:i')) ?></time>
                    <span class="validity-note"><?php renderLinkValidity($link); ?></span>
                </div>
                <div class="link-status"><?php linkBadge($link); ?></div>
                <div class="row-actions">
                    <a class="nav-button" href="/admin/?link=<?= escape($code) ?>">分享</a>
                    <a class="nav-button" href="/admin/?edit=<?= escape($code) ?>">编辑</a>
                    <?php if (!linkExpired($link)): ?>
                        <form method="post" action="/admin/">
                            <?= hiddenFields((bool) $link['enabled'] ? 'disable' : 'enable', $code) ?>
                            <button class="nav-button" type="submit"><?= (bool) $link['enabled'] ? '停用' : '恢复' ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php
}
