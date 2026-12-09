<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\EventListener\DataContainer;

use Contao\CoreBundle\DataContainer\DataContainerOperation;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\Image;
use Contao\StringUtil;
use KlausMedia\ContaoFootnotesBundle\DataContainer\FootnoteTable;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Operations of a footnote in the backend module that depend on the page it is shown on: open the content element
 * that uses it and open the element list. The data comes from FootnoteTable (current entry of the tree); without
 * it, e.g. when Contao loads the operations of a record by Ajax, the operations are hidden.
 */
class FootnoteOperationsCallback
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    #[AsCallback(table: 'tl_footnotes', target: 'list.operations.editElement.button')]
    public function editElement(DataContainerOperation $operation): void
    {
        $entry = $this->currentEntry($operation);

        if (null === ($entry['editHref'] ?? null)) {
            $operation->hide();

            return;
        }

        $title = $this->translator->trans('tl_footnotes.editElementOfType', [$entry['elementLabel'], $entry['element']], 'contao_tl_footnotes');

        $operation->setUrl($entry['editHref']);
        $operation['label'] = $operation['title'] = $title;
    }

    #[AsCallback(table: 'tl_footnotes', target: 'list.operations.elementList.button')]
    public function elementList(DataContainerOperation $operation): void
    {
        $links = $this->currentEntry($operation)['links'] ?? [];

        if (!$links) {
            $operation->hide();

            return;
        }

        if (1 === \count($links)) {
            $title = $this->translator->trans('tl_footnotes.goToElements', [$links[0]['title']], 'contao_tl_footnotes');

            $operation->setUrl($links[0]['href']);
            $operation['label'] = $operation['title'] = $title;

            return;
        }

        // Used in several articles or parent elements of the page: one link each, with its title
        $html = '';

        foreach ($links as $link) {
            $title = $this->translator->trans('tl_footnotes.goToElements', [$link['title']], 'contao_tl_footnotes');

            // href comes from Backend::addToUrl() and is already encoded
            $html .= \sprintf(
                '<a href="%s" class="fn-goto" title="%s">%s<span>%s</span></a>',
                $link['href'],
                StringUtil::specialchars($title),
                Image::getHtml('children.svg', $title),
                StringUtil::specialchars($link['title']),
            );
        }

        $operation->setHtml($html);
    }

    private function currentEntry(DataContainerOperation $operation): ?array
    {
        $dc = $operation->getDataContainer();

        return $dc instanceof FootnoteTable ? $dc->currentEntry() : null;
    }
}
