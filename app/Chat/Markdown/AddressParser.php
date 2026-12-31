<?php

namespace App\Chat\Markdown;

use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;

/**
 * A web address in the text, taken as a whole: an "@" in it Mentions nobody.
 */
class AddressParser implements InlineParserInterface
{
    public function getMatchDefinition(): InlineParserMatch
    {
        // Brackets belong to it in pairs: the last one in "(see https://…)" doesn't.
        return InlineParserMatch::regex('https?:\/\/(?:\([^\s<>()\[\]]*\)|\[[^\s<>()\[\]]*\]|[^\s<>()\[\]])+');
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $inlineContext->getCursor()->advanceBy($inlineContext->getFullMatchLength());
        $inlineContext->getContainer()->appendChild(new Text($inlineContext->getFullMatch()));

        return true;
    }
}
