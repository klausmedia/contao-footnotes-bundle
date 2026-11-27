<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Doctrine\DBAL\Connection;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteScopeSync;
use KlausMedia\ContaoFootnotesBundle\Footnote\Scope;
use KlausMedia\ContaoFootnotesBundle\Footnote\ScopeResolver;

/**
 * Takes the footnotes along when content is copied or moved to another page or news item, and when
 * pages join or leave a group with continuous numbering.
 */
class ScopeSyncCallback
{
    /** @var array<int, true> pages whose setting "fn_continuous" has changed in this request */
    private array $changedGroups = [];

    public function __construct(
        private readonly ScopeResolver $scopeResolver,
        private readonly FootnoteScopeSync $sync,
        private readonly Connection $db,
    ) {
    }

    #[AsCallback(table: 'tl_content', target: 'config.oncopy')]
    public function onContentCopy(int|string $insertId): void
    {
        $this->sync->sync($this->scopeResolver->forContentElementId((int) $insertId));
    }

    #[AsCallback(table: 'tl_content', target: 'config.oncut')]
    #[AsCallback(table: 'tl_content', target: 'config.onsubmit')]
    public function onContentMove(DataContainer $dc): void
    {
        $this->sync->sync($this->scopeResolver->forContentElementId((int) $dc->id));
    }

    #[AsCallback(table: 'tl_article', target: 'config.oncopy')]
    public function onArticleCopy(int|string $insertId): void
    {
        $this->sync->sync($this->scopeResolver->forParent((int) $insertId, 'tl_article'));
    }

    #[AsCallback(table: 'tl_article', target: 'config.oncut')]
    public function onArticleMove(DataContainer $dc): void
    {
        $this->sync->sync($this->scopeResolver->forParent((int) $dc->id, 'tl_article'));
    }

    #[AsCallback(table: 'tl_page', target: 'config.oncopy')]
    public function onPageCopy(int|string $insertId): void
    {
        $this->sync->syncSubtree((int) $insertId);
    }

    #[AsCallback(table: 'tl_page', target: 'config.oncut')]
    public function onPageMove(DataContainer $dc): void
    {
        $this->sync->syncSubtree((int) $dc->id);
    }

    #[AsCallback(table: 'tl_page', target: 'fields.fn_continuous.save')]
    public function onContinuousSave(mixed $value, DataContainer $dc): mixed
    {
        $current = (bool) $this->db->fetchOne('SELECT fn_continuous FROM tl_page WHERE id = ?', [(int) $dc->id]);

        if ($current !== (bool) $value) {
            $this->changedGroups[(int) $dc->id] = true;
        }

        return $value;
    }

    // Runs after the record has been saved, so the new group structure is already in the database
    #[AsCallback(table: 'tl_page', target: 'config.onsubmit')]
    public function onPageSubmit(DataContainer $dc): void
    {
        if (isset($this->changedGroups[(int) $dc->id])) {
            unset($this->changedGroups[(int) $dc->id]);
            $this->sync->syncSubtree((int) $dc->id);
        }
    }

    #[AsCallback(table: 'tl_news', target: 'config.oncopy')]
    public function onNewsCopy(int|string $insertId): void
    {
        $this->sync->sync(new Scope('tl_news', (int) $insertId));
    }
}
