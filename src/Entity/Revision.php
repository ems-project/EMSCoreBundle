<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\Common\Collections\Criteria;
use EMS\CommonBundle\Entity\CreatedModifiedTrait;
use EMS\CommonBundle\Entity\IdentifierIntegerTrait;
use EMS\CoreBundle\Core\ContentType\Version\VersionFields;
use EMS\CoreBundle\Core\Revision\RawDataTransformer;
use EMS\CoreBundle\Exception\LockedException;
use EMS\CoreBundle\Exception\NotLockedException;
use EMS\CoreBundle\Service\Mapping;
use EMS\Helpers\ArrayHelper\ArrayHelper;
use EMS\Helpers\Standard\DateTime;
use EMS\Helpers\Standard\Type;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

class Revision implements EntityInterface, \Stringable
{
    use RevisionTaskTrait;
    use CreatedModifiedTrait;
    use IdentifierIntegerTrait;

    private ?\DateTimeImmutable $autoSaveAt = null;
    private bool $archived = false;
    private bool $deleted = false;
    private ?ContentType $contentType = null;
    private ?DataField $dataField = null;
    private int $version = 0;

    private ?string $ouuid = null;
    private \DateTimeImmutable $startTime;
    private ?\DateTimeImmutable $endTime = null;
    private bool $draft = false;
    private ?string $finalizedBy = null;
    private ?\DateTimeImmutable $finalizedDate = null;
    private ?\DateTimeImmutable $tryToFinalizeOn = null;
    private ?string $archivedBy = null;
    private ?string $deletedBy = null;
    private ?string $lockBy = null;
    private ?string $autoSaveBy = null;
    private ?\DateTimeImmutable $lockUntil = null;
    /** @var Collection<int, EnvironmentRevision> */
    private Collection $environmentRevisions;
    /** @var Collection<int, Notification> */
    private Collection $notifications;
    /** @var ?array<mixed> */
    private ?array $rawData = null;
    /** @var ?array<mixed> */
    private ?array $autoSave = null;
    /** @var ?string[] */
    private ?array $circles = null;
    private ?string $labelField = null;
    private ?string $sha1 = null;
    private ?bool $allFieldsAreThere = false;
    private ?UuidInterface $versionUuid = null;
    private ?string $versionTag = null;
    private ?string $versionNextTag = null;
    private ?\DateTimeImmutable $draftSaveDate = null;
    /** @var Collection<int, ReleaseRevision> */
    private Collection $releases;
    private bool $selfUpdate = false;

    public const string VERSION_BLANK = 'silent';
    private bool $lazyIndex = false;

    public function enableSelfUpdate(): void
    {
        if ($this->getDraft()) {
            throw new LockedException($this);
        }

        $this->selfUpdate = true;
    }

    public function checkLock(): void
    {
        if ($this->selfUpdate && $this->isLocked()) {
            throw new LockedException($this);
        }

        if (!$this->selfUpdate && !$this->isLockedBy()) {
            throw new NotLockedException($this);
        }
    }

    /**
     * Add the virtual fields to the raw data and return it (the data).
     *
     * @return array<mixed>
     */
    public function getData(): array
    {
        if ($this->isLazyIndex()) {
            return [];
        }

        return RawDataTransformer::transform($this->giveContentType()->getFieldType(), $this->rawData ?? []);
    }

    public function isDraftForUser(string $username): bool
    {
        if (!$this->isDraft()) {
            return false;
        }

        if ($this->isLockedFor($username)) {
            return true;
        }

        return $this->autoSaveBy === $username;
    }

    public function setLazyIndex(bool $lazyIndex): void
    {
        $this->lazyIndex = $lazyIndex;
    }

    public function isLazyIndex(): bool
    {
        return $this->lazyIndex;
    }

    /**
     * Remove virtual fields and save the raw data.
     *
     * @param array<mixed> $data
     */
    public function setData(array $data): self
    {
        $this->rawData = RawDataTransformer::reverseTransform($this->giveContentType()->getFieldType(), $data);

        return $this;
    }

    /**
     * @return array<mixed>
     */
    public function buildObject(): array
    {
        return [
            '_id' => $this->ouuid,
            '_type' => $this->giveContentType()->getName(),
            '_source' => $this->rawData,
        ];
    }

    /**
     * @param ?Revision $a
     */
    public function __construct(...$a)
    {
        $this->environmentRevisions = new ArrayCollection();
        $this->notifications = new ArrayCollection();
        $this->releases = new ArrayCollection();
        $this->created = new \DateTimeImmutable();
        $this->modified = new \DateTimeImmutable();
        $this->startTime = new \DateTimeImmutable('now');
        $i = \func_num_args();
        if (1 === $i && $a[0] instanceof Revision) {
            $ancestor = $a[0];
            $this->deleted = $ancestor->deleted;
            $this->draft = true;
            $this->allFieldsAreThere = $ancestor->allFieldsAreThere;
            $this->ouuid = $ancestor->ouuid;
            $this->contentType = $ancestor->contentType;
            $this->rawData = $ancestor->rawData;
            $this->circles = $ancestor->circles;
            $this->dataField = new DataField($ancestor->dataField);
            $this->taskCurrent = $ancestor->taskCurrent;
            $this->taskPlannedIds = $ancestor->taskPlannedIds;
            $this->taskApprovedIds = $ancestor->taskApprovedIds;
            $this->lazyIndex = $ancestor->lazyIndex;
            if (null !== $versionUuid = $ancestor->getVersionUuid()) {
                $this->setVersionId($versionUuid);
            }
            if (null !== $versionTag = $ancestor->getVersionTag()) {
                $this->setVersionTag($versionTag);
            }
        }
        // TODO: Refactoring: Dependency injection of the first Datafield in the Revision.
    }

    #[\Override]
    public function __toString(): string
    {
        $out = 'New instance';
        if ($this->ouuid) {
            $out = $this->ouuid;
        }
        if (null !== $this->contentType) {
            $out = $this->contentType->getName().':'.$out;
            if (!empty($this->id)) {
                $out .= '#'.$this->id;
            }
        }

        if (null !== $this->contentType && $this->contentType->getLabelField() && $this->rawData && isset($this->rawData[$this->contentType->getLabelField()])) {
            return $this->rawData[$this->contentType->getLabelField()].\sprintf(' (%s)', $out);
        }

        return $out;
    }

    /**
     * @param array<mixed> $source
     *
     * @return array<mixed>
     */
    public function getObject(array $source): array
    {
        return [
            '_index' => 'N/A',
            '_source' => $source,
            '_id' => $this->ouuid,
            '_type' => $this->giveContentType()->getName(),
        ];
    }

    public function convertToDraft(string $username): Revision
    {
        $draft = clone $this;
        $draft->environmentRevisions = new ArrayCollection();

        $now = new \DateTimeImmutable('now');
        $draft->addEnvironment($this->giveContentType()->giveEnvironment(), $username);
        $draft->setStartTime($now);
        $draft->setCreated($now);
        $draft->setEndTime(null);
        $draft->autoSaveClear();
        $draft->setDraft(true);

        return $draft;
    }

    public function clone(): self
    {
        $clone = clone $this;
        $clone->id = null;
        $clone->ouuid = null;
        $clone->autoSaveAt = null;
        $clone->autoSaveBy = null;
        $clone->autoSave = null;
        $clone->lockBy = null;
        $clone->lockUntil = null;
        $clone->finalizedBy = null;
        $clone->finalizedDate = null;
        $clone->startTime = new \DateTimeImmutable('now');
        $clone->environmentRevisions = new ArrayCollection(); // clear publications
        $clone->notifications = new ArrayCollection(); // clear notifications

        return $clone;
    }

    /**
     * Close a revision.
     */
    public function close(\DateTimeImmutable $endTime, string $username): void
    {
        if (null === $this->endTime) {
            $this->setEndTime($endTime);
        }
        $this->setDraft(false);
        $this->autoSaveClear();
        $this->removeEnvironment($this->giveContentType()->giveEnvironment(), $username);
    }

    public function getAllFieldsAreThere(): ?bool
    {
        return $this->allFieldsAreThere;
    }

    public function setAllFieldsAreThere(?bool $allFieldsAreThere): self
    {
        $this->allFieldsAreThere = $allFieldsAreThere;

        return $this;
    }

    public function isCurrent(): bool
    {
        return null === $this->getEndTime() && null === $this->getVersionDate('to');
    }

    public function isArchived(): bool
    {
        return $this->archived;
    }

    public function setArchived(bool $archived): self
    {
        $this->archived = $archived;

        return $this;
    }

    public function delete(string $username): self
    {
        $this->deletedBy = $username;
        $this->deleted = true;

        return $this;
    }

    public function restore(): self
    {
        $this->deletedBy = null;
        $this->deleted = false;

        return $this;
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

    public function setOuuid(?string $ouuid): self
    {
        $this->ouuid = $ouuid;

        return $this;
    }

    public function getOuuid(): ?string
    {
        return $this->ouuid;
    }

    public function giveOuuid(): string
    {
        if (null === $this->ouuid) {
            throw new \RuntimeException('Revision has no ouuid!');
        }

        return $this->ouuid;
    }

    public function hasOuuid(): bool
    {
        return null !== $this->ouuid;
    }

    public function getEmsId(): string
    {
        return \sprintf('%s:%s', $this->giveContentType(), $this->giveOuuid());
    }

    public function getEmsLink(): string
    {
        return \sprintf('ems://object:%s:%s', $this->giveContentType(), $this->giveOuuid());
    }

    public function setStartTime(\DateTimeImmutable $startTime): self
    {
        $this->startTime = $startTime;

        return $this;
    }

    public function getStartTime(): \DateTimeImmutable
    {
        return $this->startTime;
    }

    public function setEndTime(?\DateTimeImmutable $endTime): self
    {
        $this->endTime = $endTime;

        return $this;
    }

    public function hasEndTime(): bool
    {
        return null !== $this->endTime;
    }

    public function getEndTime(): ?\DateTimeImmutable
    {
        return $this->endTime;
    }

    public function setDraft(bool $draft): self
    {
        $this->draft = $draft;

        return $this;
    }

    public function isDraft(): bool
    {
        return $this->draft;
    }

    public function getDraft(): bool
    {
        return $this->draft;
    }

    public function setLockBy(string $lockBy): self
    {
        $this->lockBy = $lockBy;

        return $this;
    }

    public function getLockBy(): ?string
    {
        return $this->lockBy;
    }

    public function isLockedFor(string $username): bool
    {
        return $this->getLockBy() !== $username && $this->isLocked();
    }

    public function isLockedBy(): bool
    {
        return null !== $this->lockBy && null !== $this->lockUntil && $this->isLocked();
    }

    public function isLocked(): bool
    {
        return DateTime::create('now') < $this->getLockUntil();
    }

    public function setRawDataFinalizedBy(string $finalizedBy): self
    {
        $this->rawData[Mapping::FINALIZED_BY_FIELD] = $finalizedBy;
        $this->tryToFinalizeOn = new \DateTimeImmutable();
        $this->rawData[Mapping::FINALIZATION_DATETIME_FIELD] = $this->tryToFinalizeOn->format(\DateTimeInterface::ATOM);

        return $this;
    }

    public function setFinalizedBy(string $finalizedBy): self
    {
        $this->finalizedBy = $finalizedBy;
        $this->finalizedDate = $this->tryToFinalizeOn;

        return $this;
    }

    public function getFinalizedBy(): ?string
    {
        return $this->finalizedBy;
    }

    public function getArchivedBy(): ?string
    {
        return $this->archivedBy;
    }

    public function setArchivedBy(?string $archivedBy): void
    {
        $this->archivedBy = $archivedBy;
    }

    public function getDeletedBy(): ?string
    {
        return $this->deletedBy;
    }

    public function setLockUntil(\DateTimeImmutable $lockUntil): self
    {
        $this->lockUntil = $lockUntil;

        return $this;
    }

    public function getLockUntil(): ?\DateTimeImmutable
    {
        return $this->lockUntil;
    }

    public function setContentType(?ContentType $contentType): self
    {
        $this->contentType = $contentType;

        return $this;
    }

    public function getContentType(): ?ContentType
    {
        return $this->contentType;
    }

    public function giveContentType(): ContentType
    {
        if (null === $this->contentType) {
            throw new \RuntimeException('No contentType for revision!');
        }

        return $this->contentType;
    }

    public function getContentTypeName(): string
    {
        if (null === $this->contentType) {
            throw new \RuntimeException('No contentType for revision!');
        }

        return $this->contentType->getName();
    }

    public function setVersion(int $version): self
    {
        $this->version = $version;

        return $this;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function setDataField(?DataField $dataField): self
    {
        $this->dataField = $dataField;

        return $this;
    }

    public function getDataField(): ?DataField
    {
        return $this->dataField;
    }

    public function addEnvironment(Environment $environment, string $username): self
    {
        if (\array_any(
            $this->environmentRevisions->toArray(),
            static fn (EnvironmentRevision $er) => $er->getEnvironment() === $environment && null === $er->getDeleted()
        )
        ) {
            return $this;
        }
        $environmentRevision = new EnvironmentRevision();
        $environmentRevision->setEnvironment($environment);
        $environmentRevision->setRevision($this);
        $environmentRevision->setCreatedBy($username);
        $this->environmentRevisions[] = $environmentRevision;

        return $this;
    }

    public function getCurrentEnvironmentRevision(Environment $environment): EnvironmentRevision
    {
        foreach ($this->environmentRevisions as $environmentRevision) {
            if ($environmentRevision->getEnvironment()->getId() !== $environment->getId() || null !== $environmentRevision->getDeleted()) {
                continue;
            }

            return $environmentRevision;
        }
        throw new \RuntimeException(\sprintf('No EnvironmentRevision for revision %d and environment %s!', $this->getId(), $environment->getName()));
    }

    public function addEnvironmentRevision(EnvironmentRevision $environmentRevision): self
    {
        $this->environmentRevisions[] = $environmentRevision;

        return $this;
    }

    public function removeEnvironment(Environment $environment, string $username): self
    {
        foreach ($this->environmentRevisions as $environmentRevision) {
            if (null !== $environmentRevision->getDeleted()) {
                continue;
            }

            if ($environmentRevision->getEnvironment() === $environment) {
                $environmentRevision->setDeleted(new \DateTimeImmutable());
                $environmentRevision->setDeletedBy($username);
                break;
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Environment>
     */
    public function getEnvironments(): Collection
    {
        return $this->environmentRevisions
            ->filter(fn (EnvironmentRevision $er) => null === $er->getDeleted())
            ->map(fn (EnvironmentRevision $er) => $er->getEnvironment())
            ->matching(new Criteria()->orderBy(['orderKey' => \SortDirection::Ascending]));
    }

    public function isPublished(string $environmentName): bool
    {
        foreach ($this->getEnvironments() as $environment) {
            if ($environment->getName() === $environmentName) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<mixed> $rawData
     */
    public function setRawData(?array $rawData): self
    {
        $this->rawData = $rawData ?? [];

        return $this;
    }

    /**
     * @return array<mixed>
     */
    public function getRawData(?Environment $environment = null): array
    {
        $rawData = $this->rawData ?? [];

        if (null !== $this->versionUuid) {
            $rawData[Mapping::VERSION_UUID] = $this->versionUuid->toString();
        }
        if (null !== $environment) {
            $environmentRevision = $this->getCurrentEnvironmentRevision($environment);
            $rawData[Mapping::PUBLISHED_DATETIME_FIELD] = $environmentRevision->getCreated()->format(\DateTimeInterface::ATOM);
            $rawData[Mapping::PUBLISHED_BY_FIELD] = $environmentRevision->getCreatedBy();
        }

        return $rawData;
    }

    public function removeFromRawData(string $property): void
    {
        $rawData = $this->rawData ?? [];
        unset($rawData[$property]);

        $this->rawData = $rawData;
    }

    public function getHash(): string
    {
        $hash = $this->rawData[Mapping::HASH_FIELD] ?? null;

        if (null === $hash) {
            throw new \RuntimeException('Hash field not found in raw data!');
        }

        return $hash;
    }

    public function hasHash(): bool
    {
        return \is_string($this->rawData[Mapping::HASH_FIELD] ?? null);
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getCopyRawData(): array
    {
        if (null === $contentType = $this->getContentType()) {
            throw new \RuntimeException('content type not found!');
        }

        $clearProperties = $contentType->getClearOnCopyProperties();

        return ArrayHelper::map($this->getRawData(), function ($value, $property) use ($clearProperties) {
            if (\in_array($property, $clearProperties, true)) {
                return null;
            }

            return $value;
        });
    }

    public function setAutoSaveAt(\DateTimeImmutable $autoSaveAt): self
    {
        $this->autoSaveAt = $autoSaveAt;

        return $this;
    }

    public function getAutoSaveAt(): ?\DateTimeImmutable
    {
        return $this->autoSaveAt;
    }

    public function setAutoSaveBy(string $autoSaveBy): self
    {
        $this->autoSaveBy = $autoSaveBy;

        return $this;
    }

    public function getAutoSaveBy(): ?string
    {
        return $this->autoSaveBy;
    }

    /**
     * @param array<string, mixed> $autoSave
     */
    public function setAutoSave(?array $autoSave): self
    {
        $this->autoSave = $autoSave;

        return $this;
    }

    /**
     * @return ?array<mixed>
     */
    public function getAutoSave(): ?array
    {
        return $this->autoSave;
    }

    public function autoSaveClear(): self
    {
        $this->autoSaveAt = null;
        $this->autoSaveBy = null;
        $this->autoSave = null;

        return $this;
    }

    public function autoSaveToRawData(): self
    {
        if (null !== $this->autoSave) {
            $this->rawData = $this->autoSave;
            $this->autoSaveClear();
        }

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getDraftData(): array
    {
        if (!$this->isDraft()) {
            return [];
        }

        return $this->getAutoSave() ?? $this->getRawData();
    }

    public function getLabel(): string
    {
        $contentTypeLabelField = $this->giveContentType()->getLabelField();

        if (null === $contentTypeLabelField) {
            return $this->ouuid ?? '';
        }

        $label = $this->rawData[$contentTypeLabelField] ?? null;
        if (null !== $label) {
            return $label;
        }

        $label = $this->autoSave[$contentTypeLabelField] ?? null;
        if ($this->draft && null !== $label) {
            return $label;
        }

        return $this->ouuid ?? '';
    }

    public function setLabelField(?string $labelField): self
    {
        $this->labelField = $labelField;

        return $this;
    }

    public function getLabelField(): ?string
    {
        return $this->labelField;
    }

    public function setSha1(string $sha1): self
    {
        $this->sha1 = $sha1;

        return $this;
    }

    public function getSha1(): ?string
    {
        return $this->sha1;
    }

    /**
     * @param ?string[] $circles
     */
    public function setCircles(?array $circles = null): self
    {
        $this->circles = $circles ?? [];

        return $this;
    }

    /**
     * @return string[]
     */
    public function getCircles(): array
    {
        return $this->circles ?? [];
    }

    public function addNotification(Notification $notification): self
    {
        $this->notifications[] = $notification;

        return $this;
    }

    public function removeNotification(Notification $notification): void
    {
        $this->notifications->removeElement($notification);
    }

    /**
     * @return Collection<int, Notification>
     */
    public function getNotifications(): Collection
    {
        return $this->notifications;
    }

    public function getFinalizedDate(): ?\DateTimeImmutable
    {
        return $this->finalizedDate;
    }

    public function setFinalizedDate(\DateTimeImmutable $finalizedDate): self
    {
        $this->finalizedDate = $finalizedDate;

        return $this;
    }

    public function getVersionUuid(): ?UuidInterface
    {
        return $this->versionUuid;
    }

    public function getVersionTagField(): ?string
    {
        $tagField = $this->giveContentType()->getVersioning()->field(VersionFields::VERSION_TAG);

        return $tagField ? ($this->rawData[$tagField] ?? null) : null;
    }

    public function getVersionDate(string $field): ?\DateTimeInterface
    {
        $versioning = $this->giveContentType()->getVersioning();

        $fieldName = match ($field) {
            'from' => $versioning->field(VersionFields::DATE_FROM),
            'to' => $versioning->field(VersionFields::DATE_TO),
            default => null,
        };

        $versionDate = $fieldName ? ($this->rawData[$fieldName] ?? null) : null;

        return $versionDate ? DateTime::createFromFormat($versionDate, $versioning->dateFormat()) : null;
    }

    public function getVersionTag(): ?string
    {
        return $this->versionTag;
    }

    public function getVersionNextTag(): ?string
    {
        return $this->versionNextTag;
    }

    /**
     * Called on initNewDraft or updateMetaFieldCommand.
     */
    public function setVersionMetaFields(): void
    {
        $versioning = $this->giveContentType()->getVersioning();

        if (!$versioning->enabled()) {
            return;
        }

        if (null === $this->getVersionUuid()) {
            $versionId = isset($this->rawData[Mapping::VERSION_UUID]) ? Uuid::fromString($this->rawData[Mapping::VERSION_UUID]) : Uuid::uuid4();
            $this->setVersionId($versionId);
        }

        if ($this->isLazyIndex()) {
            return;
        }

        if ([] !== $versioning->getTags()) {
            if (null === $this->getVersionTag()) {
                $this->setVersionTag($this->rawData[Mapping::VERSION_TAG] ?? $this->getVersionTagDefault());
            }
            $this->updateVersionNextTag();
        }

        if (null === $this->getVersionDate('from') && null === $this->getVersionDate('to')) {
            if ($this->hasOuuid()) {
                $this->setVersionDate('from', $this->created); // migration existing docs
            } else {
                $this->setVersionDate('from', new \DateTime());
            }
        }
    }

    public function setVersionId(UuidInterface $versionUuid): void
    {
        $this->versionUuid = $versionUuid;
    }

    private function getVersionTagDefault(): string
    {
        $versionTags = $this->contentType instanceof ContentType ? $this->contentType->getVersioning()->getTags() : [];

        if (!isset($versionTags[0])) {
            throw new \RuntimeException(\sprintf('No version tags found for contentType %s', $this->getContentTypeName()));
        }

        return Type::string($versionTags[0]);
    }

    public function setVersionTag(string $versionTag): void
    {
        $versionTags = $this->contentType instanceof ContentType ? $this->contentType->getVersioning()->getTags() : [];

        if (\in_array($versionTag, $versionTags, true)) {
            $this->versionTag = $versionTag;
        }
    }

    public function updateVersionNextTag(): void
    {
        $this->versionNextTag = $this->getVersionTagField();
    }

    public function setVersionDate(string $field, \DateTimeInterface $date): void
    {
        $versioning = $this->giveContentType()->getVersioning();

        $fieldName = match ($field) {
            'from' => $versioning->field(VersionFields::DATE_FROM),
            'to' => $versioning->field(VersionFields::DATE_TO),
            default => null,
        };

        if (null === $fieldName) {
            throw new \RuntimeException('setVersionDate failed');
        }

        $this->rawData[$fieldName] = $date->format($versioning->dateFormat());
    }

    public function getDraftSaveDate(): ?\DateTimeImmutable
    {
        return $this->draftSaveDate;
    }

    public function setDraftSaveDate(?\DateTimeImmutable $draftSaveDate): self
    {
        $this->draftSaveDate = $draftSaveDate;

        return $this;
    }

    /**
     * @return ReleaseRevision[]
     */
    public function getReleases(): array
    {
        return $this->releases->toArray();
    }

    #[\Override]
    public function getName(): string
    {
        return (string) ($this->id ?? '');
    }
}
