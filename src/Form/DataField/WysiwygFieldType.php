<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Form\DataField;

use EMS\CommonBundle\Common\ImageEditorSettings;
use EMS\CommonBundle\Helper\EmsFields;
use EMS\CommonBundle\Storage\StorageManager;
use EMS\CoreBundle\Entity\DataField;
use EMS\CoreBundle\Entity\FieldType;
use EMS\CoreBundle\Form\Field\AnalyzerPickerType;
use EMS\CoreBundle\Form\Field\WysiwygStylesSetPickerType;
use EMS\CoreBundle\Routes;
use EMS\CoreBundle\Service\ElasticsearchService;
use EMS\CoreBundle\Service\WysiwygStylesSetService;
use EMS\Helpers\Standard\Json;
use EMS\Helpers\Standard\Locale;
use EMS\Helpers\Standard\Type;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType as TextareaSymfonyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormRegistryInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Intl\Locales;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Translation\TranslatableMessage;

use function Symfony\Component\Translation\t;

class WysiwygFieldType extends DataFieldType
{
    public function __construct(
        AuthorizationCheckerInterface $authorizationChecker,
        FormRegistryInterface $formRegistry,
        ElasticsearchService $elasticsearchService,
        TokenStorageInterface $tokenStorage,
        private readonly RouterInterface $router,
        private readonly WysiwygStylesSetService $wysiwygStylesSetService,
        private readonly StorageManager $storageManager,
    ) {
        parent::__construct($authorizationChecker, $formRegistry, $elasticsearchService, $tokenStorage);
    }

    #[\Override]
    public function generateMcpSchema(FieldType $fieldType, callable $buildObjectSchema, bool $isOutputSchema = false): array
    {
        return ['type' => 'string'];
    }

    #[\Override]
    public function getLabel(): TranslatableMessage
    {
        return t('field_type.wysiwyg', [], 'emsco-core');
    }

    #[\Override]
    public static function getIcon(): string
    {
        return 'fa fa-newspaper-o';
    }

    #[\Override]
    public function getParent(): string
    {
        return TextareaSymfonyType::class;
    }

    /**
     * @param FormInterface<mixed> $form
     * @param array<string, mixed> $options
     */
    #[\Override]
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        /* get options for twig context */
        parent::buildView($view, $form, $options);
        $view->vars['icon'] = $options['icon'];
        $attr = $view->vars['attr'];
        if (empty($attr['class'])) {
            $attr['class'] = '';
        }

        $styleSetName = $options['styles_set'] ?? null;
        $formatTags = $options['format_tags'] ?? null;
        $contentCss = $options['content_css'] ?? null;
        $styleSet = $this->wysiwygStylesSetService->getByName($styleSetName);
        if (null !== $styleSet) {
            $formatTags ??= $styleSet->getFormatTags();
            $contentCss ??= $styleSet->getContentCss();
            $assets = $styleSet->getAssets();
            $hash = $assets['sha1'] ?? null;
            $isPathInArchive = '' !== \trim($contentCss ?? '') && !\str_contains($contentCss, './') && 1 !== \preg_match('~^(?:https?:)?//~i', $contentCss);
            if ($hash && $contentCss && $isPathInArchive) {
                try {
                    $contentCss = $this->router->generate('ems_asset_in_archive', [
                        'hash' => $hash,
                        'path' => $contentCss,
                    ]);
                } catch (\Throwable) {
                    $contentCss = \sprintf('/bundles/%s/%s', $hash, \rtrim($contentCss, " \f\n\r\t\v\0\\/"));
                }
            }
            $attr['data-table-default-css'] = $styleSet->getTableDefaultCss();
        }

        if (isset($options['language'])) {
            $attr['data-lang'] = Locale::getLanguage($options['language']);
        } elseif (isset($options['locale'])) {
            $attr['data-lang'] = $options['locale'];
        }

        $attr['data-referrer-ems-id'] = $options['referrer-ems-id'] ?? false;
        $attr['data-height'] = $options['height'];
        $attr['data-format-tags'] = $formatTags;
        $attr['data-styles-set'] = $styleSetName;
        $attr['data-content-css'] = $contentCss;
        $attr['class'] .= ' ems-wysiwyg-revision';
        $view->vars['attr'] = $attr;
    }

    #[\Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        /* set the default option value for this kind of compound field */
        parent::configureOptions($resolver);
        $resolver->setDefault('icon', null);
        $resolver->setDefault('language', null);
        $resolver->setDefault('height', 400);
        $resolver->setDefault('format_tags', '');
        $resolver->setDefault('styles_set', 'default');
        $resolver->setDefault('content_css', '');
        $resolver->setDefault('styles_set_preview', false);
    }

    /**
     * @param array<mixed> $data
     */
    #[\Override]
    public function reverseViewTransform($data, FieldType $fieldType): DataField
    {
        $assetPath = $this->router->generate('ems_asset', [
            'hash_config' => '__hash_config__',
            'hash' => '__hash__',
            'filename' => '__filename__',
        ]);

        $out = \preg_replace_callback(
            '#(?<target>src|href)="('.\substr($assetPath, 0, \strlen($assetPath) - 37).'(?<config>[a-f0-9]+)/(?<hash>[a-f0-9]+)/(?<filename>[^"]+))"#i',
            function ($matches) {
                $assetConfig = Json::decode($this->storageManager->getContents($matches['config']));
                $query = \http_build_query([
                    'type' => $assetConfig[EmsFields::ASSET_CONFIG_MIME_TYPE] ?? 'application/bin',
                    'name' => $matches['filename'],
                ]);
                if (null !== ImageEditorSettings::getResizedHash($assetConfig)) {
                    $query .= \sprintf('&%s=%s', ImageEditorSettings::QUERY_PARAMETER, $matches['config']);
                }

                return \sprintf('%s="ems://asset:%s?%s"', $matches['target'], $matches['hash'], $query);
            },
            $data
        );

        $path = $this->router->generate('ems_file_view', ['sha1' => '__SHA1__'], UrlGeneratorInterface::ABSOLUTE_PATH);
        $out = \preg_replace_callback(
            '/('.\preg_quote(\substr($path, 0, \strlen($path) - 8), '/').')([^\n\r"\'\?]*)/i',
            fn ($matches) => 'ems://asset:'.$matches[2],
            $out
        );

        $path = $this->router->generate(Routes::DATA_LINK, ['key' => '__KEY__'], UrlGeneratorInterface::ABSOLUTE_PATH);
        $out = \preg_replace_callback(
            '/('.\preg_quote(\substr($path, 0, \strlen($path) - 7), '/').')(?P<key>[^\n\r"\'\?]*)/i',
            fn ($matches) => 'ems://'.$matches['key'],
            Type::string($out)
        );

        if ('' === $out) {
            $out = null;
        }

        return parent::reverseViewTransform($out, $fieldType);
    }

    #[\Override]
    public function viewTransform(DataField $dataField)
    {
        $out = parent::viewTransform($dataField);

        if (!\is_string($out)) {
            return '';
        }
        $path = $this->router->generate('ems_file_view', ['sha1' => '__SHA1__'], UrlGeneratorInterface::ABSOLUTE_PATH);
        $path = \substr($path, 0, \strlen($path) - 8);

        $collectedAssets = [];
        $out = \preg_replace_callback(
            '/(ems:\/\/asset:)([^\n\r"\'\?]*)(\?[^\n\r"\']*)?/i',
            function ($matches) use ($path, &$collectedAssets) {
                \parse_str(\html_entity_decode(\substr($matches[3] ?? '', 1)), $result);
                $collectedAssets[$matches[2]] = Type::string($result['name'] ?? $matches[2]);

                $routeParameters = ImageEditorSettings::getLinkRouteParameters($matches[2], $result);
                if (null !== $routeParameters) {
                    return $this->router->generate('ems_asset', $routeParameters);
                }

                return $path.$matches[2].($matches[3] ?? '');
            },
            $out
        );
        $path = $this->router->generate(Routes::DATA_LINK, ['key' => '__KEY__'], UrlGeneratorInterface::ABSOLUTE_PATH);
        $out = \preg_replace_callback(
            '/ems:\/\/(?P<key>file:([^\n\r"\'\?]*))/i',
            fn ($matches) => \str_replace('__KEY__', $matches['key'], $path),
            Type::string($out)
        );

        foreach ($this->storageManager->heads(...\array_keys($collectedAssets)) as $hash) {
            if (true === $hash) {
                continue;
            }
            $dataField->addMessage(\sprintf('File "%s" missing, please try to upload it again.', $collectedAssets[$hash]));
        }

        return $out;
    }

    #[\Override]
    public function getDefaultOptions(string $name): array
    {
        $out = parent::getDefaultOptions($name);

        $out['displayOptions']['height'] = 200;
        $out['displayOptions']['format_tags'] = '';
        $out['displayOptions']['styles_set'] = 'default';
        $out['displayOptions']['content_css'] = '';

        return $out;
    }

    #[\Override]
    public function buildOptionsForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildOptionsForm($builder, $options);
        $optionsForm = $builder->get('options');

        if ($optionsForm->has('mappingOptions')) {
            $optionsForm->get('mappingOptions')
                ->add('analyzer', AnalyzerPickerType::class)
                ->add('copy_to', TextType::class, [
                    'label' => t('field.copy_to', [], 'emsco-core'),
                    'required' => false,
                ]);
        }
        $optionsForm->get('displayOptions')
            ->add('language', ChoiceType::class, [
                'label' => t('field.language', [], 'emsco-core'),
                'required' => false,
                'choices' => \array_flip(Locales::getNames()),
                'choice_translation_domain' => false,
            ])
            ->add('height', IntegerType::class, [
                'label' => t('field.height', [], 'emsco-core'),
                'required' => false,
            ])
            ->add('styles_set', WysiwygStylesSetPickerType::class, [
                'label' => t('field.styles_set', [], 'emsco-core'),
                'required' => false,
            ])
            ->add('styles_set_preview', CheckboxType::class, [
                'label' => t('field.is_styles_set_preview', [], 'emsco-core'),
                'required' => false,
            ])
            ->add('format_tags', TextType::class, [
                'required' => false,
                'label' => t('field.format_tags', [], 'emsco-core'),
                'help' => t('help.override_styles_set_config', [], 'emsco-core'),
            ])
            ->add('content_css', TextType::class, [
                'required' => false,
                'label' => t('field.content_css', [], 'emsco-core'),
                'help' => t('help.override_styles_set_config', [], 'emsco-core'),
            ])
        ;
    }
}
