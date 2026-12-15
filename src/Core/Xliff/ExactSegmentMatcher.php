<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Core\Xliff;

use EMS\Xliff\Model\Document;
use EMS\Xliff\Model\Segment;
use EMS\Xliff\Xliff;

final class ExactSegmentMatcher implements SegmentMatcherInterface
{
    #[\Override]
    public function getName(): string
    {
        return 'Exact segment';
    }

    #[\Override]
    public function match(Segment $segment, Document $translatedDocument): ?Segment
    {
        $source = SegmentText::plainText($segment->getSourceNodes());
        if ('' === \trim($source)) {
            return null;
        }

        foreach ($translatedDocument->getSegments() as $candidate) {
            if (Xliff::STATE_FINAL !== $candidate->getState() || [] === $candidate->getTargetNodes()) {
                continue;
            }
            if ($source === SegmentText::plainText($candidate->getSourceNodes())) {
                return $candidate;
            }
        }

        return null;
    }
}
