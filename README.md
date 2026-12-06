# PHP 活码与短链接

首页可以免登录生成并复制短链接，初始有效期为 24 小时。生成时可选填管理密码，在 `/manage/` 输入同一个密码，就能查看用该密码生成的全部未到期链接。续期可选 1 天、7 天或 30 天，默认 1 天，从当前到期时间算起。知道同一个管理密码的人共用同一列表。需要永久有效时可登录后台生成，后台也提供 PNG 二维码下载和链接管理。访客打开短链接或扫码后，会看到目标域名，点击「继续访问」后跳转。续期也会沿用原短码。

后台创建时可以选择永久有效或一天有效，默认永久有效。生成结果和管理列表显示到期时间（北京时间）。站点处理请求时会直接删除已到期的一天链接和已续期链接，访问原短链接或扫描原二维码会提示「链接不存在」。编辑目标网址和停用恢复都不会延长有效期。

如果启用了管理密码，备份或迁移时同时保留 SQLite 数据库和同目录下的 `link-management.key`，后者作为私有密钥存放。

## 在本机启动

在项目目录运行以下命令。首次启动时为账号 **admin** 设置密码，访问地址为 [http://127.0.0.1:8787/admin/](http://127.0.0.1:8787/admin/)。

~~~powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\bin\start-local.ps1
~~~

脚本默认使用本机 phpStudy 的 PHP 8.2，监听本机回环地址。可通过 `-PhpPath` 更换 PHP 路径或用 `-Port` 选择空闲端口。密码需要 12–72 个 UTF-8 字节。本机预览数据保存在 `var/local-端口/shortlink.sqlite`。

如果从源码重新安装依赖，用已启用 `openssl`、`pdo_sqlite`、`gd` 和 `mbstring` 的 PHP 8.2 或更高版本运行 `composer install --no-dev`。Composer 根据 `composer.lock` 安装二维码库。

## 在 phpStudy 配置站点

1. 备份目标虚拟主机配置。参照 `deploy/apache-vhost.conf` 或 `deploy/nginx-vhost.conf` 配置站点，站点根目录使用项目下的 `public/`。Apache 启用 `mod_rewrite` 和 `mod_fcgid`。Nginx 在 `location /` 中加载 `public/nginx.htaccess`，将 `/admin/` 和短链接路由交给 PHP。本机 `www.tz.cn` 的 FastCGI 地址是 `127.0.0.1:9004`。
2. 在站点实际使用的 PHP 配置中启用 `pdo_sqlite`、`gd` 和 `mbstring`。本机 `www.tz.cn` 使用 `D:\phpstudy_pro\Extensions\php\php8.2.9nts\php.ini`。修改前先备份 PHP 配置，再重启该 PHP 版本的 FastCGI 进程。
3. 对外使用前配置正式域名和 HTTPS。使用正式地址初始化 SQLite 和管理员。下面以 `https://www.tz.cn` 为例，仅在该域名已配置 HTTPS 时使用。

~~~powershell
$php = 'D:\phpstudy_pro\Extensions\php\php8.2.9nts\php.exe'
$secret = Read-Host '管理员密码' -AsSecureString
$pointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secret)
try {
    $OutputEncoding = [Text.UTF8Encoding]::new($false)
    [Runtime.InteropServices.Marshal]::PtrToStringBSTR($pointer) |
        & $php -d extension=pdo_sqlite .\bin\setup.php 'https://www.tz.cn' admin
} finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($pointer)
    $secret.Dispose()
}
~~~

4. 让站点 PHP 进程对 `var/` 有读写权限。打开正式地址的 `/admin/`，新建一条测试链接，检查扫码、手动跳转及改址。用浏览器访问 `/var/shortlink.sqlite` 和 `/composer.lock`，均应返回 404。

正式数据默认保存在 `var/shortlink.sqlite`。短链域名随初始化写入数据库，生成链接时统一使用这个地址。备份时停止站点的写入，再把 SQLite 文件复制到私有备份目录。恢复或搬迁时保留原短链域名和完整数据库，原二维码才能继续访问。
