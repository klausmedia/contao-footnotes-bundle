<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

/**
 * Finds and rewrites footnote placeholders in HTML.
 *
 * Placeholder format: <span class="footnote-link" data-footnote-alias=":1782395428036">*</span>
 */
final class FootnoteParser
{
    public const ALIAS_PATTERN = '/^[\w:.\-]{1,128}$/';

    // The inner part is restricted to text so that a surrounding <span> never swallows a placeholder
    private const SPAN_PATTERN = '/<span\b([^>]*)>([^<]*)<\/span>/i';

    public static function isValidAlias(string $alias): bool
    {
        return 1 === preg_match(self::ALIAS_PATTERN, $alias);
    }

    public static function containsPlaceholder(?string $html): bool
    {
        return null !== $html && str_contains($html, 'footnote-link');
    }

    /**
     * @return list<string> aliases in document order, duplicates included
     */
    public static function extractAliases(?string $html): array
    {
        if (!self::containsPlaceholder($html)) {
            return [];
        }

        $aliases = [];

        preg_match_all(self::SPAN_PATTERN, $html, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            if (null !== ($alias = self::aliasFromAttributes($match[1]))) {
                $aliases[] = $alias;
            }
        }

        return $aliases;
    }

    /**
     * @param callable(string $alias): string $replacer
     */
    public static function replacePlaceholders(string $html, callable $replacer): string
    {
        if (!self::containsPlaceholder($html)) {
            return $html;
        }

        return (string) preg_replace_callback(
            self::SPAN_PATTERN,
            static function (array $match) use ($replacer): string {
                $alias = self::aliasFromAttributes($match[1]);

                return null === $alias ? $match[0] : $replacer($alias);
            },
            $html,
        );
    }

    public static function normalize(string $html): string
    {
        return self::replacePlaceholders($html, self::placeholder(...));
    }

    public static function removeAlias(string $html, string $alias): string
    {
        return self::replacePlaceholders(
            $html,
            static fn (string $found): string => $found === $alias ? '' : self::placeholder($found),
        );
    }

    /**
     * Contao stores some characters as basic entities ([nbsp], [-], [&], [lt], [gt]) and restores them on output.
     * Same replacement as StringUtil::restoreBasicEntities(), without depending on it across Contao versions.
     */
    public static function restoreBasicEntities(string $html): string
    {
        return str_replace(['[&]', '[&amp;]', '[lt]', '[gt]', '[nbsp]', '[-]'], ['&amp;', '&amp;', '&lt;', '&gt;', '&nbsp;', '&shy;'], $html);
    }

    public static function placeholder(string $alias): string
    {
        return sprintf('<span class="footnote-link" data-footnote-alias="%s">*</span>', htmlspecialchars($alias, ENT_QUOTES));
    }

    private static function aliasFromAttributes(string $attributes): ?string
    {
        if (!preg_match('/\bclass\s*=\s*"[^"]*\bfootnote-link\b[^"]*"/i', $attributes)) {
            return null;
        }

        if (!preg_match('/\bdata-footnote-alias\s*=\s*"([^"]*)"/i', $attributes, $match)) {
            return null;
        }

        $alias = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return self::isValidAlias($alias) ? $alias : null;
    }
}
