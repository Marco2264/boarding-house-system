<?php
const PASSWORD_COST = 12;
const LOGIN_DUMMY_HASH = '$2y$12$R.Rnb17CF4yBbbCJWeAmyeXIpxZxkQ7O9kVwya5LwqPGycEsD263G';

ini_set('display_errors', '0');
ini_set('log_errors', '1');

function appPasswordHash(string $password): string {
    if (strlen($password) > 72 || str_contains($password, "\0")) {
        throw new RuntimeException('Use a password of up to 72 bytes without null characters.');
    }
    return password_hash($password, PASSWORD_BCRYPT, ['cost'=>PASSWORD_COST]);
}

function securityIp(): string {
    // Apache can normalize REMOTE_ADDR for trusted proxies via mod_remoteip.
    $address = inet_pton($_SERVER['REMOTE_ADDR'] ?? '');
    if ($address === false) return '0.0.0.0';
    if (strlen($address) === 16 && substr($address, 0, 12) === "\0\0\0\0\0\0\0\0\0\0\xff\xff") {
        $address = substr($address, 12);
    }
    return inet_ntop($address);
}

function securityUserAgent(): string {
    return preg_replace('/[^\x20-\x7e]/', '?', substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 512));
}

function securityEvent(string $event, array $details=[]): void {
    error_log('Security '.json_encode($details + [
        'event'=>$event, 'at'=>gmdate(DATE_ATOM), 'ip'=>securityIp(), 'user_agent'=>securityUserAgent(),
    ], JSON_INVALID_UTF8_SUBSTITUTE));
}

function startSecureSession(): void {
    if (session_status() !== PHP_SESSION_NONE) return;
    $https = !empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off';
    $local = in_array(securityIp(), ['127.0.0.1', '::1'], true)
        && preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?$/iD', $_SERVER['HTTP_HOST'] ?? '');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    session_set_cookie_params(['lifetime'=>0, 'httponly'=>true, 'samesite'=>'Strict', 'secure'=>$https || !$local]);
    session_start();
}

function loginStyleNonce(): string {
    static $nonce;
    return $nonce ??= base64_encode(random_bytes(24));
}

function sendLoginSecurityHeaders(): void {
    $nonce = loginStyleNonce();
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self' 'nonce-$nonce'; font-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'; object-src 'none'");
    header('X-Frame-Options: DENY');
    header('Cache-Control: no-store');
}
