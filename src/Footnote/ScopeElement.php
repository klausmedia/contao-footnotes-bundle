<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

final class ScopeElement
{
    /**
     * @param bool   $visible       the element and all of its parents are visible
     * @param bool   $parentVisible all parents (article, news item, element group) are visible
     * @param string $unit          key of the page or news item the element belongs to, e.g. "tl_page.12"
     * @param string $type          content element type
     * @param string $container     article or news item the element belongs to, e.g. "tl_article.120"
     * @param string $parent        direct parent: the container or, for nested elements, e.g. "tl_content.443"
     * @param array<string, string> $sources raw values with placeholders per column (see FootnoteFields), $text
     *                                       is their combined HTML; empty: only the column "text"
     */
    public function __construct(
        public readonly int $id,
        public readonly string $text,
        public readonly bool $visible,
        public readonly bool $parentVisible,
        public readonly string $unit = '',
        public readonly string $type = '',
        public readonly string $container = '',
        public readonly string $parent = '',
        public readonly array $sources = [],
    ) {
    }

    /**
     * The same element on a page that does not count (unpublished page of a group).
     */
    public function hidden(): self
    {
        return new self($this->id, $this->text, false, false, $this->unit, $this->type, $this->container, $this->parent, $this->sources);
    }

    /**
     * @return array<string, string> column => raw value
     */
    public function sources(): array
    {
        return $this->sources ?: ('' === $this->text ? [] : ['text' => $this->text]);
    }
}
