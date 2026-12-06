<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

$path = explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0];
if (in_array($path, ['/assets/site.css', '/assets/admin.js'], true)) {
    return false;
}

require __DIR__ . '/../public/index.php';
