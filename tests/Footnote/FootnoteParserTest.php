<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Tests\Footnote;

use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteParser;
use PHPUnit\Framework\TestCase;

class FootnoteParserTest extends TestCase
{
    public function testExtractsAliasesInOrderRegardlessOfAttributeOrder(): void
    {
        $html = '<p>A<span class="footnote-link" data-footnote-alias=":1">1</span> B'
            .'<span data-footnote-alias=":2" contenteditable="false" class="x footnote-link">2</span> C'
            .'<span class="footnote-link" data-footnote-alias=":1">1</span></p>';

        $this->assertSame([':1', ':2', ':1'], FootnoteParser::extractAliases($html));
    }

    public function testFindsPlaceholdersInsideOtherSpans(): void
    {
        $html = '<span class="lead">Text<span class="footnote-link" data-footnote-alias=":9">*</span></span>';

        $this->assertSame([':9'], FootnoteParser::extractAliases($html));
    }

    public function testIgnoresOtherSpansAndInvalidAliases(): void
    {
        $html = '<span class="note">x</span><span class="footnote-link" data-footnote-alias="a b">*</span>';

        $this->assertSame([], FootnoteParser::extractAliases($html));
    }

    public function testNormalizesPlaceholders(): void
    {
        $html = 'A<span contenteditable="false" class="footnote-link" data-footnote-alias=":5">3</span>';

        $this->assertSame('A<span class="footnote-link" data-footnote-alias=":5">*</span>', FootnoteParser::normalize($html));
    }

    public function testRemovesAlias(): void
    {
        $html = 'A<span class="footnote-link" data-footnote-alias=":1">*</span>B<span class="footnote-link" data-footnote-alias=":2">*</span>';

        $this->assertSame('AB<span class="footnote-link" data-footnote-alias=":2">*</span>', FootnoteParser::removeAlias($html, ':1'));
    }

    public function testRestoresBasicEntities(): void
    {
        $html = 'S.[nbsp]12 Fuß[-]note [lt]a[gt] [&] [&amp;]';

        $this->assertSame('S.&nbsp;12 Fuß&shy;note &lt;a&gt; &amp; &amp;', FootnoteParser::restoreBasicEntities($html));
    }
}
