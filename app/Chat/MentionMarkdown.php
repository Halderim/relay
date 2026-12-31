<?php

namespace App\Chat;

use App\Chat\Markdown\MentionedName;
use App\Chat\Markdown\MessageExtension;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Parser\MarkdownParser;

/**
 * Finds the @names the client highlights in a Message body, by reading the same
 * Markdown as resources/js/lib/markdown.ts: names in code, in a link's address
 * or after a backslash are none. Formatting that changes neither is left out.
 * tests/Fixtures/mentions.json holds examples both sides are tested with.
 */
class MentionMarkdown
{
    private ?MarkdownParser $parser = null;

    /**
     * The names as written, in order.
     *
     * @return list<string>
     */
    public function mentions(string $body): array
    {
        if (! str_contains($body, '@')) {
            return [];
        }

        // The client doesn't know link reference definitions, which the parser
        // would take out of the text: "[@ada]: hello".
        $document = $this->parser()->parse(str_replace(']:', '] :', $body));
        $names = [];

        foreach ($document->iterator() as $node) {
            if ($node instanceof MentionedName) {
                $names[] = $node->name;
            }
        }

        return $names;
    }

    private function parser(): MarkdownParser
    {
        if ($this->parser !== null) {
            return $this->parser;
        }

        $environment = new Environment;
        $environment->addExtension(new MessageExtension);

        return $this->parser = new MarkdownParser($environment);
    }
}
