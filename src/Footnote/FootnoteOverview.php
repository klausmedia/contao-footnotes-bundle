<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

use Contao\StringUtil;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Data of the backend module "Footnotes": the site structure with the footnotes used on each page,
 * the news items by archive, and the footnotes whose records are no longer used at all.
 *
 * A node: {key, kind (page|archive|news|section), title, titleKey?, page?, group, open, total,
 * footnotes, unused, children}. An entry: {id, row, number, excerpt, text, alsoOn, links, element, scope?}, with
 * links to the element lists where the footnote is used: {table, id, title, type, root}. "table" is the direct parent
 * (tl_article, tl_news or tl_content for nested elements), "root" the article or news item (tl_article|tl_news).
 * "element" is the ID of the content element if the footnote is used in exactly one element of the page or news
 * item (it can then be edited directly), otherwise null; "elementType" its type.
 */
class FootnoteOverview
{
    private const EXCERPT_LENGTH = 160;

    public function __construct(
        private readonly Connection $db,
        private readonly FootnoteManager $manager,
        private readonly FootnoteMaintenance $maintenance,
        private readonly PageTree $pageTree,
    ) {
    }

    /**
     * @return array{pages: list<array>, news: list<array>, orphans: list<array>}
     */
    public function build(): array
    {
        $rows = $this->db->fetchAllAssociative('SELECT * FROM tl_footnotes ORDER BY ptable, pid, id');
        $orphanIds = array_column($this->maintenance->findOrphans(), 'id');
        $news = $this->loadNews(array_map('intval', array_column(array_filter($rows, static fn (array $row): bool => 'tl_news' === $row['ptable']), 'pid')));

        $byStorage = [];
        $orphans = [];

        foreach ($rows as $row) {
            $storage = $this->maintenance->createScope((string) $row['ptable'], (int) $row['pid']);
            $exists = match ($storage?->ptable) {
                'tl_page' => [] !== $this->pageTree->ancestorIds($storage->pid),
                'tl_news' => isset($news[$storage->pid]),
                default => false,
            };

            if (!$exists || null === $this->manager->groupForStorage($storage)) {
                $orphans[] = $this->entry($row) + ['scope' => $storage?->key() ?? $row['ptable'].'.'.$row['pid'], 'scopeTitle' => $exists ? $this->unitTitle($storage, $news) : null];
                continue;
            }

            $byStorage[$storage->key()][] = $row;
        }

        $entries = [];
        $unused = [];
        $parents = [];

        foreach ($byStorage as $storageKey => $storageRows) {
            $group = $this->manager->groupForStorage(Scope::fromKey($storageKey));
            $numbers = $this->manager->numbers($group);
            $places = [];
            $elementIds = [];

            // All places, hidden elements included, so that every footnote in use appears somewhere
            foreach ($this->manager->elements($group) as $element) {
                foreach (FootnoteParser::extractAliases($element->text) as $alias) {
                    $places[$alias][$element->unit][$element->parent ?: $element->container] = $element->container;
                    $elementIds[$alias][$element->unit][$element->id] = $element->type;
                }
            }

            foreach ($storageRows as $row) {
                $entry = $this->entry($row, $numbers[$row['alias']] ?? null);
                $units = array_keys($places[$row['alias']] ?? []);

                if (!$units || \in_array($entry['id'], $orphanIds, true)) {
                    $unused[$storageKey][] = $entry;
                    continue;
                }

                foreach ($units as $unit) {
                    $others = array_values(array_filter($units, static fn (string $other): bool => $other !== $unit));
                    $parents += $places[$row['alias']][$unit];

                    $ids = $elementIds[$row['alias']][$unit];

                    $entries[$unit][] = [
                        'alsoOn' => array_map(fn (string $other): string => $this->unitTitle(Scope::fromKey($other), $news), $others),
                        'links' => $places[$row['alias']][$unit],
                        'element' => 1 === \count($ids) ? array_key_first($ids) : null,
                        'elementType' => 1 === \count($ids) ? reset($ids) : null,
                    ] + $entry;
                }
            }
        }

        $parentInfo = $this->loadParents(array_keys($parents), $news);

        foreach ($entries as &$list) {
            foreach ($list as &$entry) {
                $links = [];

                foreach ($entry['links'] as $parent => $container) {
                    [$table, $id] = explode('.', (string) $parent, 2);
                    $links[] = ['table' => $table, 'id' => (int) $id, 'root' => explode('.', (string) $container, 2)[0]] + ($parentInfo[$parent] ?? ['title' => '', 'type' => '']);
                }

                $entry['links'] = $links;
            }

            unset($entry);

            usort($list, static fn (array $a, array $b): int => [null === $a['number'], $a['number'], $a['id']] <=> [null === $b['number'], $b['number'], $b['id']]);
        }

        unset($list);

        return [
            'pages' => $this->pageNodes($entries, $unused),
            'news' => $this->newsNodes($entries, $unused, $news),
            'orphans' => $orphans,
        ];
    }

    /**
     * @param array<string, list<array>> $entries
     * @param array<string, list<array>> $unused
     *
     * @return list<array>
     */
    private function pageNodes(array $entries, array $unused): array
    {
        $pageIds = [];

        foreach ([...array_keys($entries), ...array_keys($unused)] as $key) {
            $scope = Scope::fromKey($key);

            if ('tl_page' === $scope?->ptable) {
                array_push($pageIds, ...$this->pageTree->ancestorIds($scope->pid));
            }
        }

        if (!$pageIds) {
            return [];
        }

        $pages = [];
        $children = [];

        $rows = $this->db->fetchAllAssociative(
            'SELECT * FROM tl_page WHERE id IN (?) ORDER BY pid, sorting',
            [array_values(array_unique($pageIds))],
            [ArrayParameterType::INTEGER],
        );

        foreach ($rows as $row) {
            $pages[(int) $row['id']] = $row;
        }

        foreach ($pages as $id => $row) {
            $children[isset($pages[(int) $row['pid']]) ? (int) $row['pid'] : 0][] = $id;
        }

        $build = function (int $id) use (&$build, $pages, $children, $entries, $unused): array {
            $key = 'tl_page.'.$id;
            $childNodes = array_map($build, $children[$id] ?? []);
            $groupSize = $this->maintenance->groupSize(new Scope('tl_page', $id));

            return $this->node(
                'p'.$id,
                'page',
                (string) $pages[$id]['title'],
                $entries[$key] ?? [],
                $unused[$key] ?? [],
                $childNodes,
                ['page' => $pages[$id], 'group' => $groupSize, 'open' => 'root' === $pages[$id]['type'] || $groupSize > 0],
            );
        };

        return array_map($build, $children[0] ?? []);
    }

    /**
     * @param array<string, list<array>>                                              $entries
     * @param array<string, list<array>>                                              $unused
     * @param array<int, array{id: int, pid: int, headline: string, archive: string}> $news
     *
     * @return list<array>
     */
    private function newsNodes(array $entries, array $unused, array $news): array
    {
        $archives = [];

        foreach ($news as $id => $item) {
            $key = 'tl_news.'.$id;

            if (!isset($entries[$key]) && !isset($unused[$key])) {
                continue;
            }

            $archives[$item['pid']] ??= ['title' => $item['archive'], 'items' => []];
            $archives[$item['pid']]['items'][] = $this->node('n'.$id, 'news', $item['headline'], $entries[$key] ?? [], $unused[$key] ?? []);
        }

        if (!$archives) {
            return [];
        }

        $archiveNodes = [];

        foreach ($archives as $id => $archive) {
            $archiveNodes[] = $this->node('a'.$id, 'archive', $archive['title'], [], [], $archive['items'], ['open' => true]);
        }

        return [$this->node('news', 'section', '', [], [], $archiveNodes, ['titleKey' => 'tl_footnotes.ptables.tl_news', 'open' => true])];
    }

    /**
     * @param list<array> $footnotes
     * @param list<array> $unused
     * @param list<array> $children
     */
    private function node(string $key, string $kind, string $title, array $footnotes, array $unused, array $children = [], array $extra = []): array
    {
        $ids = array_column([...$footnotes, ...$unused], 'id', 'id');

        foreach ($children as $child) {
            $ids += $child['ids'];
        }

        return $extra + [
            'key' => $key,
            'kind' => $kind,
            'title' => $title,
            'group' => 0,
            'open' => false,
            'footnotes' => $footnotes,
            'unused' => $unused,
            'children' => $children,
            'ids' => $ids,
            'total' => \count($ids),
        ];
    }

    private function entry(array $row, ?int $number = null): array
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(StringUtil::restoreBasicEntities((string) $row['content'])), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return [
            'id' => (int) $row['id'],
            'row' => $row,
            'number' => $number,
            'excerpt' => mb_strlen($text) > self::EXCERPT_LENGTH ? rtrim(mb_substr($text, 0, self::EXCERPT_LENGTH)).' …' : $text,
            'text' => mb_strtolower($text),
            'alsoOn' => [],
            'links' => [],
            'element' => null,
            'elementType' => null,
        ];
    }

    /**
     * @param array<int, array{id: int, pid: int, headline: string, archive: string}> $news
     */
    private function unitTitle(?Scope $unit, array $news): string
    {
        return match ($unit?->ptable) {
            'tl_page' => $this->pageTree->title($unit->pid),
            'tl_news' => $news[$unit->pid]['headline'] ?? '',
            default => '',
        };
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, array{id: int, pid: int, headline: string, archive: string}> newest first, grouped by archive
     */
    private function loadNews(array $ids): array
    {
        if (!$ids) {
            return [];
        }

        $rows = $this->db->fetchAllAssociative(
            'SELECT n.id, n.pid, n.headline, a.title AS archive FROM tl_news n LEFT JOIN tl_news_archive a ON a.id = n.pid WHERE n.id IN (?) ORDER BY a.title, n.date DESC',
            [array_values(array_unique($ids))],
            [ArrayParameterType::INTEGER],
        );

        $news = [];

        foreach ($rows as $row) {
            $news[(int) $row['id']] = ['id' => (int) $row['id'], 'pid' => (int) $row['pid'], 'headline' => (string) $row['headline'], 'archive' => (string) $row['archive']];
        }

        return $news;
    }

    /**
     * Titles of the direct parents: article title, headline of the news item or, for nested elements, the headline
     * of the parent element (empty if it has none, the type is used instead).
     *
     * @param list<string>                                                            $keys e.g. "tl_article.120", "tl_content.443"
     * @param array<int, array{id: int, pid: int, headline: string, archive: string}> $news
     *
     * @return array<string, array{title: string, type: string}>
     */
    private function loadParents(array $keys, array $news): array
    {
        $ids = ['tl_article' => [], 'tl_content' => []];
        $info = [];

        foreach ($keys as $key) {
            [$table, $id] = explode('.', $key, 2);

            if ('tl_news' === $table) {
                $info[$key] = ['title' => $news[(int) $id]['headline'] ?? '', 'type' => ''];
            } elseif (isset($ids[$table])) {
                $ids[$table][] = (int) $id;
            }
        }

        if ($ids['tl_article']) {
            $titles = $this->db->fetchAllKeyValue('SELECT id, title FROM tl_article WHERE id IN (?)', [array_values(array_unique($ids['tl_article']))], [ArrayParameterType::INTEGER]);

            foreach ($titles as $id => $title) {
                $info['tl_article.'.$id] = ['title' => (string) $title, 'type' => ''];
            }
        }

        if ($ids['tl_content']) {
            $rows = $this->db->fetchAllAssociative('SELECT id, type, headline FROM tl_content WHERE id IN (?)', [array_values(array_unique($ids['tl_content']))], [ArrayParameterType::INTEGER]);

            foreach ($rows as $row) {
                $info['tl_content.'.$row['id']] = ['title' => $this->headline((string) $row['headline']), 'type' => (string) $row['type']];
            }
        }

        return $info;
    }

    /**
     * The headline field stores unit and value (serialized), e.g. ['unit' => 'h2', 'value' => 'Text'].
     */
    private function headline(string $value): string
    {
        $data = str_starts_with($value, 'a:') ? @unserialize($value, ['allowed_classes' => false]) : null;
        $text = \is_array($data) ? (string) ($data['value'] ?? '') : $value;

        return trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
