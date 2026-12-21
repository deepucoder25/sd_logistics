<?php

namespace App\Libraries;

/** Creates the tables, for SQLite or MySQL. An existing database is upgraded instead. */
final class Schema
{
    /** Listed so that each table comes after the tables it refers to. Add a new table here and to schema.sql. */
    public const TABLES = ['services', 'pages', 'page_sections', 'page_faqs', 'admins',
        'sessions', 'audit_logs', 'bookings', 'booking_notes', 'media', 'blog_categories',
        'blogs', 'reviews', 'redirects', 'settings'];

    public static function migrate(): bool
    {
        $db = Db::instance();
        if ($db->raw->tableExists('bookings', false)) {
            return self::upgrade();
        }
        $sql = file_get_contents(ROOTPATH . 'app/Database/schema.sql');
        $sql = preg_replace('/^--.*$/m', '', $sql);
        $sql = strtr($sql, $db->sqlite()
            ? ['{ID}' => 'INTEGER PRIMARY KEY', '{LONG}' => 'TEXT', '{END}' => '']
            : ['{ID}' => 'INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY', '{LONG}' => 'MEDIUMTEXT',
                '{END}' => 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4']);
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            $db->raw->query($statement);
        }

        return true;
    }

    /**
     * Adds columns that older databases do not have yet. When you add a column to schema.sql later,
     * list it here too, so a site that is already live gets it: 'table' => ['column' => 'TYPE'].
     */
    private const ADDED_COLUMNS = [];

    private static function upgrade(): bool
    {
        $db = Db::instance();
        $changed = false;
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
