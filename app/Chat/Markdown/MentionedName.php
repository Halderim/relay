<?php

namespace App\Chat\Markdown;

use League\CommonMark\Node\Inline\AbstractInline;

/**
 * The name after an "@" in the parsed Message. Not the library's own Mention,
 * which is a link and so gets lost inside another link's text.
 */
class MentionedName extends AbstractInline
{
    public function __construct(public readonly string $name)
    {
        parent::__construct();
    }
}
