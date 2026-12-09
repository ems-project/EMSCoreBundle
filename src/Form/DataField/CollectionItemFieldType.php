<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Form\DataField;

use EMS\CoreBundle\Entity\DataField;
use EMS\CoreBundle\Entity\FieldType;
use EMS\CoreBundle\Form\DataTransformer\DataFieldModelTransformer;
use EMS\CoreBundle\Form\DataTransformer\DataFieldViewTransformer;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Translation\TranslatableMessage;

use function Symfony\Component\Translation\t;

/**
 * Defined a Nested obecjt.
 * It's used to  groups subfields together.
 *
 * @author Mathieu De Keyzer <ems@theus.be>
 */
class CollectionItemFieldType extends DataFieldType
{
    #[\Override]
    public function generateMcpSchema(FieldType $fieldType, callable $buildObjectSchema, bool $isOutputSchema = false): array
    {
        return $buildObjectSchema($fieldType->getValidChildren());
    }

    #[\Override]
    public function getLabel(): TranslatableMessage
    {
        return t('field_type.collection_item', [], 'emsco-core');
    }

    #[\Override]
    public static function getIcon(): string
    {
        return 'fa fa-question';
    }

    #[\Override]
    public function getBlockPrefix(): string
    {
        return 'collectionitemtype';
    }

    /**
     * @param FormBuilderInterface<mixed> $builder
     * @param array<string, mixed>        $options
     */
    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /* get the metadata associate */
        /** @var FieldType $fieldType */
        $fieldType = $builder->getOptions()['metadata'];

        $itemFieldType = new FieldType();
        $itemFieldType->setParent($fieldType);
        $itemFieldType->setType(CollectionItemFieldType::class);

        $builder->addViewTransformer(new DataFieldViewTransformer($itemFieldType, $this->formRegistry))
            ->addModelTransformer(new DataFieldModelTransformer($itemFieldType, $this->formRegistry));

        $builder->add('_ems_internal_deleted', HiddenType::class, [
            'required' => false,
            'attr' => [
                'class' => '_ems_internal_deleted',
            ],
        ]);

        foreach ($fieldType->getChildren() as $child) {
            $this->buildChildForm($child, $options, $builder);
        }
    }

    #[\Override]
    public function buildObjectArray(DataField $data, array &$out): void
    {
        if (null == $data->getFieldType()) {
            $tmp = [];
            /** @var DataField $child */
            foreach ($data->getChildren() as $child) {
                //                 $className = $child->getFieldType()->getType();
                //                 $class = new $className;
                $class = $this->formRegistry->getType($child->giveFieldType()->getType());
                if (\method_exists($class, 'buildObjectArray')) {
                    $class->buildObjectArray($child, $tmp);
                }
            }
            $out[] = $tmp;
        } elseif (!$data->giveFieldType()->getDeleted()) {
            $out[$data->giveFieldType()->getName()] = [];
        }
    }

    #[\Override]
    public static function isNested(): bool
    {
        return true;
    }

    #[\Override]
    public static function isContainer(): bool
    {
        /* this kind of compound field may contain children */
        return true;
    }

    #[\Override]
    public function generateMapping(FieldType $current): array
    {
        return [
            $current->getName() => [
                'type' => 'nested',
                'properties' => [],
            ], ];
    }

    /**
     * @param array<mixed> $data
     */
    #[\Override]
    public function reverseViewTransform($data, FieldType $fieldType): DataField
    {
        // Just an info to say to the parent collection that this rec has been updated by the submit
        $data['_ems_item_reverseViewTransform'] = true;

        return parent::reverseViewTransform($data, $fieldType);
    }
}
