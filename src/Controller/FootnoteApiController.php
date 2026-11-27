<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Controller;

use Contao\Config;
use Contao\Controller;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\Input;
use Contao\StringUtil;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteManager;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteParser;
use KlausMedia\ContaoFootnotesBundle\Footnote\FootnoteRepository;
use KlausMedia\ContaoFootnotesBundle\Footnote\PageTree;
use KlausMedia\ContaoFootnotesBundle\Footnote\Scope;
use KlausMedia\ContaoFootnotesBundle\Footnote\ScopeResolver;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Backend endpoints of the TinyMCE plugin and the live update of the element list.
 *
 * GET  api?ptable=tl_page&pid=1                         → all footnotes of the scope
 * POST api {ptable, pid, alias, content, REQUEST_TOKEN} → create or update a footnote
 * GET  numbers?ptable=tl_page&pid=1                     → current numbers of the scope and its rendered footnote lists
 */
class FootnoteApiController
{
    public function __construct(
        private readonly FootnoteRepository $repository,
        private readonly FootnoteManager $manager,
        private readonly PageTree $pageTree,
        private readonly ScopeResolver $scopeResolver,
        private readonly ContaoFramework $framework,
        private readonly Security $security,
        #[Autowire(service: 'contao.csrf.token_manager')]
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        #[Autowire('%contao.csrf_token_name%')]
        private readonly string $csrfTokenName,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        if (!$this->security->isGranted('ROLE_USER') || !$this->security->isGranted(ContaoCorePermissions::USER_CAN_EDIT_FIELD_OF_TABLE, 'tl_content::text')) {
            return new JsonResponse(['error' => 'Access denied'], JsonResponse::HTTP_FORBIDDEN);
        }

        if ($request->isMethod('POST')) {
            return $this->save($request);
        }

        $scope = $this->createScope($request->query->get('ptable'), $request->query->get('pid'));

        if (null === $scope) {
            return new JsonResponse(['error' => 'Invalid scope'], JsonResponse::HTTP_BAD_REQUEST);
        }

        return new JsonResponse($this->listFootnotes($scope));
    }

    public function numbers(Request $request): JsonResponse
    {
        if (!$this->security->isGranted('ROLE_USER')) {
            return new JsonResponse(['error' => 'Access denied'], JsonResponse::HTTP_FORBIDDEN);
        }

        $scope = $this->createScope($request->query->get('ptable'), $request->query->get('pid'));

        if (null === $scope) {
            return new JsonResponse(['error' => 'Invalid scope'], JsonResponse::HTTP_BAD_REQUEST);
        }

        $state = $this->manager->backendState($scope);
        $state['numbers'] = (object) $state['numbers'];
        $state['lists'] = (object) $this->renderLists($scope);

        $response = new JsonResponse($state);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    /**
     * The footnote lists of the page or news item, rendered like the preview in the element list
     * (see tl_content::addCteType()), so that the live update can replace them.
     *
     * @return array<int, string> element ID => HTML
     */
    private function renderLists(Scope $unit): array
    {
        $lists = [];

        foreach ($this->scopeResolver->elements($unit) as $element) {
            if ('footnote_list' !== $element->type) {
                continue;
            }

            $this->framework->initialize();

            try {
                $html = $this->framework->getAdapter(Controller::class)->getContentElement($element->id);
                $lists[$element->id] = $this->framework->getAdapter(StringUtil::class)->insertTagToSrc($html);
            } catch (\Throwable) {
                // The preview of the element list shows the error; the live update just skips the list
            }
        }

        return $lists;
    }

    private function save(Request $request): JsonResponse
    {
        try {
            $data = $request->toArray();
        } catch (\Throwable) {
            return new JsonResponse(['error' => 'Invalid JSON'], JsonResponse::HTTP_BAD_REQUEST);
        }

        // Contao's request token listener does not check JSON requests
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken($this->csrfTokenName, (string) ($data['REQUEST_TOKEN'] ?? '')))) {
            return new JsonResponse(['error' => 'Invalid request token'], JsonResponse::HTTP_BAD_REQUEST);
        }

        $scope = $this->createScope($data['ptable'] ?? null, $data['pid'] ?? null);
        $alias = (string) ($data['alias'] ?? '');
        $content = $this->sanitize((string) ($data['content'] ?? ''));

        if (null === $scope || !FootnoteParser::isValidAlias($alias) || '' === $content) {
            return new JsonResponse(['error' => 'Missing or invalid parameters'], JsonResponse::HTTP_BAD_REQUEST);
        }

        $this->repository->save($scope, $alias, $content);

        return new JsonResponse(['success' => true, 'alias' => $alias]);
    }

    /**
     * The footnotes of a storage scope for the "reuse" dialog: used ones first (by number), each with
     * the page of its first use when the numbering spans several pages.
     *
     * @return list<array{alias: string, content: string, number: int|null, page: string|null}>
     */
    private function listFootnotes(Scope $storage): array
    {
        $group = $this->manager->groupForStorage($storage);

        if (null === $group) {
            return [];
        }

        $numbers = $this->manager->numbers($group);
        $occurrences = $this->manager->occurrences($group);
        $footnotes = [];

        foreach ($this->repository->findByScope($storage) as $alias => $record) {
            $firstUnit = isset($occurrences[$alias][0]) ? Scope::fromKey($occurrences[$alias][0]['unit']) : null;

            $footnotes[] = [
                'alias' => $record['alias'],
                'content' => $record['content'],
                'number' => $numbers[$alias] ?? null,
                'page' => $group->continuous && 'tl_page' === $firstUnit?->ptable ? $this->pageTree->title($firstUnit->pid) : null,
            ];
        }

        usort(
            $footnotes,
            static fn (array $a, array $b): int => [null === $a['number'], $a['number']] <=> [null === $b['number'], $b['number']],
        );

        return $footnotes;
    }

    /**
     * Applies the same HTML filter as Contao does for rich text fields.
     */
    private function sanitize(string $html): string
    {
        $this->framework->initialize();

        $config = $this->framework->getAdapter(Config::class);

        return trim($this->framework->getAdapter(Input::class)->stripTags($html, $config->get('allowedTags'), $config->get('allowedAttributes')));
    }

    private function createScope(mixed $ptable, mixed $pid): ?Scope
    {
        if (!\is_string($ptable) || !Scope::isSupportedTable($ptable) || (int) $pid < 1) {
            return null;
        }

        return new Scope($ptable, (int) $pid);
    }
}
