<?php

namespace Modules\Blog\Controllers;

use App\Controllers\Api;
use App\Libraries\ApiError;
use App\Libraries\Markdown;
use App\Libraries\Vp;

class Blog extends Api
{
    public const SELECT = 'SELECT b.*, c.name AS category, c.slug AS category_slug, m.filename AS image, m.alt AS image_alt,
        m.width AS image_width, m.height AS image_height
        FROM blogs b LEFT JOIN blog_categories c ON c.id = b.category_id LEFT JOIN media m ON m.id = b.featured_media_id';

    protected array $actionRoles = [
        'adminIndex' => ['editor'], 'categories' => ['editor'], 'addCategory' => ['editor'], 'removeCategory' => ['editor'],
        'create' => ['editor'], 'update' => ['editor'], 'remove' => ['editor'], 'render' => ['editor'],
    ];

    public function index()
    {
        [$page, $limit, $offset] = Vp::paging($this->query());
        $items = $this->db()->all(self::SELECT . " WHERE b.status = 'published' ORDER BY b.published_at DESC, b.id DESC LIMIT ? OFFSET ?", $limit, $offset);

        return [
            'page' => $page, 'limit' => $limit,
            'total' => (int) $this->db()->get("SELECT COUNT(*) AS n FROM blogs WHERE status = 'published'")['n'],
            'items' => array_map(static fn ($post) => array_diff_key($post, ['body_md' => 1]), $items),
        ];
    }

    public function show(string $slug)
    {
        $post = $this->db()->get(self::SELECT . " WHERE b.slug = ? AND b.status = 'published'", $slug)
            ?? throw ApiError::notFound('Post not found');

        return array_diff_key($post, ['body_md' => 1]) + ['html' => Markdown::render($post['body_md'])];
    }

    public function adminIndex()
    {
        return $this->db()->all(self::SELECT . ' ORDER BY b.updated_at DESC');
    }

    public function categories()
    {
        return $this->db()->all('SELECT * FROM blog_categories ORDER BY name');
    }

    public function addCategory()
    {
        $in = $this->input();
        $name = $in->text('name', 2, 60);
        $in->done();
        $slug = Vp::slugify($name);
        if ($slug === '' || $this->db()->get('SELECT 1 FROM blog_categories WHERE slug = ?', $slug)) {
            throw new ApiError(409, 'That category already exists or has no usable letters');
        }
        $this->db()->insert('blog_categories', ['name' => $name, 'slug' => $slug]);

        return $this->categories();
    }

    public function removeCategory(string $id)
    {
        $this->db()->run('DELETE FROM blog_categories WHERE id = ?', (int) $id);

        return $this->categories();
    }

    public function create()
    {
        return $this->save(null);
    }

    public function update(string $id)
    {
        return $this->save((int) $id);
    }

    /** The stored text as it looks on the website, for the editor. */
    public function render()
    {
        $in = $this->input();
        $body = (string) $in->text('body', 0, 100_000, false, clean: false);
        $in->done();
        $this->status = 200;

        return ['html' => Markdown::render($body)];
    }

    public function remove(string $id)
    {
        $db = $this->db();
        $db->tx(function () use ($db, $id): void {
            $post = $db->get('SELECT slug FROM blogs WHERE id = ?', (int) $id) ?? throw ApiError::notFound('Post not found');
            $db->run('DELETE FROM blogs WHERE id = ?', (int) $id);
            $db->audit($this->admin['id'], 'deleted', 'blog', (int) $id, ['slug' => $post['slug']]);
        });

        return null;
    }

    private function save(?int $id): array
    {
        $in = $this->input();
        $title = $in->text('title', 3, 150);
        $slug = $in->match('slug', '/^[a-z0-9]+(-[a-z0-9]+)*$/', false, 'Slug may use lowercase letters, numbers and hyphens', 90);
        $excerpt = $in->text('excerpt', 0, 300, false);
        $body = $in->text('body', 1, 100_000, clean: false);
        $category = $in->number('categoryId', 1, PHP_INT_MAX, false);
        $media = $in->number('featuredMediaId', 1, PHP_INT_MAX, false);
        $metaTitle = $in->text('metaTitle', 0, 70, false);
        $metaDescription = $in->text('metaDescription', 0, 170, false);
        $status = $in->choice('status', ['draft', 'published']);
        $in->done();

        $slug = $slug ?: Vp::slugify($title);
        if ($slug === '') {
            throw new ApiError(409, 'Please enter a slug');
        }
        $db = $this->db();

        return $db->tx(function () use ($db, $id, $title, $slug, $excerpt, $body, $category, $media, $metaTitle, $metaDescription, $status): array {
            if ($db->get('SELECT 1 FROM blogs WHERE slug = ? AND id <> ?', $slug, $id ?? 0)) {
                throw new ApiError(409, 'Another post already uses that slug');
            }
            if ($category && ! $db->get('SELECT 1 FROM blog_categories WHERE id = ?', $category)) {
                throw ApiError::notFound('Category not found');
            }
            if ($media && ! $db->get("SELECT 1 FROM media WHERE id = ? AND kind = 'image'", $media)) {
                throw ApiError::notFound('Featured image not found');
            }
            $old = null;
            if ($id !== null) {
                $old = $db->get('SELECT * FROM blogs WHERE id = ?', $id) ?? throw ApiError::notFound('Post not found');
            }
            $now = Vp::now();
            $row = ['title' => $title, 'slug' => $slug, 'excerpt' => $excerpt ?? '', 'body_md' => $body,
                'category_id' => $category, 'featured_media_id' => $media, 'meta_title' => $metaTitle ?: null,
                'meta_description' => $metaDescription ?: null, 'status' => $status,
                'published_at' => $old['published_at'] ?? ($status === 'published' ? $now : null), 'updated_at' => $now];
            if ($old === null) {
                $id = $db->insert('blogs', $row + ['created_at' => $now]);
            } else {
                $set = implode(', ', array_map(static fn ($c) => "{$c} = ?", array_keys($row)));
                $db->run("UPDATE blogs SET {$set} WHERE id = ?", ...[...array_values($row), $id]);
                // Keep old links working when a published address changes.
                if ($old['published_at'] && $old['slug'] !== $slug) {
                    $from = "/blog/{$old['slug']}/";
                    $to = "/blog/{$slug}/";
                    $db->run('DELETE FROM redirects WHERE from_path = ? OR from_path = ?', $to, $from);
                    $db->run('UPDATE redirects SET to_path = ? WHERE to_path = ?', $to, $from);
                    $db->insert('redirects', ['from_path' => $from, 'to_path' => $to]);
                }
            }
            $db->audit($this->admin['id'], $old ? 'updated' : 'created', 'blog', $id, ['slug' => $slug, 'status' => $status]);

            return $db->get(self::SELECT . ' WHERE b.id = ?', $id);
        });
    }
}
