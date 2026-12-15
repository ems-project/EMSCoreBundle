<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Core\Xliff;

use EMS\Xliff\Model\Document;
use EMS\Xliff\Model\Inline\Group;
use EMS\Xliff\Model\Inline\Node;
use EMS\Xliff\Model\Inline\PairedCode;
use EMS\Xliff\Model\Inline\Placeholder;
use EMS\Xliff\Model\Inline\Text;
use EMS\Xliff\Model\Segment;
use EMS\Xliff\Xliff;

final class PositionIndependentSegmentMatcher implements SegmentMatcherInterface
{
    /** @var \WeakMap<Document, array<int, int>> */
    private \WeakMap $alignments;

    public function __construct(
        private readonly ?Document $sourceDocument = null,
    ) {
        $this->alignments = new \WeakMap();
    }

    #[\Override]
    public function getName(): string
    {
        return 'Position independent';
    }

    #[\Override]
    public function match(Segment $segment, Document $translatedDocument): ?Segment
    {
        $source = SegmentText::plainText($segment->getSourceNodes());
        if ('' === \trim($source)) {
            return null;
        }

        $key = self::key($segment->getSourceNodes());
        $translatedSegments = \array_values($translatedDocument->getSegments());

        $candidates = [];
        foreach ($translatedSegments as $index => $candidate) {
            if (Xliff::STATE_FINAL !== $candidate->getState() || [] === $candidate->getTargetNodes()) {
                continue;
            }
            if ($key === self::key($candidate->getSourceNodes())) {
                $candidates[$index] = $candidate;
            }
        }

        if ([] === $candidates) {
            return null;
        }

        $targets = \array_unique(\array_map(fn (Segment $c) => self::key($c->getTargetNodes()), $candidates));
        if (1 === \count($targets)) {
            return $this->preferAligned($segment, $translatedDocument, $translatedSegments, $candidates);
        }

        return $this->disambiguate($segment, $translatedDocument, $translatedSegments, $candidates);
    }

    /**
     * @param Segment[] $translatedSegments
     * @param Segment[] $candidates
     */
    private function preferAligned(Segment $segment, Document $translatedDocument, array $translatedSegments, array $candidates): Segment
    {
        $aligned = $this->alignedIndex($segment, $translatedDocument, $translatedSegments);

        if (null !== $aligned && isset($candidates[$aligned])) {
            return $candidates[$aligned];
        }

        foreach ($candidates as $candidate) {
            return $candidate;
        }

        throw new \LogicException('Expecting at least one candidate');
    }

    /**
     * @param Segment[] $translatedSegments
     * @param Segment[] $candidates
     */
    private function disambiguate(Segment $segment, Document $translatedDocument, array $translatedSegments, array $candidates): ?Segment
    {
        if (null === $this->sourceDocument) {
            return null;
        }

        $sourceSegments = \array_values($this->sourceDocument->getSegments());
        $position = $this->sourcePosition($segment, $sourceSegments);
        if (null === $position) {
            return null;
        }

        $aligned = $this->alignedIndex($segment, $translatedDocument, $translatedSegments);
        $sourceKeys = \array_map(fn (Segment $s) => self::key($s->getSourceNodes()), $sourceSegments);
        $translatedKeys = \array_map(fn (Segment $s) => self::key($s->getSourceNodes()), $translatedSegments);

        $scores = [];
        foreach (\array_keys($candidates) as $index) {
            $score = $index === $aligned ? 2 : 0;
            if ($position > 0 && $index > 0 && $sourceKeys[$position - 1] === $translatedKeys[$index - 1]) {
                ++$score;
            }
            if (isset($sourceKeys[$position + 1], $translatedKeys[$index + 1]) && $sourceKeys[$position + 1] === $translatedKeys[$index + 1]) {
                ++$score;
            }
            $scores[$index] = $score;
        }

        $best = \max([0, ...$scores]);
        $winners = \array_keys($scores, $best, true);
        if ($best <= 0 || 1 !== \count($winners)) {
            return null;
        }

        return $candidates[$winners[0]];
    }

    /**
     * @param Segment[] $translatedSegments
     */
    private function alignedIndex(Segment $segment, Document $translatedDocument, array $translatedSegments): ?int
    {
        if (null === $this->sourceDocument) {
            return null;
        }
        $sourceSegments = \array_values($this->sourceDocument->getSegments());
        $position = $this->sourcePosition($segment, $sourceSegments);
        if (null === $position) {
            return null;
        }

        if (!isset($this->alignments[$translatedDocument])) {
            $this->alignments[$translatedDocument] = self::stableLcs(
                \array_map(fn (Segment $s) => self::key($s->getSourceNodes()), $sourceSegments),
                \array_map(fn (Segment $s) => self::key($s->getSourceNodes()), $translatedSegments),
            );
        }

        return $this->alignments[$translatedDocument][$position] ?? null;
    }

    /**
     * @param Segment[] $sourceSegments
     */
    private function sourcePosition(Segment $segment, array $sourceSegments): ?int
    {
        $position = \array_search($segment, $sourceSegments, true);

        return \is_int($position) ? $position : null;
    }

    /**
     * @param string[] $a
     * @param string[] $b
     *
     * @return array<int, int>
     */
    private static function stableLcs(array $a, array $b): array
    {
        $forward = self::lcs($a, $b);
        $n = \count($a);
        $m = \count($b);
        $backward = [];
        foreach (self::lcs(\array_reverse($a), \array_reverse($b)) as $i => $j) {
            $backward[$n - 1 - $i] = $m - 1 - $j;
        }

        return \array_intersect_assoc($forward, $backward);
    }

    /**
     * @param string[] $a
     * @param string[] $b
     *
     * @return array<int, int> index in $a => index in $b of one longest common subsequence
     */
    private static function lcs(array $a, array $b): array
    {
        $n = \count($a);
        $m = \count($b);
        $table = \array_fill(0, $n + 1, \array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; --$i) {
            for ($j = $m - 1; $j >= 0; --$j) {
                $table[$i][$j] = $a[$i] === $b[$j] ? $table[$i + 1][$j + 1] + 1 : \max($table[$i + 1][$j], $table[$i][$j + 1]);
            }
        }

        $pairs = [];
        $i = $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $pairs[$i] = $j;
                ++$i;
                ++$j;
            } elseif ($table[$i + 1][$j] >= $table[$i][$j + 1]) {
                ++$i;
            } else {
                ++$j;
            }
        }

        return $pairs;
    }

    /**
     * @param Node[] $nodes
     */
    private static function key(array $nodes): string
    {
        $key = '';
        foreach ($nodes as $node) {
            $key .= match (true) {
                $node instanceof Text => 'T'.\strlen($node->text).':'.$node->text,
                $node instanceof Placeholder => \sprintf('<P %s|%s/>', $node->type, $node->equivalentText ?? ''),
                $node instanceof Group => \sprintf('<G %s|%s|%s>%s</G>', $node->type, $node->equivalentOpeningText ?? '', $node->equivalentClosingText ?? '', self::key($node->getChildren())),
                $node instanceof PairedCode => \sprintf('<C %s|%s|%s>%s</C>', $node->resourceName, $node->equivalentOpeningText, $node->equivalentClosingText, self::key($node->getChildren())),
                default => '',
            };
        }

        return $key;
    }
}
