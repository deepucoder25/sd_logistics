<?php

namespace Modules\Auth\Controllers;

use App\Controllers\Api;
use App\Libraries\ApiError;
use App\Libraries\Maintenance;
use App\Libraries\Vp;

class Auth extends Api
{
    protected array $actionRoles = ['me' => [], 'logout' => [], 'account' => []];
    protected array $limits = ['login' => [8, 900], 'account' => [8, 900]];

    public function login()
    {
        $in = $this->input();
        $username = $in->text('username', 1, 60, clean: false);
        $password = $in->text('password', 1, 200, clean: false);
        $in->done();

        $db = $this->db();
        $admin = $db->get('SELECT * FROM admins WHERE LOWER(username) = LOWER(?) AND active = 1', $username);
        $locked = $admin && $admin['locked_until'] > Vp::now();
        // Unknown names get the same amount of work, so the reply time does not give them away.
        $ok = $admin ? password_verify($password, $admin['password_hash']) : ! password_hash($password, PASSWORD_DEFAULT);
        if (! $admin || $locked || ! $ok) {
            if ($admin && ! $locked) {
                $failed = $admin['failed_logins'] + 1;
                $db->run(
                    'UPDATE admins SET failed_logins = ?, locked_until = ? WHERE id = ?',
                    $failed >= 5 ? 0 : $failed,
                    $failed >= 5 ? Vp::now(900) : null,
                    $admin['id'],
                );
                $db->audit((int) $admin['id'], 'login_failed', 'admin', $admin['id']);
            }

            throw new ApiError(401, 'Wrong username or password, or the account is temporarily locked');
        }

        $token = Vp::token(32);
        $csrf = Vp::token(24);
        $seconds = (int) Vp::config('sessionHours') * 3600;
        $db->tx(static function () use ($db, $admin, $token, $csrf, $seconds): void {
            $db->run('UPDATE admins SET failed_logins = 0, locked_until = NULL WHERE id = ?', $admin['id']);
            $db->run('DELETE FROM sessions WHERE expires_at < ?', Vp::now());
            $db->run(
                'INSERT INTO sessions (token_hash, admin_id, csrf_token, expires_at, last_seen_at) VALUES (?,?,?,?,?)',
                hash('sha256', $token), $admin['id'], $csrf, Vp::now($seconds), Vp::now(),
            );
            $db->audit((int) $admin['id'], 'login', 'admin', $admin['id']);
        });
        $this->cookie($token, time() + $seconds);
        $this->status = 200;

        return ['username' => $admin['username'], 'role' => $admin['role'], 'csrfToken' => $csrf];
    }

    public function me()
    {
        return ['username' => $this->admin['username'], 'role' => $this->admin['role'], 'csrfToken' => $this->admin['csrf']];
    }

    /** The signed-in admin changes their own username or password. The current password is always needed. */
    public function account()
    {
        $in = $this->input();
        $current = $in->text('currentPassword', 1, 200, clean: false);
        $username = $in->match('username', '/^[A-Za-z0-9_.@-]{2,60}$/', true,
            'Username needs 2 to 60 letters, numbers or . _ - @', 60);
        $password = (string) $in->text('newPassword', 0, 200, false, clean: false);
        $in->done();

        $db = $this->db();
        $admin = $db->get('SELECT * FROM admins WHERE id = ?', $this->admin['id']);
        if (! password_verify($current, $admin['password_hash'])) {
            throw new ApiError(400, 'The current password is not correct');
        }
        if ($db->get('SELECT 1 FROM admins WHERE LOWER(username) = LOWER(?) AND id <> ?', $username, $admin['id'])) {
            throw new ApiError(409, 'That username is already in use');
        }
        if ($password !== '') {
            Maintenance::checkPassword($password);
        }
        $db->tx(function () use ($db, $admin, $username, $password): void {
            $db->run('UPDATE admins SET username = ?, password_hash = ? WHERE id = ?', $username,
                $password === '' ? $admin['password_hash'] : password_hash($password, PASSWORD_DEFAULT), $admin['id']);
            // Anyone signed in elsewhere with the old details is signed out.
            $db->run('DELETE FROM sessions WHERE admin_id = ? AND token_hash <> ?', $admin['id'], $this->admin['tokenHash']);
            $db->audit((int) $admin['id'], 'account_changed', 'admin', $admin['id']);
        });
        $this->status = 200;

        return ['username' => $username, 'role' => $admin['role'], 'csrfToken' => $this->admin['csrf']];
    }

    public function logout()
    {
        $this->db()->run('DELETE FROM sessions WHERE token_hash = ?', $this->admin['tokenHash']);
        $this->cookie('', 1);

        return null;
    }

    private function cookie(string $value, int $expires): void
    {
        setcookie(self::COOKIE, $value, [
            'expires' => $expires, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict',
            'secure' => $this->request->isSecure() || filter_var(Vp::config('production'), FILTER_VALIDATE_BOOL),
        ]);
    }
}
