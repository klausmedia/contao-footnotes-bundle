<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

use Symfony\Contracts\Service\ResetInterface;

/**
 * Combines groups, stored footnotes and numbering.
 *
 * "Unit" means the rendered page or news item, "storage" the place of the footnote records
 * (for continuous numbering: the group's root page).
 */
class FootnoteManager implements ResetInterface
{
    /** @var array<int, FootnoteGroup> */
    private array $pageGroups = [];

    /** @var array<string, list<ScopeElement>> */
    private array $elementCache = [];

    /** @var array<string, array<string, int>> */
    private array $numberCache = [];

    /** @var array<string, array<string, list<array{unit: string, element: int, index: int, id: string}>>> */
    private array $occurrenceCache = [];

    public function __construct(
        private readonly ScopeResolver $scopeResolver,
        private readonly FootnoteRepository $repository,
        private readonly PageTree $pageTree,
    ) {
    }

    public function group(Scope $unit): FootnoteGroup
    {
        if ('tl_page' === $unit->ptable && null !== ($rootId = $this->pageTree->groupRootId($unit->pid))) {
            return $this->pageGroup($rootId);
        }

        return new FootnoteGroup($unit, [$unit]);
    }

    /**
     * The group whose records are stored in the given scope. Null if the records are no longer used
     * for rendering, because the page now belongs to a group with another root page.
     */
    public function groupForStorage(Scope $storage): ?FootnoteGroup
    {
        if ('tl_page' !== $storage->ptable) {
            return new FootnoteGroup($storage, [$storage]);
        }

        $rootId = $this->pageTree->groupRootId($storage->pid);

        return match ($rootId) {
            null => new FootnoteGroup($storage, [$storage]),
            $storage->pid => $this->pageGroup($rootId),
            default => null,
        };
    }

    /**
     * The elements of all pages of the group in reading order. Elements of unpublished pages count as
     * hidden, except those of the current unit (the page being rendered or edited).
     *
     * @return list<ScopeElement>
     */
    public function elements(FootnoteGroup $group, ?Scope $current = null): array
    {
        $key = $this->cacheKey($group, $current);

        if (isset($this->elementCache[$key])) {
            return $this->elementCache[$key];
        }

        $this->scopeResolver->preload($group->units);
        $elements = [];

        foreach ($group->units as $unit) {
            $unitVisible = $group->isUnitVisible($unit) || $unit->key() === $current?->key();

            foreach ($this->scopeResolver->elements($unit) as $element) {
                $elements[] = $unitVisible ? $element : $element->hidden();
            }
        }

        return $this->elementCache[$key] = $elements;
    }

    /**
     * @return array<string, int> alias => number
     */
    public function numbers(FootnoteGroup $group, ?Scope $current = null): array
    {
        return $this->numberCache[$this->cacheKey($group, $current)] ??= FootnoteNumberer::number(
            $this->elements($group, $current),
            $this->repository->findByScope($group->storage),
        );
    }

    /**
     * @return array<string, list<array{unit: string, element: int, index: int, id: string}>>
     */
    public function occurrences(FootnoteGroup $group, ?Scope $current = null): array
    {
        return $this->occurrenceCache[$this->cacheKey($group, $current)] ??= FootnoteNumberer::occurrences(
            $this->elements($group, $current),
            $this->numbers($group, $current),
        );
    }

    /**
     * The footnotes used on the unit, sorted by number, each with all of its places in the group.
     *
     * @return list<array{number: int, alias: string, id: int, content: string, occurrences: list<array{unit: string, element: int, index: int, id: string}>}>
     */
    public function listEntries(FootnoteGroup $group, Scope $unit): array
    {
        $records = $this->repository->findByScope($group->storage);
        $numbers = $this->numbers($group, $unit);
        $entries = [];

        foreach ($this->occurrences($group, $unit) as $alias => $occurrences) {
            $usedOnUnit = array_filter($occurrences, static fn (array $occurrence): bool => $occurrence['unit'] === $unit->key());

            if (!$usedOnUnit) {
                continue;
            }

            $entries[] = [
                'number' => $numbers[$alias],
                'alias' => $alias,
                'id' => $records[$alias]['id'],
                'content' => $records[$alias]['content'],
                'occurrences' => $occurrences,
            ];
        }

        usort($entries, static fn (array $a, array $b): int => $a['number'] <=> $b['number']);

        return $entries;
    }

    /**
     * Whether the content of the page or news item contains a visible footnote list of its own.
     */
    public function hasVisibleList(Scope $unit): bool
    {
        foreach ($this->scopeResolver->elements($unit) as $element) {
            if ($element->visible && 'footnote_list' === $element->type) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{start: int, known: array<string, int>, visible: bool, parentVisible: bool}
     */
    public function editorState(FootnoteGroup $group, Scope $unit, int $elementId): array
    {
        $elements = $this->elements($group, $unit);
        $state = FootnoteNumberer::stateBefore($elements, $elementId, $this->repository->findByScope($group->storage));
        $state['visible'] = true;
        $state['parentVisible'] = true;

        foreach ($elements as $element) {
            if ($element->id === $elementId) {
                $state['visible'] = $element->visible;
                $state['parentVisible'] = $element->parentVisible;
                break;
            }
        }

        return $state;
    }

    /**
     * Data for the live update of the backend preview.
     *
     * @return array{numbers: array<string, int>, hidden: list<int>, missing: list<string>}
     */
    public function backendState(Scope $unit): array
    {
        $group = $this->group($unit);
        $records = $this->repository->findByScope($group->storage);
        $hidden = [];
        $missing = [];

        foreach ($this->elements($group, $unit) as $element) {
            if ($element->unit !== $unit->key()) {
                continue;
            }

            if (!$element->visible) {
                $hidden[] = $element->id;
            }

            foreach (FootnoteParser::extractAliases($element->text) as $alias) {
                if (!isset($records[$alias])) {
                    $missing[$alias] = true;
                }
            }
        }

        return [
            'numbers' => $this->numbers($group, $unit),
            'hidden' => $hidden,
            'missing' => array_keys($missing),
        ];
    }

    public function reset(): void
    {
        $this->pageGroups = [];
        $this->elementCache = [];
        $this->numberCache = [];
        $this->occurrenceCache = [];
    }

    private function pageGroup(int $rootId): FootnoteGroup
    {
        if (isset($this->pageGroups[$rootId])) {
            return $this->pageGroups[$rootId];
        }

        $units = [];
        $visibility = [];

        foreach ($this->pageTree->groupPageIds($rootId) as $pageId) {
            $unit = new Scope('tl_page', $pageId);
            $units[] = $unit;
            $visibility[$unit->key()] = $this->pageTree->isVisible($pageId);
        }

        return $this->pageGroups[$rootId] = new FootnoteGroup(new Scope('tl_page', $rootId), $units, $visibility, true);
    }

    private function cacheKey(FootnoteGroup $group, ?Scope $current): string
    {
        return $group->key().($group->continuous ? '|group|' : '|single|').($current?->key() ?? '');
    }
}
