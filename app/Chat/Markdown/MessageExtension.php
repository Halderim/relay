<?php

namespace App\Chat\Markdown;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Parser\Block\BlockQuoteStartParser;
use League\CommonMark\Extension\CommonMark\Parser\Block\FencedCodeStartParser;
use League\CommonMark\Extension\CommonMark\Parser\Block\ListBlockStartParser;
use League\CommonMark\Extension\CommonMark\Parser\Block\ThematicBreakStartParser;
use League\CommonMark\Extension\CommonMark\Parser\Inline\AutolinkParser;
use League\CommonMark\Extension\CommonMark\Parser\Inline\BacktickParser;
use League\CommonMark\Extension\CommonMark\Parser\Inline\CloseBracketParser;
use League\CommonMark\Extension\CommonMark\Parser\Inline\EscapableParser;
use League\CommonMark\Extension\CommonMark\Parser\Inline\OpenBracketParser;
use League\CommonMark\Extension\ConfigurableExtensionInterface;
use League\CommonMark\Extension\Table\TableStartParser;
use League\Config\ConfigurationBuilderInterface;

/**
 * The Markdown of Messages, as far as it decides what is a Mention. Left out on
 * purpose, as in the client: indented code, HTML, images and entities.
 */
class MessageExtension implements ConfigurableExtensionInterface
{
    public function configureSchema(ConfigurationBuilderInterface $builder): void
    {
        // The list parser reads its bullets from here.
        (new CommonMarkCoreExtension)->configureSchema($builder);
    }

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment
            ->addBlockStartParser(new BlockQuoteStartParser, 70)
            ->addBlockStartParser(new HeadingStartParser, 60)
            ->addBlockStartParser(new FencedCodeStartParser, 50)
            ->addBlockStartParser(new ThematicBreakStartParser, 20)
            ->addBlockStartParser(new ListBlockStartParser, 10)
            ->addBlockStartParser(new TableStartParser)
            ->addInlineParser(new BacktickParser, 150)
            ->addInlineParser(new EscapableParser, 80)
            ->addInlineParser(new AddressParser, 60)
            ->addInlineParser(new AutolinkParser, 50)
            ->addInlineParser(new MentionParser, 40)
            ->addInlineParser(new CloseBracketParser, 30)
            ->addInlineParser(new OpenBracketParser, 20);
    }
}
