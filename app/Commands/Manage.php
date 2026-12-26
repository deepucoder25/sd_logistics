<?php

namespace App\Commands;

use App\Libraries\ApiError;
use App\Libraries\Db;
use App\Libraries\Files;
use App\Libraries\Maintenance;
use App\Libraries\Schema;
use App\Libraries\Seeder;
use App\Libraries\Vp;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** Operator commands: php spark app <command> */
class Manage extends BaseCommand
{
    protected $group = 'Website';
    protected $name = 'app';
    protected $description = 'Set up the database, manage admins and content, back up and restore.';
    protected $usage = 'app <command>';

    private const HELP = 'php spark app <command>
  site                                     Copy app/Config/Site.php for the website build
  migrate
  seed                                     Load verified content (safe to run again)
  admin create <username> <role>           role: owner | operations | editor. Password from ADMIN_PASSWORD
  admin password <username>                Password from ADMIN_PASSWORD
  admin disable <username>
  service list | publish <slug|all> | unpublish <slug|all>
  city list | publish <slug|all> | unpublish <slug|all>
  redirect add <from> <to> [301|302]
  backup
  restore <backup-folder>';

    public function run(array $params)
    {
        try {
            // Company details for the website build. No database is needed for this.
            if (($params[0] ?? '') === 'site') {
                $file = ROOTPATH . 'src/generated/site.json';
                is_dir(dirname($file)) || mkdir(dirname($file), 0755, true);
                file_put_contents($file, json_encode(config('Site')->comp, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
                CLI::write('Company details written.');

                return EXIT_SUCCESS;
            }
            $this->command(...array_values($params));

            return EXIT_SUCCESS;
        } catch (\Throwable $e) {
            CLI::error($e->getMessage());

            return EXIT_ERROR;
        }
    }

    private function command(string $command = '', string $a = '', string $b = '', string $c = '', string $d = ''): void
    {
        Schema::createDatabase();
        $fresh = Schema::migrate();
        $db = Db::instance();
        $password = static function (): string {
            $value = (string) getenv('ADMIN_PASSWORD');
            Maintenance::checkPassword($value);

            return $value;
        };
        $must = static function (int $changes): void {
            if (! $changes) {
                throw new ApiError(400, 'Nothing matched');
            }
            CLI::write("Done ({$changes}).");
        };
        $status = static fn (string $verb) => $verb === 'publish' ? 'published' : 'draft';

        match (true) {
            $command === 'migrate' => CLI::write($fresh ? 'Database created or updated' : 'Database is up to date'),
            $command === 'seed' => CLI::write('Seeded ' . Seeder::run() . ' pages. New services and cities start as drafts.'),
            $command === 'admin' && $a === 'create' => [Maintenance::createAdmin($b, $password(), $c), CLI::write("Created {$c} {$b}")],
            $command === 'admin' && $a === 'password' => $this->setPassword($b, $password(), $must),
            $command === 'admin' && $a === 'disable' => [
                $db->run('DELETE FROM sessions WHERE admin_id IN (SELECT id FROM admins WHERE username = ?)', $b),
                $must($db->run('UPDATE admins SET active = 0 WHERE username = ?', $b)),
            ],
            $command === 'service' && $a === 'list' => CLI::table(
                array_map('array_values', $db->all('SELECT slug, status FROM services ORDER BY sort_order')), ['slug', 'status']),
            $command === 'service' && in_array($a, ['publish', 'unpublish'], true) && $b !== '' => $must(
                $db->run("UPDATE services SET status = ?, updated_at = ? WHERE ? IN ('all', slug)", $status($a), Vp::now(), $b)),
            $command === 'city' && $a === 'list' => CLI::table(
                array_map('array_values', $db->all('SELECT slug, status FROM cities ORDER BY sort_order')), ['slug', 'status']),
            $command === 'city' && in_array($a, ['publish', 'unpublish'], true) && $b !== '' => $must(
                $db->run("UPDATE cities SET status = ?, updated_at = ? WHERE ? IN ('all', slug)", $status($a), Vp::now(), $b)),
            $command === 'redirect' && $a === 'add' && str_starts_with($b, '/') && str_starts_with($c, '/') => [
                $db->run('DELETE FROM redirects WHERE from_path = ?', $b),
                $db->insert('redirects', ['from_path' => $b, 'to_path' => $c, 'status_code' => $d === '302' ? 302 : 301]),
                CLI::write('Saved.'),
            ],
            $command === 'backup' => $this->backup(),
            $command === 'restore' && $a !== '' => $this->restore($a),
            default => throw new ApiError(400, self::HELP),
        };
    }

    private function setPassword(string $username, string $password, callable $must): void
    {
        $db = Db::instance();
        $db->run('DELETE FROM sessions WHERE admin_id IN (SELECT id FROM admins WHERE username = ?)', $username);
        $must($db->run('UPDATE admins SET password_hash = ?, failed_logins = 0, locked_until = NULL, active = 1 WHERE username = ?',
            password_hash($password, PASSWORD_DEFAULT), $username));
    }

    private function backup(): void
    {
        $dir = rtrim(Vp::path('backupDir'), '/\\') . '/' . gmdate('Y-m-d\TH-i-s');
        mkdir("{$dir}/uploads", 0750, true);
        file_put_contents("{$dir}/data.json", json_encode(Maintenance::export(), JSON_THROW_ON_ERROR));
        foreach (glob(Files::uploadDir() . '/*') as $file) {
            copy($file, "{$dir}/uploads/" . basename($file));
        }
        CLI::write("Backup written to {$dir}");
    }

    private function restore(string $from): void
    {
        $from = rtrim($from, '/\\');
        $data = is_file("{$from}/data.json") ? json_decode(file_get_contents("{$from}/data.json"), true) : null;
        if (! $data) {
            throw new ApiError(400, "No readable data.json in {$from}");
        }
        Maintenance::import($data);
        foreach (glob("{$from}/uploads/*") as $file) {
            copy($file, Files::uploadDir() . '/' . basename($file));
        }
        CLI::write('Restored.');
    }
}
