<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Core\Xliff;

use EMS\Xliff\Model\Document;
use EMS\Xliff\Model\Segment;

interface SegmentMatcherInterface
{
    public function getName(): string;

    /**
     * Returns the already translated segment (with target nodes) that can be reused for the segment, null otherwise.
     */
    public function match(Segment $segment, Document $translatedDocument): ?Segment;
}
