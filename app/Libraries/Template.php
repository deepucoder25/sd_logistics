<?php

namespace App\Libraries;

/**
 * Fills a page made by the website build. In the templates:
 *   __VP_NAME__                          a value, escaped for HTML or for the JSON-LD script it sits in
 *   <!--if:name--> ... <!--/if:name-->   a part that is kept or removed
 *   <!--repeat:name--> ... <!--/repeat:name-->  one list item, copied for each row
 */
final class Template
{
    private array $values = [];
    private array $rawValues = [];
    private array $lists = [];

    private function __construct(private string $source)
    {
    }

    public static function load(string $name): ?self
    {
        $file = rtrim(Vp::path('templatesDir'), '/\\') . "/{$name}.html";

        return is_file($file) ? new self(file_get_contents($file)) : null;
    }

    public function set(array $values): void
    {
        $this->values += $values;
    }

    /** HTML that is already safe, such as rendered Markdown. */
    public function raw(string $name, string $html): void
    {
        $this->rawValues["__VP_{$name}__"] = $html;
    }

    public function block(string $name, bool $keep): void
    {
        $this->source = self::applyBlock($this->source, $name, $keep);
    }

    /** @param list<array{values:array,blocks:array<string,bool>}> $rows */
    public function repeat(string $name, array $rows): void
    {
        $pattern = "/<!--repeat:{$name}-->(.*?)<!--\/repeat:{$name}-->/s";
        if (! preg_match($pattern, $this->source, $match)) {
            return;
        }
        $html = '';
        foreach ($rows as $row) {
            $item = $match[1];
            foreach ($row['blocks'] as $block => $keep) {
                $item = self::applyBlock($item, $block, $keep);
            }
            $html .= strtr($item, self::replacements($row['values'], false));
        }
        // Kept aside until the end, so text typed by visitors is never read as a placeholder.
        $mark = "<!--list:{$name}-->";
        $this->lists[$mark] = $html;
        $this->source = preg_replace_callback($pattern, static fn () => $mark, $this->source);
    }

    public function noindex(): void
    {
        $this->source = preg_replace('/<link rel="canonical"[^>]*>/', '<meta name="robots" content="noindex, nofollow">', $this->source, 1);
        $this->source = preg_replace('#<script type="application/ld\+json">.*?</script>#s', '', $this->source);
    }

    public function titleSuffix(string $suffix): void
    {
        $this->source = preg_replace_callback('#(<title>[^<]*)|(<meta property="og:title" content="[^"]*)#',
            static fn ($m) => $m[0] . $suffix, $this->source);
    }

    /** Posts without a picture share the site's usual one. */
    public function defaultImage(): void
    {
        if (preg_match('/<!--default-image:(.*?)-->/', $this->source, $match)) {
            $this->source = preg_replace_callback('#https?://[^"\\\\ <>]+/media/file/__VP_IMAGE__\.webp#',
                static fn () => $match[1], $this->source);
        }
    }

    /** Replaces {{phone}} and similar in stored text with the values the website was built with. */
    public function fill(string $text): string
    {
        $values = preg_match('/<!--fill:([A-Za-z0-9+\/=]+)-->/', $this->source, $m) ? json_decode(base64_decode($m[1]), true) : [];

        return preg_replace_callback('/\{\{(\w+)\}\}/', static fn ($t) => htmlspecialchars($values[$t[1]] ?? '', ENT_QUOTES), $text);
    }

    public function company(): string
    {
        return preg_match('/<meta property="og:site_name" content="([^"]*)"/', $this->source, $m)
            ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5) : '';
    }

    public function html(): string
    {
        // Odd pieces are JSON-LD scripts, which need JSON escaping instead of HTML escaping.
        $pieces = preg_split('#(<script type="application/ld\+json">.*?</script>)#s', $this->source, -1, PREG_SPLIT_DELIM_CAPTURE);
        $html = self::replacements($this->values, false) + $this->rawValues + $this->lists;
        $json = self::replacements($this->values, true);
        foreach ($pieces as $i => $piece) {
            $map = $i % 2 ? $json : $html;
            $pieces[$i] = $map ? strtr($piece, $map) : $piece;
        }

        return self::inFolder(preg_replace('/<!--(default-image|fill):.*?-->/', '', implode('', $pieces)));
    }

    /** Adds the site's folder to addresses that came from stored text, such as links in an article. */
    public static function inFolder(string $html): string
    {
        $base = defined('SITE_BASE') ? SITE_BASE : '';

        return $base === '' ? $html : preg_replace('#(\s(?:href|src|action)=")/(?!/|' . preg_quote(substr($base, 1), '#') . '/)#',
            '${1}' . $base . '/', $html);
    }

    private static function applyBlock(string $html, string $name, bool $keep): string
    {
        return preg_replace_callback("/<!--if:{$name}-->(.*?)<!--\/if:{$name}-->/s", static fn ($m) => $keep ? $m[1] : '', $html);
    }

    private static function replacements(array $values, bool $json): array
    {
        $map = [];
        foreach ($values as $name => $value) {
            $map["__VP_{$name}__"] = $json
                ? substr(json_encode((string) $value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 1, -1)
                : htmlspecialchars((string) $value, ENT_QUOTES);
        }

        return $map;
    }
}
