<?php

namespace Modules\City\Controllers;

use App\Controllers\Api;
use App\Libraries\ApiError;
use App\Libraries\PageContent;

/** Public read API for the cities we serve. */
class City extends Api
{
    /** Only cities that are published and have a published page are listed. */
    public function index()
    {
        return $this->db()->all(
            "SELECT c.name, c.slug, s.name AS state, s.slug AS stateSlug, c.has_office AS hasOffice, p.updated_at
             FROM cities c JOIN states s ON s.id = c.state_id JOIN pages p ON p.city_id = c.id
             WHERE c.status = 'published' AND p.status = 'published' ORDER BY c.sort_order, c.name");
    }

    public function show(string $slug)
    {
        $row = $this->db()->get(
            "SELECT c.id, c.name, c.slug, s.name AS state, s.slug AS stateSlug, c.has_office AS hasOffice
             FROM cities c JOIN states s ON s.id = c.state_id WHERE c.slug = ? AND c.status = 'published'", $slug);
        $page = $row ? $this->db()->get("SELECT * FROM pages WHERE city_id = ? AND status = 'published'", $row['id']) : null;
        if (! $page) {
            throw ApiError::notFound('City not found');
        }
        unset($row['id']);

        return $row + ['page' => PageContent::of($page)];
    }
}
