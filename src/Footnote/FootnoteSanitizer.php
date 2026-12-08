<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\Input;

/**
 * Limits the text of a footnote to what its editor offers: paragraphs, line breaks, bold, italic and links.
 * Formatting pasted from other sources (fonts, colours, spans …) is removed, the text itself and insert tags are kept.
 * The editors apply the same rules (FOOTNOTE_TEXT_ELEMENTS in the JavaScript files).
 */
class FootnoteSanitizer
{
    public const ALLOWED_TAGS = '<p><br><strong><b><em><i><a>';

    public const ALLOWED_ATTRIBUTES = [['key' => 'a', 'value' => 'href,target,title,rel']];

    public function __construct(private readonly ContaoFramework $framework)
    {
    }

    public function sanitize(string $html): string
    {
        $this->framework->initialize();

        return trim((string) $this->framework->getAdapter(Input::class)->stripTags($html, self::ALLOWED_TAGS, serialize(self::ALLOWED_ATTRIBUTES)));
    }
}
