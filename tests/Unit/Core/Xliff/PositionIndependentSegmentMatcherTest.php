<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Tests\Unit\Core\Xliff;

use EMS\CoreBundle\Core\Xliff\PositionIndependentSegmentMatcher;
use EMS\Xliff\Id\SequentialIdGenerator;
use EMS\Xliff\Model\Document;
use EMS\Xliff\Model\Inline\Node;
use EMS\Xliff\Model\Inline\Placeholder;
use EMS\Xliff\Model\Inline\Text;
use EMS\Xliff\Model\Segment;
use EMS\Xliff\Model\Unit;
use PHPUnit\Framework\TestCase;

class PositionIndependentSegmentMatcherTest extends TestCase
{
    public function testName(): void
    {
        self::assertSame('Position independent', new PositionIndependentSegmentMatcher()->getName());
    }

    public function testSameContentWithDifferentId(): void
    {
        $source = $this->source(['Hello']);
        $translated = $this->translated([['Hello', 'Bonjour']], 'other:id');

        $match = new PositionIndependentSegmentMatcher()->match($source->getSegments()[0], $translated);

        self::assertSame($translated->getSegments()[0], $match);
    }

    public function testInsertionAtTheBeginningAndInTheMiddle(): void
    {
        $source = $this->source(['New', 'A', 'Inserted', 'B']);
        $translated = $this->translated([['A', 'a'], ['B', 'b']]);
        $matcher = new PositionIndependentSegmentMatcher($source);
        $segments = $source->getSegments();

        self::assertNull($matcher->match($segments[0], $translated));
        self::assertSame($translated->getSegments()[0], $matcher->match($segments[1], $translated));
        self::assertNull($matcher->match($segments[2], $translated));
        self::assertSame($translated->getSegments()[1], $matcher->match($segments[3], $translated));
    }

    public function testDeletedSegmentDoesNotPreventOthers(): void
    {
        $source = $this->source(['A', 'C']);
        $translated = $this->translated([['A', 'a'], ['B', 'b'], ['C', 'c']]);
        $matcher = new PositionIndependentSegmentMatcher($source);

        self::assertSame($translated->getSegments()[2], $matcher->match($source->getSegments()[1], $translated));
    }

    public function testMovedSegment(): void
    {
        $source = $this->source(['B', 'C', 'A']);
        $translated = $this->translated([['A', 'a'], ['B', 'b'], ['C', 'c']]);
        $matcher = new PositionIndependentSegmentMatcher($source);

        self::assertSame($translated->getSegments()[0], $matcher->match($source->getSegments()[2], $translated));
    }

    public function testReversedOrder(): void
    {
        $source = $this->source(['C', 'B', 'A']);
        $translated = $this->translated([['A', 'a'], ['B', 'b'], ['C', 'c']]);
        $matcher = new PositionIndependentSegmentMatcher($source);

        foreach ($source->getSegments() as $i => $segment) {
            self::assertSame($translated->getSegments()[2 - $i], $matcher->match($segment, $translated));
        }
    }

    public function testIdenticalSourcesWithIdenticalTranslations(): void
    {
        $source = $this->source(['Save']);
        $translated = $this->translated([['Save', 'Enregistrer'], ['Save', 'Enregistrer']]);

        $match = new PositionIndependentSegmentMatcher()->match($source->getSegments()[0], $translated);

        self::assertNotNull($match);
        self::assertSame('Enregistrer', $this->targetText($match));
    }

    public function testIdenticalSourcesWithDifferentTranslationsResolvedByContext(): void
    {
        $source = $this->source(['Title', 'Save', 'Footer', 'Save']);
        $translated = $this->translated([['Title', 'Titre'], ['Save', 'Sauver'], ['Footer', 'Pied'], ['Save', 'Enregistrer']]);
        $matcher = new PositionIndependentSegmentMatcher($source);

        self::assertSame($translated->getSegments()[1], $matcher->match($source->getSegments()[1], $translated));
        self::assertSame($translated->getSegments()[3], $matcher->match($source->getSegments()[3], $translated));
    }

    public function testContextSurvivesInsertion(): void
    {
        $source = $this->source(['New', 'Title', 'Save', 'Footer', 'Save']);
        $translated = $this->translated([['Title', 'Titre'], ['Save', 'Sauver'], ['Footer', 'Pied'], ['Save', 'Enregistrer']]);
        $matcher = new PositionIndependentSegmentMatcher($source);

        self::assertSame($translated->getSegments()[3], $matcher->match($source->getSegments()[4], $translated));
    }

    public function testAmbiguousContextGivesNoMatch(): void
    {
        $source = $this->source(['Moved', 'Save']);
        $translated = $this->translated([['Save', 'Sauver'], ['Other', 'Autre'], ['Save', 'Enregistrer']]);

        self::assertNull(new PositionIndependentSegmentMatcher($source)->match($source->getSegments()[1], $translated));
    }

    public function testAmbiguousWithoutSourceDocumentGivesNoMatch(): void
    {
        $source = $this->source(['Save']);
        $translated = $this->translated([['Save', 'Sauver'], ['Save', 'Enregistrer']]);

        self::assertNull(new PositionIndependentSegmentMatcher()->match($source->getSegments()[0], $translated));
    }

    public function testSlightlyDifferentSource(): void
    {
        $source = $this->source(['Hello world.']);
        $translated = $this->translated([['Hello world', 'Bonjour le monde']]);

        self::assertNull(new PositionIndependentSegmentMatcher()->match($source->getSegments()[0], $translated));
    }

    public function testIncompatibleInlinePlaceholders(): void
    {
        $source = $this->documentWithNodes([new Text('Hello '), new Placeholder('1', 'x-br', '<br>')], null);
        $translated = $this->documentWithNodes([new Text('Hello '), new Placeholder('1', 'x-img', '<img>')], [new Text('Bonjour')]);

        self::assertNull(new PositionIndependentSegmentMatcher()->match($source->getSegments()[0], $translated));
    }

    public function testCompatiblePlaceholdersWithDifferentIds(): void
    {
        $source = $this->documentWithNodes([new Text('Hello '), new Placeholder('9', 'x-br', '<br>')], null);
        $translated = $this->documentWithNodes([new Text('Hello '), new Placeholder('1', 'x-br', '<br>')], [new Text('Bonjour')]);

        self::assertSame($translated->getSegments()[0], new PositionIndependentSegmentMatcher()->match($source->getSegments()[0], $translated));
    }

    public function testNoMatchInTranslationMemory(): void
    {
        $source = $this->source(['Hello']);

        self::assertNull(new PositionIndependentSegmentMatcher($source)->match($source->getSegments()[0], $this->translated([['Other', 'Autre']])));
        self::assertNull(new PositionIndependentSegmentMatcher($source)->match($source->getSegments()[0], $this->translated([])));
    }

    public function testNonFinalTranslationIsIgnored(): void
    {
        $source = $this->source(['Hello']);
        $translated = new Document(new SequentialIdGenerator(), 'a:1:1');
        $translated->createText('f', 'Hello', 'Bonjour', isFinal: false);

        self::assertNull(new PositionIndependentSegmentMatcher()->match($source->getSegments()[0], $translated));
    }

    public function testSourceSegmentsAreNeverModified(): void
    {
        $source = $this->source(['A', 'Save']);
        $translated = $this->translated([['Save', 'Sauver'], ['A', 'a']]);
        $segment = $source->getSegments()[1];
        $nodes = $segment->getSourceNodes();

        new PositionIndependentSegmentMatcher($source)->match($segment, $translated);

        self::assertSame($nodes, $segment->getSourceNodes());
        self::assertSame([], $segment->getTargetNodes());
        self::assertCount(2, $source->getSegments());
    }

    /**
     * @param string[] $sources
     */
    private function source(array $sources): Document
    {
        $document = new Document(new SequentialIdGenerator(), 'a:1:1');
        foreach ($sources as $i => $text) {
            $document->createText('field'.$i, $text);
        }

        return $document;
    }

    /**
     * @param array<array{string, string}> $pairs
     */
    private function translated(array $pairs, string $id = 'a:1:1'): Document
    {
        $document = new Document(new SequentialIdGenerator(), $id);
        foreach ($pairs as $i => [$source, $target]) {
            $document->createText('other'.$i, $source, $target, isFinal: true);
        }

        return $document;
    }

    /**
     * @param Node[]      $sourceNodes
     * @param Node[]|null $targetNodes
     */
    private function documentWithNodes(array $sourceNodes, ?array $targetNodes): Document
    {
        $document = new Document(new SequentialIdGenerator(), 'a:1:1');
        $unit = new Unit('u1', 'field');
        $unit->addSegment(Segment::load($sourceNodes, $targetNodes ?? [], 'final'));
        $document->addNode($unit);

        return $document;
    }

    private function targetText(Segment $segment): string
    {
        $text = '';
        foreach ($segment->getTargetNodes() as $node) {
            $text .= $node instanceof Text ? $node->text : '';
        }

        return $text;
    }
}
