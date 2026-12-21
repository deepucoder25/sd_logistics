<?php
// Upload to the website folder, open it once in the browser, note the result, then delete it.
header('Content-Type: text/plain');
echo 'PHP ', PHP_VERSION, version_compare(PHP_VERSION, '8.2', '>=') ? ' (good)' : ' (TOO OLD: 8.2 or newer is needed)', "\n";
echo 'Web server: ', $_SERVER['SERVER_SOFTWARE'] ?? 'unknown', "\n";
foreach (['intl', 'mbstring', 'gd', 'mysqli', 'sqlite3', 'exif'] as $name) {
    echo $name, ': ', extension_loaded($name) ? 'yes' : 'no', "\n";
}
echo 'WebP images: ', function_exists('imagewebp') ? 'yes' : 'no', "\n";
echo 'Largest upload: ', ini_get('upload_max_filesize'), ', largest form: ', ini_get('post_max_size'), "\n";
echo 'Folder writable: ', is_writable(__DIR__) ? 'yes' : 'no', "\n";
