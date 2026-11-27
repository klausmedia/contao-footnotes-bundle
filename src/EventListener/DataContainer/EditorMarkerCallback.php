<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use KlausMedia\ContaoFootnotesBundle\Footnote\EditorConfigProvider;

/**
 * Outputs the configuration of the footnote editor plugin next to the text field. backend-footnotes.js adds the
 * plugin to the editor of this field, so the bundle does not need its own editor template (any template works,
 * TinyMCE in Contao 5 and HugeRTE in Contao 6).
 */
class EditorMarkerCallback
{
    public function __construct(private readonly EditorConfigProvider $editorConfigProvider)
    {
    }

    #[AsCallback(table: 'tl_content', target: 'fields.text.xlabel')]
    public function __invoke(DataContainer $dc): string
    {
        // ID of the textarea, e.g. "ctrl_text" or "ctrl_text_12" in "edit multiple" mode
        $selector = 'ctrl_'.$dc->inputName;

        return $this->marker($selector, $this->editorConfigProvider->getOptions($selector, (int) $dc->id));
    }

    /**
     * The text of a footnote is edited with the same functions as in the footnote dialog.
     */
    #[AsCallback(table: 'tl_footnotes', target: 'fields.content.xlabel')]
    public function onFootnoteContent(DataContainer $dc): string
    {
        return $this->marker('ctrl_'.$dc->inputName, $this->editorConfigProvider->getFootnoteTextOptions());
    }

    private function marker(string $selector, array $config): string
    {
        return \sprintf(
            '<span hidden data-footnotes-for="%s" data-footnotes-config="%s"></span>',
            htmlspecialchars($selector, ENT_QUOTES),
            htmlspecialchars(json_encode($config, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), ENT_QUOTES),
        );
    }
}
