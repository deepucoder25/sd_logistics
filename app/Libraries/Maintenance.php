<?php

namespace App\Libraries;

/** Admin accounts, backup and restore. Shared by the command line and the installer. */
final class Maintenance
{
    public static function createAdmin(string $username, string $password, string $role): void
    {
        if (! preg_match('/^[\w.@-]{2,60}$/', $username)) {
            throw new ApiError(400, 'Username needs 2 to 60 letters, digits, dots, hyphens or underscores');
        }
        self::checkPassword($password);
        if (! in_array($role, ['owner', 'operations', 'editor'], true)) {
            throw new ApiError(400, 'Role must be owner, operations or editor');
        }
        Db::instance()->insert('admins', ['username' => $username, 'role' => $role, 'created_at' => Vp::now(),
            'password_hash' => password_hash($password, PASSWORD_DEFAULT)]);
    }

    public static function checkPassword(string $password): void
    {
        if (strlen($password) < 12) {
            throw new ApiError(400, 'The password needs at least 12 characters');
        }
    }

    /** Every table except sign-in sessions, as plain data. */
    public static function export(): array
    {
        $tables = [];
        foreach (array_diff(Schema::TABLES, ['sessions']) as $table) {
            $tables[$table] = Db::instance()->all("SELECT * FROM {$table}");
        }

        return ['app' => 'website', 'createdAt' => Vp::now(), 'tables' => $tables];
    }

    /** Replaces all data with the contents of a backup. */
    public static function import(array $backup): void
    {
        if (($backup['app'] ?? '') !== 'website' || ! is_array($backup['tables'] ?? null)) {
            throw new ApiError(400, 'That is not a backup file of this website');
        }
        $db = Db::instance();
        $db->tx(static function () use ($db, $backup): void {
            foreach (array_reverse(Schema::TABLES) as $table) {
                $db->run("DELETE FROM {$table}");
            }
            foreach (Schema::TABLES as $table) {
                foreach ($backup['tables'][$table] ?? [] as $row) {
                    foreach (array_keys($row) as $column) {
                        if (! preg_match('/^[a-z_]+$/', $column)) {
                            throw new ApiError(400, 'The backup file is damaged');
                        }
                    }
                    $db->insert($table, $row);
                }
            }
        });
    }
}
