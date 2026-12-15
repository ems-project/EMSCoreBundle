<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Command\Xliff;

use EMS\CoreBundle\Command\AbstractCoreCommand;
use EMS\CoreBundle\Commands;
use EMS\CoreBundle\Core\Xliff\ExactSegmentMatcher;
use EMS\CoreBundle\Core\Xliff\PositionIndependentSegmentMatcher;
use EMS\CoreBundle\Core\Xliff\PreTranslateCount;
use EMS\CoreBundle\Core\Xliff\PreTranslatedXliff;
use EMS\CoreBundle\Core\Xliff\PreTranslateReport;
use EMS\CoreBundle\Core\Xliff\SegmentMatcherInterface;
use EMS\CoreBundle\Core\Xliff\SegmentText;
use EMS\Xliff\Model\Document;
use EMS\Xliff\Xliff;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: Commands::XLIFF_PRETRANSLATE,
    description: 'Pre-translate an XLIFF file using the translations of an already translated XLIFF file.',
    hidden: false
)]
final class PreTranslateCommand extends AbstractCoreCommand
{
    public const string ARGUMENT_XLIFF_FILE = 'xliff-file';
    public const string ARGUMENT_TRANSLATED_XLIFF_FILE = 'translated-xliff-file';
    public const string OPTION_OUTPUT = 'output';
    public const string OPTION_REPORT = 'report';

    private string $xliffFilename;
    private string $translatedXliffFilename;
    private string $outputFilename;
    private ?string $reportFilename = null;

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addArgument(self::ARGUMENT_XLIFF_FILE, InputArgument::REQUIRED, 'XLIFF file to pre-translate')
            ->addArgument(self::ARGUMENT_TRANSLATED_XLIFF_FILE, InputArgument::REQUIRED, 'Already translated XLIFF file used as translation memory')
            ->addOption(self::OPTION_OUTPUT, null, InputOption::VALUE_REQUIRED, 'Path of the pre-translated XLIFF file to generate', 'output.xliff')
            ->addOption(self::OPTION_REPORT, null, InputOption::VALUE_REQUIRED, 'Path of the JSON report to generate')
        ;
    }

    #[\Override]
    protected function initialize(InputInterface $input, OutputInterface $output): void
    {
        parent::initialize($input, $output);

        $this->io->title('EMS Core - XLIFF - Pre-translate');

        $this->xliffFilename = $this->getArgumentString(self::ARGUMENT_XLIFF_FILE);
        $this->translatedXliffFilename = $this->getArgumentString(self::ARGUMENT_TRANSLATED_XLIFF_FILE);
        $this->outputFilename = $this->getOptionString(self::OPTION_OUTPUT);
        $this->reportFilename = $this->getOptionStringNull(self::OPTION_REPORT);
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->io->text(\sprintf('Pre-translating %s with %s', $this->xliffFilename, $this->translatedXliffFilename));

        $xliff = $this->loadXliff($this->xliffFilename);
        if (0 === \count($xliff->getPackage()->getDocuments())) {
            $this->io->warning('No documents found');

            return self::EXECUTE_ERROR;
        }
        $translatedXliff = $this->loadXliff($this->translatedXliffFilename);
        $this->assertCompatibleLocales($xliff, $translatedXliff);

        $package = $xliff->getPackage();
        $report = new PreTranslateReport();
        $output = new PreTranslatedXliff($package->getSourceLocale(), $package->getTargetLocale());

        $translatedDocuments = [];
        foreach ($translatedXliff->getPackage()->getDocuments() as $translatedDocument) {
            $translatedDocuments[$this->documentKey($translatedDocument)] = $translatedDocument;
        }

        $this->io->progressStart(\count($package->getDocuments()));
        foreach ($package->getDocuments() as $document) {
            $output->addDocument($document);
            $count = $this->preTranslateDocument($document, $translatedDocuments[$this->documentKey($document)] ?? null);
            $report->addDocument($document->id, $count->totalSegments, $count);
            $this->io->progressAdvance();
        }
        $this->io->progressFinish();

        $output->save($this->outputFilename);
        if (null !== $this->reportFilename) {
            $report->save($this->reportFilename);
        }

        $this->io->success(\sprintf(
            'Processed %d document(s) and %d segment(s), %d segment(s) (%d word(s)) pre-translated. Output: %s',
            $report->countDocuments(),
            $report->countSegments(),
            $report->countPretranslated(),
            $report->countPretranslatedWords(),
            $this->outputFilename
        ));

        $this->renderTable($report);

        return self::EXECUTE_SUCCESS;
    }

    private function renderTable(PreTranslateReport $report): void
    {
        $format = static fn (array $cell): string => \sprintf('%d (%.1f%%)', $cell['count'], $cell['percent']);
        $rows = [];
        foreach ($report->toTable() as $name => $row) {
            $rows[] = [$name, $row['total'], $format($row['translated']), $format($row['pretranslated']), $format($row['remaining'])];
            if ('documents' === $name) {
                continue;
            }
            foreach ($report->toMatcherTable() as $matcherName => $stat) {
                $rows[] = [\sprintf('  | %s', $matcherName), '', '', $stat['segments' === $name ? 'segments' : 'words'], ''];
            }
        }
        $this->io->table(['', 'Total', 'Already translated', 'Pre-translated', 'To translate'], $rows);
    }

    private function documentKey(Document $document): string
    {
        $parts = \explode(':', $document->id);

        return \count($parts) > 2 ? \implode(':', \array_slice($parts, 0, -1)) : $document->id;
    }

    private function preTranslateDocument(Document $document, ?Document $translatedDocument): PreTranslateCount
    {
        /** @var SegmentMatcherInterface[] $matchers */
        $matchers = [];
        if (null !== $translatedDocument) {
            $matchers = [new ExactSegmentMatcher(), new PositionIndependentSegmentMatcher($document)];
        }

        $total = $totalWords = $translated = $translatedWords = $segments = $words = 0;
        $matcherStats = [];
        foreach ($document->getSegments() as $segment) {
            $segmentWords = SegmentText::countWords($segment->getSourceNodes());
            ++$total;
            $totalWords += $segmentWords;
            if (Xliff::STATE_FINAL === $segment->getState()) {
                ++$translated;
                $translatedWords += $segmentWords;
                continue;
            }
            if (null === $translatedDocument) {
                continue;
            }
            foreach ($matchers as $matcher) {
                $translatedSegment = $matcher->match($segment, $translatedDocument);
                if (null === $translatedSegment) {
                    continue;
                }
                $segment->replaceTargetNodes($translatedSegment->getTargetNodes());
                $segment->markAsFinal();
                ++$segments;
                $words += $segmentWords;
                $stat = $matcherStats[$matcher->getName()] ?? ['segments' => 0, 'words' => 0];
                $matcherStats[$matcher->getName()] = ['segments' => $stat['segments'] + 1, 'words' => $stat['words'] + $segmentWords];
                break;
            }
        }

        return new PreTranslateCount($segments, $words, $total, $totalWords, $translated, $translatedWords, $matcherStats);
    }

    private function loadXliff(string $filename): Xliff
    {
        if (!\is_file($filename)) {
            throw new \RuntimeException(\sprintf('The XLIFF file "%s" does not exist or is not a file.', $filename));
        }
        if (!\is_readable($filename)) {
            throw new \RuntimeException(\sprintf('The XLIFF file "%s" is not readable.', $filename));
        }

        $xliff = Xliff::create();
        $xliff->fromFile($filename);
        $countDocument = \count($xliff->getPackage()->getDocuments());
        if (0 === $countDocument) {
            $this->io->warning(\sprintf('The XLIFF file "%s" doesn\'t contain document.', $filename));
        } else {
            $this->io->text(\sprintf(
                'Loaded %s (%d document(s), %s to %s).',
                $filename,
                $countDocument,
                $xliff->getPackage()->getSourceLocale(),
                $xliff->getPackage()->getTargetLocale()
            ));
        }

        return $xliff;
    }

    private function assertCompatibleLocales(Xliff $xliff, Xliff $translatedXliff): void
    {
        $sourcePackage = $xliff->getPackage();
        $translatedPackage = $translatedXliff->getPackage();

        if (
            $sourcePackage->getSourceLocale() !== $translatedPackage->getSourceLocale()
            || $sourcePackage->getTargetLocale() !== $translatedPackage->getTargetLocale()
        ) {
            throw new \RuntimeException(\sprintf('Incompatible XLIFF locales: %s to %s cannot be pre-translated with %s to %s.', $sourcePackage->getSourceLocale(), $sourcePackage->getTargetLocale(), $translatedPackage->getSourceLocale(), $translatedPackage->getTargetLocale()));
        }
    }
}
