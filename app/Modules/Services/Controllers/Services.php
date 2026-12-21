<?php

namespace Modules\Services\Controllers;

use App\Controllers\Api;
use App\Libraries\ApiError;
use App\Libraries\PageContent;

/** Public read API for services. */
class Services extends Api
{
    public function index()
    {
        return $this->db()->all("SELECT name, slug, summary, updated_at FROM services WHERE status = 'published' ORDER BY sort_order");
    }

    public function show(string $slug)
    {
        $service = $this->db()->get("SELECT * FROM services WHERE slug = ? AND status = 'published'", $slug);
        $page = $service ? $this->db()->get("SELECT * FROM pages WHERE service_id = ? AND status = 'published'", $service['id']) : null;
        if (! $page) {
            throw ApiError::notFound('Service not found');
        }

        return ['name' => $service['name'], 'slug' => $service['slug'], 'summary' => $service['summary'], 'page' => PageContent::of($page)];
    }
}
