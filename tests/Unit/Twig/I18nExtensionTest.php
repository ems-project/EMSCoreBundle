<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Tests\Twig;

use EMS\CoreBundle\Core\User\UserManager;
use EMS\CoreBundle\Entity\I18n;
use EMS\CoreBundle\Service\I18nService;
use EMS\CoreBundle\Twig\I18nExtension;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

class I18nExtensionTest extends TestCase
{
    private readonly I18nService $i18nService;
    private I18nExtension $i18nRuntime;
    private UserManager $userManager;

    #[\Override]
    protected function setUp(): void
    {
        $this->i18nService = $this->createMock(I18nService::class);
        $this->userManager = $this->createMock(UserManager::class);
        $this->i18nRuntime = new I18nExtension($this->i18nService, $this->userManager);
    }

    #[AllowMockObjectsWithoutExpectations]
    public function testFindAllI18nIsNull()
    {
        $this->i18nService
            ->expects($this->once())
            ->method('getByItemName')
            ->willReturn(null);

        $result = $this->i18nRuntime->findAll('unknown');

        $this->assertEquals([], $result);
    }

    #[AllowMockObjectsWithoutExpectations]
    public function testFindAllDecodeFalse()
    {
        $i18n = $this->getResults('config');

        $this->i18nService
            ->expects($this->once())
            ->method('getByItemName')
            ->willReturn($i18n);

        $result = $this->i18nRuntime->findAll('config');

        $content = [];
        \array_map(function ($element) use (&$content) {
            $content[$element['locale']] = $element['text'];
        }, $i18n->getContent());

        $this->assertEquals($content, $result);
    }

    #[AllowMockObjectsWithoutExpectations]
    public function testFindAllThrowsRunTimeException()
    {
        $i18n = $this->getResults('invalid');

        $this->i18nService
            ->expects($this->once())
            ->method('getByItemName')
            ->willReturn($i18n);

        $this->expectException(\RuntimeException::class);
        $this->i18nRuntime->findAll('config');
    }

    #[AllowMockObjectsWithoutExpectations]
    public function testNoFallbackLocale()
    {
        $this->i18nService
            ->expects($this->once())
            ->method('getAsList')
            ->willReturn([
                'en' => 'hello in en',
                'fr' => 'hello in fr',
            ]);

        $value = $this->i18nRuntime->i18n('config', 'nl');
        $this->assertEquals('config', $value);
    }

    public function testFallbackLocale()
    {
        $this->i18nService
            ->expects($this->once())
            ->method('getAsList')
            ->willReturn([
                'en' => 'hello in en',
                'fr' => 'hello in fr',
            ]);
        $this->userManager->expects($this->once())->method('getUserLanguage')->willReturn('nl');

        $value = $this->i18nRuntime->i18n('config');
        $this->assertEquals('hello in en', $value);
    }

    private function getResults(?string $name = null)
    {
        $dbResults = [
            ['id' => 8, 'created' => '2022-03-02 14:44:56', 'modified' => '2022-03-02 14:44:56', 'identifier' => 'invalid', 'content' => [['locale' => '', 'text' => '{"locales": ["en", "fr","nl","de"]}']]],
            ['id' => 8, 'created' => '2022-03-02 14:44:56', 'modified' => '2022-03-02 14:44:56', 'identifier' => 'config', 'content' => [['locale' => 'en', 'text' => '{"locales": ["en", "fr","nl","de"]}']]],
        ];

        $results = [];

        foreach ($dbResults as $result) {
            $i18n = new I18n()
                ->setIdentifier($result['identifier'])
                ->setCreated(new \DateTimeImmutable($result['created']))
                ->setModified(new \DateTimeImmutable($result['modified']))
                ->setContent($result['content']);

            if ($name && $i18n->getIdentifier() === $name) {
                return $i18n;
            }

            $results[] = $i18n;
        }

        return $results;
    }
}
