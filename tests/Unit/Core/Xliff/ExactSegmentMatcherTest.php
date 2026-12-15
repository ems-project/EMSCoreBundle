<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Tests\Unit\Core\Xliff;

use EMS\CoreBundle\Core\Xliff\ExactSegmentMatcher;
use EMS\Xliff\Id\SequentialIdGenerator;
use EMS\Xliff\Model\Document;
use PHPUnit\Framework\TestCase;

class ExactSegmentMatcherTest extends TestCase
{
    private ExactSegmentMatcher $matcher;

    #[\Override]
    protected function setUp(): void
    {
        $this->matcher = new ExactSegmentMatcher();
    }

    public function testName(): void
    {
        self::assertSame('Exact segment', $this->matcher->getName());
    }

    public function testMatchFinalSegmentWithSameSource(): void
    {
        $segment = $this->createDocument('a:1:1', 'Hello world')->getSegments()[0];
        $translated = $this->createDocument('a:1:1', 'Hello world', 'Bonjour le monde', true);

        $match = $this->matcher->match($segment, $translated);

        self::assertSame($translated->getSegments()[0], $match);
    }

    public function testMatchPicksTheRightSegment(): void
    {
        $segment = $this->createDocument('a:1:1', 'Second')->getSegments()[0];
        $translated = $this->createDocument('a:1:1', 'First', 'Premier', true);
        $translated->createText('field2', 'Second', 'Deuxième', isFinal: true);

        $match = $this->matcher->match($segment, $translated);

        self::assertSame($translated->getSegments()[1], $match);
    }

    public function testNoMatchWhenSourceDiffers(): void
    {
        $segment = $this->createDocument('a:1:1', 'Hello world')->getSegments()[0];
        $translated = $this->createDocument('a:1:1', 'Hello', 'Bonjour', true);

        self::assertNull($this->matcher->match($segment, $translated));
    }

    public function testNoMatchWhenTranslationIsNotFinal(): void
    {
        $segment = $this->createDocument('a:1:1', 'Hello')->getSegments()[0];
        $translated = $this->createDocument('a:1:1', 'Hello', 'Bonjour', false);

        self::assertNull($this->matcher->match($segment, $translated));
    }

    public function testNoMatchWhenTranslationHasNoTarget(): void
    {
        $segment = $this->createDocument('a:1:1', 'Hello')->getSegments()[0];
        $translated = $this->createDocument('a:1:1', 'Hello');

        self::assertNull($this->matcher->match($segment, $translated));
    }

    public function testNoMatchOnBlankSource(): void
    {
        $segment = $this->createDocument('a:1:1', '  ')->getSegments()[0];
        $translated = $this->createDocument('a:1:1', '  ', ' ', true);

        self::assertNull($this->matcher->match($segment, $translated));
    }

    private function createDocument(string $id, string $source, ?string $target = null, bool $isFinal = false): Document
    {
        $document = new Document(new SequentialIdGenerator(), $id);
        $document->createText('field', $source, $target, isFinal: $isFinal);

        return $document;
    }
}
