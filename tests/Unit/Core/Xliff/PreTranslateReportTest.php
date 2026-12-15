<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Tests\Unit\Core\Xliff;

use EMS\CoreBundle\Core\Xliff\PreTranslateCount;
use EMS\CoreBundle\Core\Xliff\PreTranslateReport;
use PHPUnit\Framework\TestCase;

class PreTranslateReportTest extends TestCase
{
    public function testTable(): void
    {
        $report = new PreTranslateReport();
        $report->addDocument('done', 2, new PreTranslateCount(0, 0, 2, 10, 2, 10));
        $report->addDocument('completed', 2, new PreTranslateCount(1, 5, 2, 10, 1, 5));
        $report->addDocument('partial', 4, new PreTranslateCount(1, 2, 4, 20, 0, 0));
        $report->addDocument('none', 0);

        $table = $report->toTable();

        self::assertSame(['total' => 4, 'translated' => ['count' => 2, 'percent' => 50.0], 'pretranslated' => ['count' => 1, 'percent' => 25.0], 'remaining' => ['count' => 1, 'percent' => 25.0]], $table['documents']);
        self::assertSame(['total' => 8, 'translated' => ['count' => 3, 'percent' => 37.5], 'pretranslated' => ['count' => 2, 'percent' => 25.0], 'remaining' => ['count' => 3, 'percent' => 37.5]], $table['segments']);
        self::assertSame(['total' => 40, 'translated' => ['count' => 15, 'percent' => 37.5], 'pretranslated' => ['count' => 7, 'percent' => 17.5], 'remaining' => ['count' => 18, 'percent' => 45.0]], $table['words']);
    }

    public function testMatcherTable(): void
    {
        $report = new PreTranslateReport();
        $report->addDocument('a', 3, new PreTranslateCount(2, 7, 3, 12, 0, 0, ['Exact segment' => ['segments' => 1, 'words' => 2], 'Position independent' => ['segments' => 1, 'words' => 5]]));
        $report->addDocument('b', 2, new PreTranslateCount(1, 4, 2, 8, 0, 0, ['Exact segment' => ['segments' => 1, 'words' => 4]]));
        $report->addDocument('c', 1);

        self::assertSame([
            'Exact segment' => ['segments' => 2, 'words' => 6],
            'Position independent' => ['segments' => 1, 'words' => 5],
        ], $report->toMatcherTable());
        self::assertSame($report->toMatcherTable(), $report->toArray()['matchers']);
    }
}
