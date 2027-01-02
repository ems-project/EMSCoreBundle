<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use EMS\CommonBundle\Entity\CreatedModifiedTrait;
use EMS\CommonBundle\Entity\IdentifierIntegerTrait;
use EMS\CoreBundle\Core\ContentType\ContentTypeFields;
use EMS\CoreBundle\Core\ContentType\ContentTypeRoles;
use EMS\CoreBundle\Core\ContentType\ContentTypeSettings;
use EMS\CoreBundle\Core\ContentType\Version\VersionFields;
use EMS\CoreBundle\Core\ContentType\Version\Versioning;
use EMS\CoreBundle\Core\ContentType\Version\VersionOptions;
use EMS\CoreBundle\Core\ContentType\ViewDefinition;
use EMS\CoreBundle\Entity\Helper\JsonClass;
use EMS\CoreBundle\Entity\Helper\JsonDeserializer;
use EMS\CoreBundle\Form\DataField\ContainerFieldType;
use EMS\CoreBundle\Roles;
use EMS\Helpers\Standard\Json;
use EMS\Helpers\Translations\Translation;
use EMS\Helpers\Translations\Translations;
use Symfony\Component\Security\Core\User\UserInterface;

class ContentType extends JsonDeserializer implements \JsonSerializable, EntityInterface, \Stringable
{
    use CreatedModifiedTrait;
    use IdentifierIntegerTrait;

    protected string $name = '';

    protected ?string $pluralName = null;
    protected ?string $singularName = null;
    /** @var array<string, array<string,string>>|null */
    protected ?array $pluralNameTranslations = null;
    /** @var array<string, array<string,string>>|null */
    protected ?array $singularNameTranslations = null;
    protected ?string $icon = null;
    protected ?string $description = null;
    protected ?string $indexTwig = null;
    protected ?string $extra = null;
    protected bool $deleted = false;
    protected bool $askForOuuid = false;
    protected bool $dirty = true;
    protected ?string $color = null;
    protected ?FieldType $fieldType = null;
    protected ?string $refererFieldName = null;
    protected ?string $sortOrder = null;
    protected int $orderKey = 0;
    protected bool $rootContentType = true;
    protected bool $editTwigWithWysiwyg = true;
    protected bool $webContent = true;
    protected bool $autoPublish = false;
    protected bool $active = false;
    protected ?Environment $environment = null;
    /** @var Collection<int, Template> */
    protected Collection $templates;
    /** @var Collection<int, View> */
    protected Collection $views;
    public ?string $defaultValue = null;
    /** @var string[]|null */
    protected ?array $versionTags = [];
    /** @var array<string, bool>|null */
    protected ?array $versionOptions = [];
    /** @var array<string, ?string>|null */
    protected ?array $versionFields = [];
    /** @var array<string, string> */
    protected array $roles = [];
    /** @var array<string, ?string> */
    protected array $fields = [];
    /** @var array<string, bool|string[]> */
    protected ?array $settings = null;
    protected ?QuerySearch $querySearch = null;

    public function __construct()
    {
        $this->templates = new ArrayCollection();
        $this->views = new ArrayCollection();

        $fieldType = new FieldType();
        $fieldType->setName('source');
        $fieldType->setType(ContainerFieldType::class);
        $fieldType->setContentType($this);
        $this->setFieldType($fieldType);
        $this->setAskForOuuid(true);

        $this->created = new \DateTimeImmutable();
        $this->modified = new \DateTimeImmutable();
    }

    #[\Override]
    public function __toString(): string
    {
        return $this->name;
    }

    public function validate(): self
    {
        $invalidReason = match (true) {
            $this->getDeleted() => 'deleted',
            !$this->isActive() => 'inactive',
            !$this->giveEnvironment()->getManaged() => 'unmanaged',
            default => null
        };

        if ($invalidReason) {
            throw new \RuntimeException(\sprintf('Content type "%s" is invalid (%s)', $this->getName(), $invalidReason));
        }

        return $this;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    #[\Override]
    public function getName(): string
    {
        return $this->name;
    }

    public function setIcon(?string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDeleted(bool $deleted): self
    {
        $this->deleted = $deleted;

        return $this;
    }

    public function getDeleted(): bool
    {
        return $this->deleted;
    }

    public function setColor(?string $color): self
    {
        $this->color = $color;

        return $this;
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function hasLabelField(): bool
    {
        return null !== $this->field(ContentTypeFields::LABEL);
    }

    public function giveLabelField(): string
    {
        if (null === $labelField = $this->field(ContentTypeFields::LABEL)) {
            throw new \RuntimeException('Label field not defined');
        }

        return $labelField;
    }

    public function getLabelField(): ?string
    {
        return $this->field(ContentTypeFields::LABEL);
    }

    public function setOrderKey(int $orderKey): self
    {
        $this->orderKey = $orderKey;

        return $this;
    }

    public function getOrderKey(): int
    {
        return $this->orderKey;
    }

    public function setRootContentType(bool $rootContentType): self
    {
        $this->rootContentType = $rootContentType;

        return $this;
    }

    public function getRootContentType(): bool
    {
        return $this->rootContentType;
    }

    public function setPluralName(?string $pluralName): self
    {
        $this->pluralName = $pluralName;

        return $this;
    }

    public function getPluralName(?UserInterface $user = null): string
    {
        return $this->getPluralTranslation($user)->getLabel();
    }

    public function getPluralTranslation(?UserInterface $user = null): Translation
    {
        if (!$user instanceof User) {
            return new Translation($this->pluralName ?? $this->name);
        }

        return Translations::fromArray($this->getPluralNameTranslations())->getTranslation($user->getLocales(), $this->pluralName ?? $this->name);
    }

    /**
     * @return array<string, array<string,string>>
     */
    public function getPluralNameTranslations(): array
    {
        return $this->pluralNameTranslations ?? [];
    }

    /**
     * @param array<string, array<string,string>> $pluralNameTranslations
     */
    public function setPluralNameTranslations(array $pluralNameTranslations): void
    {
        $this->pluralNameTranslations = $pluralNameTranslations;
    }

    /**
     * @return array<string, array<string,string>>
     */
    public function getSingularNameTranslations(): array
    {
        return $this->singularNameTranslations ?? [];
    }

    /**
     * @param array<string, array<string,string>> $singularNameTranslations
     */
    public function setSingularNameTranslations(array $singularNameTranslations): void
    {
        $this->singularNameTranslations = $singularNameTranslations;
    }

    public function setIndexTwig(?string $indexTwig): self
    {
        $this->indexTwig = $indexTwig;

        return $this;
    }

    public function getIndexTwig(): ?string
    {
        return $this->indexTwig;
    }

    public function setExtra(?string $extra): self
    {
        $this->extra = $extra;

        return $this;
    }

    public function getExtra(): ?string
    {
        return $this->extra;
    }

    public function hasFieldType(): bool
    {
        return null !== $this->fieldType;
    }

    public function getFieldType(): FieldType
    {
        if (null === $this->fieldType) {
            throw new \RuntimeException('Field type is unset!');
        }

        return $this->fieldType;
    }

    /**
     * @return string[]
     */
    public function getClearOnCopyProperties(): array
    {
        $clearPropertyNames = [];

        foreach ($this->getFieldType()->loopChildren() as $child) {
            $extraOptions = $child->getExtraOptions();

            $clearOnCopy = true === ($extraOptions['clear_on_copy'] ?? null);

            if ($clearOnCopy) {
                $clearPropertyNames[] = $child->getName();
            }
        }

        return $clearPropertyNames;
    }

    public function setActive(bool $active): self
    {
        $this->active = $active;

        return $this;
    }

    public function getActive(): bool
    {
        return $this->active;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setFieldType(FieldType $fieldType): self
    {
        $this->fieldType = $fieldType;

        return $this;
    }

    public function unsetFieldType(): self
    {
        $this->fieldType = null;

        return $this;
    }

    public function setEnvironment(?Environment $environment = null): self
    {
        $this->environment = $environment;

        return $this;
    }

    public function getEnvironment(): ?Environment
    {
        return $this->environment;
    }

    public function giveEnvironment(): Environment
    {
        if (null === $this->environment) {
            throw new \RuntimeException('Environment not found!');
        }

        return $this->environment;
    }

    public function hasCategoryField(): bool
    {
        return null !== $this->field(ContentTypeFields::CATEGORY);
    }

    public function giveCategoryField(): string
    {
        if (null === $categoryField = $this->field(ContentTypeFields::CATEGORY)) {
            throw new \RuntimeException('Category field not defined');
        }

        return $categoryField;
    }

    public function getCategoryField(): ?string
    {
        return $this->field(ContentTypeFields::CATEGORY);
    }

    public function setDirty(bool $dirty): self
    {
        if ($dirty && null !== $this->getEnvironment() && !$this->giveEnvironment()->getManaged()) {
            throw new \RuntimeException(\sprintf("The referenced content type %s can't be set as dirty", $this->name));
        }
        $this->dirty = $dirty;

        return $this;
    }

    public function getDirty(): bool
    {
        return $this->dirty;
    }

    public function setEditTwigWithWysiwyg(bool $editTwigWithWysiwyg): self
    {
        $this->editTwigWithWysiwyg = $editTwigWithWysiwyg;

        return $this;
    }

    public function getEditTwigWithWysiwyg(): bool
    {
        return $this->editTwigWithWysiwyg;
    }

    public function setWebContent(bool $webContent): self
    {
        $this->webContent = $webContent;

        return $this;
    }

    public function getWebContent(): bool
    {
        return $this->webContent;
    }

    /**
     * @return string[]
     */
    public function getRenderingSourceFields(): array
    {
        $sourceFields = [];
        if ($this->hasLabelField()) {
            $sourceFields[] = $this->giveLabelField();
        }
        if ($this->hasColorField()) {
            $sourceFields[] = $this->giveColorField();
        }
        if ($this->hasCategoryField()) {
            $sourceFields[] = $this->giveCategoryField();
        }
        if ($this->field(ContentTypeFields::TOOLTIP)) {
            $sourceFields[] = $this->field(ContentTypeFields::TOOLTIP);
        }

        return $sourceFields;
    }

    public function getActionByName(string $actionName): ?Template
    {
        foreach ($this->getTemplates() as $item) {
            if ($actionName === $item->getName()) {
                return $item;
            }
        }

        return null;
    }

    public function getActionById(int $actionId): Template
    {
        foreach ($this->getTemplates() as $item) {
            if ($actionId === $item->getId()) {
                return $item;
            }
        }
        throw new \RuntimeException(\sprintf('Action id %d not found for content type %s', $actionId, $this->getSingularName()));
    }

    public function addTemplate(Template $template): void
    {
        if ($this->templates->contains($template)) {
            $this->templates->removeElement($template);
        }

        $this->templates->add($template);
    }

    public function removeTemplate(Template $template): void
    {
        $this->templates->removeElement($template);
    }

    /**
     * @return Collection<int, Template>
     */
    public function getTemplates(): Collection
    {
        return $this->templates;
    }

    public function addView(View $view): void
    {
        if ($this->views->contains($view)) {
            $this->views->removeElement($view);
        }

        $this->views->add($view);
    }

    public function removeView(View $view): void
    {
        $this->views->removeElement($view);
    }

    /**
     * @return Collection<int, View>
     */
    public function getViews(): Collection
    {
        return $this->views;
    }

    public function getViewByName(string $name): ?View
    {
        $view = $this->views->filter(fn (View $view) => $view->getName() === $name)->first();

        return $view instanceof View ? $view : null;
    }

    public function getFirstViewByType(string $type): ?View
    {
        $view = $this->views->filter(fn (View $view) => $view->getType() === $type)->first();

        return $view instanceof View ? $view : null;
    }

    public function getViewByDefinition(ViewDefinition $viewDefinition): ?View
    {
        $view = $this->views->filter(fn (View $view) => $view->getDefinition() === $viewDefinition->value)->first();

        return $view instanceof View ? $view : null;
    }

    public function setAskForOuuid(bool $askForOuuid): self
    {
        $this->askForOuuid = $askForOuuid;

        return $this;
    }

    public function getAskForOuuid(): bool
    {
        return $this->askForOuuid;
    }

    public function hasColorField(): bool
    {
        return null !== $this->field(ContentTypeFields::COLOR);
    }

    public function giveColorField(): string
    {
        if (null === $colorField = $this->field(ContentTypeFields::COLOR)) {
            throw new \RuntimeException('Color field not defined');
        }

        return $colorField;
    }

    public function getColorField(): ?string
    {
        return $this->field(ContentTypeFields::COLOR);
    }

    public function getCirclesField(): ?string
    {
        return $this->field(ContentTypeFields::CIRCLES);
    }

    public function hasAssetField(): bool
    {
        return null !== $this->field(ContentTypeFields::ASSET);
    }

    public function getAssetField(): ?string
    {
        return $this->field(ContentTypeFields::ASSET);
    }

    public function getSortBy(): ?string
    {
        return $this->field(ContentTypeFields::SORT);
    }

    public function setRefererFieldName(?string $refererFieldName): self
    {
        $this->refererFieldName = $refererFieldName;

        return $this;
    }

    public function getRefererFieldName(): ?string
    {
        return $this->refererFieldName;
    }

    public function setSingularName(?string $singularName): self
    {
        $this->singularName = $singularName;

        return $this;
    }

    public function getSingularName(?UserInterface $user = null): string
    {
        return $this->getSingularNameTranslation($user)->getLabel();
    }

    public function getSingularNameTranslation(?UserInterface $user = null): Translation
    {
        if (!$user instanceof User) {
            return new Translation($this->singularName ?? $this->name);
        }

        return Translations::fromArray($this->getSingularNameTranslations())->getTranslation($user->getLocales(), $this->singularName ?? $this->name);
    }

    public function setSortOrder(?string $sortOrder): ContentType
    {
        $this->sortOrder = $sortOrder;

        return $this;
    }

    public function getSortOrder(): ?string
    {
        return $this->sortOrder;
    }

    public function getDefaultValue(): ?string
    {
        return $this->defaultValue;
    }

    public function setDefaultValue(?string $defaultValue): self
    {
        $this->defaultValue = $defaultValue;

        return $this;
    }

    public function isAutoPublish(): bool
    {
        return $this->autoPublish;
    }

    public function setAutoPublish(bool $autoPublish): ContentType
    {
        $this->autoPublish = $autoPublish;

        return $this;
    }

    public function reset(int $nextOrderKey): void
    {
        $dirty = true;
        if (null !== $this->getEnvironment() && !$this->giveEnvironment()->getManaged()) {
            $dirty = false;
        }
        $this->setActive(false);
        $this->setDirty($dirty);
        $this->getFieldType()->updateAncestorReferences($this, null);
        if ($this->getOrderKey() < 1) {
            $this->setOrderKey($nextOrderKey);
        }
    }

    #[\Override]
    public function jsonSerialize(): JsonClass
    {
        $this->getFieldType()->removeCircularReference();

        $json = new JsonClass(\get_object_vars($this), self::class);
        $json->updateProperty('environment', null === $this->getEnvironment() ? null : $this->giveEnvironment()->getName());
        $json->removeProperty('id');
        $json->removeProperty('created');
        $json->removeProperty('modified');
        $json->removeProperty('dirty');
        $json->removeProperty('active');
        $json->handlePersistentCollections('templates', 'views');
        $json->replaceByEntityNames('querySearch');

        return $json;
    }

    /**
     * @param mixed $value
     */
    #[\Override]
    protected function deserializeProperty(string $name, $value): void
    {
        switch ($name) {
            case 'templates':
                foreach ($value as $item) {
                    $json = JsonClass::fromJsonString(Json::encode($item));

                    $name = $json->getProperty('name');
                    $currentAction = \is_string($name) ? $this->getActionByName($name) : null;

                    /** @var Template $template */
                    $template = $json->jsonDeserialize($currentAction);

                    $this->addTemplate($template);
                    $template->setContentType($this);
                }
                break;
            case 'views':
                foreach ($value as $item) {
                    $json = JsonClass::fromJsonString(Json::encode($item));

                    $name = $json->getProperty('name');
                    $currentView = \is_string($name) ? $this->getViewByName($name) : null;

                    /** @var View $view */
                    $view = $json->jsonDeserialize($currentView);

                    $this->addView($view);
                    $view->setContentType($this);
                }
                break;
            case 'environment':
                if (null === $value || $value instanceof Environment) {
                    $this->environment = $value;
                }
                break;
            case 'versionTags':
            case 'versionOptions':
            case 'versionFields':
            case 'roles':
            case 'fields':
                parent::deserializeProperty($name, $value ?? []);
                break;
            default:
                parent::deserializeProperty($name, $value);
        }
    }

    public function getBusinessIdField(): ?string
    {
        return $this->field(ContentTypeFields::BUSINESS_ID);
    }

    public function getVersioning(): Versioning
    {
        $versioning = new Versioning(
            fields: new VersionFields($this->versionFields ?? []),
            options: new VersionOptions($this->versionOptions ?? []),
            tags: $this->versionTags ?? []
        );

        $versioning->setRootFieldType($this->fieldType);

        return $versioning;
    }

    public function setVersioning(Versioning $versioning): void
    {
        $this->versionTags = $versioning->getTags();
        $this->versionOptions = $versioning->getOptions()->getData();
        $this->versionFields = $versioning->getFields()->getData();
    }

    /**
     * @return string[]
     */
    public function getDisabledDataFields(): array
    {
        $versioning = $this->getVersioning();

        if ($versioning->getOptions()[VersionOptions::DATES_READ_ONLY]) {
            return \array_filter([
                $versioning->field(VersionFields::DATE_FROM),
                $versioning->field(VersionFields::DATE_TO),
            ]);
        }

        return [];
    }

    public function role(string $role): string
    {
        return $this->getRoles()[$role] ?? Roles::NOT_DEFINED;
    }

    public function getRoles(): ContentTypeRoles
    {
        return new ContentTypeRoles($this->roles);
    }

    public function setRoles(ContentTypeRoles $roles): void
    {
        $this->roles = $roles->getRoles();
    }

    public function field(string $field): ?string
    {
        return $this->getFields()[$field] ?? null;
    }

    public function getFields(): ContentTypeFields
    {
        return new ContentTypeFields($this->fields);
    }

    public function setFields(ContentTypeFields $fields): void
    {
        $this->fields = $fields->getFields();
    }

    public function tasksEnabled(): bool
    {
        return $this->getSettings()->getSettingBool(ContentTypeSettings::TASKS_ENABLED);
    }

    public function hideRevisionSidebarEnabled(): bool
    {
        return $this->getSettings()->getSettingBool(ContentTypeSettings::HIDE_REVISION_SIDEBAR);
    }

    public function getSettings(): ContentTypeSettings
    {
        return new ContentTypeSettings($this->settings ?? []);
    }

    public function setSettings(ContentTypeSettings $settings): void
    {
        $this->settings = $settings->getSettings();
    }

    public function getQuerySearch(): ?QuerySearch
    {
        return $this->querySearch;
    }

    public function setQuerySearch(?QuerySearch $querySearch): void
    {
        $this->querySearch = $querySearch;
    }
}
