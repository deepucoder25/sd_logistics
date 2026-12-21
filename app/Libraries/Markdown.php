<?php

namespace App\Libraries;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Inline\Text;

/** Markdown to HTML. Raw HTML is shown as text, so stored content cannot inject scripts. */
final class Markdown
{
    /** Web, phone and mail links, or paths on this site. Anything else, such as javascript:, is dropped. */
    private const SAFE_URL = '#^(https?://|tel:|mailto:|\#|/(?![/\\\\]))#i';

    private static ?MarkdownConverter $converter = null;

    public static function render(string $markdown): string
    {
        $html = (string) self::converter()->convert($markdown);

        // The only raw HTML let through: the video snippet copied from the media library.
        return preg_replace(
            '#&lt;video src=&quot;(https?://(?:(?!&quot;|&lt;|&gt;)\S)+)&quot; controls preload=&quot;none&quot;&gt;&lt;/video&gt;#',
            '<video src="$1" controls preload="none"></video>',
            $html,
        );
    }

    private static function converter(): MarkdownConverter
    {
        if (self::$converter !== null) {
            return self::$converter;
        }
        $environment = new Environment(['html_input' => 'escape', 'max_nesting_level' => 30]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new TableExtension());
        $environment->addExtension(new StrikethroughExtension());
        $environment->addEventListener(DocumentParsedEvent::class, static function (DocumentParsedEvent $event): void {
            $nodes = [];
            foreach ($event->getDocument()->iterator() as $node) {
                $nodes[] = $node;
            }
            foreach ($nodes as $node) {
                if ($node instanceof Heading) {
                    $node->setLevel(min(max($node->getLevel(), 2), 4));
                } elseif ($node instanceof Image) {
                    if (preg_match(self::SAFE_URL, $node->getUrl())) {
                        $node->data->set('attributes/loading', 'lazy');
                        continue;
                    }
                    $alt = '';
                    foreach ($node->children() as $child) {
                        $alt .= $child instanceof Text ? $child->getLiteral() : '';
                    }
                    $node->replaceWith(new Text($alt));
                } elseif ($node instanceof Link && ! preg_match(self::SAFE_URL, $node->getUrl())) {
                    foreach (iterator_to_array($node->children()) as $child) {
                        $node->insertBefore($child);
                    }
                    $node->detach();
                }
            }
        });

        return self::$converter = new MarkdownConverter($environment);
    }
}
