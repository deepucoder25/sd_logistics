<?php

namespace Modules\Pages\Controllers;

use Modules\Blog\Controllers\Blog;
use Modules\Reviews\Controllers\Reviews;
use App\Libraries\Db;
use App\Libraries\Markdown;
use App\Libraries\Template;
use App\Libraries\Vp;
use CodeIgniter\Controller;

/**
 * The pages whose content changes without a rebuild: blog, reviews, sitemap and "page not found".
 * Their design comes from templates made by the website build; this only fills them in.
 */
class Site extends Controller
{
    public function page(): mixed
    {
        $path = trim($this->request->getPath(), '/');
        if (str_starts_with($path, 'api/')) {
            return $this->response->setStatusCode(404)->setJSON(['statusCode' => 404, 'message' => 'Not found']);
        }

        try {
            if ($path === 'sitemap.xml') {
                return $this->sitemap();
            }
            if ($path === 'blog') {
                return $this->blogList();
            }
            if ($path === 'reviews') {
                return $this->reviews();
            }
            if (preg_match('#^blog/([a-z0-9-]+)$#', $path, $m)) {
                return $this->blogPost($m[1]) ?? $this->notFound($path);
            }

            return $this->notFound($path);
        } catch (\Throwable $e) {
            log_message('error', (string) $e);

            return $this->response->setStatusCode(500)->setBody('Something went wrong on our side. Please try again.');
        }
    }

    /**
     * Whether the setup page (/api/v1/install) has created the tables. Before that, these pages show
     * their empty state instead of failing.
     */
    private static function installed(): bool
    {
        static $installed = null;

        return $installed ??= Db::instance()->raw->tableExists('settings', false);
    }

    private function html(Template $template, int $status = 200): mixed
    {
        return $this->response->setStatusCode($status)->setContentType('text/html')
            ->setHeader('Cache-Control', 'public, max-age=0, must-revalidate')->setBody($template->html());
    }

    private function notFound(string $path): mixed
    {
        $redirect = self::installed() ? Db::instance()->get('SELECT to_path, status_code FROM redirects WHERE from_path = ?', "/{$path}/") : null;
        if ($redirect) {
            return $this->response->setStatusCode((int) $redirect['status_code'])->setHeader('Location', (defined('SITE_BASE') ? SITE_BASE : '') . $redirect['to_path']);
        }
        $template = Template::load('404');

        return $template ? $this->html($template, 404) : $this->response->setStatusCode(404)->setBody('Page not found');
    }

    private static function date(string $iso): string
    {
        return (new \DateTime($iso))->setTimezone(new \DateTimeZone('Asia/Kolkata'))->format('j F Y');
    }

    private static function card(array $post): array
    {
        return [
            'values' => ['SLUG' => $post['slug'], 'TITLE' => $post['title'], 'EXCERPT' => $post['excerpt'],
                'PUBLISHED' => $post['published_at'], 'DATE' => self::date($post['published_at'])
                    . ($post['category'] ? " · {$post['category']}" : ''),
                'IMAGE' => $post['image'] ? explode('.', $post['image'])[0] : '', 'IMAGE_ALT' => $post['image_alt'] ?? ''],
            'blocks' => ['image' => (bool) $post['image'], 'excerpt' => $post['excerpt'] !== ''],
        ];
    }

    private function posts(int $limit, int $offset = 0, int $except = 0): array
    {
        if (! self::installed()) {
            return [];
        }

        return Db::instance()->all(Blog::SELECT . " WHERE b.status = 'published' AND b.id <> ?
            ORDER BY b.published_at DESC, b.id DESC LIMIT ? OFFSET ?", $except, $limit, $offset);
    }

    private function blogList(): mixed
    {
        $template = Template::load('blog-list') ?? throw new \RuntimeException('Missing template');
        $current = max(1, (int) $this->request->getGet('page'));
        $perPage = 12;
        $total = self::installed() ? (int) Db::instance()->get("SELECT COUNT(*) AS n FROM blogs WHERE status = 'published'")['n'] : 0;
        $pages = (int) ceil($total / $perPage);

        $template->repeat('post', array_map(self::card(...), $this->posts($perPage, ($current - 1) * $perPage)));
        $template->block('empty', $total === 0 || $current > $pages);
        $template->block('pager', $pages > 1);
        $template->block('newer', $current > 1);
        $template->block('older', $current < $pages);
        $template->set(['PREV' => $current - 1, 'NEXT' => $current + 1]);
        if ($current > 1) {
            $template->titleSuffix(", page {$current}");
        }
        if ($total === 0 || $current > 1) {
            $template->noindex();
        }

        return $this->html($template);
    }

    private function blogPost(string $slug): mixed
    {
        $post = self::installed() ? Db::instance()->get(Blog::SELECT . " WHERE b.slug = ? AND b.status = 'published'", $slug) : null;
        if (! $post) {
            return null;
        }
        $template = Template::load('blog-post') ?? throw new \RuntimeException('Missing template');
        $body = $template->fill(Markdown::render($post['body_md']));
        $more = $this->posts(5, 0, (int) $post['id']); // the other recent posts, listed in the sidebar
        $card = self::card($post);

        $template->repeat('post', array_map(self::card(...), $more));
        $template->block('more', $more !== []);
        $template->block('image', (bool) $post['image']);
        if (! $post['image']) {
            $template->defaultImage();
        }
        $template->raw('BODY', $body);
        $template->set([
            'SLUG' => $slug,
            'TITLE' => $post['title'],
            'META_TITLE' => $post['meta_title'] ?: "{$post['title']} | {$template->company()}",
            'DESCRIPTION' => $post['meta_description'] ?: ($post['excerpt'] ?: $post['title']),
            'PUBLISHED' => $post['published_at'],
            'UPDATED' => $post['updated_at'],
            'DATE' => self::date($post['published_at']),
            'MINUTES' => max(1, (int) round(str_word_count(strip_tags($body)) / 200)),
            'IMAGE' => $card['values']['IMAGE'],
            'IMAGE_ALT' => $post['image_alt'] ?? '',
            'IMAGE_WIDTH' => (string) $post['image_width'],
            'IMAGE_HEIGHT' => (string) $post['image_height'],
        ]);

        return $this->html($template);
    }

    private function reviews(): mixed
    {
        $template = Template::load('reviews') ?? throw new \RuntimeException('Missing template');
        $reviews = self::installed() ? Db::instance()->all(Reviews::PUBLIC_LIST) : [];

        $template->repeat('review', array_map(static fn ($r) => [
            'values' => [
                'AUTHOR' => $r['author'], 'INITIAL' => mb_strtoupper(mb_substr(trim($r['author']), 0, 1)),
                'META' => implode(' · ', array_filter([$r['city'], $r['source'], $r['review_date']])),
                'RATING' => (int) $r['rating'], 'STARS' => str_repeat('★', (int) $r['rating']),
                'NO_STARS' => str_repeat('★', 5 - (int) $r['rating']), 'BODY' => $r['body'], 'PHOTO' => $r['photo'] ?? '',
            ],
            'blocks' => ['photo' => (bool) $r['photo']],
        ], $reviews));
        $template->block('list', $reviews !== []);
        $template->block('empty', $reviews === []);
        if ($reviews === []) {
            $template->noindex();
        }

        return $this->html($template);
    }

    /** What the build listed: the site's address and its pages. Empty before a build. */
    private static function built(): array
    {
        $file = rtrim(Vp::path('templatesDir'), '/\\') . '/sitemap.json';

        return is_file($file) ? json_decode(file_get_contents($file), true) : [];
    }

    /** Every page in the sitemap: [path, last change]. */
    public static function sitemapUrls(): array
    {
        if (! self::installed()) {
            return self::built()['urls'] ?? [];
        }
        $posts = Db::instance()->all("SELECT slug, updated_at FROM blogs WHERE status = 'published' ORDER BY published_at DESC LIMIT 1000");
        $urls = self::built()['urls'] ?? [];
        if ($posts) {
            $urls[] = ['/blog/'];
        }
        foreach ($posts as $post) {
            $urls[] = ["/blog/{$post['slug']}/", $post['updated_at']];
        }
        if (Db::instance()->get("SELECT 1 FROM reviews WHERE status = 'approved'")) {
            $urls[] = ['/reviews/'];
        }

        return $urls;
    }

    private function sitemap(): mixed
    {
        $static = self::built();
        if (! $static) {
            return $this->notFound('sitemap.xml');
        }
        $urls = self::sitemapUrls();
        $body = '';
        foreach ($urls as $url) {
            $body .= '<url><loc>' . htmlspecialchars($static['site'] . $url[0], ENT_XML1) . '</loc>'
                . (empty($url[1]) ? '' : '<lastmod>' . substr($url[1], 0, 10) . '</lastmod>') . '</url>';
        }

        return $this->response->setContentType('application/xml')->setHeader('Cache-Control', 'public, max-age=300')
            ->setBody('<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . $body . '</urlset>');
    }
}
