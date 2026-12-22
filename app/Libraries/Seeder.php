<?php

namespace App\Libraries;

/** Loads page text from content/*.md. Only supplied or general information belongs there. */
final class Seeder
{
    /** Format: "key: value" header, "---", intro, "## Section" blocks, then "## FAQ" with "### Question" blocks. */
    public static function parsePage(string $source): array
    {
        [$meta, $rest] = self::split($source);
        foreach (['title', 'metaTitle', 'metaDescription'] as $field) {
            if (empty($meta[$field])) {
                throw new ApiError(400, "Content file is missing \"{$field}\"");
            }
        }
        $blocks = preg_split('/^## /m', $rest);
        $page = $meta + ['summary' => ''];
        $page['intro'] = trim(array_shift($blocks));
        $page['sections'] = [];
        $page['faqs'] = [];
        foreach ($blocks as $block) {
            [$heading, $body] = array_pad(explode("\n", $block, 2), 2, '');
            if (trim($heading) !== 'FAQ') {
                $page['sections'][] = [trim($heading), trim($body)];
                continue;
            }
            foreach (preg_split('/^### /m', trim($body)) as $item) {
                if (trim($item) !== '') {
                    [$question, $answer] = array_pad(explode("\n", $item, 2), 2, '');
                    $page['faqs'][] = [trim($question), trim($answer)];
                }
            }
        }

        return $page;
    }

    private static function split(string $source): array
    {
        $text = str_replace("\r\n", "\n", $source);
        $at = strpos($text, "\n---\n");
        if ($at === false) {
            throw new ApiError(400, 'Content file needs a header ending with ---');
        }
        $meta = [];
        foreach (array_filter(explode("\n", substr($text, 0, $at))) as $line) {
            [$key, $value] = array_pad(explode(':', $line, 2), 2, '');
            $meta[trim($key)] = trim($value);
        }

        return [$meta, substr($text, $at + 5)];
    }

    public static function savePage(string $key, array $page, ?int $serviceId = null, ?int $cityId = null): void
    {
        $db = Db::instance();
        $id = $db->insert('pages', [
            'page_key' => $key, 'service_id' => $serviceId, 'city_id' => $cityId, 'title' => $page['title'],
            'meta_title' => $page['metaTitle'], 'meta_description' => $page['metaDescription'], 'intro' => $page['intro'],
            'updated_at' => Vp::now(),
        ]);
        foreach ($page['sections'] as $i => [$heading, $body]) {
            $db->insert('page_sections', ['page_id' => $id, 'sort_order' => $i, 'heading' => $heading, 'body_md' => $body]);
        }
        foreach ($page['faqs'] as $i => [$question, $answer]) {
            $db->insert('page_faqs', ['page_id' => $id, 'sort_order' => $i, 'question' => $question, 'answer_md' => $answer]);
        }
    }

    private static function dropPages(string $column, int|string $value): void
    {
        $db = Db::instance();
        foreach ($db->all("SELECT id FROM pages WHERE {$column} = ?", $value) as $row) {
            $db->run('DELETE FROM page_sections WHERE page_id = ?', $row['id']);
            $db->run('DELETE FROM page_faqs WHERE page_id = ?', $row['id']);
            $db->run('DELETE FROM pages WHERE id = ?', $row['id']);
        }
    }

    public static function state(string $name): int
    {
        $db = Db::instance();
        $slug = Vp::slugify($name);
        $row = $db->get('SELECT id FROM states WHERE slug = ?', $slug);

        return $row ? (int) $row['id'] : $db->insert('states', ['name' => $name, 'slug' => $slug, 'created_at' => Vp::now()]);
    }

    /** Re-running refreshes page text from the files but keeps each draft or published choice. */
    public static function run(): int
    {
        $db = Db::instance();
        $content = rtrim(Vp::path('contentDir'), '/\\');

        return $db->tx(static function () use ($db, $content): int {
            $pages = 0;
            foreach (glob("{$content}/pages/*.md") as $file) {
                $key = basename($file, '.md');
                self::dropPages('page_key', $key);
                self::savePage($key, self::parsePage(file_get_contents($file)));
                $pages++;
            }
            // Starter blog posts are added once, so edits made in the admin panel are kept.
            foreach (glob("{$content}/blogs/*.md") as $file) {
                $slug = basename($file, '.md');
                if ($db->get('SELECT 1 FROM blogs WHERE slug = ?', $slug)) {
                    continue;
                }
                [$meta, $body] = self::split(file_get_contents($file));
                $now = Vp::now();
                $db->insert('blogs', ['title' => $meta['title'], 'slug' => $slug, 'excerpt' => $meta['excerpt'],
                    'body_md' => trim($body), 'meta_title' => $meta['metaTitle'], 'meta_description' => $meta['metaDescription'],
                    'status' => 'published', 'published_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            }
            // Services: content/services/<slug>.md, listed in the order of their "order:" header (then by file name).
            $services = [];
            foreach (glob("{$content}/services/*.md") as $file) {
                $page = self::parsePage(file_get_contents($file));
                $services[] = [(int) ($page['order'] ?? 999), basename($file, '.md'), $page];
            }
            sort($services);
            foreach ($services as $order => [, $slug, $page]) {
                $service = $db->get('SELECT id FROM services WHERE slug = ?', $slug);
                if ($service) {
                    $id = (int) $service['id'];
                    $db->run('UPDATE services SET name = ?, summary = ?, sort_order = ? WHERE id = ?', $page['title'], $page['summary'], $order, $id);
                } else {
                    $id = $db->insert('services', ['name' => $page['title'], 'slug' => $slug, 'summary' => $page['summary'],
                        'sort_order' => $order, 'updated_at' => Vp::now()]);
                }
                self::dropPages('service_id', $id);
                self::savePage("service:{$slug}", $page, serviceId: $id);
                $pages++;
            }
            // City pages: content/cities/<slug>.md. The header gives "name:", "state:", "order:" and,
            // for the city with our office, "office: yes". A new city starts as a draft.
            foreach (glob("{$content}/cities/*.md") as $file) {
                $slug = basename($file, '.md');
                $page = self::parsePage(file_get_contents($file));
                $fields = ['state_id' => self::state($page['state'] ?? 'Haryana'), 'name' => $page['name'] ?? ucfirst($slug),
                    'sort_order' => (int) ($page['order'] ?? 999), 'has_office' => ($page['office'] ?? '') === 'yes' ? 1 : 0,
                    'updated_at' => Vp::now()];
                $city = $db->get('SELECT id FROM cities WHERE slug = ?', $slug);
                if ($city) {
                    $id = (int) $city['id'];
                    $db->run('UPDATE cities SET state_id = ?, name = ?, sort_order = ?, has_office = ?, updated_at = ? WHERE id = ?',
                        ...[...array_values($fields), $id]);
                } else {
                    $id = $db->insert('cities', $fields + ['slug' => $slug, 'created_at' => Vp::now()]);
                }
                self::dropPages('city_id', $id);
                self::savePage("city:{$slug}", $page, cityId: $id);
                $pages++;
            }

            return $pages;
        });
    }
}
