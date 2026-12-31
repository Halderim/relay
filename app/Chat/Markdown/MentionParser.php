<?php

namespace App\Chat\Markdown;

use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;

/**
 * "@name" that isn't inside a word, so an email address Mentions nobody.
 */
class MentionParser implements InlineParserInterface
{
    public function getMatchDefinition(): InlineParserMatch
    {
        return InlineParserMatch::regex('@[A-Za-z0-9_][A-Za-z0-9_-]{0,63}');
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $cursor = $inlineContext->getCursor();
        $before = $cursor->peek(-1);

        if ($before !== null && preg_match('/[\p{L}\p{N}_@.\/-]/u', $before) === 1) {
            return false;
        }

        $name = rtrim(substr($inlineContext->getFullMatch(), 1), '-');
        $cursor->advanceBy(strlen($name) + 1);
        $inlineContext->getContainer()->appendChild(new MentionedName($name));

        return true;
    }
}
