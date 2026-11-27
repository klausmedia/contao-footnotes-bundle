<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

/**
 * Assigns numbers to footnote aliases: the first occurrence of an alias gets the next number,
 * a reused alias keeps its number. Hidden elements and unknown aliases do not count.
 */
final class FootnoteNumberer
{
    /**
     * @param iterable<ScopeElement> $elements    in rendering order
     * @param array<string, mixed>|null $existing aliases that exist in tl_footnotes (as keys); null = all count
     *
     * @return array<string, int> alias => number
     */
    public static function number(iterable $elements, ?array $existing = null): array
    {
        $numbers = [];

        foreach ($elements as $element) {
            if ($element->visible) {
                self::assign($numbers, $element->text, $existing);
            }
        }

        return $numbers;
    }

    /**
     * Numbers known before the given element, used by the editor to continue counting.
     *
     * @param iterable<ScopeElement> $elements
     * @param array<string, mixed>|null $existing
     *
     * @return array{start: int, known: array<string, int>}
     */
    public static function stateBefore(iterable $elements, int $elementId, ?array $existing = null): array
    {
        $numbers = [];

        foreach ($elements as $element) {
            if ($element->id === $elementId) {
                break;
            }

            if ($element->visible) {
                self::assign($numbers, $element->text, $existing);
            }
        }

        return ['start' => \count($numbers) + 1, 'known' => $numbers];
    }

    /**
     * All visible places where a numbered footnote is used, in reading order.
     *
     * @param iterable<ScopeElement> $elements
     * @param array<string, int>     $numbers  alias => number
     *
     * @return array<string, list<array{unit: string, element: int, index: int, id: string}>> alias => occurrences
     */
    public static function occurrences(iterable $elements, array $numbers): array
    {
        $occurrences = [];

        foreach ($elements as $element) {
            if (!$element->visible) {
                continue;
            }

            $indexes = [];

            foreach (FootnoteParser::extractAliases($element->text) as $alias) {
                if (!isset($numbers[$alias])) {
                    continue;
                }

                $index = $indexes[$alias] = ($indexes[$alias] ?? 0) + 1;

                $occurrences[$alias][] = [
                    'unit' => $element->unit,
                    'element' => $element->id,
                    'index' => $index,
                    'id' => self::referenceId($numbers[$alias], $element->id, $index),
                ];
            }
        }

        return $occurrences;
    }

    /**
     * ID of a reference in the text. It does not depend on the order in which the elements are
     * rendered (layout columns), so that back links from other pages always hit the right place.
     */
    public static function referenceId(int $number, int $elementId, int $index = 1): string
    {
        return sprintf('fnref-%d-%d', $number, $elementId).($index > 1 ? '-'.$index : '');
    }

    /**
     * Label of a back link: a, b, … z, aa, ab …
     */
    public static function backlinkLabel(int $position): string
    {
        $label = '';

        for ($n = $position + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $label = \chr(97 + ($n - 1) % 26).$label;
        }

        return $label;
    }

    /**
     * @param array<string, int> $numbers
     * @param array<string, mixed>|null $existing
     */
    private static function assign(array &$numbers, string $html, ?array $existing): void
    {
        foreach (FootnoteParser::extractAliases($html) as $alias) {
            if (isset($numbers[$alias]) || (null !== $existing && !isset($existing[$alias]))) {
                continue;
            }

            $numbers[$alias] = \count($numbers) + 1;
        }
    }
}
