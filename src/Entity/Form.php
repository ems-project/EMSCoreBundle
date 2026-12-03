<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Entity;

use EMS\CommonBundle\Entity\CreatedModifiedTrait;
use EMS\CoreBundle\Entity\Helper\JsonClass;
use EMS\CoreBundle\Entity\Helper\JsonDeserializer;
use EMS\CoreBundle\Form\DataField\HolderFieldType;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[UniqueEntity(fields: 'name', message: 'form.name.already_used', errorPath: 'name')]
class Form extends JsonDeserializer implements \JsonSerializable, EntityInterface
{
    use CreatedModifiedTrait;

    private UuidInterface $id;
    #[Assert\NotBlank]
    protected string $name;
    protected string $label;
    protected int $orderKey;
    protected ?FieldType $fieldType = null;

    public function __construct()
    {
        $this->id = Uuid::uuid4();
        $this->created = new \DateTimeImmutable();
        $this->modified = new \DateTimeImmutable();
    }

    #[\Override]
    public function getId(): string
    {
        return $this->id->toString();
    }

    #[\Override]
    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): void
    {
        $this->label = $label;
    }

    public function getOrderKey(): int
    {
        return $this->orderKey ?? 0;
    }

    public function setOrderKey(int $orderKey): void
    {
        $this->orderKey = $orderKey;
    }

    public function getFieldType(): FieldType
    {
        if (null == $this->fieldType) {
            $this->fieldType = new FieldType();
            $this->fieldType->setName('source');
            $this->fieldType->setType(HolderFieldType::class);
        }

        return $this->fieldType;
    }

    public function setFieldType(FieldType $fieldType): void
    {
        $this->fieldType = $fieldType;
    }

    #[\Override]
    public function jsonSerialize(): JsonClass
    {
        $json = new JsonClass(\get_object_vars($this), self::class);
        $json->removeProperty('id');
        $json->removeProperty('created');
        $json->removeProperty('modified');

        return $json;
    }

    public static function fromJson(string $json, ?EntityInterface $form = null): Form
    {
        $meta = JsonClass::fromJsonString($json);
        $form = $meta->jsonDeserialize($form);
        if (!$form instanceof Form) {
            throw new \Exception(\sprintf('Unexpected object class, got %s', $meta->getClass()));
        }

        return $form;
    }
}
