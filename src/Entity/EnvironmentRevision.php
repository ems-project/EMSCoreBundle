<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Entity;

use EMS\CommonBundle\Entity\EntityInterface;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

class EnvironmentRevision implements EntityInterface
{
    private UuidInterface $id;
    private Environment $environment;
    private Revision $revision;
    private \DateTimeImmutable $created;
    private string $createdBy;
    private ?\DateTimeImmutable $deleted = null;
    private ?string $deletedBy = null;

    public function __construct()
    {
        $this->id = Uuid::uuid4();
        $this->created = new \DateTimeImmutable();
    }

    #[\Override]
    public function getId(): string
    {
        return $this->id->toString();
    }

    public function getEnvironment(): Environment
    {
        return $this->environment;
    }

    public function setEnvironment(Environment $environment): void
    {
        $this->environment = $environment;
    }

    public function getRevision(): Revision
    {
        return $this->revision;
    }

    public function setRevision(Revision $revision): void
    {
        $this->revision = $revision;
    }

    public function getCreated(): \DateTimeImmutable
    {
        return $this->created;
    }

    public function setCreated(\DateTimeImmutable $created): void
    {
        $this->created = $created;
    }

    public function getCreatedBy(): string
    {
        return $this->createdBy;
    }

    public function setCreatedBy(string $createdBy): void
    {
        $this->createdBy = $createdBy;
    }

    public function getDeleted(): ?\DateTimeImmutable
    {
        return $this->deleted;
    }

    public function setDeleted(?\DateTimeImmutable $deleted): void
    {
        $this->deleted = $deleted;
    }

    public function getDeletedBy(): ?string
    {
        return $this->deletedBy;
    }

    public function setDeletedBy(string $deletedBy): void
    {
        $this->deletedBy = $deletedBy;
    }
}
