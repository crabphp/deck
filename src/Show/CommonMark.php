<?php

declare(strict_types=1);

namespace Crab\Deck\Show;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;

/**
 * GitHub's Markdown by league/commonmark, where the application has it. Tags
 * in the text stay text, and an address that may not be followed is only its words.
 *
 * @internal
 */
final readonly class CommonMark
{
    private MarkdownConverter $converter;

    /**
     * @param \Closure(string): ?string $link What a link in the text leads to; null for nowhere.
     * @param \Closure(string): ?string $picture Where a picture is that is shown; null for one that is only a link.
     */
    public function __construct(\Closure $link, \Closure $picture)
    {
        // Lines and lists within one another are counted, as a text of nothing but ">" would take long.
        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            'max_delimiters_per_line' => 200,
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new GithubFlavoredMarkdownExtension());
        $environment->addEventListener(DocumentParsedEvent::class, static function (DocumentParsedEvent $event) use (
            $link,
            $picture,
        ): void {
            foreach (iterator_to_array($event->getDocument()->iterator(), false) as $node) {
                match (true) {
                    $node instanceof Link => self::check($node, $link($node->getUrl())),
                    $node instanceof Image => self::check($node, $picture($node->getUrl()), $link($node->getUrl())),
                    default => null,
                };
            }
        });
        $this->converter = new MarkdownConverter($environment);
    }

    public static function isInstalled(): bool
    {
        return class_exists(MarkdownConverter::class);
    }

    public function html(string $text): string
    {
        return $this->converter->convert($text)->getContent();
    }

    /**
     * @param string|null $instead For a picture that is not shown, what a link to it leads to.
     */
    private static function check(Link|Image $node, ?string $to, ?string $instead = null): void
    {
        if ($to === null && $instead !== null && !$node->parent() instanceof Link) {
            $picture = new Link($instead);
            foreach (iterator_to_array($node->children(), false) as $child) {
                $picture->appendChild($child);
            }
            if (!$picture->hasChildren()) {
                $picture->appendChild(new Text($instead));
            }
            $node->replaceWith($picture);
            self::check($picture, $instead);
            return;
        }
        if ($to === null) {
            self::unwrap($node);
            return;
        }
        $node->setUrl($to);
        if ($node instanceof Link && Markdown::leavesPanel($to)) {
            $node->data->set('attributes/rel', 'noopener noreferrer');
            $node->data->set('attributes/target', '_blank');
        }
    }

    private static function unwrap(Node $node): void
    {
        foreach (iterator_to_array($node->children(), false) as $child) {
            $node->insertBefore($child);
        }
        $node->detach();
    }
}
