<?php

namespace App\Libraries;

/** Creates the MySQL tables. An existing database is upgraded instead. */
final class Schema
{
    /** Listed so that each table comes after the tables it refers to. Add a new table here and to schema.sql. */
    public const TABLES = ['states', 'cities', 'services', 'pages', 'page_sections', 'page_faqs', 'admins',
        'sessions', 'audit_logs', 'bookings', 'booking_notes', 'media', 'blog_categories',
        'blogs', 'reviews', 'redirects', 'settings'];

    /** For the command line on your computer. On hosting the database is made in the hosting panel. */
    public static function createDatabase(): void
    {
        $name = (string) Vp::config('dbName');
        if (! preg_match('/^\w[\w-]{0,63}$/', $name)) {
            throw new ApiError(400, 'Set DB_NAME in .env');
        }
        try {
            $mysql = new \mysqli(Vp::config('dbHost'), Vp::config('dbUser'), Vp::config('dbPassword'), '', (int) Vp::config('dbPort'));
        } catch (\mysqli_sql_exception $e) {
            throw new ApiError(500, 'Cannot reach MySQL. Start it in the XAMPP control panel and check the DB_ lines in .env. ' . $e->getMessage());
        }
        try {
            $mysql->select_db($name);
        } catch (\mysqli_sql_exception) {
            $mysql->query("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        }
        $mysql->close();
    }

    public static function migrate(): bool
    {
        $db = Db::instance();
        if ($db->raw->tableExists('bookings', false)) {
            return self::upgrade();
        }
        foreach (self::statements() as $statement) {
            $db->raw->query($statement);
        }

        return true;
    }

    /** The statements in schema.sql. */
    private static function statements(): array
    {
        $sql = file_get_contents(ROOTPATH . 'app/Database/schema.sql');
        $sql = preg_replace('/^--.*$/m', '', $sql);

        return array_filter(array_map('trim', explode(';', $sql)));
    }

    /**
     * Adds columns that older databases do not have yet. When you add a column to schema.sql later,
     * list it here too, so a site that is already live gets it: 'table' => ['column' => 'TYPE'].
     */
    private const ADDED_COLUMNS = ['pages' => ['city_id' => 'INTEGER']];

    private static function upgrade(): bool
    {
        $db = Db::instance();
        $changed = false;
        // Tables added after the site went live are created from schema.sql.
        foreach (self::statements() as $statement) {
            if (preg_match('/^CREATE TABLE (\w+)/', $statement, $m) && ! $db->raw->tableExists($m[1], false)) {
                $db->raw->query($statement);
                $changed = true;
            }
        }
        foreach (self::ADDED_COLUMNS as $table => $columns) {
            $have = $db->raw->getFieldNames($table);
            foreach (array_diff_key($columns, array_flip($have)) as $column => $type) {
                $db->raw->query("ALTER TABLE {$table} ADD COLUMN {$column} {$type}");
                $changed = true;
            }
        }

        return $changed;
    }
}
