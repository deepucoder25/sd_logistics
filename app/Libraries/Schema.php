<?php

namespace App\Libraries;

/** Creates the tables, for SQLite or MySQL. An existing database is upgraded instead. */
final class Schema
{
    /** Listed so that each table comes after the tables it refers to. Add a new table here and to schema.sql. */
    public const TABLES = ['states', 'cities', 'services', 'pages', 'page_sections', 'page_faqs', 'admins',
        'sessions', 'audit_logs', 'bookings', 'booking_notes', 'media', 'blog_categories',
        'blogs', 'reviews', 'redirects', 'settings'];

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

    /** The statements in schema.sql, written for this database. */
    private static function statements(): array
    {
        $db = Db::instance();
        $sql = file_get_contents(ROOTPATH . 'app/Database/schema.sql');
        $sql = preg_replace('/^--.*$/m', '', $sql);
        $sql = strtr($sql, $db->sqlite()
            ? ['{ID}' => 'INTEGER PRIMARY KEY', '{LONG}' => 'TEXT', '{END}' => '']
            : ['{ID}' => 'INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY', '{LONG}' => 'MEDIUMTEXT',
                '{END}' => 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4']);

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
