<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Tests\Unit\Form\DataField;

use EMS\CommonBundle\Storage\StorageManager;
use EMS\CoreBundle\Entity\DataField;
use EMS\CoreBundle\Entity\FieldType;
use EMS\CoreBundle\Form\DataField\WysiwygFieldType;
use EMS\CoreBundle\Routes;
use EMS\CoreBundle\Service\ElasticsearchService;
use EMS\CoreBundle\Service\WysiwygStylesSetService;
use EMS\Helpers\Standard\Json;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormRegistryInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class WysiwygFieldTypeTest extends TestCase
{
    private const string LINK = '<img src="ems://asset:abc123?type=image%2Fjpeg&name=photo.jpg';

    /** @var array<mixed> */
    private array $config = [];

    public function testEditedImageRoundTrip(): void
    {
        $this->config = ['_mime_type' => 'image/jpeg', '_image_resized_hash' => 'def456'];
        $fieldType = $this->createFieldType();
        $link = self::LINK.'&config=c0f1" alt="test">';

        $view = $fieldType->viewTransform(new DataField()->setRawData($link));
        self::assertSame('<img src="/file/c0f1/abc123/photo.jpg" alt="test">', $view);

        self::assertSame($link, $fieldType->reverseViewTransform($view, new FieldType())->getRawData());
    }

    public function testRoundTripOfOriginalImage(): void
    {
        $fieldType = $this->createFieldType();
        $link = self::LINK.'" alt="test">';

        $view = $fieldType->viewTransform(new DataField()->setRawData($link));
        self::assertSame('<img src="/data/file/view/abc123?type=image%2Fjpeg&name=photo.jpg" alt="test">', $view);
        self::assertSame($link, $fieldType->reverseViewTransform($view, new FieldType())->getRawData());
    }

    public function testInvalidConfigShowsTheOriginal(): void
    {
        $view = $this->createFieldType()->viewTransform(new DataField()->setRawData(self::LINK.'&amp;config=nope">'));

        self::assertSame('<img src="/data/file/view/abc123?type=image%2Fjpeg&name=photo.jpg&amp;config=nope">', $view);
    }

    public function testAssetUrlOfOriginalImage(): void
    {
        $this->config = ['_mime_type' => 'image/jpeg'];
        $data = $this->createFieldType()->reverseViewTransform('<img src="/file/c0f1/abc123/photo.jpg">', new FieldType());

        self::assertSame(self::LINK.'">', $data->getRawData());
    }

    private function createFieldType(): WysiwygFieldType
    {
        $router = $this->createStub(RouterInterface::class);
        $router->method('generate')->willReturnCallback(static fn (string $name, array $parameters): string => match ($name) {
            'ems_asset' => \sprintf('/file/%s/%s/%s', $parameters['hash_config'], $parameters['hash'], $parameters['filename']),
            'ems_file_view' => '/data/file/view/'.$parameters['sha1'],
            Routes::DATA_LINK => '/data/link/'.$parameters['key'],
            default => throw new \LogicException($name),
        });
        $storageManager = $this->createStub(StorageManager::class);
        $storageManager->method('getContents')->willReturnCallback(fn (): string => Json::encode($this->config));
        $storageManager->method('heads')->willReturnCallback(static function (): \Generator {
            yield true;
        });

        return new WysiwygFieldType(
            $this->createStub(AuthorizationCheckerInterface::class),
            $this->createStub(FormRegistryInterface::class),
            $this->createStub(ElasticsearchService::class),
            $this->createStub(TokenStorageInterface::class),
            $router,
            $this->createStub(WysiwygStylesSetService::class),
            $storageManager,
        );
    }
}
