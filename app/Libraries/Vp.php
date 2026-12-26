<?php

namespace App\Libraries;

/** Settings (defaults, then config.local.php, then environment variables) and small shared helpers. */
final class Vp
{
    private static ?array $config = null;

    private const ENV = [
        'DB_PORT' => 'dbPort', 'DB_HOST' => 'dbHost', 'DB_NAME' => 'dbName',
        'DB_USER' => 'dbUser', 'DB_PASSWORD' => 'dbPassword', 'UPLOAD_DIR' => 'uploadDir', 'BACKUP_DIR' => 'backupDir',
        'SITE_URL' => 'siteUrl', 'CORS_ORIGINS' => 'corsOrigins', 'SESSION_HOURS' => 'sessionHours',
        'INTERNAL_API_KEY' => 'internalKey', 'RATE_LIMIT_SCALE' => 'rateLimitScale', 'INSTALL_KEY' => 'installKey',
        'APP_PRODUCTION' => 'production', 'RATE_LIMIT_DIR' => 'limitsDir',
        'SMTP_HOST' => 'smtpHost', 'SMTP_PORT' => 'smtpPort', 'SMTP_USER' => 'smtpUser', 'SMTP_PASSWORD' => 'smtpPassword', 'MAIL_TO' => 'mailTo',
    ];

    public static function config(string $key): mixed
    {
        if (self::$config === null) {
            $release = defined('SITE_RELEASE');
            $config = [
                // On your computer: XAMPP's MySQL. A live site gets its own details from the setup page.
                'dbHost' => $release ? 'localhost' : '127.0.0.1', 'dbPort' => 3306, 'dbName' => $release ? '' : 'sd_logistics',
                'dbUser' => $release ? '' : 'root', 'dbPassword' => '',
                // On a live site uploads sit in the web folder, so the web server can send them itself.
                'uploadDir' => $release ? FCPATH . 'api/v1/media/file' : 'storage/uploads',
                'backupDir' => 'backups', 'templatesDir' => 'templates', 'contentDir' => 'content',
                'siteUrl' => '', 'corsOrigins' => 'http://localhost:4321,http://127.0.0.1:4321', 'sessionHours' => 8,
                'internalKey' => '', 'rateLimitScale' => 1, 'installKey' => '', 'production' => $release,
                'limitsDir' => WRITEPATH . 'cache/limits', 'maxImageMb' => 8, 'maxVideoMb' => 50, 'clientIpHeader' => '',
                // Mail goes only to mailTo. Without a host or mailTo none is sent.
                'smtpHost' => '', 'smtpPort' => 465, 'smtpUser' => '', 'smtpPassword' => '', 'mailTo' => '',
            ];
            // The build puts the setup key here, so no file has to be edited on the server.
            if (is_file(ROOTPATH . 'install-key.php')) {
                $config['installKey'] = require ROOTPATH . 'install-key.php';
            }
            // The mailbox for enquiries. The build copies this file to the release.
            if (is_file(ROOTPATH . 'mailsetup.php')) {
                $config = array_merge($config, require ROOTPATH . 'mailsetup.php');
            }
            $file = ROOTPATH . 'config.local.php';
            if (is_file($file)) {
                $config = array_merge($config, require $file);
            }
            foreach (self::ENV as $env => $name) {
                $value = getenv($env);
                if ($value !== false && $value !== '') {
                    $config[$name] = $value;
                }
            }
            self::$config = $config;
        }

        return self::$config[$key];
    }

    /** Writes config.local.php during first-time setup, and uses it for the rest of this request. */
    public static function save(array $settings): void
    {
        $text = "<?php\n\n// Written by the setup page. Keep this file private.\nreturn " . var_export($settings, true) . ";\n";
        if (@file_put_contents(ROOTPATH . 'config.local.php', $text) === false) {
            throw new ApiError(500, 'Could not save the settings. Make the folder "' . basename(ROOTPATH) . '" writable (755 or 775) and try again.');
        }
        self::config('dbName');
        self::$config = array_merge(self::$config, $settings);
    }

    /** A folder setting, with relative paths measured from the application folder. */
    public static function path(string $key): string
    {
        $path = (string) self::config($key);

        $path = preg_match('#^([a-zA-Z]:|/|\\\\)#', $path) ? $path : ROOTPATH . $path;

        // CodeIgniter only recognises a full database path written with this system's separator.
        return str_replace('/', DIRECTORY_SEPARATOR, $path);
    }

    public static function now(int $offsetSeconds = 0): string
    {
        $date = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return $date->modify(sprintf('%+d seconds', $offsetSeconds))->format('Y-m-d\TH:i:s.v\Z');
    }

    public static function indiaToday(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
    }

    /** No 0/O, 1/I/L or U, so IDs can be read out over the phone. */
    public static function randomCode(int $length): string
    {
        $alphabet = '23456789ABCDEFGHJKMNPQRSTVWXYZ';
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $out;
    }

    public static function token(int $bytes): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0F) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    /** Indian mobile or landline-with-STD numbers, stored as 10 digits. */
    public static function phone(string $input): ?string
    {
        if (! preg_match('/^\+?[\d\s()-]+$/', $input)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $input);
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return preg_match('/^[1-9]\d{9}$/', $digits) && ! preg_match('/^(\d)\1{9}$/', $digits) ? $digits : null;
    }

    public static function slugify(string $value): string
    {
        $value = \Normalizer::normalize(mb_strtolower($value), \Normalizer::FORM_KD) ?: '';

        return substr(trim(preg_replace('/[^a-z0-9]+/', '-', $value), '-'), 0, 90);
    }

    public static function csvCell(mixed $value): string
    {
        $s = (string) ($value ?? '');
        // Stop spreadsheet apps from treating customer input as a formula.
        if (preg_match('/^[=+\-@\t\r]/', $s)) {
            $s = "'" . $s;
        }

        return '"' . str_replace('"', '""', $s) . '"';
    }

    /** @return array{0:int,1:int,2:int} page, limit, offset */
    public static function paging(array $query): array
    {
        $page = max(1, (int) ($query['page'] ?? 1));
        $limit = min(100, max(1, (int) (($query['limit'] ?? 0) ?: 20)));

        return [$page, $limit, ($page - 1) * $limit];
    }
}
