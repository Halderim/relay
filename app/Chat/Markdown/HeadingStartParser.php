<?php

namespace App\Chat\Markdown;

use League\CommonMark\Extension\CommonMark\Parser\Block\HeadingStartParser as CommonMarkHeadingStartParser;
use League\CommonMark\Parser\Block\BlockStart;
use League\CommonMark\Parser\Block\BlockStartParserInterface;
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Parser\MarkdownParserStateInterface;

/**
 * Only the headings Messages know: # to ### with text after them, and none
 * made by underlining a line.
 */
class HeadingStartParser implements BlockStartParserInterface
{
    private readonly CommonMarkHeadingStartParser $parser;

    public function __construct()
    {
        $this->parser = new CommonMarkHeadingStartParser;
    }

    public function tryStart(Cursor $cursor, MarkdownParserStateInterface $parserState): ?BlockStart
    {
        if (preg_match('/^[ \t]*#{1,3}[ \t]+(?!#*[ \t]*$)/', $cursor->getRemainder()) !== 1) {
            return BlockStart::none();
        }

        return $this->parser->tryStart($cursor, $parserState);
    }
}
