<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Core\Component\JsonMenuNested\Config;

use EMS\CommonBundle\Json\JsonMenuNested;
use EMS\CoreBundle\Core\Config\ConfigInterface;
use EMS\CoreBundle\Entity\Revision;

class JsonMenuNestedConfig implements ConfigInterface
{
    public string $dataPath = '';
    public ?string $template = null;
    public ?string $locale = null;
    /** @var array<string, mixed> */
    public array $context = [];
    public ?string $contextBlock = null;
    /** @var JsonMenuNestedColumn[] */
    public array $columns = [];
    public ?string $activeItemId = null;
    public bool $saveDraft = false;
    public bool $readOnly = false;

    public function __construct(
        private readonly string $hash,
        private readonly string $id,
        public readonly Revision $revision,
        public readonly JsonMenuNested $jsonMenuNested,
        public readonly JsonMenuNestedNodes $nodes,
    ) {
    }

    #[\Override]
    public function getId(): string
    {
        return $this->id;
    }

    #[\Override]
    public function getHash(): string
    {
        return $this->hash;
    }
}
