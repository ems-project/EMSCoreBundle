<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Core\Xliff;

use EMS\Helpers\File\File;
use EMS\Helpers\Standard\Json;

final class PreTranslateReport
{
    private int $documents = 0;
    private int $segments = 0;
    private int $pretranslated = 0;
    private int $pretranslatedWords = 0;
    private int $words = 0;
    private int $translatedDocuments = 0;
    private int $translatedSegments = 0;
    private int $translatedWords = 0;
    private int $pretranslatedDocuments = 0;
    /** @var array<string, array{segments: int, words: int}> */
    private array $matcherStats = [];
    /** @var array<string, array{segments: int, pretranslated: int, pretranslatedWords: int}> */
    private array $documentStats = [];

    public function addDocument(string $documentId, int $segments, PreTranslateCount $pretranslated = new PreTranslateCount()): void
    {
        ++$this->documents;
        $this->segments += $segments;
        $this->words += $pretranslated->totalWords;
        $this->translatedSegments += $pretranslated->translatedSegments;
        $this->translatedWords += $pretranslated->translatedWords;
        if ($pretranslated->translatedSegments === $segments) {
            ++$this->translatedDocuments;
        } elseif (0 === $pretranslated->remainingSegments()) {
            ++$this->pretranslatedDocuments;
        }
        foreach ($pretranslated->matchers as $name => $stat) {
            $current = $this->matcherStats[$name] ?? ['segments' => 0, 'words' => 0];
            $this->matcherStats[$name] = ['segments' => $current['segments'] + $stat['segments'], 'words' => $current['words'] + $stat['words']];
        }
        $this->pretranslated += $pretranslated->segments;
        $this->pretranslatedWords += $pretranslated->words;
        $this->documentStats[$documentId] = ['segments' => $segments, 'pretranslated' => $pretranslated->segments, 'pretranslatedWords' => $pretranslated->words];
    }

    public function countDocuments(): int
    {
        return $this->documents;
    }

    public function countSegments(): int
    {
        return $this->segments;
    }

    public function countPretranslated(): int
    {
        return $this->pretranslated;
    }

    public function countPretranslatedWords(): int
    {
        return $this->pretranslatedWords;
    }

    /**
     * @return array<string, array{total: int, translated: array{count: int, percent: float}, pretranslated: array{count: int, percent: float}, remaining: array{count: int, percent: float}}>
     */
    public function toTable(): array
    {
        return [
            'documents' => self::row($this->documents, $this->translatedDocuments, $this->pretranslatedDocuments),
            'segments' => self::row($this->segments, $this->translatedSegments, $this->pretranslated),
            'words' => self::row($this->words, $this->translatedWords, $this->pretranslatedWords),
        ];
    }

    /**
     * @return array<string, array{segments: int, words: int}>
     */
    public function toMatcherTable(): array
    {
        return $this->matcherStats;
    }

    /**
     * @return array{total: int, translated: array{count: int, percent: float}, pretranslated: array{count: int, percent: float}, remaining: array{count: int, percent: float}}
     */
    private static function row(int $total, int $translated, int $pretranslated): array
    {
        $cell = static fn (int $count): array => ['count' => $count, 'percent' => 0 === $total ? 0.0 : \round($count / $total * 100, 1)];

        return [
            'total' => $total,
            'translated' => $cell($translated),
            'pretranslated' => $cell($pretranslated),
            'remaining' => $cell($total - $translated - $pretranslated),
        ];
    }

    /**
     * @return array{documents: int, segments: int, pretranslated: int, pretranslatedWords: int, table: array<string, mixed>, matchers: array<string, array{segments: int, words: int}>, details: array<string, array{segments: int, pretranslated: int, pretranslatedWords: int}>}
     */
    public function toArray(): array
    {
        return [
            'documents' => $this->documents,
            'segments' => $this->segments,
            'pretranslated' => $this->pretranslated,
            'pretranslatedWords' => $this->pretranslatedWords,
            'table' => $this->toTable(),
            'matchers' => $this->matcherStats,
            'details' => $this->documentStats,
        ];
    }

    public function save(string $filename): void
    {
        File::putContents($filename, Json::encode($this->toArray(), true));
    }
}
