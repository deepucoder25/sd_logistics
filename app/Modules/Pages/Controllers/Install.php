<?php

namespace Modules\Pages\Controllers;

use App\Controllers\Api;
use App\Libraries\ApiError;
use App\Libraries\Db;
use App\Libraries\Maintenance;
use App\Libraries\Schema;
use App\Libraries\Seeder;
use App\Libraries\Template;
use App\Libraries\Vp;

/**
 * First-time setup from a browser, for hosting with FTP only. It needs the setup key, saves the database
 * settings, and creates the first admin. Afterwards the same key can only replace a forgotten password.
 */
class Install extends Api
{
    protected array $limits = ['run' => [5, 600]];

    public function form()
    {
        $this->assertEnabled();
        $database = Vp::config('dbName') !== '' ? '' : '<h2>Database</h2>
            <p>Enter the MySQL details from your hosting panel.</p>
            <p><label>Database name<br><input name="dbName" required></label></p>
            <p><label>Database user<br><input name="dbUser" required></label></p>
            <p><label>Database password<br><input type="password" name="dbPassword" autocomplete="off"></label></p>
            <p><label>Database server<br><input name="dbHost" value="localhost"></label></p>';

        return $this->page('<h1>Set up the website</h1>
            <form method="post" enctype="multipart/form-data">
            <p><label>Install key<br><input type="password" name="key" required></label></p>' . $database . '
            <h2>Admin</h2>
            <p><label>Admin username<br><input name="username" minlength="3" autocomplete="username"></label></p>
            <p><label>Admin password (12 characters or more)<br><input type="password" name="password" minlength="12" autocomplete="new-password"></label></p>
            <p><label>Or restore a backup file instead<br><input type="file" name="backup" accept=".json"></label></p>
            <p><button>Set up</button></p></form>');
    }

    public function run()
    {
        $this->assertEnabled();
        $in = $this->input();
        $key = $in->text('key', 1, 200, clean: false);
        $username = $in->text('username', 0, 60, false);
        $password = $in->text('password', 0, 200, false, clean: false);
        $database = [
            'dbName' => (string) $in->text('dbName', 0, 100, false),
            'dbUser' => (string) $in->text('dbUser', 0, 100, false),
            'dbPassword' => (string) $in->text('dbPassword', 0, 200, false, clean: false),
            'dbHost' => (string) $in->text('dbHost', 0, 100, false) ?: 'localhost',
        ];
        $in->done();
        if (! hash_equals((string) Vp::config('installKey'), $key)) {
            throw new ApiError(403, 'Wrong install key');
        }

        if (Vp::config('dbName') !== '') {
            Schema::migrate();
        } else {
            $this->configure($database);
        }
        if (Db::instance()->get('SELECT 1 FROM admins LIMIT 1')) {
            // Already set up: the only thing left to do here is to replace a forgotten password.
            return $this->resetPassword((string) $username, (string) $password);
        }
        $file = $this->request->getFile('backup');
        if ($file && $file->isValid()) {
            Maintenance::import(json_decode(file_get_contents($file->getTempName()), true) ?: []);
        } else {
            Maintenance::checkPassword((string) $password);
            Seeder::run();
            Db::instance()->run("UPDATE services SET status = 'published'");
            Maintenance::createAdmin((string) $username, $password, 'owner');
        }

        return $this->page('<h1>Done</h1><p><a href="/admin/">Sign in to the admin panel</a>.</p>');
    }

    /** Saves the database settings and creates the tables. Nothing is kept if the database cannot be used. */
    private function configure(array $database): void
    {
        if ($database['dbName'] === '' || $database['dbUser'] === '') {
            throw new ApiError(400, 'Enter the MySQL database name, user and password from your hosting panel');
        }
        // A site set up before MySQL was required has a settings file without a database name. It is kept beside the new one.
        $file = ROOTPATH . 'config.local.php';
        $old = ROOTPATH . 'config.local.old.php';
        $settings = is_file($file) ? array_diff_key(require $file, ['dbDriver' => 1, 'databasePath' => 1]) : [];
        if (is_file($file)) {
            rename($file, $old);
        }

        try {
            Vp::save($database + $settings);
            Schema::migrate();
        } catch (\Throwable $e) {
            if (is_file($file)) {
                unlink($file);
            }
            if (is_file($old)) {
                rename($old, $file);
            }
            log_message('error', (string) $e);

            throw new ApiError(400, 'Could not use that database. Check the name, user, password and server.');
        }
    }

    private function resetPassword(string $username, string $password)
    {
        $db = Db::instance();
        $admin = $db->get('SELECT id FROM admins WHERE LOWER(username) = LOWER(?)', $username)
            ?? throw new ApiError(409, 'The website is already set up. To reset a password, enter an existing username.');
        Maintenance::checkPassword($password);
        $db->run('UPDATE admins SET password_hash = ?, failed_logins = 0, locked_until = NULL, active = 1 WHERE id = ?',
            password_hash($password, PASSWORD_DEFAULT), $admin['id']);
        $db->run('DELETE FROM sessions WHERE admin_id = ?', $admin['id']);
        $db->audit((int) $admin['id'], 'password_reset', 'admin', $admin['id']);

        return $this->page('<h1>Password changed</h1><p><a href="/admin/">Sign in to the admin panel</a>.</p>');
    }

    private function assertEnabled(): void
    {
        if (strlen((string) Vp::config('installKey')) < 16) {
            throw ApiError::notFound('Not found');
        }
    }

    private function page(string $body)
    {
        return $this->response->setContentType('text/html')->setBody('<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex">
            <meta name="viewport" content="width=device-width, initial-scale=1"><title>Setup</title>
            <body style="font:16px system-ui;max-width:26rem;margin:2rem auto;padding:0 1rem">' . Template::inFolder($body));
    }
}
