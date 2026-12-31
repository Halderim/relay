import DOMPurify from 'dompurify';
import hljs from 'highlight.js/lib/common';
import MarkdownIt from 'markdown-it';
import type { StateBlock, StateInline } from 'markdown-it';
import type { EmojiMap } from '@/lib/customEmojis';

/**
 * Renders Message bodies, which are stored as raw text, as the restricted
 * Markdown subset of the spec: bold, italic, strikethrough, inline code, fenced
 * code with highlighting, links, block quotes, lists, headings of three levels,
 * tables, rules and ||spoilers||, plus the Instance's Custom Emojis as :name:.
 * Raw HTML, images from anywhere else and every other Markdown construct stay
 * plain text, and the output is sanitised again by DOMPurify as a second line
 * of defence. The server finds Mentions by the same blocks
 * (App\Chat\MentionMarkdown): what is enabled here has to be known there.
 */

// Starting from the empty preset means a rule has to be enabled on purpose.
const md = new MarkdownIt('zero', {
    html: false,
    linkify: true,
    breaks: true,
    // Whatever is nested deeper would vanish; the preset's 20 is ten lists.
    maxNesting: 100,
    highlight: (code, language) => {
        if (language && hljs.getLanguage(language)) {
            return hljs.highlight(code, { language, ignoreIllegals: true })
                .value;
        }

        // Empty means markdown-it escapes the code itself.
        return '';
    },
});

md.enable([
    'linkify',
    'blockquote',
    'fence',
    'hr',
    'list',
    'paragraph',
    'autolink',
    'backticks',
    'emphasis',
    'entity',
    'escape',
    'link',
    'newline',
    'strikethrough',
    'table',
]);

const HEADING = /^(#{1,3})[ \t]+(.*?)(?:[ \t]+#+)?[ \t]*$/;

/**
 * # to ### with text after them; from #### on it stays text. They are
 * paragraphs that look like headings, so that Messages don't add to the page's
 * outline.
 */
function heading(
    state: StateBlock,
    startLine: number,
    _endLine: number,
    silent: boolean,
): boolean {
    if (state.sCount[startLine] - state.blkIndent >= 4) {
        return false;
    }

    const match = HEADING.exec(
        state.src.slice(
            state.bMarks[startLine] + state.tShift[startLine],
            state.eMarks[startLine],
        ),
    );

    if (!match || /^#*$/.test(match[2])) {
        return false;
    }

    if (!silent) {
        state.line = startLine + 1;
        const map: [number, number] = [startLine, state.line];

        const open = state.push('message_heading_open', 'p', 1);
        open.attrSet('class', `heading heading-${match[1].length}`);
        open.map = map;

        const inline = state.push('inline', '', 0);
        inline.content = match[2];
        inline.map = map;
        inline.children = [];

        state.push('message_heading_close', 'p', -1);
    }

    return true;
}

md.block.ruler.before('paragraph', 'message_heading', heading, {
    alt: ['paragraph', 'blockquote'],
});

const PIPE = 0x7c;

/**
 * markdown-it's own text rule, with "|" added to its terminator characters, so
 * that a spoiler can start in the middle of a line.
 */
function isTerminator(char: number): boolean {
    switch (char) {
        case 0x0a: // \n
        case 0x21: // !
        case 0x23: // #
        case 0x24: // $
        case 0x25: // %
        case 0x26: // &
        case 0x2a: // *
        case 0x2b: // +
        case 0x2d: // -
        case 0x3a: // :
        case 0x3c: // <
        case 0x3d: // =
        case 0x3e: // >
        case 0x40: // @
        case 0x5b: // [
        case 0x5c: // \
        case 0x5d: // ]
        case 0x5e: // ^
        case 0x5f: // _
        case 0x60: // `
        case 0x7b: // {
        case PIPE:
        case 0x7d: // }
        case 0x7e: // ~
            return true;
        default:
            return false;
    }
}

function text(state: StateInline, silent: boolean): boolean {
    let pos = state.pos;

    while (pos < state.posMax && !isTerminator(state.src.charCodeAt(pos))) {
        pos++;
    }

    if (pos === state.pos) {
        return false;
    }

    if (!silent) {
        state.pending += state.src.slice(state.pos, pos);
    }

    state.pos = pos;

    return true;
}

/**
 * ||hidden text||, which may contain other inline formatting.
 */
function spoiler(state: StateInline, silent: boolean): boolean {
    const start = state.pos;

    if (
        state.src.charCodeAt(start) !== PIPE ||
        state.src.charCodeAt(start + 1) !== PIPE
    ) {
        return false;
    }

    const end = state.src.indexOf('||', start + 2);

    if (end === -1 || end > state.posMax - 2 || end === start + 2) {
        return false;
    }

    if (!silent) {
        const open = state.push('spoiler_open', 'span', 1);
        open.attrSet('class', 'spoiler');
        open.attrSet('role', 'button');
        open.attrSet('tabindex', '0');

        const posMax = state.posMax;
        state.pos = start + 2;
        state.posMax = end;
        state.md.inline.tokenize(state);
        state.posMax = posMax;

        state.push('spoiler_close', 'span', -1);
    }

    state.pos = end + 2;

    return true;
}

const AT = 0x40;
const MENTION = /^@([A-Za-z0-9_][A-Za-z0-9_-]{0,63})/;

/**
 * @name as a highlighted Mention, by the same rule the server parses them with
 * (App\Chat\Mentions): not inside a word, so email addresses stay text.
 */
function mention(state: StateInline, silent: boolean): boolean {
    const start = state.pos;

    if (state.src.charCodeAt(start) !== AT) {
        return false;
    }

    const before = start > 0 ? state.src[start - 1] : '';

    if (before && /[\p{L}\p{N}_@./-]/u.test(before)) {
        return false;
    }

    const match = MENTION.exec(state.src.slice(start, state.posMax));

    if (!match) {
        return false;
    }

    const name = match[1].replace(/-+$/, '');

    if (!silent) {
        const token = state.push('mention', 'span', 0);
        token.content = name;
    }

    state.pos = start + 1 + name.length;

    return true;
}

const COLON = 0x3a;
const EMOJI = /^:([a-z0-9_]{2,32}):/;
const EMOJI_ONLY = /^\s*:[a-z0-9_]{2,32}:\s*$/;

/**
 * :name: of an existing Custom Emoji; any other stays text. A URL is never
 * reached: the linkify and link rules have taken it as a whole.
 */
function customEmoji(state: StateInline, silent: boolean): boolean {
    const start = state.pos;

    if (state.src.charCodeAt(start) !== COLON) {
        return false;
    }

    const match = EMOJI.exec(state.src.slice(start, start + 34));

    if (
        !match ||
        start + match[0].length > state.posMax ||
        !(state.env as RenderEnv).emojis?.has(match[1])
    ) {
        return false;
    }

    if (!silent) {
        state.push('custom_emoji', 'img', 0).content = match[1];
    }

    state.pos = start + match[0].length;

    return true;
}

md.inline.ruler.at('text', text);
md.inline.ruler.before('text', 'spoiler', spoiler);
md.inline.ruler.before('text', 'mention', mention);
md.inline.ruler.before('text', 'custom_emoji', customEmoji);

// The same markup as CustomEmojiImage.vue.
md.renderer.rules.custom_emoji = (tokens, index, _options, env) => {
    const emoji = (env as RenderEnv).emojis?.get(tokens[index].content);

    if (!emoji) {
        return '';
    }

    const escape = md.utils.escapeHtml;
    const still =
        emoji.still_url === emoji.url
            ? ''
            : `<source media="(prefers-reduced-motion: reduce)" srcset="${escape(emoji.still_url)}">`;

    const size = (env as RenderEnv).emojiOnly ? ' custom-emoji-large' : '';

    return `<picture>${still}<img class="custom-emoji${size}" src="${escape(emoji.url)}" alt=":${emoji.name}:" title=":${emoji.name}:" width="${emoji.width}" height="${emoji.height}"></picture>`;
};

md.renderer.rules.mention = (tokens, index, _options, env) => {
    const name = tokens[index].content;
    const own =
        (env as RenderEnv | undefined)?.ownMentions?.includes(
            name.toLowerCase(),
        ) ?? false;

    return `<span class="mention${own ? ' mention-own' : ''}">@${md.utils.escapeHtml(name)}</span>`;
};

type RenderEnv = {
    /** Lowercased names that Mention the reader: their Username, Roles and "everyone". */
    ownMentions?: string[];
    /** The Instance's Custom Emojis by name. */
    emojis?: EmojiMap;
    /** Whether a single Custom Emoji is the whole Message, which shows it larger. */
    emojiOnly?: boolean;
};

// A wide table scrolls within its Message.
md.renderer.rules.table_open = () => '<div class="table-scroll"><table>\n';
md.renderer.rules.table_close = () => '</table></div>\n';

// markdown-it aligns cells with a style attribute, which isn't allowed here.
for (const rule of ['th_open', 'td_open']) {
    md.renderer.rules[rule] = (tokens, index) => {
        const align = /^text-align:(left|center|right)$/.exec(
            String(tokens[index].attrGet('style') ?? ''),
        )?.[1];

        return `<${tokens[index].tag}${align ? ` align="${align}"` : ''}>`;
    };
}

// Links open in a new tab and pass on neither the opener nor any ranking.
const renderToken = md.renderer.renderToken.bind(md.renderer);
md.renderer.rules.link_open = (tokens, index, options) => {
    tokens[index].attrSet('target', '_blank');
    tokens[index].attrSet('rel', 'noopener noreferrer nofollow');

    return renderToken(tokens, index, options);
};

const SANITIZE_OPTIONS = {
    ALLOWED_TAGS: [
        'a',
        'blockquote',
        'br',
        'code',
        'div',
        'em',
        'hr',
        'img',
        'li',
        'ol',
        'p',
        'picture',
        'pre',
        's',
        'source',
        'span',
        'strong',
        'table',
        'tbody',
        'td',
        'th',
        'thead',
        'tr',
        'ul',
    ],
    ALLOWED_ATTR: [
        'align',
        'alt',
        'class',
        'height',
        'href',
        'media',
        'rel',
        'role',
        'src',
        'srcset',
        'start',
        'tabindex',
        'target',
        'title',
        'width',
    ],
    ALLOW_DATA_ATTR: false,
    ALLOW_ARIA_ATTR: false,
};

/** Where this Instance serves Custom Emojis (routes emojis.show and emojis.still). */
const EMOJI_URL = /^\/emojis\/\d+\/[0-9a-f]{16}(?:\/still)?$/;

// Whatever the Markdown lets through, an image never comes from another address.
if (DOMPurify.isSupported) {
    DOMPurify.addHook('uponSanitizeAttribute', (_node, data) => {
        if (
            ['src', 'srcset'].includes(data.attrName) &&
            !EMOJI_URL.test(data.attrValue)
        ) {
            data.keepAttr = false;
        }
    });
}

/**
 * The sanitised HTML for a Message body. Mentions of any of ownMentions are
 * highlighted as meant for the reader; names in emojis become images.
 */
export function renderMessage(
    body: string,
    ownMentions: string[] = [],
    emojis: EmojiMap = new Map(),
): string {
    const env: RenderEnv = {
        ownMentions,
        emojis,
        emojiOnly: EMOJI_ONLY.test(body),
    };

    return DOMPurify.sanitize(md.render(body, env), SANITIZE_OPTIONS);
}
