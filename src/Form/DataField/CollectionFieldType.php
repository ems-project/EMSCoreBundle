<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Form\DataField;

use EMS\CommonBundle\Contracts\Log\LocalizedLoggerInterface;
use EMS\CoreBundle\Entity\DataField;
use EMS\CoreBundle\Entity\FieldType;
use EMS\CoreBundle\Form\Field\IconPickerType;
use EMS\CoreBundle\Form\Form\EmsCollectionType;
use EMS\CoreBundle\Service\DataService;
use EMS\CoreBundle\Service\ElasticsearchService;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormRegistryInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Translation\TranslatableMessage;

use function Symfony\Component\Translation\t;

class CollectionFieldType extends DataFieldType
{
    public function __construct(
        AuthorizationCheckerInterface $authorizationChecker,
        FormRegistryInterface $formRegistry,
        ElasticsearchService $elasticsearchService,
        TokenStorageInterface $tokenStorage,
        private readonly DataService $dataService,
        private readonly LocalizedLoggerInterface $logger,
    ) {
        parent::__construct($authorizationChecker, $formRegistry, $elasticsearchService, $tokenStorage);
    }

    #[\Override]
    public function generateMcpSchema(FieldType $fieldType, callable $buildObjectSchema, bool $isOutputSchema = false): array
    {
        return [
            'type' => 'array',
            'items' => $buildObjectSchema($fieldType->getValidChildren()),
        ];
    }

    #[\Override]
    public function getLabel(): TranslatableMessage
    {
        return t('field_type.collection', [], 'emsco-core');
    }

    #[\Override]
    public static function getIcon(): string
    {
        return 'fa fa-plus fa-rotate';
    }

    #[\Override]
    public function importData(DataField $dataField, array|string|int|float|bool|null $sourceArray, bool $isMigration): array
    {
        $migrationOptions = $dataField->giveFieldType()->getMigrationOptions();
        if (!$isMigration || [] === $migrationOptions || !$migrationOptions['protected']) {
            if (!\is_array($sourceArray)) {
                $sourceArray = [$sourceArray];
            }

            $dataField->getChildren()->clear();
            foreach ($sourceArray as $idx => $item) {
                $colItem = new DataField();
                $colItem->setOrderKey($idx);
                $colItem->setFieldType(); // it's a collection item
                foreach ($dataField->giveFieldType()->getChildren() as $grandChildKey => $childFieldType) {
                    /** @var FieldType $childFieldType */
                    if (!$childFieldType->getDeleted()) {
                        $grandChild = new DataField();
                        $grandChild->setOrderKey(0);
                        $grandChild->setParent($colItem);
                        $grandChild->setFieldType($childFieldType);
                        $this->dataService->updateDataStructure($childFieldType, $grandChild);
                        if (\is_array($item)) {
                            $this->dataService->updateDataValue($grandChild, $item, $isMigration);
                        } else {
                            $this->logger->messageWarning(t('message.field_collection_import_array', [
                                'field_name' => $dataField->giveFieldType()->getName(),
                            ], 'emsco-core'), ['import_data' => $item]);
                        }

                        $colItem->addChild($grandChild, $grandChildKey);
                    }
                }

                $dataField->addChild($colItem, $idx);
                $colItem->setParent($dataField);
            }
        }

        return [$dataField->giveFieldType()->getName()];
    }

    #[\Override]
    public function getParent(): string
    {
        return EmsCollectionType::class;
    }

    /**
     * @param FormInterface<mixed> $form
     * @param array<string, mixed> $options
     */
    #[\Override]
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        /* give options for twig context */
        parent::buildView($view, $form, $options);
        $view->vars['icon'] = $options['icon'];
        $view->vars['singularLabel'] = $options['singularLabel'];
        $view->vars['itemBootstrapClass'] = $options['itemBootstrapClass'];
        $view->vars['sortable'] = $options['sortable'];
        $view->vars['collapsible'] = $options['collapsible'];
        $view->vars['labelField'] = $options['labelField'];
    }

    #[\Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        /* set the default option value for this kind of compound field */
        parent::configureOptions($resolver);
        /* an optional icon can't be specified ritgh to the container label */
        $resolver->setDefault('icon', null);
        $resolver->setDefault('singularLabel', null);
        $resolver->setDefault('collapsible', false);
        $resolver->setDefault('sortable', false);
        $resolver->setDefault('itemBootstrapClass', null);
        $resolver->setDefault('labelField', null);
    }

    #[\Override]
    public static function isContainer(): bool
    {
        /* this kind of compound field may contain children */
        return true;
    }

    #[\Override]
    public static function isCollection(): bool
    {
        return true;
    }

    #[\Override]
    public function isValid(DataField &$dataField, ?DataField $parent = null, mixed &$masterRawData = null): bool
    {
        if ($this->hasDeletedParent($parent)) {
            return true;
        }

        $isValid = true;
        // Madatory Validation
        // $isValid = $isValid && $this->isMandatory($dataField);

        $restrictionOptions = $dataField->giveFieldType()->getRestrictionOptions();
        $rawData = $dataField->getRawData();

        if (!empty($restrictionOptions['min']) && (\is_array($rawData) ? \count($rawData) : 0) < $restrictionOptions['min']) {
            if (1 == $restrictionOptions['min']) {
                $dataField->addMessage('At least 1 item is required');
            } else {
                $dataField->addMessage('At least '.$restrictionOptions['min'].' items are required');
            }
            $isValid = false;
        }

        $rawData = $dataField->getRawData();

        if (!empty($restrictionOptions['max']) && \is_array($rawData) && \count($rawData) > $restrictionOptions['max']) {
            $dataField->addMessage('Too many items (max '.$restrictionOptions['max'].')');
            $isValid = false;
        }

        return $isValid;
    }

    #[\Override]
    public function buildOptionsForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildOptionsForm($builder, $options);
        $optionsForm = $builder->get('options');

        if ($optionsForm->has('mappingOptions')) {
            $optionsForm->get('mappingOptions')
                ->add('renumbering', CheckboxType::class, [
                    'label' => t('field.renumbering', [], 'emsco-core'),
                    'required' => false,
                ]);
        }

        // an optional icon can't be specified ritgh to the container label
        $optionsForm->get('displayOptions')->add('singularLabel', TextType::class, [
            'label' => t('field.renumbering', [], 'emsco-core'),
            'required' => false,
        ])->add('itemBootstrapClass', TextType::class, [
            'label' => t('field.item_bootstrap_class', [], 'emsco-core'),
            'required' => false,
        ])->add('labelField', TextType::class, [
            'label' => t('field.label_field', [], 'emsco-core'),
            'required' => false,
        ])->add('icon', IconPickerType::class, [
            'label' => t('field.icon', [], 'emsco-core'),
            'required' => false,
        ])->add('collapsible', CheckboxType::class, [
            'label' => t('field.collapsible', [], 'emsco-core'),
            'required' => false,
        ])->add('sortable', CheckboxType::class, [
            'label' => t('field.sortable', [], 'emsco-core'),
            'required' => false,
        ]);

        $optionsForm->get('restrictionOptions')
        ->add('min', IntegerType::class, [
            'label' => t('field.min', [], 'emsco-core'),
            'required' => false,
        ])->add('max', IntegerType::class, [
            'label' => t('field.max', [], 'emsco-core'),
            'required' => false,
        ]);
        $optionsForm->get('restrictionOptions')->remove('mandatory');
        $optionsForm->get('restrictionOptions')->remove('mandatory_if');
    }

    #[\Override]
    public function buildObjectArray(DataField $data, array &$out): void
    {
        if (!$data->giveFieldType()->getDeleted()) {
            $out[$data->giveFieldType()->getName()] = [];
        }
    }

    #[\Override]
    public function getBlockPrefix(): string
    {
        return 'collection_field_type';
    }

    #[\Override]
    public static function getJsonNames(FieldType $current): array
    {
        return [$current->getName()];
    }

    #[\Override]
    public function generateMapping(FieldType $current): array
    {
        return [$current->getName() => [
            'type' => 'nested',
            'properties' => [],
        ]];
    }

    /**
     * @param array<mixed> $data
     */
    #[\Override]
    public function reverseViewTransform($data, FieldType $fieldType): DataField
    {
        $cleaned = [];
        foreach ($data as $idx => $item) {
            // if the item _ems_item_reverseViewTransform is missing it means that this item hasn't been submitted (and it can be deleted)
            if (!empty($item) && isset($item['_ems_item_reverseViewTransform'])) {
                unset($item['_ems_item_reverseViewTransform']);

                // now that we know that this has been submited, let's check if it has not been marked to be deleted
                if (!isset($item['_ems_internal_deleted']) || 'deleted' != $item['_ems_internal_deleted']) {
                    unset($item['_ems_internal_deleted']);
                    if ($fieldType->getMappingOption('renumbering', false)) {
                        $cleaned[] = $item;
                    } else {
                        $cleaned[$idx] = $item;
                    }
                }
            }
        }

        return parent::reverseViewTransform($cleaned, $fieldType);
    }

    #[\Override]
    public function getDefaultOptions(string $name): array
    {
        $out = parent::getDefaultOptions($name);
        $out['mappingOptions']['renumbering'] = true;

        return $out;
    }
}
