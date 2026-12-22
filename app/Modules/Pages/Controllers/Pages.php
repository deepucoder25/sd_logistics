<?php

namespace Modules\Pages\Controllers;

use App\Controllers\Api;
use App\Libraries\ApiError;
use App\Libraries\PageContent;

/** Public read APIs for pages and redirects, the health check and the backup. */
class Pages extends Api
{
    protected array $actionRoles = ['backup' => ['owner']];

    public function health()
    {
        $db = $this->db();
        $db->get('SELECT 1');

        return ['status' => 'ok', 'database' => [
            'journalMode' => $db->sqlite() ? $db->get('PRAGMA journal_mode')['journal_mode'] : 'mysql',
        ]];
    }

    /** A copy of all data, for the owner to keep. Uploaded files are copied by FTP. */
    public function backup()
    {
        $data = \App\Libraries\Maintenance::export();
        $this->db()->audit($this->admin['id'], 'backup_downloaded', 'database');

        return $this->download('site-backup-' . gmdate('Ymd-His') . '.json', 'application/json', json_encode($data));
    }

    public function pageByKey(string $key)
    {
        $page = $this->db()->get("SELECT * FROM pages WHERE page_key = ? AND status = 'published' AND service_id IS NULL AND city_id IS NULL", $key)
            ?? throw ApiError::notFound('Page not found');

        return PageContent::of($page);
    }

    public function redirects()
    {
        return $this->db()->all('SELECT from_path AS `from`, to_path AS `to`, status_code AS `status` FROM redirects');
    }
}
