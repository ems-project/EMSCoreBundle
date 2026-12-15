<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Core\Xliff;

use EMS\Xliff\Model\Document;
use EMS\Xliff\Xliff;

final class PreTranslatedXliff
{
    private readonly Xliff $xliff;

    public function __construct(string $sourceLocale, string $targetLocale)
    {
        $this->xliff = Xliff::create();
        $this->xliff->init($sourceLocale, $targetLocale);
    }

    public function addDocument(Document $source): Document
    {
        $document = $this->xliff->getPackage()->addDocument($source->id);
        foreach ($source->getNodes() as $node) {
            $document->addNode($node);
        }

        return $document;
    }

    public function save(string $filename): void
    {
        $this->xliff->saveXml($filename);
    }
}
