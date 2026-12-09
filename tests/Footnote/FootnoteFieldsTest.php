<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Tests\Footnote;

use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteFields;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteParser;
use PHPUnit\Framework\TestCase;

class FootnoteFieldsTest extends TestCase
{
    public function testEnabledForRichTextFieldsUnlessDisabled(): void
    {
        $this->assertSame(
            [true, true, false, false, false],
            [
                FootnoteFields::isEnabled(['eval' => ['rte' => 'tinyMCE']]),
                FootnoteFields::isEnabled(['eval' => ['rte' => 'tinyMCE', 'footnotes' => true]]),
                FootnoteFields::isEnabled(['eval' => ['rte' => 'tinyMCE', 'footnotes' => false]]),
                FootnoteFields::isEnabled(['eval' => ['footnotes' => true]]),
                FootnoteFields::isEnabled(['inputType' => 'textarea']),
            ],
        );
    }

    public function testCombinesTheStringsOfNestedJsonInOrder(): void
    {
        $a = FootnoteParser::placeholder(':a');
        $b = FootnoteParser::placeholder(':b');
        $json = json_encode(['title' => 'x', 'text' => "<p>$b</p>", 'items' => [['text' => $a], ['text' => 'none']]]);

        $this->assertSame([':c', ':b', ':a'], FootnoteParser::extractAliases(FootnoteFields::combinedText([
            'text' => FootnoteParser::placeholder(':c'),
            FootnoteFields::RSCE_COLUMN => $json,
        ])));
    }

    public function testWithoutDcaOnlyTheTextColumnIsRead(): void
    {
        $fields = new FootnoteFields();
        $text = FootnoteParser::placeholder(':a');

        $this->assertSame(['text'], $fields->columns());
        $this->assertSame(false, $fields->hasRsceColumn());
        $this->assertSame(['text' => $text], $fields->sources(['type' => 'any', 'text' => $text, 'other' => $text]));
    }

    public function testTypesWithoutPaletteAreNotExcluded(): void
    {
        $fields = new class() extends FootnoteFields {
            protected function loadDca(): array
            {
                return [
                    'fields' => ['rsce_data' => ['sql' => 'mediumblob NULL']],
                    'palettes' => ['headline' => '{type_legend},type,headline'],
                    'subpalettes' => [],
                ];
            }
        };

        $text = FootnoteParser::placeholder(':a');
        $json = json_encode(['text' => $text]);

        $this->assertSame(
            [['text' => $text, 'rsce_data' => $json], [], ['text' => $text]],
            [
                $fields->sources(['type' => 'rsce_teaser', 'text' => $text, 'rsce_data' => $json]),
                $fields->sources(['type' => 'headline', 'text' => $text, 'rsce_data' => $json]),
                $fields->sources(['type' => 'my_custom_type', 'text' => $text, 'rsce_data' => $json]),
            ],
        );
    }

    public function testOrderOfTheEditFormWithSubpalettes(): void
    {
        $fields = new class() extends FootnoteFields {
            protected function loadDca(): array
            {
                $rte = ['sql' => 'text NULL', 'eval' => ['rte' => 'tinyMCE']];

                return [
                    'fields' => ['text' => $rte, 'intro' => $rte, 'note' => $rte, 'aside' => $rte, 'unused' => $rte],
                    'palettes' => ['box' => '{type_legend},type;{intro_legend},addNote,intro;{text_legend:hide},text,layout'],
                    'subpalettes' => ['addNote' => 'note', 'layout_wide' => 'aside', 'other' => 'unused'],
                ];
            }
        };

        $p = static fn (string $alias): string => FootnoteParser::placeholder($alias);
        $row = ['type' => 'box', 'text' => $p(':t'), 'intro' => $p(':i'), 'note' => $p(':n'), 'aside' => $p(':a'), 'unused' => $p(':u')];

        $this->assertSame(['note', 'intro', 'text', 'aside'], array_keys($fields->sources($row)));
    }
}
