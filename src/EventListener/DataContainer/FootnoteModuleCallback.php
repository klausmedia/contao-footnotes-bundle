<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Doctrine\DBAL\Connection;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteMaintenance;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteSanitizer;

/**
 * Callbacks of the backend module "Footnotes" (tl_footnotes).
 */
class FootnoteModuleCallback
{
    public function __construct(
        private readonly Connection $db,
        private readonly FootnoteMaintenance $maintenance,
        private readonly FootnoteSanitizer $sanitizer,
    ) {
    }

    /**
     * Only the formatting the footnote editor offers, as in the footnote dialog (FootnoteApiController).
     */
    #[AsCallback(table: 'tl_footnotes', target: 'fields.content.save')]
    public function onSaveContent(mixed $value): string
    {
        return $this->sanitizer->sanitize((string) $value);
    }

    /**
     * Removes the placeholders from the texts, so that no "[?]" references remain.
     */
    #[AsCallback(table: 'tl_footnotes', target: 'config.ondelete')]
    public function onDelete(DataContainer $dc): void
    {
        $row = $this->db->fetchAssociative('SELECT ptable, pid, alias FROM tl_footnotes WHERE id = ?', [(int) $dc->id]);

        if (!$row) {
            return;
        }

        $scope = $this->maintenance->createScope((string) $row['ptable'], (int) $row['pid']);

        if (null !== $scope) {
            $this->maintenance->removePlaceholders($scope, (string) $row['alias']);
        }
    }
}
