<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteFields;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteParser;

/**
 * Adds the footnote editor to all other rich text fields of content elements, including the fields of Rocksolid
 * Custom Elements. These only exist after the onload callback of RSCE, therefore the low priority.
 */
class FootnoteFieldsCallback
{
    private const MARKER = 'klausmedia_footnotes';

    public function __construct(private readonly EditorMarkerCallback $editorMarkerCallback)
    {
    }

    #[AsCallback(table: 'tl_content', target: 'config.onload', priority: -100)]
    public function __invoke(mixed $dc = null): void
    {
        foreach ($GLOBALS['TL_DCA']['tl_content']['fields'] ?? [] as $name => $config) {
            if ('text' === $name || !\is_array($config) || !FootnoteFields::isEnabled($config) || isset($config[self::MARKER])) {
                continue;
            }

            $field = (string) $name;
            $fieldConfig = &$GLOBALS['TL_DCA']['tl_content']['fields'][$field];
            $fieldConfig[self::MARKER] = true;

            $fieldConfig['xlabel'] = self::toList($fieldConfig['xlabel'] ?? null);
            $fieldConfig['xlabel'][] = fn (DataContainer $dc): string => $this->editorMarkerCallback->forField($dc, $field);

            // First, because RSCE stores the value in its own save callback and returns an empty string
            $fieldConfig['save_callback'] = self::toList($fieldConfig['save_callback'] ?? null);
            array_unshift($fieldConfig['save_callback'], static fn (mixed $value): mixed => \is_string($value) ? FootnoteParser::normalize($value) : $value);

            unset($fieldConfig);
        }
    }

    /**
     * Contao only runs callbacks from a list.
     *
     * @return array<mixed>
     */
    private static function toList(mixed $callbacks): array
    {
        return match (true) {
            \is_array($callbacks) => $callbacks,
            null === $callbacks => [],
            default => [$callbacks],
        };
    }
}
