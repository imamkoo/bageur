<?php

/**
 * Shim endpoint deploy — memuat handler dari LUAR docroot.
 */

declare(strict_types=1);

$handler = __DIR__.'/../storage/cpanel-deploy/cpanel-deploy-handler.php';

if (! is_file($handler)) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Deploy handler belum terpasang\n";
    exit;
}

require $handler;
