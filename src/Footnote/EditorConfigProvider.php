<?php

declare(strict_types=1);

namespace KlausMedia\ContaoFootnotesBundle\Footnote;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Builds the configuration of the footnote editor plugin (output by EditorMarkerCallback).
 */
class EditorConfigProvider
{
    private const I18N_KEYS = [
        'modalTitle', 'buttonCancel', 'buttonSave', 'tooltip', 'tabNew', 'tabReuse', 'search', 'searchPlaceholder',
        'noneFound', 'selectFirst', 'saveError', 'connectionError', 'parentHidden', 'disabled', 'reuseUnused',
    ];

    public function __construct(
        private readonly ScopeResolver $scopeResolver,
        private readonly FootnoteManager $manager,
        private readonly RequestStack $requestStack,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'contao.csrf.token_manager')]
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        #[Autowire('%contao.csrf_token_name%')]
        private readonly string $csrfTokenName,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * @param string      $selector ID of the textarea, e.g. "ctrl_text" or "ctrl_text_12" in "edit multiple" mode
     * @param string|null $field    name of the field; if the selector is "ctrl_" plus the field name, the element
     *                              ID is not taken from the selector (a field may be called e.g. "text_2")
     *
     * @return array<string, mixed>
     */
    public function getOptions(string $selector, int $fallbackElementId, ?string $field = null): array
    {
        $elementId = 'ctrl_'.$field !== $selector && preg_match('/_(\d+)$/', $selector, $match) ? (int) $match[1] : $fallbackElementId;
        $unit = $elementId > 0 ? $this->scopeResolver->forContentElementId($elementId) : null;
        $group = $unit ? $this->manager->group($unit) : null;

        // New footnotes are stored in the group, so that they can be reused on all of its pages
        $options = [
            'footnotes_enabled' => null !== $group,
            'footnotes_ptable' => $group?->storage->ptable ?? '',
            'footnotes_pid' => $group?->storage->pid ?? 0,
            'footnotes_start' => 1,
            'footnotes_known' => new \stdClass(),
            'footnotes_parent_hidden' => false,
            // Several editors of the same element continue the numbering of each other
            'footnotes_element' => null !== $group ? $elementId : 0,
            'footnotes_plugin_url' => $this->asset('js/tinymce-footnotes.js'),
            'footnotes_api_url' => $this->urlGenerator->generate('klausmedia_footnotes_api'),
            'footnotes_request_token' => $this->csrfTokenManager->getToken($this->csrfTokenName)->getValue(),
            'footnotes_layout_css' => $this->asset('css/tinymce-footnotes-layout.css'),
            'footnotes_content_css' => $this->asset('css/tinymce-footnotes-content.css'),
            'footnotes_i18n' => $this->getTranslations(),
        ];

        if (null !== $unit && null !== $group) {
            $state = $this->manager->editorState($group, $unit, $elementId);
            $options['footnotes_start'] = $state['start'];
            $options['footnotes_known'] = (object) $state['known'];
            $options['footnotes_parent_hidden'] = !$state['parentVisible'];
        }

        return $options;
    }

    /**
     * Editor of the footnote text (backend module): the same functions as the editor in the footnote dialog.
     *
     * @return array<string, string>
     */
    public function getFootnoteTextOptions(): array
    {
        return [
            'footnotes_mode' => 'footnote_text',
            'footnotes_plugin_url' => $this->asset('js/tinymce-footnotes.js'),
            'footnotes_content_css' => $this->asset('css/tinymce-footnotes-content.css'),
        ];
    }

    public function asset(string $path): string
    {
        $file = $this->projectDir.'/public/bundles/klausmediacontaofootnotes/'.$path;
        $version = is_file($file) ? '?v='.filemtime($file) : '';
        $basePath = $this->requestStack->getCurrentRequest()?->getBasePath() ?? '';

        return $basePath.'/bundles/klausmediacontaofootnotes/'.$path.$version;
    }

    /**
     * @return array<string, string>
     */
    private function getTranslations(): array
    {
        $i18n = [];

        foreach (self::I18N_KEYS as $key) {
            $i18n[$key] = $this->translator->trans('MSC.footnotes.'.$key, [], 'contao_default');
        }

        return $i18n;
    }
}
