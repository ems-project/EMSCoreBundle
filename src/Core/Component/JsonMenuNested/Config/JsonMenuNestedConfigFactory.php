<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Core\Component\JsonMenuNested\Config;

use EMS\CommonBundle\Common\EMSLink;
use EMS\CommonBundle\Json\JsonMenuNested;
use EMS\CoreBundle\Core\Config\AbstractConfigFactory;
use EMS\CoreBundle\Entity\Revision;
use EMS\CoreBundle\Service\Revision\RevisionService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\PropertyAccess\PropertyAccessor;

class JsonMenuNestedConfigFactory extends AbstractConfigFactory
{
    public function __construct(private readonly RevisionService $revisionService)
    {
    }

    /**
     * @param array{
     *     id: string,
     *     ems_link: ?EMSLink,
     *     revision_id: ?int,
     *     read_only: bool,
     *     field_path: string,
     *     data_path: ?string,
     *     context: array<string, mixed>,
     *     context_block: ?string,
     *     template: ?string,
     *     locale: ?string,
     *     active_item_id: ?string,
     *     columns: JsonMenuNestedColumn[]
     * } $options
     */
    #[\Override]
    protected function create(string $hash, array $options): JsonMenuNestedConfig
    {
        $revision = $this->getRevision($options['ems_link'], $options['revision_id']);

        $dataPath = $options['data_path'] ?? $options['field_path'];
        $structure = new PropertyAccessor()->getValue($revision->getData(), $dataPath);
        if (null === $fieldType = $revision->giveContentType()->getFieldType()->findChildByPath($options['field_path'])) {
            throw new NotFoundHttpException('Field type not found');
        }

        $jsonMenuNested = JsonMenuNested::fromStructure($structure ?? '{}');
        $jsonMenuNested->setType($fieldType->getName());

        $jsonMenuNestedNodes = new JsonMenuNestedNodes($fieldType);

        $config = new JsonMenuNestedConfig(
            $hash,
            (string) $options['id'],
            $revision,
            $jsonMenuNested,
            $jsonMenuNestedNodes
        );

        $config->dataPath = $dataPath;
        $config->context = $options['context'];
        $config->contextBlock = $options['context_block'];
        $config->template = $options['template'];
        $config->columns = $options['columns'];
        $config->locale = $options['locale'];
        $config->activeItemId = $options['active_item_id'];
        $config->saveDraft = null !== $options['revision_id'] && $revision->getDraft();
        $config->readOnly = $options['read_only'];

        return $config;
    }

    private function getRevision(?EMSLink $emsLink, ?int $revisionId): Revision
    {
        try {
            $revision = match (true) {
                null !== $revisionId => $this->revisionService->getByRevisionId($revisionId),
                null !== $emsLink => $this->revisionService->getByEmsLink($emsLink),
                default => null,
            };
        } catch (\RuntimeException) {
            $revision = null;
        }

        return $revision ?? throw new NotFoundHttpException('Revision not found');
    }

    #[\Override]
    protected function resolveOptions(array $options): array
    {
        $resolver = new OptionsResolver();
        $resolver
            ->setRequired(['id', 'field_path'])
            ->setDefaults([
                'ems_link' => null,
                'revision_id' => null,
                'data_path' => null,
                'read_only' => false,
                'columns' => [['name' => 'structure', 'width' => 200]],
                'context' => [],
                'context_block' => null,
                'template' => null,
                'locale' => null,
                'active_item_id' => null,
            ])
            ->setNormalizer('ems_link', fn (Options $options, EMSLink|string|null $value): ?EMSLink => \is_string($value) ? EMSLink::fromText($value) : $value)
            ->setNormalizer('revision_id', function (Options $options, int|string|null $value): ?int {
                if (null === $value && null === $options['ems_link']) {
                    throw new \InvalidArgumentException('The option "ems_link" or "revision_id" is required');
                }

                return null === $value ? null : (int) $value;
            })
            ->setNormalizer('columns', function (Options $options, array $columns): array {
                $columns = \array_map(static fn (array $column): JsonMenuNestedColumn => new JsonMenuNestedColumn(
                    $column['name'],
                    $column['width'] ?? 200
                ), $columns);

                return [new JsonMenuNestedColumn('title'), ...$columns];
            })
            ->setAllowedTypes('ems_link', ['null', 'string', EMSLink::class])
            ->setAllowedTypes('revision_id', ['null', 'int', 'string'])
            ->setAllowedTypes('data_path', ['null', 'string'])
            ->setAllowedTypes('read_only', 'bool')
            ->setAllowedTypes('columns', 'array')
            ->setAllowedTypes('context', 'array')
            ->setAllowedTypes('context_block', ['null', 'string'])
            ->setAllowedTypes('template', ['null', 'string']);

        return $resolver->resolve($options);
    }
}
