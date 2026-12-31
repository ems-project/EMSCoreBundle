<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Tests\Unit\Controller\Wysiwyg;

use EMS\CommonBundle\Storage\Service\StorageInterface;
use EMS\CommonBundle\Storage\StorageManager;
use EMS\CommonBundle\Twig\AssetExtension;
use EMS\CoreBundle\Controller\Wysiwyg\ImageCropController;
use EMS\Helpers\Standard\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Loader\ClosureLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\Router;

final class ImageCropControllerTest extends TestCase
{
    private const array SETTINGS = [
        'crop' => ['x' => 10, 'y' => 20, 'width' => 300, 'height' => 200],
        'rotate' => 90,
        'flip_horizontal' => false,
        'flip_vertical' => true,
    ];
    private const string VIEW_URL = '/admin/data/file/view/abc?name=photo.jpg&type=image/jpeg';

    /** @var array<mixed> */
    private array $savedConfig = [];

    public function testOpenOriginal(): void
    {
        self::assertSame(['url' => self::VIEW_URL, 'name' => 'photo.jpg', 'type' => 'image/jpeg', 'settings' => null], $this->open(self::VIEW_URL));
    }

    public function testOpenCropped(): void
    {
        self::assertSame(['url' => self::VIEW_URL, 'name' => 'photo.jpg', 'type' => 'image/jpeg', 'settings' => self::SETTINGS], $this->open('/admin/bundles/data/asset/c0f1/abc/photo.jpg'));
    }

    public function testCrop(): void
    {
        foreach ([self::VIEW_URL, '/admin/bundles/data/asset/c0f1/abc/photo.jpg'] as $src) {
            self::assertSame(['url' => '/edited/abc/photo.jpg'], $this->post(['src' => $src, 'resizedHash' => 'def', 'settings' => self::SETTINGS]));
            self::assertSame([
                '_config_type' => 'image',
                '_mime_type' => 'image/jpeg',
                '_width' => 0,
                '_height' => 0,
                '_quality' => 90,
                '_image_format' => 'jpeg',
                '_image_resized_hash' => 'def',
                '_image_editor_settings' => self::SETTINGS,
            ], $this->savedConfig);
        }
    }

    #[DataProvider('invalidSources')]
    public function testInvalidSource(string $src): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->open($src);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidSources(): iterable
    {
        yield 'empty' => [''];
        yield 'external' => ['https://example.com/admin/data/file/view/abc'];
        yield 'other base url' => ['/data/file/view/abc'];
        yield 'unknown path' => ['/admin/bundles/logo.png'];
        yield 'other route' => ['/admin/other'];
    }

    public function testInvalidSettings(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->post(['src' => self::VIEW_URL, 'resizedHash' => 'def', 'settings' => ['rotate' => 90]]);
    }

    public function testMissingResizedHash(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->post(['src' => self::VIEW_URL, 'settings' => self::SETTINGS]);
    }

    public function testUnknownResizedImage(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->post(['src' => self::VIEW_URL, 'resizedHash' => 'missing', 'settings' => self::SETTINGS]);
    }

    public function testUnsupportedType(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->open(self::VIEW_URL, 'image/gif');
    }

    public function testMissingFile(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->open('/admin/data/file/view/missing');
    }

    /**
     * @return array<mixed>
     */
    private function open(string $src, string $mimeType = 'image/jpeg'): array
    {
        return $this->call('GET', ['src' => $src], null, $mimeType);
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private function post(array $data): array
    {
        return $this->call('POST', [], Json::encode($data), 'image/jpeg');
    }

    /**
     * @param array<string, string> $query
     *
     * @return array<mixed>
     */
    private function call(string $method, array $query, ?string $content, string $mimeType): array
    {
        $request = Request::create('/admin/wysiwyg/image/crop', $method, $query, server: [
            'SCRIPT_NAME' => '/admin/index.php',
            'SCRIPT_FILENAME' => '/app/admin/index.php',
        ], content: $content);
        $router = new Router(new ClosureLoader(), static function (): RouteCollection {
            $routes = new RouteCollection();
            $routes->add('ems_asset', new Route('/bundles/data/asset/{hash_config}/{hash}/{filename}', methods: ['GET']));
            $routes->add('ems.file.view', new Route('/data/file/view/{sha1}', methods: ['GET', 'HEAD']));
            $routes->add('ems_file_view', new Route('/data/file/view/{sha1}', methods: ['GET', 'HEAD']));
            $routes->add('other', new Route('/other'));

            return $routes;
        }, context: new RequestContext()->fromRequest($request));

        $storageManager = $this->createStub(StorageManager::class);
        $storageManager->method('head')->willReturnCallback(static fn (string $hash): bool => \in_array($hash, ['abc', 'def'], true));
        $storageManager->method('saveConfig')->willReturnCallback(function (array $config, int $usageType): string {
            self::assertSame(StorageInterface::STORAGE_USAGE_ASSET, $usageType);
            $this->savedConfig = $config;

            return 'c0f1';
        });
        $storageManager->method('getConfig')->willReturn(['_image_editor_settings' => self::SETTINGS]);
        $assetExtension = $this->createStub(AssetExtension::class);
        $assetExtension->method('imageInfo')->willReturn(['mimeType' => $mimeType]);
        $assetExtension->method('assetPath')->willReturnCallback(
            static fn (array $file): string => \sprintf('/edited/%s/%s', $file['sha1'], $file['filename'])
        );

        $response = new ImageCropController($router, $storageManager, $assetExtension)($request);

        return Json::decode((string) $response->getContent());
    }
}
