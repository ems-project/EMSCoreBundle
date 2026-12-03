<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Entity;

use EMS\CommonBundle\Entity\CreatedModifiedTrait;
use EMS\CommonBundle\Entity\IdentifierIntegerTrait;

class Notification implements \Stringable
{
    use CreatedModifiedTrait;
    use IdentifierIntegerTrait;

    final public const string PENDING = 'pending';
    final public const string IN_TRANSIT = 'in-transit';

    private ?Template $template = null;
    private string $username;
    private string $status;
    private ?\DateTimeImmutable $sentTimestamp = null;
    private ?string $responseText = null;
    private ?\DateTimeImmutable $responseTimestamp = null;
    private string $responseBy;
    private ?Revision $revision = null;
    private ?Environment $environment = null;
    private \DateTimeImmutable $emailed;
    private \DateTimeImmutable $responseEmailed;

    private int $counter = 0;

    public function __construct()
    {
        $this->created = new \DateTimeImmutable();
        $this->modified = new \DateTimeImmutable();
    }

    #[\Override]
    public function __toString(): string
    {
        return $this->getTemplate()->getName().'#'.$this->id;
    }

    public function setTemplate(?Template $template): self
    {
        $this->template = $template;

        return $this;
    }

    public function getTemplate(): Template
    {
        if (null === $this->template) {
            throw new \RuntimeException('Missing template');
        }

        return $this->template;
    }

    public function setUsername(string $username): self
    {
        $this->username = $username;

        return $this;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function setStatus(string $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setSentTimestamp(\DateTimeImmutable $sentTimestamp): Notification
    {
        $this->sentTimestamp = $sentTimestamp;

        return $this;
    }

    public function getCounter(): int
    {
        return $this->counter;
    }

    public function setCounter(int $counter): self
    {
        $this->counter = $counter;

        return $this;
    }

    public function getSentTimestamp(): ?\DateTimeImmutable
    {
        return $this->sentTimestamp;
    }

    public function setResponseText(?string $responseText): self
    {
        $this->responseText = $responseText;

        return $this;
    }

    public function getResponseText(): ?string
    {
        return $this->responseText;
    }

    public function setResponseTimestamp(\DateTimeImmutable $responseTimestamp): Notification
    {
        $this->responseTimestamp = $responseTimestamp;

        return $this;
    }

    public function getResponseTimestamp(): ?\DateTimeImmutable
    {
        return $this->responseTimestamp;
    }

    public function setRevision(?Revision $revision): self
    {
        $this->revision = $revision;

        return $this;
    }

    public function getRevision(): Revision
    {
        if (null === $this->revision) {
            throw new \RuntimeException('Missing revision');
        }

        return $this->revision;
    }

    public function setEnvironment(?Environment $environment): self
    {
        $this->environment = $environment;

        return $this;
    }

    public function getEnvironment(): Environment
    {
        if (null === $this->environment) {
            throw new \RuntimeException('Missing revision');
        }

        return $this->environment;
    }

    public function setResponseBy(string $responseBy): self
    {
        $this->responseBy = $responseBy;

        return $this;
    }

    public function getResponseBy(): string
    {
        return $this->responseBy;
    }

    public function setEmailed(\DateTimeImmutable $emailed): self
    {
        $this->emailed = $emailed;

        return $this;
    }

    public function getEmailed(): \DateTimeImmutable
    {
        return $this->emailed;
    }

    public function setResponseEmailed(\DateTimeImmutable $responseEmailed): self
    {
        $this->responseEmailed = $responseEmailed;

        return $this;
    }

    public function getResponseEmailed(): \DateTimeImmutable
    {
        return $this->responseEmailed;
    }
}
