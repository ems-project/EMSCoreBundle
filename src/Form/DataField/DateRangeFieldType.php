<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Form\DataField;

use EMS\CoreBundle\Entity\DataField;
use EMS\CoreBundle\Entity\FieldType;
use EMS\CoreBundle\Form\DataField\Options\SubOptionsType;
use EMS\CoreBundle\Form\Field\IconPickerType;
use EMS\CoreBundle\Form\Field\IconTextType;
use EMS\Helpers\Standard\Json;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;

use function Symfony\Component\Translation\t;

class DateRangeFieldType extends DataFieldType
{
    #[\Override]
    public function generateMcpSchema(FieldType $fieldType, callable $buildObjectSchema, bool $isOutputSchema = false): array
    {
        $fromDateMachineName = (string) $fieldType->getMappingOption('fromDateMachineName', $fieldType->getName().'_from_date');
        $toDateMachineName = (string) $fieldType->getMappingOption('toDateMachineName', $fieldType->getName().'_to_date');

        return [
            'type' => 'object',
            'properties' => [
                $fromDateMachineName => ['type' => 'string', 'format' => 'date-time'],
                $toDateMachineName => ['type' => 'string', 'format' => 'date-time'],
            ],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function getLabel(): TranslatableMessage
    {
        return t('field_type.date_range', [], 'emsco-core');
    }

    #[\Override]
    public static function getIcon(): string
    {
        return 'fa fa-calendar-o';
    }

    #[\Override]
    public function viewTransform(DataField $dataField)
    {
        $options = $dataField->giveFieldType()->getOptions();
        $rawData = $dataField->getRawData();

        if (\is_array($rawData) && \count(\array_filter($rawData)) > 0) {
            $dateFrom = \DateTime::createFromFormat(\DateTimeInterface::ATOM, $rawData[$options['mappingOptions']['fromDateMachineName']] ?? null);
            $dateTo = \DateTime::createFromFormat(\DateTimeInterface::ATOM, $rawData[$options['mappingOptions']['toDateMachineName']] ?? null);

            if ($dateFrom && $dateTo) {
                $displayFormat = $options['displayOptions']['locale']['parseFormat'] ?? DateRangeFieldType::convertJavascriptDateRangeFormat($options['displayOptions']['locale']['format']);

                return ['value' => $dateFrom->format($displayFormat).' - '.$dateTo->format($displayFormat)];
            }
        }

        return ['value' => ''];
    }

    #[\Override]
    public function getBlockPrefix(): string
    {
        return 'bypassdatafield';
    }

    /**
     * @param callable(FieldType, mixed): mixed $buildChildValue
     */
    #[\Override]
    public function buildMcpRawDataValue(FieldType $fieldType, mixed $rawData, callable $buildChildValue): mixed
    {
        if (!\is_array($rawData)) {
            return $rawData;
        }

        $fromDateMachineName = (string) $fieldType->getMappingOption('fromDateMachineName', $fieldType->getName().'_from_date');
        $toDateMachineName = (string) $fieldType->getMappingOption('toDateMachineName', $fieldType->getName().'_to_date');
        $output = [];

        foreach ([$fromDateMachineName, $toDateMachineName] as $machineName) {
            if (!\array_key_exists($machineName, $rawData)) {
                continue;
            }

            $output[$machineName] = $this->normalizeMcpDateTimeValue($rawData[$machineName]);
        }

        return $output;
    }

    /**
     * @param array<mixed> $data
     */
    #[\Override]
    public function reverseViewTransform($data, FieldType $fieldType): DataField
    {
        $dataField = parent::reverseViewTransform($data, $fieldType);
        $input = $data['value'];
        $options = $fieldType->getOptions();

        $format = $options['displayOptions']['locale']['parseFormat'] ?? DateRangeFieldType::convertJavascriptDateRangeFormat($options['displayOptions']['locale']['format']);

        $inputs = \explode(' - ', (string) $input);

        if (2 === \count($inputs)) {
            $convertedDates = [];

            $fromConverted = \DateTime::createFromFormat($format, $inputs[0]);
            if ($fromConverted) {
                if (!$options['displayOptions']['timePicker']) {
                    $fromConverted->setTime(0, 0, 0);
                }
                $convertedDates[$options['mappingOptions']['fromDateMachineName']] = $fromConverted->format(\DateTime::ATOM);
            }

            $toConverted = \DateTime::createFromFormat($format, $inputs[1]);
            if ($toConverted) {
                if (!$options['displayOptions']['timePicker']) {
                    $toConverted->setTime(23, 59, 59);
                }
                $convertedDates[$options['mappingOptions']['toDateMachineName']] = $toConverted->format(\DateTime::ATOM);
            }

            $dataField->setRawData($convertedDates);
        }
        // TODO: log warnign

        return $dataField;
    }

    #[\Override]
    public static function filterSubField(array $data, array $option): array
    {
        if (!$option['mappingOptions']['nested']) {
            $range = [];
            $fromDateMachineName = $option['mappingOptions']['fromDateMachineName'];
            $toDateMachineName = $option['mappingOptions']['toDateMachineName'];
            if (isset($data[$fromDateMachineName])) {
                $range[$fromDateMachineName] = $data[$fromDateMachineName];
            }
            if (isset($data[$toDateMachineName])) {
                $range[$toDateMachineName] = $data[$toDateMachineName];
            }

            return $range;
        }

        return parent::filterSubField($data, $option);
    }

    #[\Override]
    public static function isVirtual(array $option = []): bool
    {
        if (!isset($option['mappingOptions'])) {
            return false;
        }

        $nested = $option['mappingOptions']['nested'] ?? false;

        return !$nested;
    }

    #[\Override]
    public function importData(DataField $dataField, array|string|int|float|bool|null $sourceArray, bool $isMigration): array
    {
        $migrationOptions = $dataField->giveFieldType()->getMigrationOptions();
        if (!$isMigration || [] === $migrationOptions || !$migrationOptions['protected']) {
            $mappingOptions = $dataField->giveFieldType()->getMappingOptions();

            if (!$mappingOptions['nested']) {
                if (null == $sourceArray) {
                    $sourceArray = [];
                }
                if (!\is_array($sourceArray)) {
                    throw new \RuntimeException('Unexpected non-iterable source array');
                }
                $out = [];
                $in = [];
                if (isset($sourceArray[$mappingOptions['fromDateMachineName']])) {
                    $out[] = $mappingOptions['fromDateMachineName'];
                    $in[$mappingOptions['fromDateMachineName']] = $sourceArray[$mappingOptions['fromDateMachineName']];
                }
                if (isset($sourceArray[$mappingOptions['toDateMachineName']])) {
                    $out[] = $mappingOptions['toDateMachineName'];
                    $in[$mappingOptions['toDateMachineName']] = $sourceArray[$mappingOptions['toDateMachineName']];
                }
                $dataField->setRawData($in);

                return $out;
            }

            return parent::importData($dataField, $sourceArray, $isMigration);
        }

        return [$dataField->giveFieldType()->getName()];
    }

    #[\Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        /* set the default option value for this kind of compound field */
        parent::configureOptions($resolver);
        $resolver->setDefault('showWeekNumbers', false);
        $resolver->setDefault('timePicker', true);
        $resolver->setDefault('timePicker24Hour', true);
        $resolver->setDefault('timePickerIncrement', 5);
        $resolver->setDefault('icon', null);
        $resolver->setDefault('locale', []);
    }

    /**
     * @param FormBuilderInterface<mixed> $builder
     * @param array<string, mixed>        $options
     */
    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var FieldType $fieldType */
        $fieldType = $builder->getOptions()['metadata'];

        $builder->add('value', IconTextType::class, [
            'label' => (null != $options['label'] ? $options['label'] : $fieldType->getName()),
            'required' => false,
            'disabled' => $this->isDisabled($options),
            'icon' => $options['icon'],
            'attr' => [
                'class' => 'ems_daterangepicker',
                'data-display-option' => Json::encode($fieldType->getDisplayOptions()),
            ],
        ]);
    }

    #[\Override]
    public function getDefaultOptions(string $name): array
    {
        $out = parent::getDefaultOptions($name);

        $out['mappingOptions']['toDateMachineName'] = $name.'_to_date';
        $out['mappingOptions']['fromDateMachineName'] = $name.'_from_date';
        $out['mappingOptions']['nested'] = true;
        $out['displayOptions']['timePickerIncrement'] = 5;
        $out['displayOptions']['locale'] = [
            'format' => 'DD/MM/YYYY HH:mm',
            'firstDay' => 1,
        ];

        return $out;
    }

    public static function convertJavascriptDateRangeFormat(string $format): string
    {
        // see http://www.daterangepicker.com/#examples
        return \str_replace(
            search: ['DD', 'MM', 'YYYY', 'YY', 'hh', 'HH', 'mm', 'ss', 'aa'],
            replace: ['d', 'm', 'Y', 'y', 'h', 'H', 'i', 's', 'A'],
            subject: $format
        );
    }

    #[\Override]
    public function generateMapping(FieldType $current): array
    {
        $out = [
            $current->getMappingOptions()['fromDateMachineName'] => [
                'type' => 'date',
                'format' => 'date_time_no_millis',
            ],
            $current->getMappingOptions()['toDateMachineName'] => [
                'type' => 'date',
                'format' => 'date_time_no_millis',
            ],
        ];

        if ($current->getMappingOptions()['nested']) {
            return [
                $current->getName() => [
                    'type' => 'nested',
                    'properties' => $out,
                ],
            ];
        }

        return $out;
    }

    #[\Override]
    public function buildObjectArray(DataField $data, array &$out): void
    {
        if (!$data->giveFieldType()->getDeleted()) {
            if ($data->giveFieldType()->getMappingOptions()['nested']) {
                $out[$data->giveFieldType()->getName()] = $data->getRawData();
            } else {
                $rawData = $data->getRawData();
                if (!\is_array($rawData) || [] === $rawData) {
                    $rawData = [];
                }

                $out = \array_merge($out, $rawData);
            }
        }
    }

    #[\Override]
    public function buildOptionsForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildOptionsForm($builder, $options);
        $optionsForm = $builder->get('options');

        if ($optionsForm->has('mappingOptions')) {
            $optionsForm
                ->get('mappingOptions')
                ->add('fromDateMachineName', TextType::class, [
                    'label' => t('field.from_date_machine_name', [], 'emsco-core'),
                    'required' => false,
                ])
                ->add('toDateMachineName', TextType::class, [
                    'label' => t('field.to_date_machine_name', [], 'emsco-core'),
                    'required' => false,
                ])
                ->add('nested', CheckboxType::class, [
                    'label' => t('field.nested', [], 'emsco-core'),
                    'required' => false,
                ]);
        }

        $optionsForm->get('displayOptions')->add('locale', SubOptionsType::class, [
            'required' => false,
            'label' => false,
        ]);
        $optionsForm->get('displayOptions')->get('locale')->add('format', TextType::class, [
            'label' => t('field.format', [], 'emsco-core'),
            'required' => false,
            'attr' => [
                'placeholder' => t('placeholder.for_example', ['example' => 'dd/MM/yyyy HH:mm'], 'emsco-core'),
            ],
        ]);
        $optionsForm->get('displayOptions')->get('locale')->add('parseFormat', TextType::class, [
            'label' => t('field.parse_format', [], 'emsco-core'),
            'required' => false,
            'attr' => ['placeholder' => t('placeholder.for_example', ['example' => 'd/m/Y H:i (PHP)'], 'emsco-core')],
        ]);
        $optionsForm->get('displayOptions')->get('locale')->add('firstDay', IntegerType::class, [
            'label' => t('field.week_start', [], 'emsco-core'),
            'required' => false,
        ]);
        $optionsForm->get('displayOptions')->add('icon', IconPickerType::class, [
            'label' => t('field.icon', [], 'emsco-core'),
            'required' => false,
        ]);
        $optionsForm->get('displayOptions')->add('showWeekNumbers', CheckboxType::class, [
            'label' => t('field.show_week_numbers', [], 'emsco-core'),
            'required' => false,
        ]);
        $optionsForm->get('displayOptions')->add('timePicker', CheckboxType::class, [
            'label' => t('field.time_picker', [], 'emsco-core'),
            'required' => false,
        ]);
        $optionsForm->get('displayOptions')->add('timePicker24Hour', CheckboxType::class, [
            'label' => t('field.time_picker_24_hour', [], 'emsco-core'),
            'required' => false,
        ]);

        $optionsForm->get('displayOptions')->add('timePickerIncrement', IntegerType::class, [
            'label' => t('field.time_picker_increment', [], 'emsco-core'),
            'required' => false,
            'empty_data' => 5,
            'attr' => [
                'placeholder' => t('placeholder.for_example', ['example' => '5'], 'emsco-core'),
            ],
        ]);
    }
}
