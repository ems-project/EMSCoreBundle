<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Core\Xliff;

use EMS\Xliff\Model\Inline\Group;
use EMS\Xliff\Model\Inline\Node;
use EMS\Xliff\Model\Inline\PairedCode;
use EMS\Xliff\Model\Inline\Placeholder;
use EMS\Xliff\Model\Inline\Text;

final class SegmentText
{
    /**
     * @param Node[] $nodes
     */
    public static function plainText(array $nodes): string
    {
        $text = '';
        foreach ($nodes as $node) {
            $text .= match (true) {
                $node instanceof Text => $node->text,
                $node instanceof Placeholder => $node->equivalentText ?? '',
                $node instanceof Group => ($node->equivalentOpeningText ?? '').self::plainText($node->getChildren()).($node->equivalentClosingText ?? ''),
                $node instanceof PairedCode => $node->equivalentOpeningText.self::plainText($node->getChildren()).$node->equivalentClosingText,
                default => '',
            };
        }

        return $text;
    }

    /**
     * @param Node[] $nodes
     */
    public static function countWords(array $nodes): int
    {
        $words = \preg_split('/\s+/u', \trim(self::plainText($nodes)), -1, PREG_SPLIT_NO_EMPTY);

        return false === $words ? 0 : \count($words);
    }
}
