<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\DataContainer;

use Contao\Backend;
use Contao\Controller;
use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\DC_Table;
use Contao\Image;
use Contao\System;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteOverview;

/**
 * Shows the footnotes in the site structure instead of a flat list. Editing, deleting etc. stay with DC_Table.
 */
class FootnoteTable extends DC_Table
{
    /**
     * Entry of the tree whose operations are being generated (see FootnoteOperationsCallback).
     */
    private ?array $currentEntry = null;

    public function currentEntry(): ?array
    {
        return $this->currentEntry;
    }

    /**
     * Footnotes are created in the editor only; a copy would have the same alias (unique per page or news item).
     * Blocked here instead of "notCopyable", which would also prevent restoring deleted footnotes.
     * The parameters are those of DC_Table::copy() in Contao 6 (two more than in 5.7), compatible with both.
     */
    public function copy($blnDoNotRedirect = false, $intPid = null, $intMode = null)
    {
        throw new AccessDeniedException('Table "'.$this->strTable.'" is not copyable.');
    }

    public function copyAll()
    {
        throw new AccessDeniedException('Table "'.$this->strTable.'" is not copyable.');
    }

    public function showAll()
    {
        $container = System::getContainer();

        // Ajax request for the operations of a single record
        if ($container->get('request_stack')->getCurrentRequest()?->headers->has('Contao-Operations')) {
            return parent::showAll();
        }

        $overview = $container->get(FootnoteOverview::class)->build();

        $globalOperations = $container->get('contao.data_container.global_operations_builder')->initialize($this->strTable);
        $this->generateGlobalButtons($globalOperations);

        if ($overview['pages'] || $overview['news'] || $overview['orphans']) {
            // Expands or collapses the whole tree in the browser (backend-footnote-overview.js), like in the site
            // structure. Contao's own button reloads the page with "ptg=all", which only works for DC_Table trees.
            $translator = $container->get('translator');

            $globalOperations->prepend([
                'html' => \sprintf(
                    '<button type="button" class="header_toggle" title="%s" data-fn-toggle-all data-contao--tooltips-target="tooltip">%s</button>',
                    htmlspecialchars($translator->trans('DCA.toggleNodes.1', [], 'contao_default')),
                    htmlspecialchars($translator->trans('DCA.toggleNodes.0', [], 'contao_default')),
                ),
                'primary' => true,
            ]);

            // Toggles the filter column on narrow screens
            $globalOperations->addFilterButton();
        }

        return $container->get('twig')->render('@Contao/backend/footnote_overview.html.twig', [
            'global_operations' => (string) $globalOperations,
            'pages' => $this->addFootnoteUi($overview['pages']),
            'news' => $this->addFootnoteUi($overview['news']),
            'orphans' => array_map($this->addFootnoteOperations(...), $overview['orphans']),
        ]);
    }

    /**
     * Adds the page icons and the operation buttons, which need the Contao framework.
     *
     * @param list<array> $nodes
     *
     * @return list<array>
     */
    private function addFootnoteUi(array $nodes): array
    {
        foreach ($nodes as &$node) {
            $icon = match ($node['kind']) {
                'page' => Controller::getPageStatusIcon((object) $node['page']),
                'news' => 'article.svg',
                default => 'folderC.svg',
            };

            $node['icon'] = Image::getHtml($icon);

            // Root of a group with continuous numbering: the badge opens the footnote settings of the page
            $node['settingsHref'] = 'page' === $node['kind'] && $node['group']
                ? Backend::addToUrl('do=page&act=edit&id='.(int) $node['page']['id'], true, ['table', 'key', 'mode', 'pid', 'ptable']).'#pal_footnote_legend'
                : null;
            $node['footnotes'] = array_map($this->addFootnoteOperations(...), $node['footnotes']);
            $node['unused'] = array_map($this->addFootnoteOperations(...), $node['unused']);
            $node['children'] = $this->addFootnoteUi($node['children']);
        }

        return $nodes;
    }

    private function addFootnoteOperations(array $entry): array
    {
        // Element list of the direct parent: article, news item or, for nested elements, the parent element
        // ("ptable=tl_content", see DynamicPtableListener). The referrer leads back to this module.
        foreach ($entry['links'] as &$link) {
            $query = \sprintf('do=%s&table=tl_content&id=%d', 'tl_news' === $link['root'] ? 'news' : 'article', $link['id']);

            if ('tl_content' === $link['table']) {
                $query .= '&ptable=tl_content';

                if ('' === $link['title']) {
                    $link['title'] = \sprintf('%s (ID %d)', $GLOBALS['TL_LANG']['CTE'][$link['type']][0] ?? $link['type'], $link['id']);
                }
            }

            $link['href'] = Backend::addToUrl($query, true, ['act', 'key', 'mode', 'pid', 'ptable']);
        }

        unset($link);

        // Used in exactly one element of this page or news item: its editor can be opened directly (then there is
        // exactly one link). Nested elements get "ptable", like in Contao's own element lists.
        $entry['editHref'] = null;

        if (null !== $entry['element'] && 1 === \count($entry['links'])) {
            $link = $entry['links'][0];
            $query = \sprintf('do=%s&table=tl_content&id=%d&act=edit', 'tl_news' === $link['root'] ? 'news' : 'article', $entry['element']);

            if ('tl_content' === $link['table']) {
                $query .= '&ptable=tl_content';
            }

            $entry['editHref'] = Backend::addToUrl($query, true, ['key', 'mode', 'pid', 'ptable']);
            $entry['elementLabel'] = $GLOBALS['TL_LANG']['CTE'][$entry['elementType']][0] ?? $entry['elementType'];
        }

        // The operations "editElement" and "elementList" use the links of this entry
        $this->currentEntry = $entry;

        try {
            $entry['operations'] = (string) $this->generateButtons($entry['row'], $this->strTable);
        } finally {
            $this->currentEntry = null;
        }

        return $entry;
    }
}
