<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

use Contao\Controller;
use Contao\CoreBundle\Framework\ContaoFramework;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The fields of content elements that can contain footnotes: every field with a rich text editor, unless it is
 * disabled with 'eval' => ['footnotes' => false].
 *
 * Reading does not depend on the editor fields, because the fields of Rocksolid Custom Elements only exist in the
 * back end edit form. Their values are stored as JSON in the column "rsce_data", which is read for all elements
 * of an RSCE type.
 *
 * Contao keeps the values of fields that are no longer in the palette of an element (e.g. after changing the type
 * from "text" to "headline") but no longer outputs them, so their footnotes must not count.
 *
 * Within an element the footnotes are numbered in the order of the fields in the edit form (palette, subpalettes
 * after their selector field; for custom elements the order of their configuration). The order of the output is
 * decided by the template and only known when the element is rendered, but the numbers are also needed on other
 * pages of a group, in back links, in the backend module and in the editor.
 */
class FootnoteFields implements ResetInterface
{
    public const RSCE_COLUMN = 'rsce_data';

    private const COLUMN_PATTERN = '/^[A-Za-z0-9_]+$/';

    /** @var array{fields: array<string, mixed>, palettes: array<string, string>, subpalettes: array<string, string>}|null */
    private ?array $dca = null;

    /** @var list<string>|null */
    private ?array $columns = null;

    /** @var array<string, array<string, int>|null> type => field => position in the edit form */
    private array $formOrderCache = [];

    public function __construct(private readonly ?ContaoFramework $framework = null)
    {
    }

    /**
     * Whether the footnote button is added to the editor of a field.
     *
     * @param array<string, mixed> $config field configuration of the DCA
     */
    public static function isEnabled(array $config): bool
    {
        return !empty($config['eval']['rte']) && false !== ($config['eval']['footnotes'] ?? null);
    }

    /**
     * The columns of tl_content that are read: "text" first, then the other enabled fields in the order of the DCA.
     *
     * @return list<string>
     */
    public function columns(): array
    {
        if (null !== $this->columns) {
            return $this->columns;
        }

        $columns = ['text'];

        foreach ($this->getDca()['fields'] as $name => $config) {
            $name = (string) $name;

            if (
                'text' === $name
                || self::RSCE_COLUMN === $name
                || str_starts_with($name, 'rsce_field_')
                || !\is_array($config)
                || !isset($config['sql'])
                || !self::isEnabled($config)
                || !preg_match(self::COLUMN_PATTERN, $name)
            ) {
                continue;
            }

            $columns[] = $name;
        }

        return $this->columns = $columns;
    }

    /**
     * Whether Rocksolid Custom Elements is installed (the column "rsce_data" exists).
     */
    public function hasRsceColumn(): bool
    {
        $config = $this->getDca()['fields'][self::RSCE_COLUMN] ?? null;

        return \is_array($config) && isset($config['sql']);
    }

    /**
     * The values with placeholders that Contao outputs for the element, in the order of the edit form.
     *
     * @param array<string, mixed> $row content element with "type" and the columns of columns() and "rsce_data"
     *
     * @return array<string, string> column => raw value
     */
    public function sources(array $row): array
    {
        $type = (string) ($row['type'] ?? '');
        $sources = [];

        $formOrder = $this->formOrder($type);

        foreach ($this->columns() as $column) {
            $value = $row[$column] ?? null;

            // Not in the palette: kept after changing the type, but not output
            if (!\is_string($value) || !FootnoteParser::containsPlaceholder($value) || (null !== $formOrder && !isset($formOrder[$column]))) {
                continue;
            }

            $sources[$column] = $value;
        }

        if (null !== $formOrder && \count($sources) > 1) {
            uksort($sources, static fn (string $a, string $b): int => $formOrder[$a] <=> $formOrder[$b]);
        }

        $value = $row[self::RSCE_COLUMN] ?? null;

        // The data of a former custom element remains after changing the type
        if (str_starts_with($type, 'rsce_') && \is_string($value) && FootnoteParser::containsPlaceholder($value)) {
            $sources[self::RSCE_COLUMN] = $value;
        }

        return $sources;
    }

    /**
     * The HTML of all sources in reading order.
     *
     * @param array<string, string> $sources
     */
    public static function combinedText(array $sources): string
    {
        $parts = [];

        foreach ($sources as $column => $value) {
            if (self::RSCE_COLUMN !== $column) {
                $parts[] = $value;
                continue;
            }

            $data = json_decode($value, true);

            if (\is_array($data)) {
                array_walk_recursive($data, static function (mixed $item) use (&$parts): void {
                    if (\is_string($item) && FootnoteParser::containsPlaceholder($item)) {
                        $parts[] = $item;
                    }
                });
            }
        }

        return implode("\n", $parts);
    }

    /**
     * Removes the placeholders of a footnote from the raw value of a column.
     */
    public static function removeAlias(string $column, string $value, string $alias): string
    {
        if (self::RSCE_COLUMN !== $column) {
            return FootnoteParser::removeAlias($value, $alias);
        }

        $data = json_decode($value, true);

        if (!\is_array($data)) {
            return $value;
        }

        array_walk_recursive($data, static function (mixed &$item) use ($alias): void {
            if (\is_string($item) && FootnoteParser::containsPlaceholder($item)) {
                $item = FootnoteParser::removeAlias($item, $alias);
            }
        });

        // Same format as Rocksolid Custom Elements (CustomElements::saveDataCallback())
        $json = json_encode($data);

        return '[]' === $json ? '{}' : (string) $json;
    }

    public function reset(): void
    {
        $this->dca = null;
        $this->columns = null;
        $this->formOrderCache = [];
    }

    /**
     * @return array{fields: array<string, mixed>, palettes: array<string, string>, subpalettes: array<string, string>}
     */
    protected function loadDca(): array
    {
        if (null === $this->framework) {
            return ['fields' => [], 'palettes' => [], 'subpalettes' => []];
        }

        $this->framework->initialize();
        $this->framework->getAdapter(Controller::class)->loadDataContainer('tl_content');

        $dca = $GLOBALS['TL_DCA']['tl_content'] ?? [];

        return [
            'fields' => \is_array($dca['fields'] ?? null) ? $dca['fields'] : [],
            'palettes' => array_filter($dca['palettes'] ?? [], 'is_string'),
            'subpalettes' => array_filter($dca['subpalettes'] ?? [], 'is_string'),
        ];
    }

    /**
     * Position of the fields in the edit form of a type: the palette, the fields of a subpalette directly after its
     * selector field. Null without a palette (DCA not available, or custom elements whose palette only exists in
     * the edit form): then nothing is excluded and the order of columns() applies.
     *
     * @return array<string, int>|null
     */
    private function formOrder(string $type): ?array
    {
        if (\array_key_exists($type, $this->formOrderCache)) {
            return $this->formOrderCache[$type];
        }

        $dca = $this->getDca();
        $palette = $dca['palettes'][$type] ?? null;

        if (!\is_string($palette)) {
            return $this->formOrderCache[$type] = null;
        }

        $order = [];
        $add = function (string $fields, int $depth) use (&$add, &$order, $dca): void {
            foreach (preg_split('/[,;]/', $fields) as $field) {
                $field = trim($field);

                // Legends ({text_legend:hide}) and empty parts
                if ('' === $field || str_starts_with($field, '{') || isset($order[$field])) {
                    continue;
                }

                $order[$field] = \count($order);

                // Subpalettes are named after their selector field, optionally with the selected value
                foreach ($depth < 5 ? $dca['subpalettes'] : [] as $name => $subpalette) {
                    if ($name === $field || str_starts_with((string) $name, $field.'_')) {
                        $add($subpalette, $depth + 1);
                    }
                }
            }
        };

        $add($palette, 0);

        return $this->formOrderCache[$type] = $order;
    }

    /**
     * @return array{fields: array<string, mixed>, palettes: array<string, string>, subpalettes: array<string, string>}
     */
    private function getDca(): array
    {
        return $this->dca ??= $this->loadDca();
    }
}
