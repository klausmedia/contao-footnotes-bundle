<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteParser;

/**
 * Stores footnote placeholders in their canonical form (without editor numbers or attributes).
 */
#[AsCallback(table: 'tl_content', target: 'fields.text.save')]
class FootnoteSaveCallback
{
    public function __invoke(mixed $value): mixed
    {
        return \is_string($value) ? FootnoteParser::normalize($value) : $value;
    }
}
