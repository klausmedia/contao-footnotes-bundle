<?php

// Integration test with a simulated database: numbering across page groups, footnote list and back links,
// layout list, maintenance, cache tags and the tree of the backend module. Writes the module data for twig-test.php.
// Usage: php tests/Standalone/integration-test.php

// ---------------------------------------------------------------------------------------------
// Minimal stand-ins for the vendor classes used by the code under test
// ---------------------------------------------------------------------------------------------
namespace Symfony\Contracts\Service { interface ResetInterface { public function reset(); } }
namespace Symfony\Contracts\Translation { interface TranslatorInterface { public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string; } }
namespace Symfony\Component\Routing\Exception { interface ExceptionInterface {} }
namespace FOS\HttpCache {
    class CacheInvalidator { public array $tags = []; public function invalidateTags(array $tags) { $this->tags = array_merge($this->tags, $tags); return $this; } }
    class ResponseTagger { public array $tags = []; public function addTags(array $tags) { $this->tags = array_merge($this->tags, $tags); return $this; } }
}
namespace Contao\CoreBundle\Security\Authentication\Token { class TokenChecker { public bool $preview = false; public function isPreviewMode(): bool { return $this->preview; } } }
namespace Contao\CoreBundle\Framework { class ContaoFramework {} }
namespace Contao\CoreBundle\Routing { class ContentUrlGenerator {} }
namespace Symfony\Component\Routing\Generator { interface UrlGeneratorInterface { public function generate(string $name, array $parameters = [], int $referenceType = 1): string; } }
namespace Symfony\Component\Security\Csrf {
    class CsrfToken { public function __construct(private string $value) {} public function getValue(): string { return $this->value; } }
    interface CsrfTokenManagerInterface { public function getToken(string $tokenId): CsrfToken; }
}
namespace Contao\CoreBundle\InsertTag {
    class InsertTagParser { public function replaceInline(string $input): string { return str_replace('{{date::Y}}', '2026', $input); } }
}
namespace Contao\CoreBundle\Twig {
    class FragmentTemplate { public array $data = []; public function set(string $k, $v): void { $this->data[$k] = $v; } public function getResponse(): \Symfony\Component\HttpFoundation\Response { return new \Symfony\Component\HttpFoundation\Response('rendered'); } }
}
namespace Contao {
    class ContentModel { public $id; public $pid; public $ptable; public $type = 'text'; public $fn_start = 0; public $fn_end = 0; }
    class PageModel { public $id; }
    class DataContainer { public function __construct(public $id, public $inputName = 'text') {} }
    // Same mapping as Contao 5.x/6.0 (HTML variant)
    class StringUtil { public static function restoreBasicEntities($s) { return str_replace(['[&]', '[&amp;]', '[lt]', '[gt]', '[nbsp]', '[-]', '[zwsp]', '[lsqb]', '[rsqb]'], ['&amp;', '&amp;', '&lt;', '&gt;', '&nbsp;', '&shy;', '&ZeroWidthSpace;', '&lsqb;', '&rsqb;'], $s); } }
}
namespace Twig {
    class Environment { public function render(string $name, array $c = []): string { return sprintf("\n<sup id=\"%s\"><a href=\"%s\">[%d]</a></sup>\n", $c['id'], $c['href'], $c['num']); } }
}
namespace Symfony\Component\HttpFoundation {
    class Response { public function __construct(public string $content = '') {} public function getContent(): string { return $this->content; } }
    class Bag { public function __construct(private array $v = []) {} public function get(string $k, $d = null) { return $this->v[$k] ?? $d; } }
    class Request { public Bag $attributes; public function __construct(private string $uri, array $attributes = []) { $this->attributes = new Bag($attributes); } public function getRequestUri(): string { return $this->uri; } public function getBasePath(): string { return ''; } }
    class RequestStack { public function __construct(public ?Request $request = null) {} public function getCurrentRequest(): ?Request { return $this->request; } public function getMainRequest(): ?Request { return $this->request; } }
}
namespace Doctrine\DBAL {
    final class ArrayParameterType { public const INTEGER = 101; }
    final class ParameterType { public const STRING = 2; }

    /** In-memory database that understands exactly the queries of the bundle. */
    class Connection
    {
        private int $nextId = 500;

        public function __construct(public array $t) {}

        public function quoteIdentifier(string $identifier): string
        {
            return '`'.$identifier.'`';
        }

        public function fetchAssociative(string $sql, array $p = [], array $types = []): array|false
        {
            return $this->fetchAllAssociative($sql, $p)[0] ?? false;
        }

        public function fetchOne(string $sql, array $p = [], array $types = []): mixed
        {
            $row = $this->fetchAssociative($sql, $p);

            return $row ? reset($row) : false;
        }

        public function fetchAllAssociative(string $sql, array $p = [], array $types = []): array
        {
            $sql = preg_replace('/\s+/', ' ', trim($sql));
            $cols = fn (array $rows, array $c) => array_values(array_map(fn ($r) => array_intersect_key($r, array_flip($c)), $rows));
            $where = fn (string $table, callable $fn) => array_values(array_filter($this->t[$table], $fn));
            $sorted = function (array $rows) { usort($rows, fn ($a, $b) => [$a['pid'], $a['sorting']] <=> [$b['pid'], $b['sorting']]); return $rows; };
            $pageCols = ['id', 'pid', 'sorting', 'title', 'published', 'start', 'stop', 'fn_continuous'];

            return match (true) {
                $sql === 'SELECT pid, ptable FROM tl_content WHERE id = ?' => $cols($where('tl_content', fn ($r) => $r['id'] == $p[0]), ['pid', 'ptable']),
                $sql === 'SELECT pid FROM tl_article WHERE id = ?' => $cols($where('tl_article', fn ($r) => $r['id'] == $p[0]), ['pid']),
                $sql === 'SELECT id, pid, published, start, stop FROM tl_article WHERE pid IN (?) ORDER BY pid, sorting' => $cols($sorted($where('tl_article', fn ($r) => in_array($r['pid'], $p[0]))), ['id', 'pid', 'published', 'start', 'stop']),
                $sql === 'SELECT id, published, start, stop FROM tl_news WHERE id IN (?)' => $cols($where('tl_news', fn ($r) => in_array($r['id'], $p[0])), ['id', 'published', 'start', 'stop']),
                str_starts_with($sql, 'SELECT id, pid, ptable, type, sorting, invisible, start, stop, CASE WHEN `text` LIKE') => array_map(
                    function ($r) use ($sql) {
                        // Columns with placeholders only: CASE WHEN `col` LIKE '%footnote-link%' THEN `col` ELSE NULL END AS `col`
                        preg_match_all('/ AS `(\w+)`/', $sql, $m);
                        $values = [];
                        foreach ($m[1] as $c) { $values[$c] = str_contains((string) ($r[$c] ?? ''), 'footnote-link') ? $r[$c] : null; }
                        return $values + array_intersect_key($r, array_flip(['id', 'pid', 'ptable', 'type', 'sorting', 'invisible', 'start', 'stop']));
                    },
                    $sorted($where('tl_content', fn ($r) => $r['ptable'] === $p[0] && in_array($r['pid'], $p[1]))),
                ),
                $sql === 'SELECT id, pid, sorting, title, published, start, stop, fn_continuous FROM tl_page WHERE id = ?' => $cols($where('tl_page', fn ($r) => $r['id'] == $p[0]), $pageCols),
                $sql === 'SELECT id, pid, sorting, title, published, start, stop, fn_continuous FROM tl_page WHERE pid IN (?) ORDER BY pid, sorting' => $cols($sorted($where('tl_page', fn ($r) => in_array($r['pid'], $p[0]))), $pageCols),
                $sql === 'SELECT fn_continuous FROM tl_page WHERE id = ?' => $cols($where('tl_page', fn ($r) => $r['id'] == $p[0]), ['fn_continuous']),
                $sql === 'SELECT id, alias, content FROM tl_footnotes WHERE ptable = ? AND pid = ? ORDER BY id' => $cols($where('tl_footnotes', fn ($r) => $r['ptable'] === $p[0] && $r['pid'] == $p[1]), ['id', 'alias', 'content']),
                $sql === 'SELECT id FROM tl_footnotes WHERE ptable = ? AND pid = ? AND alias = ?' => $cols($where('tl_footnotes', fn ($r) => $r['ptable'] === $p[0] && $r['pid'] == $p[1] && $r['alias'] === $p[2]), ['id']),
                str_starts_with($sql, 'SELECT content FROM tl_footnotes WHERE alias = ?') => $cols(array_reverse($where('tl_footnotes', fn ($r) => $r['alias'] === $p[0] && !($r['ptable'] === $p[1] && $r['pid'] == $p[2]))), ['content']),
                $sql === 'SELECT id, ptable, pid, alias, content FROM tl_footnotes ORDER BY ptable, pid, id' => $cols($this->t['tl_footnotes'], ['id', 'ptable', 'pid', 'alias', 'content']),
                $sql === 'SELECT * FROM tl_footnotes ORDER BY ptable, pid, id' => $this->t['tl_footnotes'],
                $sql === 'SELECT id, type, headline FROM tl_content WHERE id IN (?)' => array_map(fn ($r) => ['id' => $r['id'], 'type' => $r['type'], 'headline' => $r['headline'] ?? ''], $where('tl_content', fn ($r) => in_array($r['id'], $p[0]))),
                $sql === 'SELECT * FROM tl_page WHERE id IN (?) ORDER BY pid, sorting' => array_map(fn ($r) => $r + ['type' => $r['pid'] ? 'regular' : 'root', 'hide' => '', 'protected' => ''], $sorted($where('tl_page', fn ($r) => in_array($r['id'], $p[0])))),
                str_starts_with($sql, 'SELECT n.id, n.pid, n.headline, a.title AS archive FROM tl_news n LEFT JOIN tl_news_archive a ON a.id = n.pid WHERE n.id IN (?)') => array_map(fn ($r) => ['id' => $r['id'], 'pid' => 1, 'headline' => 'News '.$r['id'], 'archive' => 'Blog'], $where('tl_news', fn ($r) => in_array($r['id'], $p[0]))),
                default => throw new \RuntimeException('Unexpected query: '.$sql),
            };
        }

        public function fetchAllKeyValue(string $sql, array $p = [], array $types = []): array
        {
            if ($sql !== 'SELECT id, title FROM tl_article WHERE id IN (?)') { throw new \RuntimeException('Unexpected query: '.$sql); }

            return array_column(array_map(fn ($r) => ['id' => $r['id'], 'title' => 'Artikel '.$r['id']], array_filter($this->t['tl_article'], fn ($r) => in_array($r['id'], $p[0]))), 'title', 'id');
        }

        public function update(string $table, array $data, array $criteria): int
        {
            foreach ($this->t[$table] as &$row) {
                if ($row['id'] == $criteria['id']) {
                    $row = $data + $row;
                }
            }

            return 1;
        }

        public function insert(string $table, array $data): int
        {
            $this->t[$table][] = ['id' => ++$this->nextId] + $data;

            return 1;
        }

        public function lastInsertId(): string
        {
            return (string) $this->nextId;
        }

        public function executeStatement(string $sql, array $p = [], array $types = []): int
        {
            $before = count($this->t['tl_footnotes']);
            $this->t['tl_footnotes'] = array_values(array_filter($this->t['tl_footnotes'], fn ($r) => !in_array($r['id'], $p[0])));

            return $before - count($this->t['tl_footnotes']);
        }
    }
}

// ---------------------------------------------------------------------------------------------
// The test
// ---------------------------------------------------------------------------------------------
namespace {
    use Contao\ContentModel;
    use Contao\CoreBundle\Security\Authentication\Token\TokenChecker;
    use Contao\CoreBundle\Twig\FragmentTemplate;
    use Contao\DataContainer;
    use Doctrine\DBAL\Connection;
    use FOS\HttpCache\CacheInvalidator;
    use FOS\HttpCache\ResponseTagger;
    use KlausMedia\ContaoFootnotesBundle\Controller\ContentElement\FootnoteListController;
    use KlausMedia\ContaoFootnotesBundle\EventListener\DataContainer\CacheTagCallback;
    use KlausMedia\ContaoFootnotesBundle\EventListener\DataContainer\EditorMarkerCallback;
    use KlausMedia\ContaoFootnotesBundle\Footnote\EditorConfigProvider;
    use KlausMedia\ContaoFootnotesBundle\EventListener\FootnoteRenderListener;
    use KlausMedia\ContaoFootnotesBundle\Footnote\ElementVersions;
    use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteMaintenance;
    use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteManager;
    use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteOverview;
    use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteRepository;
    use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteScopeSync;
    use KlausMedia\ContaoFootnotesBundle\Footnote\PageTree;
    use KlausMedia\ContaoFootnotesBundle\Footnote\PageUrlResolver;
    use KlausMedia\ContaoFootnotesBundle\Footnote\RenderedUnits;
    use KlausMedia\ContaoFootnotesBundle\Footnote\Scope;
    use KlausMedia\ContaoFootnotesBundle\Footnote\ScopeResolver;
    use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteFields;
    use Symfony\Component\HttpFoundation\Request;
    use Symfony\Component\HttpFoundation\RequestStack;
    use Symfony\Contracts\Translation\TranslatorInterface;

    // Real parent signatures (gen-upstream-stubs.php), so collisions fail like on the server
    require __DIR__.'/stubs/5.7/controllers.php';

    require __DIR__.'/bootstrap.php';

    fn_require_mbstring();

    $root = FN_BUNDLE_DIR;
    spl_autoload_register(function ($c) use ($root) {
        $prefix = 'KlausMedia\\ContaoFootnotesBundle\\';
        if (str_starts_with($c, $prefix)) {
            require $root.'/src/'.str_replace('\\', '/', substr($c, strlen($prefix))).'.php';
        }
    });

    $ph = fn (string ...$aliases) => implode(' ', array_map(fn ($a) => '<span class="footnote-link" data-footnote-alias="'.$a.'">*</span>', $aliases));
    $page = fn ($id, $pid, $sorting, $title, $published = '1', $group = '') => ['id' => $id, 'pid' => $pid, 'sorting' => $sorting, 'title' => $title, 'published' => $published, 'start' => '', 'stop' => '', 'fn_continuous' => $group];
    $article = fn ($id, $pid) => ['id' => $id, 'pid' => $pid, 'sorting' => 1, 'published' => '1', 'start' => '', 'stop' => ''];
    $ce = fn ($id, $pid, $ptable, $sorting, $text, $invisible = '', $type = 'text') => compact('id', 'pid', 'ptable', 'sorting', 'text', 'invisible', 'type') + ['start' => '', 'stop' => ''];
    $fn = fn ($id, $ptable, $pid, $alias, $tstamp = 1) => ['id' => $id, 'ptable' => $ptable, 'pid' => $pid, 'alias' => $alias, 'content' => "Text $alias", 'tstamp' => $tstamp];

    /*
     * Startpunkt (1)
     *  ├─ Handbuch (10)  [x] fortlaufend
     *  │   ├─ Kapitel 1 (11)
     *  │   ├─ Kapitel 2 (12)
     *  │   │   └─ Abschnitt 2.1 (13)
     *  │   ├─ Kapitel 3 (14)        unveröffentlicht
     *  │   └─ Anhang (15)  [x] eigene Gruppe
     *  │       └─ Anhang A (16)
     *  └─ Impressum (20)
     */
    $db = new Connection([
        'tl_page' => [
            $page(1, 0, 1, 'Startpunkt'), $page(10, 1, 1, 'Handbuch', '1', '1'), $page(11, 10, 1, 'Kapitel 1'),
            $page(12, 10, 2, 'Kapitel 2'), $page(13, 12, 1, 'Abschnitt 2.1'), $page(14, 10, 3, 'Kapitel 3', ''),
            $page(15, 10, 4, 'Anhang', '1', '1'), $page(16, 15, 1, 'Anhang A'), $page(20, 1, 2, 'Impressum'),
            $page(30, 1, 3, 'News-Leser'),
        ],
        'tl_article' => [$article(100, 10), $article(110, 11), $article(120, 12), $article(130, 13), $article(140, 14), $article(160, 16), $article(200, 20), $article(300, 30)],
        'tl_news' => [['id' => 5, 'published' => '1', 'start' => '', 'stop' => '']],
        'tl_content' => [
            $ce(1000, 100, 'tl_article', 1, 'Intro'.$ph(':intro')),
            $ce(1100, 110, 'tl_article', 1, 'K1'.$ph(':a', ':b')),
            $ce(1200, 120, 'tl_article', 1, 'K2'.$ph(':c', ':b', ':missing')),
            $ce(1201, 120, 'tl_article', 2, 'hidden'.$ph(':x'), '1'),
            $ce(1202, 120, 'tl_article', 3, 'element group') + ['headline' => serialize(['unit' => 'h2', 'value' => 'Gruppe'])],
            $ce(1203, 1202, 'tl_content', 1, 'nested'.$ph(':d')),
            $ce(1204, 120, 'tl_article', 4, 'no footnotes'),
            $ce(1300, 130, 'tl_article', 1, 'A2.1'.$ph(':a')),
            $ce(1400, 140, 'tl_article', 1, 'K3'.$ph(':e')),
            $ce(1600, 160, 'tl_article', 1, 'Anhang'.$ph(':f')),
            $ce(2000, 200, 'tl_article', 1, 'Impressum'.$ph(':g', ':g')),
            $ce(5000, 5, 'tl_news', 1, 'News'.$ph(':n')),
            // Appended, so that the indexes used below stay the same
            $ce(1205, 120, 'tl_article', 5, '', '', 'footnote_list'),
            $ce(3000, 300, 'tl_article', 1, '', '', 'module'),
            $ce(9000, 1, 'tl_theme', 1, '', '', 'footnote_list'),
            // Former text element changed to a headline: the text remains in the database but is not output
            $ce(2001, 200, 'tl_article', 0, 'Alt'.$ph(':g'), '', 'headline'),
        ],
        'tl_footnotes' => [
            $fn(1, 'tl_page', 10, ':intro'), $fn(2, 'tl_page', 10, ':a'), $fn(3, 'tl_page', 10, ':b'), $fn(4, 'tl_page', 10, ':c'),
            $fn(5, 'tl_page', 10, ':d'), $fn(6, 'tl_page', 10, ':e'), $fn(7, 'tl_page', 10, ':unused'),
            $fn(8, 'tl_page', 11, ':a'), $fn(9, 'tl_page', 15, ':f'), $fn(10, 'tl_page', 20, ':g'), ['content' => 'Text[nbsp]:n {{date::Y}}'] + $fn(11, 'tl_news', 5, ':n'),
            $fn(12, 'tl_page', 10, ':x'),
        ],
    ]);

    $tokenChecker = new TokenChecker();
    $invalidator = new CacheInvalidator();
    // Stand-in for the DCA of tl_content: rich text fields and palettes (a headline has no "text" field)
    $fields = new class() extends FootnoteFields {
        protected function loadDca(): array
        {
            $rte = ['rte' => 'tinyMCE'];

            return [
                'fields' => [
                    'type' => ['sql' => 'varchar(64)'],
                    'text' => ['sql' => 'mediumtext NULL', 'eval' => $rte],
                    'teaser_text' => ['sql' => 'text NULL', 'eval' => $rte],
                    'plain_note' => ['sql' => 'text NULL', 'eval' => []],
                    'disabled_text' => ['sql' => 'text NULL', 'eval' => $rte + ['footnotes' => false]],
                    'virtual_text' => ['eval' => $rte],
                    'rsce_data' => ['sql' => 'mediumblob NULL'],
                ],
                'palettes' => [
                    'text' => '{type_legend},type,headline;{text_legend},text',
                    'accordion' => '{type_legend},type;{text_legend},text',
                    'headline' => '{type_legend},type,headline',
                    'teaser' => '{type_legend},type;{teaser_legend},teaser_text,plain_note,disabled_text;{text_legend:hide},text',
                    'footnote_list' => '{type_legend},type,headline',
                    'module' => '{type_legend},type,module',
                ],
                'subpalettes' => [],
            ];
        }
    };
    $resolver = new ScopeResolver($db, $tokenChecker, $fields);
    $repository = new FootnoteRepository($db, $invalidator);
    $pageTree = new PageTree($db, $tokenChecker);
    $manager = new FootnoteManager($resolver, $repository, $pageTree);
    // Records the Contao versions instead of writing them (Contao\Versions needs the framework)
    $elementVersions = new class() extends ElementVersions {
        public array $calls = [];
        public function __construct() {}
        public function before(int $elementId, string $container): void { $this->calls[] = ['before', $elementId, $container]; }
        public function after(int $elementId, string $container): void { $this->calls[] = ['after', $elementId, $container]; }
    };
    $maintenance = new FootnoteMaintenance($db, $manager, $resolver, $repository, $pageTree, $invalidator, $elementVersions);
    $sync = new FootnoteScopeSync($resolver, $repository, $manager, $pageTree);
    $translator = new class() implements TranslatorInterface {
        public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
        {
            return $parameters ? $id.'['.implode(',', $parameters).']' : $id;
        }
    };
    $urls = new class(new \Contao\CoreBundle\Framework\ContaoFramework(), new \Contao\CoreBundle\Routing\ContentUrlGenerator()) extends PageUrlResolver {
        public function url(int $pageId): ?string { return '/page-'.$pageId; }
    };

    $p = fn (int $id) => new Scope('tl_page', $id);
    $fail = 0;
    $check = function (string $name, $expected, $actual) use (&$fail) {
        if ($expected === $actual) { echo "OK   $name\n"; return; }
        ++$fail;
        echo "FAIL $name\nExpected: ".var_export($expected, true)."\nActual:   ".var_export($actual, true)."\n";
    };

    // --- Site structure -------------------------------------------------------------------------
    $check('group root of a sub-subpage', 10, $pageTree->groupRootId(13));
    $check('nested group has its own root', 15, $pageTree->groupRootId(16));
    $check('page without group', null, $pageTree->groupRootId(20));
    $check('group pages in tree order, nested group excluded', [10, 11, 12, 13, 14], $pageTree->groupPageIds(10));
    $check('subtree includes nested group', [10, 11, 12, 13, 14, 15, 16], $pageTree->subtreePageIds(10));
    $check('unpublished page is not visible', false, $pageTree->isVisible(14));

    // --- Groups and numbering -------------------------------------------------------------------
    $group = $manager->group($p(12));
    $check('group storage is the root page', 'tl_page.10', $group->storage->key());
    $check('page without group is its own storage', 'tl_page.20', $manager->group($p(20))->storage->key());
    $check('news item is its own group', 'tl_news.5', $manager->group(new Scope('tl_news', 5))->storage->key());

    $check(
        'numbers continue across pages, reused footnotes keep their number, hidden ones and unpublished pages skipped',
        [':intro' => 1, ':a' => 2, ':b' => 3, ':c' => 4, ':d' => 5],
        $manager->numbers($group, $p(12)),
    );
    $check('the edited (unpublished) page counts in the backend', 6, $manager->numbers($group, $p(14))[':e'] ?? null);
    $check('nested group starts at 1', [':f' => 1], $manager->numbers($manager->group($p(16)), $p(16)));

    $check('occurrences of a reused footnote', [
        ['unit' => 'tl_page.11', 'element' => 1100, 'index' => 1, 'id' => 'fnref-3-1100'],
        ['unit' => 'tl_page.12', 'element' => 1200, 'index' => 1, 'id' => 'fnref-3-1200'],
    ], $manager->occurrences($group, $p(12))[':b']);

    $check('list of Kapitel 2 contains the reused footnote 3', [3, 4, 5], array_column($manager->listEntries($group, $p(12)), 'number'));
    $check('list of Kapitel 1', [2, 3], array_column($manager->listEntries($group, $p(11)), 'number'));

    $check(
        'editor state before the nested element',
        ['start' => 5, 'known' => [':intro' => 1, ':a' => 2, ':b' => 3, ':c' => 4], 'visible' => true, 'parentVisible' => true],
        $manager->editorState($group, $p(12), 1203),
    );

    $state = $manager->backendState($p(12));
    $check('backend state: hidden elements of the page', [1201], $state['hidden']);
    $check('backend state: missing footnote', [':missing'], $state['missing']);

    $check('storage of a page inside a group is no longer used', null, $manager->groupForStorage($p(11)));
    $check('storage of the group root', 5, count($manager->groupForStorage($p(10))->units));

    // --- Output in the text ---------------------------------------------------------------------
    $rendered = new RenderedUnits();
    $tagger = new ResponseTagger();
    $listener = new FootnoteRenderListener($resolver, $manager, $repository, $pageTree, $rendered, new RequestStack(new Request('/kapitel-2')), new \Twig\Environment(), $translator, $tagger);
    $model = new ContentModel();
    [$model->id, $model->pid, $model->ptable] = [1200, 120, 'tl_article'];
    $html = $listener($model, $db->t['tl_content'][2]['text']);

    $check('frontend output', 'K2<sup id="fnref-4-1200"><a href="/kapitel-2#fn-4">[4]</a></sup> <sup id="fnref-3-1200"><a href="/kapitel-2#fn-3">[3]</a></sup> ', $html);
    sort($tagger->tags);
    $check('cache tags of the response', [
        'contao.db.tl_footnotes.3', 'contao.db.tl_footnotes.4',
        'klausmedia.footnotes.page.1', 'klausmedia.footnotes.page.10', 'klausmedia.footnotes.page.11',
        'klausmedia.footnotes.page.12', 'klausmedia.footnotes.page.13', 'klausmedia.footnotes.page.14',
    ], $tagger->tags);

    $backendListener = new FootnoteRenderListener($resolver, $manager, $repository, $pageTree, $rendered, new RequestStack(new Request('/contao', ['_scope' => 'backend'])), new \Twig\Environment(), $translator);
    $model2 = new ContentModel();
    [$model2->id, $model2->pid, $model2->ptable] = [1300, 130, 'tl_article'];
    $check('backend preview', 'A2.1<sup class="fn-reference" data-fn-alias=":a" data-fn-scope="tl_page.13" data-fn-ce="1300">[2]</sup>', $backendListener($model2, $db->t['tl_content'][7]['text']));

    // --- Footnote list with back links ----------------------------------------------------------
    $listStack = new RequestStack();

    // Main request of the displayed page (attribute "pageModel" as set by Contao's routing)
    $display = function (string $uri, ?int $pageId, array $attributes = []) use ($listStack): void {
        if (null !== $pageId) {
            $attributes['pageModel'] = new \Contao\PageModel();
            $attributes['pageModel']->id = $pageId;
        }

        $listStack->request = new Request($uri, $attributes);
    };

    $element = function (int $pid, string $ptable): ContentModel {
        $model = new ContentModel();
        [$model->id, $model->pid, $model->ptable] = [1199, $pid, $ptable];

        return $model;
    };

    // The base URI of the back links comes from the request passed to the controller
    $list = new class($resolver, $manager, $pageTree, $urls, $rendered, $listStack, $translator, new \Contao\CoreBundle\InsertTag\InsertTagParser()) extends FootnoteListController {
        public function show(ContentModel $model, ?string $uri = null): array
        {
            $template = new FragmentTemplate();
            $response = $this->getResponse($template, $model, new Request($uri ?? '/'));

            return ['data' => $template->data, 'content' => $response->content];
        }
    };

    $display('/kapitel-1', 11);
    $result = $list->show($element(110, 'tl_article'), '/kapitel-1');
    $check('list of Kapitel 1: numbers', [2, 3], array_column($result['data']['items'], 'number'));
    $check('list of Kapitel 1: back links of footnote 2 (a = here, b = Abschnitt 2.1)', [
        ['href' => '/kapitel-1#fnref-2-1100', 'label' => 'a', 'title' => 'CFB.footnoteJumpBack (a)'],
        ['href' => '/page-13#fnref-2-1300', 'label' => 'b', 'title' => 'CFB.footnoteJumpBackPage[Abschnitt 2.1] (b)'],
    ], $result['data']['items'][0]['backlinks']);

    $display('/kapitel-2', 12);
    $result = $list->show($element(120, 'tl_article'), '/kapitel-2');
    $check('list of Kapitel 2: footnote 3 jumps back to Kapitel 1 and here', ['/page-11#fnref-3-1100', '/kapitel-2#fnref-3-1200'], array_column($result['data']['items'][0]['backlinks'], 'href'));
    $check('list of Kapitel 2: single place gets an arrow', [['href' => '/kapitel-2#fnref-4-1200', 'label' => '↑', 'title' => 'CFB.footnoteJumpBack']], $result['data']['items'][1]['backlinks']);

    $display('/impressum', 20);
    $result = $list->show($element(200, 'tl_article'), '/impressum');
    $check('text of a former text element (now headline) does not count', ['', 'Impressum'], [$resolver->elements($p(20))[0]->text, substr($resolver->elements($p(20))[1]->text, 0, 9)]);
    $check('page without group: two places of the same footnote on one page', ['/impressum#fnref-1-2000', '/impressum#fnref-1-2000-2'], array_column($result['data']['items'][0]['backlinks'], 'href'));

    // --- Footnote list as content element of the theme in the page layout -------------------------
    $display('/kapitel-1', 11);
    $result = $list->show($element(1, 'tl_theme'), '/kapitel-1');
    $check('layout list shows the footnotes of the displayed page', [2, 3], array_column($result['data']['items'], 'number'));
    $check('layout list: back links use the displayed page', '/kapitel-1#fnref-2-1100', $result['data']['items'][0]['backlinks'][0]['href']);

    $display('/kapitel-2', 12);
    $result = $list->show($element(1, 'tl_theme'), '/kapitel-2');
    $check('layout list stays empty if the page has its own list', ['data' => [], 'content' => ''], $result);

    $display('/abschnitt', 13);
    $result = $list->show($element(110, 'tl_article'), '/abschnitt');
    $check('element of another page shows the footnotes of the displayed page', [2], array_column($result['data']['items'], 'number'));
    $check('... with back links to both pages', ['/page-11#fnref-2-1100', '/abschnitt#fnref-2-1300'], array_column($result['data']['items'][0]['backlinks'], 'href'));

    $display('/news-leser/beitrag', 30);
    $result = $list->show($element(1, 'tl_theme'), '/news-leser/beitrag');
    $check('news reader page: nothing as long as no news item has been rendered', ['data' => [], 'content' => ''], $result);

    $newsListener = new FootnoteRenderListener($resolver, $manager, $repository, $pageTree, $rendered, new RequestStack(new Request('/news-leser/beitrag')), new \Twig\Environment(), $translator);
    $newsModel = new ContentModel();
    [$newsModel->id, $newsModel->pid, $newsModel->ptable] = [5000, 5, 'tl_news'];
    $newsListener($newsModel, $db->t['tl_content'][11]['text']);

    $result = $list->show($element(1, 'tl_theme'), '/news-leser/beitrag');
    $check('news reader page: layout list shows the footnotes of the rendered news item', [1], array_column($result['data']['items'], 'number'));
    $check('... with the back link on this page', '/news-leser/beitrag#fnref-1-5000', $result['data']['items'][0]['backlinks'][0]['href']);
    $check('... with basic entities restored ([nbsp]) and insert tags replaced', 'Text&nbsp;:n 2026', $result['data']['items'][0]['content']);

    $display('/contao', null, ['_scope' => 'backend']);
    $result = $list->show($element(1, 'tl_theme'));
    $check('backend: hint instead of an empty preview', '<p class="tl_gray">MSC.footnotes.layoutHint</p>', $result['content']);
    $result = $list->show($element(120, 'tl_article'), '/contao/footnotes/numbers?ptable=tl_page&pid=12');
    $check('backend: list preview marked for the live update (ID, hash, scope)', '<div data-fn-list="1199" data-fn-list-hash="'.md5('rendered').'" data-fn-scope="tl_page.12">rendered</div>', $result['content']);
    $check('backend: back links without the URL of the request, so the hash does not depend on it', ['/page-11#fnref-3-1100', '#fnref-3-1200'], array_column($result['data']['items'][0]['backlinks'] ?? [], 'href'));

    // --- Maintenance -----------------------------------------------------------------------------
    $check('usage counts across the group (hidden elements included)', [':intro' => 1, ':a' => 2, ':b' => 2, ':c' => 1, ':missing' => 1, ':x' => 1, ':d' => 1, ':e' => 1], $maintenance->usageCounts($p(10)));
    $check('orphans: unused footnote and old record of a page that joined the group', [7, 8], array_column($maintenance->findOrphans(), 'id'));
    $check('group size for the module label', 5, $maintenance->groupSize($p(10)));

    // --- Backend module: tree ----------------------------------------------------------------------
    $overview = (new FootnoteOverview($db, $manager, $maintenance, $pageTree))->build();
    $outline = function (array $nodes, int $depth = 0) use (&$outline): array {
        $lines = [];
        foreach ($nodes as $node) {
            $lines[] = str_repeat('  ', $depth).($node['titleKey'] ?? $node['title']).($node['group'] ? ' [group '.$node['group'].']' : '').' ('.$node['total'].')'.($node['open'] ? ' open' : '');
            foreach ($node['footnotes'] as $e) {
                $lines[] = str_repeat('  ', $depth + 1).'['.($e['number'] ?? '-').'] '.$e['excerpt'].($e['alsoOn'] ? ' | also: '.implode(', ', $e['alsoOn']) : '');
            }
            foreach ($node['unused'] as $e) {
                $lines[] = str_repeat('  ', $depth + 1).'unused '.$e['excerpt'];
            }
            array_push($lines, ...$outline($node['children'], $depth + 1));
        }
        return $lines;
    };
    $check('module tree: pages, groups, places, numbers', [
        'Startpunkt (10) open',
        '  Handbuch [group 5] (9) open',
        '    [1] Text :intro',
        '    unused Text :unused',
        '    Kapitel 1 (2)',
        '      [2] Text :a | also: Abschnitt 2.1',
        '      [3] Text :b | also: Kapitel 2',
        '    Kapitel 2 (5)',
        '      [3] Text :b | also: Kapitel 1',
        '      [4] Text :c',
        '      [5] Text :d',
        '      [-] Text :x',
        '      Abschnitt 2.1 (1)',
        '        [2] Text :a | also: Kapitel 1',
        '    Kapitel 3 (1)',
        '      [-] Text :e',
        '    Anhang [group 2] (1) open',
        '      Anhang A (1)',
        '        [1] Text :f',
        '  Impressum (1)',
        '    [1] Text :g',
    ], $outline($overview['pages']));
    $check('module tree: news by archive', ['tl_footnotes.ptables.tl_news (1) open', '  Blog (1) open', '    News 5 (1)', '      [1] Text :n {{date::Y}}'], $outline($overview['news']));
    $check('module tree: orphaned record of a page that joined the group', [[8, 'tl_page.11', 'Kapitel 1']], array_map(fn ($e) => [$e['id'], $e['scope'], $e['scopeTitle']], $overview['orphans']));
    $find = function (array $nodes, string $key) use (&$find): ?array { foreach ($nodes as $n) { if ($n['key'] === $key) { return $n; } if ($r = $find($n['children'], $key)) { return $r; } } return null; };
    $check('links: nested element points to its parent element (element list of the nested element)', [['table' => 'tl_content', 'id' => 1202, 'root' => 'tl_article', 'title' => 'Gruppe', 'type' => 'text']], $find($overview['pages'], 'p12')['footnotes'][2]['links']);
    $check('links: element directly in the article points to the article', [['table' => 'tl_article', 'id' => 110, 'root' => 'tl_article', 'title' => 'Artikel 110', 'type' => '']], $find($overview['pages'], 'p11')['footnotes'][0]['links']);
    $check('links: only the places on this page', [120], array_column($find($overview['pages'], 'p12')['footnotes'][0]['links'], 'id'));
    $check('links: news item', [['table' => 'tl_news', 'id' => 5, 'root' => 'tl_news', 'title' => 'News 5', 'type' => '']], $find($overview['news'], 'n5')['footnotes'][0]['links']);
    $check('links: none for unused and orphaned footnotes', [[], []], [$find($overview['pages'], 'p10')['unused'][0]['links'], $overview['orphans'][0]['links']]);
    $check('element: the only element of the page with the footnote (direct, nested, news)', [1100, 1203, 5000], [$find($overview['pages'], 'p11')['footnotes'][0]['element'], $find($overview['pages'], 'p12')['footnotes'][2]['element'], $find($overview['news'], 'n5')['footnotes'][0]['element']]);
    $check('element: used twice in the same element', 2000, $find($overview['pages'], 'p20')['footnotes'][0]['element']);
    $check('element: only the elements of this page (also used on another page)', [1100, 1300], [$find($overview['pages'], 'p11')['footnotes'][0]['element'], $find($overview['pages'], 'p13')['footnotes'][0]['element']]);
    $check('element: none for unused and orphaned footnotes', [null, null], [$find($overview['pages'], 'p10')['unused'][0]['element'], $overview['orphans'][0]['element']]);
    file_put_contents(fn_test_tmp('overview-data.json'), json_encode($overview, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    // A second element with the same footnote on the page: no direct editor, only the element list
    $db->t['tl_content'][] = $ce(2002, 200, 'tl_article', 3, 'Impressum 2'.$ph(':g'));
    $manager->reset();
    $maintenance->reset();
    $overview2 = (new FootnoteOverview($db, $manager, $maintenance, $pageTree))->build();
    $check('element: none if used in two elements of the page', [null, [200]], [$find($overview2['pages'], 'p20')['footnotes'][0]['element'], array_column($find($overview2['pages'], 'p20')['footnotes'][0]['links'], 'id')]);
    array_pop($db->t['tl_content']);
    $manager->reset();
    $maintenance->reset();

    // --- Switching on a group for the whole website -----------------------------------------------
    $db->t['tl_page'][0]['fn_continuous'] = '1';
    $check('sync copies the footnote of Impressum into the new group', 1, $sync->syncSubtree(1));
    $check('copied record', 'Text :g', $repository->findByScope($p(1))[':g']['content'] ?? null);
    $maintenance->reset();
    $check('old record of Impressum is now an orphan', true, in_array(10, array_column($maintenance->findOrphans(), 'id'), true));
    $db->t['tl_page'][0]['fn_continuous'] = '';
    $maintenance->reset();

    // --- Removing placeholders (module: delete footnote) -----------------------------------------
    $check('placeholders of :b removed from both pages', 2, $maintenance->removePlaceholders($p(10), ':b'));
    $check('versions of the changed elements before and after (restorable)', [
        ['before', 1100, 'tl_article.110'], ['after', 1100, 'tl_article.110'],
        ['before', 1200, 'tl_article.120'], ['after', 1200, 'tl_article.120'],
    ], $elementVersions->calls);
    $check('text of Kapitel 1 without :b', 'K1'.$ph(':a').' ', $db->t['tl_content'][1]['text']);
    $check('page cache tags invalidated', true, in_array('klausmedia.footnotes.page.12', $invalidator->tags, true));
    $check('removing from an unused storage does nothing', 0, $maintenance->removePlaceholders($p(11), ':a'));

    // --- Cache tag callbacks ---------------------------------------------------------------------
    $callback = new CacheTagCallback($resolver, $db, $invalidator);
    $check('content element adds the tag of its page', ['x', 'klausmedia.footnotes.page.13'], $callback->onContentInvalidate(new DataContainer(1300), ['x']));
    $check('nested element adds the tag of its page', ['klausmedia.footnotes.page.12'], $callback->onContentInvalidate(new DataContainer(1203), []));
    $check('news element adds nothing', [], $callback->onContentInvalidate(new DataContainer(5000), []));
    $check('article adds the tag of its page', ['klausmedia.footnotes.page.12'], $callback->onArticleInvalidate(new DataContainer(120), []));
    $check('page adds its own tag', ['klausmedia.footnotes.page.15'], $callback->onPageInvalidate(new DataContainer(15), []));

    // --- Editor configuration next to the text field (no own editor template) ----------------------
    $editorConfig = new EditorConfigProvider($resolver, $manager, new RequestStack(new Request('/contao')),
        new class() implements \Symfony\Component\Routing\Generator\UrlGeneratorInterface { public function generate(string $name, array $parameters = [], int $referenceType = 1): string { return '/contao/'.$name; } },
        $translator,
        new class() implements \Symfony\Component\Security\Csrf\CsrfTokenManagerInterface { public function getToken(string $tokenId): \Symfony\Component\Security\Csrf\CsrfToken { return new \Symfony\Component\Security\Csrf\CsrfToken('token-'.$tokenId); } },
        'contao_csrf_token', '/nonexistent');
    $markerHtml = (new EditorMarkerCallback($editorConfig))(new DataContainer(1300));
    $check('editor marker of the footnote text in the module: same functions as in the dialog', '<span hidden data-footnotes-for="ctrl_content" data-footnotes-config="'.htmlspecialchars('{"footnotes_mode":"footnote_text","footnotes_plugin_url":"/bundles/klausmediacontaofootnotes/js/tinymce-footnotes.js","footnotes_content_css":"/bundles/klausmediacontaofootnotes/css/tinymce-footnotes-content.css"}', ENT_QUOTES).'"></span>', (new EditorMarkerCallback($editorConfig))->onFootnoteContent(new DataContainer(7, 'content')));
    $check('editor marker: hidden element for the textarea', 1, preg_match('~^<span hidden data-footnotes-for="ctrl_text" data-footnotes-config="([^"]+)"></span>$~', $markerHtml, $markerMatch));
    $markerConfig = json_decode(html_entity_decode($markerMatch[1] ?? '', ENT_QUOTES), true);
    // Start 5: :intro, :a, :c, :d before element 1300 (the placeholders of :b were removed above)
    $check('editor marker: group, numbering state and plugin URL', [true, 'tl_page', 10, 5, '/bundles/klausmediacontaofootnotes/js/tinymce-footnotes.js', '/contao/klausmedia_footnotes_api'], [$markerConfig['footnotes_enabled'] ?? null, $markerConfig['footnotes_ptable'] ?? null, $markerConfig['footnotes_pid'] ?? null, $markerConfig['footnotes_start'] ?? null, $markerConfig['footnotes_plugin_url'] ?? null, $markerConfig['footnotes_api_url'] ?? null]);
    $check('editor marker: "edit multiple" uses the input name of the record', true, str_contains((new EditorMarkerCallback($editorConfig))(new DataContainer(1300, 'text_1300')), 'data-footnotes-for="ctrl_text_1300"'));

    // --- Preview mode ----------------------------------------------------------------------------
    $tokenChecker->preview = true;
    $manager->reset();
    $resolver->reset();
    $pageTree->reset();
    $check('preview counts hidden elements and unpublished pages', [':intro' => 1, ':a' => 2, ':c' => 3, ':x' => 4, ':d' => 5, ':e' => 6], $manager->numbers($manager->group($p(12))));

    // --- Other rich text fields and Rocksolid Custom Elements ----------------------------------------
    $tokenChecker->preview = false;
    $maintenance->reset();
    $elementVersions->calls = [];
    $rsceData = fn (array $data) => json_encode($data);
    $db->t['tl_news'][] = ['id' => 6, 'published' => '1', 'start' => '', 'stop' => ''];
    array_push($db->t['tl_content'],
        $ce(6000, 6, 'tl_news', 1, '', '', 'rsce_box') + ['rsce_data' => $rsceData(['title' => 'Box', 'text' => '<p>A'.$ph(':r1').'</p>', 'items' => [['text' => $ph(':r2', ':r1')], ['text' => $ph(':r3')]]])],
        $ce(6001, 6, 'tl_news', 2, 'T'.$ph(':t1'), '', 'teaser') + ['teaser_text' => $ph(':r3', ':t2'), 'disabled_text' => $ph(':zz'), 'plain_note' => $ph(':zz')],
        // Former custom element: its data remains, but is no longer output
        $ce(6002, 6, 'tl_news', 3, 'Text'.$ph(':t3')) + ['rsce_data' => $rsceData(['text' => $ph(':old')])],
    );
    foreach ([':r1', ':r2', ':r3', ':t1', ':t2', ':t3', ':zz', ':old'] as $i => $alias) {
        $db->t['tl_footnotes'][] = $fn(30 + $i, 'tl_news', 6, $alias);
    }
    $news6 = new Scope('tl_news', 6);
    $check('columns: "text" and other rich text fields with a database column', ['text', 'teaser_text'], $fields->columns());
    $check(
        'numbers: JSON of a custom element (lists included), then the fields in the order of the form; disabled, plain and former fields skipped',
        [':r1' => 1, ':r2' => 2, ':r3' => 3, ':t2' => 4, ':t1' => 5, ':t3' => 6],
        $manager->numbers($manager->group($news6), $news6),
    );
    $check('editor state of the second element counts all fields of the first', 4, $manager->editorState($manager->group($news6), $news6, 6001)['start']);
    $check('placeholders of :r1 removed from the JSON', 1, $maintenance->removePlaceholders($news6, ':r1'));
    $check('JSON without :r1, other values unchanged', ['title' => 'Box', 'text' => '<p>A</p>', 'items' => [['text' => $ph(':r2').' '], ['text' => $ph(':r3')]]], json_decode($db->t['tl_content'][count($db->t['tl_content']) - 3]['rsce_data'], true));
    $check('placeholders of :r3 removed from the JSON and the other field', 2, $maintenance->removePlaceholders($news6, ':r3'));
    $check('other field without :r3, "text" unchanged', [$ph(':t2'), 'T'.$ph(':t1')], [trim($db->t['tl_content'][count($db->t['tl_content']) - 2]['teaser_text']), $db->t['tl_content'][count($db->t['tl_content']) - 2]['text']]);
    $check('versions of the changed elements', [6000, 6000, 6000, 6000, 6001, 6001], array_column($elementVersions->calls, 1));
    $check('former custom element: its data is not changed', $rsceData(['text' => $ph(':old')]), $db->t['tl_content'][count($db->t['tl_content']) - 1]['rsce_data']);
    $check('removed JSON list keeps the RSCE format of an empty object', '{}', FootnoteFields::removeAlias('rsce_data', '[]', ':x'));

    // --- Editor of other fields --------------------------------------------------------------------
    $rsceMarker = (new EditorMarkerCallback($editorConfig))->forField(new DataContainer(6001, 'rsce_field_items__0__text'), 'rsce_field_items__0__text');
    $check('editor marker of a field in a list of a custom element', true, str_contains($rsceMarker, 'data-footnotes-for="ctrl_rsce_field_items__0__text"'));
    $rsceConfig = json_decode(html_entity_decode(preg_replace('~^.*data-footnotes-config="([^"]+)".*$~', '$1', $rsceMarker), ENT_QUOTES), true);
    $check('editor marker: element ID for chaining the editors, news item as storage', [6001, 'tl_news', 6], [$rsceConfig['footnotes_element'] ?? null, $rsceConfig['footnotes_ptable'] ?? null, $rsceConfig['footnotes_pid'] ?? null]);
    $numbered = (new EditorMarkerCallback($editorConfig))->forField(new DataContainer(6001, 'note_2'), 'note_2');
    $check('editor marker: a field name ending in a number is not taken for "edit multiple"', true, str_contains($numbered, htmlspecialchars('"footnotes_element":6001', ENT_QUOTES)));

    $GLOBALS['TL_DCA']['tl_content']['fields'] = [
        'text' => ['eval' => ['rte' => 'tinyMCE']],
        'rsce_field_box' => ['eval' => ['rte' => 'tinyMCE'], 'save_callback' => [fn ($v) => '']],
        'rsce_field_off' => ['eval' => ['rte' => 'tinyMCE', 'footnotes' => false]],
        'rsce_field_title' => ['inputType' => 'text'],
    ];
    $fieldsCallback = new \KlausMedia\ContaoFootnotesBundle\EventListener\DataContainer\FootnoteFieldsCallback(new EditorMarkerCallback($editorConfig));
    $fieldsCallback();
    $fieldsCallback();
    $dca = $GLOBALS['TL_DCA']['tl_content']['fields'];
    $check('fields callback: marker and save callback for other rich text fields only, once', [1, 2, 0, 0, 0], [count($dca['rsce_field_box']['xlabel'] ?? []), count($dca['rsce_field_box']['save_callback'] ?? []), count($dca['rsce_field_off']['xlabel'] ?? []), count($dca['rsce_field_title']['xlabel'] ?? []), count($dca['text']['xlabel'] ?? [])]);
    $check('fields callback: placeholders normalized before the save callback of RSCE', $ph(':n'), $dca['rsce_field_box']['save_callback'][0]('<span class="footnote-link" data-footnote-alias=":n" contenteditable="false">3</span>'));
    $check('fields callback: marker of the field', true, str_contains($dca['rsce_field_box']['xlabel'][0](new DataContainer(6001, 'rsce_field_box')), 'data-footnotes-for="ctrl_rsce_field_box"'));
    $GLOBALS['TL_DCA']['tl_content']['fields']['text']['eval']['footnotes'] = false;
    $check('"text" can be disabled as well', '', (new EditorMarkerCallback($editorConfig))(new DataContainer(1300)));
    unset($GLOBALS['TL_DCA']);

    exit($fail ? 1 : 0);
}
