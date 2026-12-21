<?php

namespace App\Libraries;

/** A stored page with its sections and questions, ready for the website. */
final class PageContent
{
    public static function of(array $page): array
    {
        $db = Db::instance();

        return [
            'key' => $page['page_key'],
            'title' => $page['title'],
            'metaTitle' => $page['meta_title'],
            'metaDescription' => $page['meta_description'],
            'updatedAt' => $page['updated_at'],
            'intro' => Markdown::render($page['intro']),
            'sections' => array_map(
                static fn ($s) => ['heading' => $s['heading'], 'html' => Markdown::render($s['body_md'])],
                $db->all('SELECT heading, body_md FROM page_sections WHERE page_id = ? ORDER BY sort_order', $page['id'])),
            'faqs' => array_map(
                static fn ($f) => ['question' => $f['question'], 'answerText' => $f['answer_md'], 'html' => Markdown::render($f['answer_md'])],
                $db->all('SELECT question, answer_md FROM page_faqs WHERE page_id = ? ORDER BY sort_order', $page['id'])),
        ];
    }
}
