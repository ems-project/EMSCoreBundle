<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Twig;

use EMS\CoreBundle\Core\Dashboard\DashboardManager;
use EMS\CoreBundle\Core\User\UserManager;
use EMS\CoreBundle\Entity\Dashboard;
use EMS\CoreBundle\Entity\WysiwygProfile;
use EMS\CoreBundle\Routes;
use EMS\CoreBundle\Service\ContentTypeService;
use EMS\CoreBundle\Service\WysiwygStylesSetService;
use EMS\Helpers\Standard\Json;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;

readonly class WysiwygExtension
{
    public function __construct(
        private WysiwygStylesSetService $wysiwygStylesSetService,
        private UserManager $userManager,
        private UrlGeneratorInterface $urlGenerator,
        private DashboardManager $dashboardManager,
        private ContentTypeService $contentTypeService,
    ) {
    }

    /**
     * @return array{
     *     config: array<mixed>,
     *     styles: array<mixed>,
     *     editor: string,
     *     linkTypes: array<int, string[]>
     * }
     */
    #[AsTwigFunction(name: 'emsco_wysiwyg_info')]
    public function getInfo(): array
    {
        $config = \array_merge_recursive($this->getDefaultConfig(), $this->getConfig());

        return [
            'config' => $config,
            'styles' => $this->getStyles(),
            'editor' => $this->getEditor(),
            'linkTypes' => $this->contentTypeService->getLinkTypes(
                allContentTypes: $config['ems']['urlAllContentTypes'] ?? false
            ),
        ];
    }

    /**
     * @return array<mixed>
     */
    private function getConfig(): array
    {
        $profile = $this->userManager->getUser()?->getWysiwygProfile();

        if (null === $profile || null === $profileConfig = $profile->getConfig()) {
            return [];
        }

        $config = Json::decode($profileConfig);
        $config['ems']['mediaContentType'] ??= 'media_file';

        if (isset($config['ems']['paste'])) {
            $config['emsAjaxPaste'] = $this->urlGenerator->generate('emsco_wysiwyg_ajax_paste', [
                'wysiwygProfileId' => $profile->getId(),
            ]);
        }

        return $config;
    }

    private function getEditor(): string
    {
        $profile = $this->userManager->getUser()?->getWysiwygProfile();
        if (null === $profile) {
            return WysiwygProfile::CKEDITOR4;
        }

        return $profile->getEditor();
    }

    /**
     * @return array<string, mixed>
     */
    private function getDefaultConfig(): array
    {
        $config = [
            'imageUploadUrl' => $this->urlGenerator->generate('ems_image_upload_url'),
            'imageBrowser_listUrl' => $this->urlGenerator->generate('ems_images_index'),
            'imageCropUrl' => $this->urlGenerator->generate(Routes::WYSIWYG_IMAGE_CROP),
            'ems_filesUrl' => $this->urlGenerator->generate('ems_core_uploaded_file_wysiwyg_index'),
            'searchUrl' => $this->urlGenerator->generate('elasticsearch.api.search'),
            'url' => [
                'browseUploadedFiles' => $this->urlGenerator->generate(Routes::BROWSE_UPLOADED_FILES),
            ],
        ];

        foreach (Dashboard::DASHBOARD_BROWSERS as $definition) {
            if (($dashboard = $this->dashboardManager->getDefinition($definition)) instanceof Dashboard) {
                $config['emsBrowsers'][$definition] = [
                    'label' => $dashboard->getLabel(),
                    'url' => $this->urlGenerator->generate('emsco_dashboard_browse', [
                        'dashboardName' => $dashboard->getName(),
                    ]),
                    'urlModal' => $this->urlGenerator->generate(Routes::BROWSE_DASHBOARD, [
                        'dashboardName' => $dashboard->getName(),
                    ]),
                ];
            }
        }

        return $config;
    }

    /**
     * @return array<mixed>
     */
    private function getStyles(): array
    {
        $styles = [];
        $styleSets = $this->wysiwygStylesSetService->getStylesSets();

        foreach ($styleSets as $styleSet) {
            $styles[] = [
                'name' => $styleSet->getName(),
                'config' => Json::decode($styleSet->getConfig()),
            ];
        }

        return $styles;
    }
}
