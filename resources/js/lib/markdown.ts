import DOMPurify from 'dompurify';
import hljs from 'highlight.js/lib/common';
import MarkdownIt from 'markdown-it';
import type { StateInline } from 'markdown-it';

/**
 * Renders Message bodies, which are stored as raw text, as the restricted
 * Markdown subset of the spec: bold, italic, strikethrough, inline code, fenced
 * code with highlighting, links, block quotes and ||spoilers||. Raw HTML,
 * images, headings and every other Markdown construct stay plain text, and the
 * output is sanitised again by DOMPurify as a second line of defence.
 */

// Starting from the empty preset means a rule has to be enabled on purpose.
const md = new MarkdownIt('zero', {
    html: false,
    linkify: true,
    breaks: true,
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
    'paragraph',
    'autolink',
    'backticks',
    'emphasis',
    'entity',
    'escape',
    'link',
    'newline',
    'strikethrough',
]);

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

md.inline.ruler.at('text', text);
md.inline.ruler.before('text', 'spoiler', spoiler);
md.inline.ruler.before('text', 'mention', mention);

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
};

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
        'em',
        'p',
        'pre',
        's',
        'span',
        'strong',
    ],
    ALLOWED_ATTR: ['class', 'href', 'rel', 'role', 'tabindex', 'target'],
    ALLOW_DATA_ATTR: false,
    ALLOW_ARIA_ATTR: false,
};

/**
 * The sanitised HTML for a Message body. Mentions of any of ownMentions are
 * highlighted as meant for the reader.
 */
export function renderMessage(
    body: string,
    ownMentions: string[] = [],
): string {
    const env: RenderEnv = { ownMentions };

    return DOMPurify.sanitize(md.render(body, env), SANITIZE_OPTIONS);
}
