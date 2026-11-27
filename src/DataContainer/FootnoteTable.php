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

        // Toggles the filter column on narrow screens
        if ($overview['pages'] || $overview['news'] || $overview['orphans']) {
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
            $node['footnotes'] = array_map($this->addFootnoteOperations(...), $node['footnotes']);
            $node['unused'] = array_map($this->addFootnoteOperations(...), $node['unused']);
            $node['children'] = $this->addFootnoteUi($node['children']);
        }

        return $nodes;
    }

    private function addFootnoteOperations(array $entry): array
    {
        $entry['operations'] = (string) $this->generateButtons($entry['row'], $this->strTable);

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

        return $entry;
    }
}
