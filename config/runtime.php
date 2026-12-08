<?php
function appRuntimeConfig(): array {
    static $settings;
    if ($settings !== null) return $settings;
    $external = getenv('APP_CONFIG_FILE');
    if ($external !== false && $external !== '') {
        $path = realpath($external);
        $root = realpath(($_SERVER['DOCUMENT_ROOT'] ?? '') ?: dirname(__DIR__));
        $normalize = static fn (string $value): string => strtolower(str_replace('\\', '/', $value));
        if ($path === false || !is_file($path) || $root === false
            || str_starts_with($normalize($path), rtrim($normalize($root), '/').'/')) {
            http_response_code(500);
            error_log('Application config file is unavailable or within the document root.');
            exit('The service is temporarily unavailable. Please try again later.');
        }
        return $settings = require $path;
    }
    $legacy = __DIR__.'/private/hosting.php';
    return $settings = is_file($legacy) ? require $legacy : [];
}
