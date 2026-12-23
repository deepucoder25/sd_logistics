<?php

// Front controller. Sends the built website files and hands everything else to CodeIgniter.
// The same file is used on the live site, where the application sits in "site-app" or "../site-app".

(static function (): void {
    $app = dirname(__DIR__);
    foreach ([dirname(__DIR__) . '/site-app', __DIR__ . '/site-app'] as $candidate) {
        if (is_file($candidate . '/app/Config/Paths.php')) {
            $app = $candidate;
            define('SITE_RELEASE', true);
            break;
        }
    }
    define('SITE_APP', $app);
    // The folder of the domain the site sits in, such as "/mysite". Empty at the top of a domain.
    define('SITE_BASE', is_file($app . '/base.php') ? require $app . '/base.php' : '');
})();

if (version_compare(PHP_VERSION, '8.2', '<')) {
    http_response_code(503);
    exit('This website needs PHP 8.2 or newer. This server has ' . PHP_VERSION . '.');
}

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = rawurldecode((string) parse_url($uri, PHP_URL_PATH));
if (SITE_BASE !== '' && ($path === SITE_BASE || str_starts_with($path, SITE_BASE . '/'))) {
    $path = substr($path, strlen(SITE_BASE)) ?: '';
}
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$isApi = str_starts_with($path, '/api/') || str_starts_with($path, '/index.php/api/');

header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: DENY');
header('Cross-Origin-Opener-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header($isApi
    ? "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'"
    : "Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data: blob:; object-src 'none'; frame-src https://www.youtube-nocookie.com https://maps.google.com https://www.google.com; base-uri 'self'; "
        . "form-action 'self'; frame-ancestors 'none'");

// Website files. A live server usually sends these itself; this covers "/" and local testing.
if (! $isApi && ($method === 'GET' || $method === 'HEAD')) {
    // One address per page: add the trailing slash to page URLs.
    if (! str_ends_with($path, '/') && ! preg_match('/\.[a-z0-9]+$/i', $path) && ! str_starts_with($path, '//')) {
        $query = $_SERVER['QUERY_STRING'] ?? '';
        header('Location: ' . (string) parse_url($uri, PHP_URL_PATH) . '/' . ($query === '' ? '' : '?' . $query), true, 301);
        exit;
    }
    $types = ['html' => 'text/html; charset=utf-8', 'css' => 'text/css', 'js' => 'text/javascript', 'json' => 'application/json',
        'txt' => 'text/plain; charset=utf-8', 'xml' => 'application/xml', 'webp' => 'image/webp', 'png' => 'image/png',
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon',
        'woff2' => 'font/woff2', 'woff' => 'font/woff', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'pdf' => 'application/pdf'];
    $file = realpath(__DIR__ . $path . (str_ends_with($path, '/') ? 'index.html' : ''));
    $root = realpath(__DIR__) . DIRECTORY_SEPARATOR;
    $type = $file ? ($types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? null) : null;
    // Only known kinds of file, inside the web folder and outside the application folder.
    if ($type && is_file($file) && str_starts_with($file, $root) && ! str_starts_with($file, $root . 'site-app' . DIRECTORY_SEPARATOR)) {
        header('Content-Type: ' . $type);
        header('Cache-Control: ' . (str_starts_with($path, '/_astro/') || str_starts_with($path, '/api/')
            ? 'public, max-age=31536000, immutable'
            : (str_starts_with($type, 'text/html') ? 'public, max-age=0, must-revalidate' : 'public, max-age=86400')));
        // Text files go out gzipped when the browser accepts it: the home page shrinks to about a fifth.
        $text = preg_match('~^(text/|application/(json|xml)|image/svg)~', $type) === 1;
        header('Vary: Accept-Encoding');
        if ($text && function_exists('gzencode') && str_contains((string) ($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''), 'gzip')) {
            $body = gzencode((string) file_get_contents($file), 6);
            header('Content-Encoding: gzip');
            header('Content-Length: ' . strlen($body));
            if ($method === 'GET') {
                echo $body;
            }
            exit;
        }
        header('Content-Length: ' . filesize($file));
        if ($method === 'GET') {
            readfile($file);
        }
        exit;
    }
}

// Another local address (the Astro dev server) may call the API.
if ($isApi && isset($_SERVER['HTTP_ORIGIN'])) {
    $configured = getenv('CORS_ORIGINS') ?: (is_file(SITE_APP . '/config.local.php')
        ? ((require SITE_APP . '/config.local.php')['corsOrigins'] ?? null) : null)
        ?? (defined('SITE_RELEASE') ? '' : 'http://localhost:4321,http://127.0.0.1:4321');
    if (in_array($_SERVER['HTTP_ORIGIN'], array_map('trim', explode(',', $configured)), true)) {
        header('Access-Control-Allow-Origin: ' . $_SERVER['HTTP_ORIGIN']);
        header('Access-Control-Allow-Credentials: true');
        header('Vary: Origin');
        if ($method === 'OPTIONS') {
            header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE');
            header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
            http_response_code(204);
            exit;
        }
    }
}

// PHP's built-in server reports the requested path as the script, which confuses routing.
if (PHP_SAPI === 'cli-server' || SITE_BASE !== '') {
    $_SERVER['SCRIPT_NAME'] = SITE_BASE . '/index.php';
    $_SERVER['SCRIPT_FILENAME'] = __FILE__;
    unset($_SERVER['PATH_INFO']);
}

define('FCPATH', __DIR__ . DIRECTORY_SEPARATOR);
if (getcwd() . DIRECTORY_SEPARATOR !== FCPATH) {
    chdir(FCPATH);
}

require SITE_APP . '/app/Config/Paths.php';
$paths = new Config\Paths();
require $paths->systemDirectory . '/Boot.php';

exit(CodeIgniter\Boot::bootWeb($paths));
