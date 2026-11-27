<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Model;

use Contao\Model;
use Contao\Model\Collection;

/**
 * @property int    $id
 * @property int    $pid
 * @property string $ptable
 * @property int    $tstamp
 * @property string $alias
 * @property string $content
 *
 * @method static FootnoteModel|null findById($id, array $opt=[])
 * @method static FootnoteModel|null findByPk($id, array $opt=[])
 * @method static Collection<FootnoteModel>|null findByPid($val, array $opt=[])
 */
class FootnoteModel extends Model
{
    protected static $strTable = 'tl_footnotes';

    public static function findOneByScopeAndAlias(string $ptable, int $pid, string $alias, array $options = []): ?self
    {
        $t = static::$strTable;

        return static::findOneBy(["$t.ptable=?", "$t.pid=?", "$t.alias=?"], [$ptable, $pid, $alias], $options);
    }
}
