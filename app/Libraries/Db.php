<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;

/** Short helpers over CodeIgniter's connection. Every value goes in through a ? placeholder. */
final class Db
{
    private static ?self $instance = null;

    public BaseConnection $raw;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    private function __construct()
    {
        if (Vp::config('dbDriver') === 'sqlite' && ! is_dir(dirname(Vp::path('databasePath')))) {
            mkdir(dirname(Vp::path('databasePath')), 0750, true);
        }
        $this->raw = \Config\Database::connect();
        $this->raw->transException(true);
        if ($this->sqlite()) {
            $this->raw->query('PRAGMA journal_mode = WAL');
        }
    }

    private ?bool $installed = null;

    /**
     * Whether the setup page (/api/v1/install) has created the tables. Before that, public pages and
     * the public API show their empty state instead of failing. "settings" is the last table created.
     */
    public function installed(): bool
    {
        return $this->installed ??= $this->raw->tableExists('settings', false);
    }

    public function sqlite(): bool
    {
        return Vp::config('dbDriver') === 'sqlite';
    }

    /** @return list<array<string,mixed>> */
    public function all(string $sql, mixed ...$params): array
    {
        return $this->raw->query($sql, $params)->getResultArray();
    }

    public function get(string $sql, mixed ...$params): ?array
    {
        return $this->all($sql, ...$params)[0] ?? null;
    }

    /** Returns the number of rows changed. */
    public function run(string $sql, mixed ...$params): int
    {
        $this->raw->query($sql, $params);

        return $this->raw->affectedRows();
    }

    public function insert(string $table, array $row): int
    {
        $columns = implode(',', array_map(static fn ($c) => "`{$c}`", array_keys($row)));
        $marks = implode(',', array_fill(0, count($row), '?'));
        $this->run("INSERT INTO {$table} ({$columns}) VALUES ({$marks})", ...array_values($row));

        return (int) $this->raw->insertID();
    }

    public function tx(callable $work): mixed
    {
        $this->raw->transBegin();

        try {
            $result = $work();
            $this->raw->transCommit();

            return $result;
        } catch (\Throwable $e) {
            $this->raw->transRollback();

            throw $e;
        }
    }

    public function audit(?int $adminId, string $action, string $entity, mixed $entityId = null, ?array $details = null): void
    {
        $this->insert('audit_logs', [
            'admin_id' => $adminId, 'action' => $action, 'entity' => $entity,
            'entity_id' => $entityId === null ? null : (string) $entityId,
            'details' => $details === null ? null : json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'created_at' => Vp::now(),
        ]);
    }
}
