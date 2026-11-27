<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Tests\Footnote;

use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteNumberer;
use KlausMedia\ContaoFootnotesBundle\Footnote\ScopeElement;
use PHPUnit\Framework\TestCase;

class FootnoteNumbererTest extends TestCase
{
    public function testReusedAliasKeepsItsNumber(): void
    {
        $elements = [
            $this->element(1, [':a', ':b']),
            $this->element(2, [':a', ':c']),
        ];

        $this->assertSame([':a' => 1, ':b' => 2, ':c' => 3], FootnoteNumberer::number($elements));
    }

    public function testHiddenElementsAndUnknownAliasesAreSkipped(): void
    {
        $elements = [
            $this->element(1, [':a'], false),
            $this->element(2, [':b', ':missing']),
            $this->element(3, [':c']),
        ];

        $existing = [':a' => [], ':b' => [], ':c' => []];

        $this->assertSame([':b' => 1, ':c' => 2], FootnoteNumberer::number($elements, $existing));
    }

    public function testStateBeforeElement(): void
    {
        $elements = [
            $this->element(1, [':a', ':b']),
            $this->element(2, [':a', ':c']),
            $this->element(3, [':d']),
        ];

        $this->assertSame(['start' => 3, 'known' => [':a' => 1, ':b' => 2]], FootnoteNumberer::stateBefore($elements, 2));
    }

    public function testNumbersContinueAcrossPagesAndKeepTheNumberOfReusedFootnotes(): void
    {
        $elements = [
            $this->element(1, [':a', ':b'], true, 'tl_page.1'),
            $this->element(2, [':c', ':b', ':d'], true, 'tl_page.2'),
            $this->element(3, [':e', ':a'], true, 'tl_page.3'),
        ];

        $this->assertSame([':a' => 1, ':b' => 2, ':c' => 3, ':d' => 4, ':e' => 5], FootnoteNumberer::number($elements));
    }

    public function testOccurrencesListEveryVisiblePlace(): void
    {
        $elements = [
            $this->element(10, [':a', ':a'], true, 'tl_page.1'),
            $this->element(11, [':a'], false, 'tl_page.1'),
            $this->element(20, [':a', ':unknown'], true, 'tl_page.2'),
        ];

        $this->assertSame(
            [
                ':a' => [
                    ['unit' => 'tl_page.1', 'element' => 10, 'index' => 1, 'id' => 'fnref-7-10'],
                    ['unit' => 'tl_page.1', 'element' => 10, 'index' => 2, 'id' => 'fnref-7-10-2'],
                    ['unit' => 'tl_page.2', 'element' => 20, 'index' => 1, 'id' => 'fnref-7-20'],
                ],
            ],
            FootnoteNumberer::occurrences($elements, [':a' => 7]),
        );
    }

    public function testBacklinkLabels(): void
    {
        $this->assertSame(
            ['a', 'b', 'z', 'aa', 'ab'],
            array_map(FootnoteNumberer::backlinkLabel(...), [0, 1, 25, 26, 27]),
        );
    }

    /**
     * @param list<string> $aliases
     */
    private function element(int $id, array $aliases, bool $visible = true, string $unit = ''): ScopeElement
    {
        $html = implode(' ', array_map(
            static fn (string $alias): string => sprintf('<span class="footnote-link" data-footnote-alias="%s">*</span>', $alias),
            $aliases,
        ));

        return new ScopeElement($id, $html, $visible, true, $unit);
    }
}
