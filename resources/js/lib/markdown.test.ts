// @vitest-environment jsdom
import { describe, expect, it } from 'vite-plus/test';
import { renderMessage } from '@/lib/markdown';

describe('renderMessage', () => {
    it('renders the inline formatting of the subset', () => {
        expect(renderMessage('**bold** *italic* ~~gone~~ `code`')).toBe(
            '<p><strong>bold</strong> <em>italic</em> <s>gone</s> <code>code</code></p>\n',
        );
    });

    it('renders links that open in a new tab without an opener', () => {
        expect(renderMessage('[docs](https://example.com)')).toBe(
            '<p><a href="https://example.com" target="_blank" rel="noopener noreferrer nofollow">docs</a></p>\n',
        );
    });

    it('turns bare URLs into links', () => {
        expect(renderMessage('see https://example.com')).toContain(
            '<a href="https://example.com"',
        );
    });

    it('renders block quotes and keeps line breaks', () => {
        expect(renderMessage('> quoted\n\nfirst\nsecond')).toBe(
            '<blockquote>\n<p>quoted</p>\n</blockquote>\n<p>first<br>\nsecond</p>\n',
        );
    });

    it('highlights fenced code in a known language', () => {
        const html = renderMessage('```php\necho "hi";\n```');

        expect(html).toContain('<pre><code class="language-php">');
        expect(html).toContain('<span class="hljs-keyword">echo</span>');
    });

    it('escapes fenced code in an unknown language', () => {
        expect(renderMessage('```nope\n<b>x</b>\n```')).toBe(
            '<pre><code class="language-nope">&lt;b&gt;x&lt;/b&gt;\n</code></pre>\n',
        );
    });

    it('renders spoilers, also in the middle of a line and with formatting inside', () => {
        expect(renderMessage('the end: ||he **was** dead||!')).toBe(
            '<p>the end: <span class="spoiler" role="button" tabindex="0">he <strong>was</strong> dead</span>!</p>\n',
        );
    });

    it('leaves unmatched and empty spoiler pipes alone', () => {
        expect(renderMessage('a || b')).toBe('<p>a || b</p>\n');
        expect(renderMessage('empty ||||')).toBe('<p>empty ||||</p>\n');
    });

    it('never renders raw HTML', () => {
        const html = renderMessage(
            '<script>alert(1)</script><img src=x onerror=alert(1)> <b>hi</b>',
        );

        expect(html).not.toContain('<script');
        expect(html).not.toContain('<img');
        expect(html).not.toContain('<b>');
        expect(html).toContain('&lt;script&gt;');
    });

    it('never renders images or headings', () => {
        const html = renderMessage(
            '# Title\n\n![cat](https://example.com/cat.png)',
        );

        expect(html).not.toContain('<h1');
        expect(html).not.toContain('<img');
        expect(html).toContain('# Title');
    });

    it('leaves out other Markdown such as lists, tables and rules', () => {
        const html = renderMessage('- item\n\n---\n\n| a |\n| - |\n| b |');

        expect(html).not.toMatch(/<(ul|li|hr|table)/);
    });

    it('refuses script links', () => {
        const html = renderMessage(
            '[x](javascript:alert(1)) [y](data:text/html,hi) <javascript:alert(1)>',
        );

        expect(html).not.toContain('href="javascript');
        expect(html).not.toContain('href="data');
    });

    it('sanitises the output even when the Markdown smuggles in attributes', () => {
        const container = document.createElement('div');
        container.innerHTML = renderMessage(
            '[x](https://example.com" onclick="alert(1)) **<i onclick=alert(1)>a</i>**',
        );

        expect(container.querySelector('[onclick]')).toBeNull();
        expect(container.querySelector('i')).toBeNull();
    });

    it('highlights Mentions, and those of the reader more', () => {
        const html = renderMessage('hi @Ada and @event-team, @bob', [
            'ada',
            'event-team',
        ]);

        expect(html).toContain('<span class="mention mention-own">@Ada</span>');
        expect(html).toContain(
            '<span class="mention mention-own">@event-team</span>',
        );
        expect(html).toContain('<span class="mention">@bob</span>');
    });

    it('leaves email addresses and code alone', () => {
        const html = renderMessage('mail ada@example.com or `@ada`');

        expect(html).not.toContain('class="mention');
        expect(html).toContain('<code>@ada</code>');
    });

    it('escapes nothing it should not: a Mention is text, not markup', () => {
        const html = renderMessage('@ada<b>x</b>');

        expect(html).toContain('<span class="mention">@ada</span>');
        expect(html).not.toContain('<b>');
    });
});
