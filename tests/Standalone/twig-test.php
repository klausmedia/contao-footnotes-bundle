<?php

declare(strict_types=1);

// Renders footnote_overview.html.twig with real Twig and the data written by integration-test.php.
// Contao's Twig functions and the translator are replaced by simple stand-ins.

require __DIR__.'/bootstrap.php';

fn_require_mbstring();

if (!fn_require_twig()) {
    echo "SKIPPED: Twig not found (run composer install or set FN_TWIG_SRC to the src directory of twig/twig)\n";
    exit(0);
}

$dataFile = fn_test_tmp('overview-data.json');

if (!is_file($dataFile)) {
    echo "FAIL Run integration-test.php first, it writes $dataFile\n";
    exit(1);
}

$twig = new \Twig\Environment(new \Twig\Loader\FilesystemLoader(), ['strict_variables' => true, 'autoescape' => 'html']);
$twig->getLoader()->addPath(FN_BUNDLE_DIR.'/contao/templates', 'Contao');
// Symfony's trans_default_domain tag: parsed and ignored. Declared here, because Twig is only loadable now.
$twig->addTokenParser(new class() extends \Twig\TokenParser\AbstractTokenParser {
    public function parse(\Twig\Token $token): \Twig\Node\Node
    {
        $this->parser->parseExpression();
        $this->parser->getStream()->expect(\Twig\Token::BLOCK_END_TYPE);

        return new \Twig\Node\Nodes([]);
    }

    public function getTag(): string
    {
        return 'trans_default_domain';
    }
});
// The domain is appended, so that the tests can check it (the default domain is not applied here)
$twig->addFilter(new \Twig\TwigFilter('trans', static fn (string $id, array $p = [], ?string $domain = null) => $id.($p ? '['.implode(',', $p).']' : '').'@'.$domain));
$twig->addFunction(new \Twig\TwigFunction('backend_icon', static fn (string $icon, string $alt = '') => '<img src="'.$icon.'" alt="'.$alt.'">', ['is_safe' => ['html']]));

$data = json_decode(file_get_contents($dataFile), true);

// What FootnoteTable adds with the Contao framework: icons, operations and URLs
$decorate = static function (array $nodes) use (&$decorate): array {
    foreach ($nodes as &$node) {
        $node['icon'] = '<img src="'.$node['kind'].'.svg">';

        foreach (['footnotes', 'unused'] as $key) {
            foreach ($node[$key] as &$entry) {
                $entry['operations'] = '<div class="operations">ops '.$entry['id'].'</div>';

                foreach ($entry['links'] as &$link) {
                    $link['href'] = '/contao?do=article&amp;table=tl_content&amp;id='.$link['id'];
                }

                unset($link);
            }

            unset($entry);
        }

        $node['children'] = $decorate($node['children']);
    }

    return $nodes;
};

$orphans = array_map(static fn (array $entry) => $entry + ['operations' => '<div class="operations">ops '.$entry['id'].'</div>'], $data['orphans']);

$html = $twig->render('@Contao/backend/footnote_overview.html.twig', [
    'global_operations' => '<div id="tl_buttons">global</div>',
    'pages' => $decorate($data['pages']),
    'news' => $decorate($data['news']),
    'orphans' => $orphans,
]);

// Used by js/overview-test.mjs
file_put_contents(fn_test_tmp('overview.html'), $html);

$empty = $twig->render('@Contao/backend/footnote_overview.html.twig', ['global_operations' => '', 'pages' => [], 'news' => [], 'orphans' => []]);

$fail = 0;
$check = static function (string $name, bool $ok) use (&$fail): void {
    echo ($ok ? 'OK   ' : 'FAIL ').$name."\n";
    $fail += $ok ? 0 : 1;
};

$check('nodes', 13 === substr_count($html, 'data-fn-node="'));
$check('entries (incl. orphan)', 14 === substr_count($html, 'data-fn-entry '));
$check('group badge', str_contains($html, 'tl_footnotes.continuousGroup[5]@contao_tl_footnotes'));
$check('count', str_contains($html, 'tl_footnotes.count[9]@contao_tl_footnotes'));
$check('also on', str_contains($html, 'tl_footnotes.alsoOn[Abschnitt 2.1]@contao_tl_footnotes'));
$check('also on below the text', 1 === preg_match('~<div class="fn-text">\s*<div class="fn-excerpt">.*?</div>\s*<div class="fn-meta">tl_footnotes\.alsoOn~s', $html));
$check('number placeholder', str_contains($html, '[–]'));
$check('unused badge', str_contains($html, 'tl_footnotes.unused@contao_tl_footnotes'));
$check('orphan scope', str_contains($html, 'Kapitel 1 (ID 11)'));
$check('section title', str_contains($html, 'tl_footnotes.ptables.tl_news@contao_tl_footnotes'));
$check('orphans title', str_contains($html, 'tl_footnotes.orphans@contao_tl_footnotes'));
$check('operations', str_contains($html, 'ops 8') && str_contains($html, 'data-contao--operations-menu-record-id-value="8"'));
$check('filter text escaped/lowercase', str_contains($html, 'data-fn-text="text :intro"'));
$check('element list link, href not double-encoded', str_contains($html, 'href="/contao?do=article&amp;table=tl_content&amp;id=120" class="fn-goto" title="tl_footnotes.goToElements[Artikel 120]@contao_tl_footnotes"'));
$check('single link without text label', !str_contains($html, '<span>Artikel 120</span>'));
$check('Contao structure: filter column and content', str_contains($html, 'class="tl_show_all fn-overview"') && str_contains($html, 'id="tl_content_filter" class="tl_form content-filter"') && strpos($html, 'content-filter') < strpos($html, 'class="content-inner"') && strpos($html, 'class="content-inner"') < strpos($html, 'id="tl_buttons"'));
$check('search fieldset like Contao', str_contains($html, '<fieldset class="tl_search tl_subpanel">') && str_contains($html, 'MSC.keyword@contao_default'));
$check('empty: no filter form, no element count', !str_contains($empty, 'tl_content_filter') && !str_contains($empty, 'contao--element-count'));
$check('empty state', str_contains($empty, 'tl_footnotes.empty@') && !str_contains($empty, 'data-fn-filter'));

exit($fail ? 1 : 0);
