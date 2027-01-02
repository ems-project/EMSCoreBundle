<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Tests\Unit\Entity;

use EMS\CoreBundle\Entity\ContentType;
use EMS\CoreBundle\Entity\Environment;
use EMS\CoreBundle\Entity\Helper\JsonClass;
use EMS\Helpers\Standard\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContentTypeDeserializeTest extends TestCase
{
    private const string CONFIG_FOLDER = __DIR__.'/../../../../../demo/configs/admin/content-type';

    public function testVersioningWithUninitializedTags(): void
    {
        $contentType = new class extends ContentType {
            public function __construct()
            {
                parent::__construct();
                unset($this->versionTags);
            }
        };

        self::assertSame([], $contentType->getVersioning()->getTags());
    }

    public function testVersioningWithNullColumns(): void
    {
        $contentType = new ContentType();
        foreach (['versionTags', 'versionFields', 'versionOptions'] as $property) {
            new \ReflectionProperty(ContentType::class, $property)->setValue($contentType, null);
        }

        self::assertSame([], $contentType->getVersioning()->getTags());
    }

    #[DataProvider('demoContentTypes')]
    public function testDeserializeDemoContentType(string $filename): void
    {
        $json = (string) \file_get_contents($filename);
        $properties = Json::decode($json)['properties'];

        $contentType = JsonClass::fromJsonString($json)->jsonDeserialize();

        self::assertInstanceOf(ContentType::class, $contentType);
        self::assertSame($properties['name'], $contentType->getName());
        self::assertSame($properties['singularName'], $contentType->getSingularName());
        self::assertSame($properties['versionTags'] ?? [], $contentType->getVersioning()->getTags());
        self::assertNull($contentType->getEnvironment());
        self::assertCount(\count($properties['views']), $contentType->getViews());
        self::assertCount(
            \count($properties['fieldType']['properties']['children']),
            $contentType->getFieldType()->getChildren()
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function demoContentTypes(): iterable
    {
        foreach (\glob(self::CONFIG_FOLDER.'/*.json') ?: [] as $filename) {
            yield \basename($filename, '.json') => [$filename];
        }
    }

    public function testExistingEnvironmentIsKeptOnUpdate(): void
    {
        $environment = new Environment();
        $contentType = new ContentType();
        $contentType->setEnvironment($environment);

        $json = (string) \file_get_contents(self::CONFIG_FOLDER.'/category.json');
        JsonClass::fromJsonString($json)->jsonDeserialize($contentType);

        self::assertSame($environment, $contentType->getEnvironment());
    }
}
