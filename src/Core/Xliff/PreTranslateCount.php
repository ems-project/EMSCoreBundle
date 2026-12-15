<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Core\Xliff;

final readonly class PreTranslateCount
{
    public function __construct(
        public int $segments = 0,
        public int $words = 0,
        public int $totalSegments = 0,
        public int $totalWords = 0,
        public int $translatedSegments = 0,
        public int $translatedWords = 0,
        /** @var array<string, array{segments: int, words: int}> */
        public array $matchers = [],
    ) {
    }

    public function remainingSegments(): int
    {
        return $this->totalSegments - $this->translatedSegments - $this->segments;
    }

    public function remainingWords(): int
    {
        return $this->totalWords - $this->translatedWords - $this->words;
    }
}
