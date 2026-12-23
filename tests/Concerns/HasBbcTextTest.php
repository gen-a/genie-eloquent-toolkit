<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests\Concerns;

use Genie\EloquentToolkit\Tests\Fixtures\BbcTextRecord;
use Genie\EloquentToolkit\Tests\TestCase;

class HasBbcTextTest extends TestCase
{
    public function test_it_converts_supported_formatting_tags_to_html(): void
    {
        $model = new BbcTextRecord();

        self::assertSame(
            '<strong>bold</strong> <em>italic</em> <u>underlined</u><br><ul><li>item</li></ul>',
            $model->toHtml('[b]bold[/b] [i]italic[/i] [u]underlined[/u][br][ul][li]item[/li][/ul]')
        );
    }

    public function test_it_supports_nested_tags(): void
    {
        $model = new BbcTextRecord();

        self::assertSame(
            '<strong>bold <em>italic</em></strong>',
            $model->toHtml('[b]bold [i]italic[/i][/b]')
        );
    }

    public function test_it_removes_tags_and_preserves_text(): void
    {
        $model = new BbcTextRecord();

        self::assertSame('bold italic underlined text label', $model->toPlainText(
            '[b]bold[/b] [i]italic[/i] [u]underlined[/u][br]text [url=https://example.com]label[/url]'
        ));
    }

    public function test_it_converts_br_tags_to_spaces_in_plain_text(): void
    {
        self::assertSame('first second', (new BbcTextRecord())->toPlainText('first[br]second'));
    }

    public function test_it_renders_safe_explicit_and_implicit_links(): void
    {
        $model = new BbcTextRecord();

        self::assertSame(
            '<a href="https://example.com/path?a=1&amp;b=2" target="_blank" rel="noopener noreferrer">Example</a> '
            . '<a href="/page" target="_blank" rel="noopener noreferrer">/page</a>',
            $model->toHtml('[url=https://example.com/path?a=1&b=2]Example[/url] [url]/page[/url]')
        );
    }

    public function test_it_allows_fragment_and_relative_urls(): void
    {
        $model = new BbcTextRecord();

        self::assertSame(
            '<a href="#section" target="_blank" rel="noopener noreferrer">#section</a> '
            . '<a href="articles/latest" target="_blank" rel="noopener noreferrer">articles/latest</a>',
            $model->toHtml('[url]#section[/url] [url]articles/latest[/url]')
        );
    }

    public function test_it_rejects_unsafe_url_schemes(): void
    {
        $model = new BbcTextRecord();

        self::assertSame('click me', $model->toHtml('[url=javascript:alert(1)]click me[/url]'));
        self::assertSame('//evil.example', $model->toHtml('[url]//evil.example[/url]'));
        self::assertSame('data:text/html,evil', $model->toHtml('[url]data:text/html,evil[/url]'));
    }

    public function test_it_escapes_plain_text_and_url_attributes(): void
    {
        $model = new BbcTextRecord();

        self::assertSame(
            '&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt; '
            . '<a href="https://example.com/?a=1&amp;b=2" target="_blank" rel="noopener noreferrer">'
            . '&lt;img src=x onerror=alert(1)&gt;</a>',
            $model->toHtml('<script>alert("x")</script> [url=https://example.com/?a=1&b=2]'
                . '<img src=x onerror=alert(1)>[/url]')
        );
    }

    public function test_it_preserves_unknown_and_malformed_tags_as_escaped_text(): void
    {
        $model = new BbcTextRecord();

        self::assertSame('&lt;unknown&gt;text&lt;/unknown&gt;', $model->toHtml('<unknown>text</unknown>'));
        self::assertSame('[b]unclosed', $model->toHtml('[b]unclosed'));
        self::assertSame('<strong>text[/i]</strong>', $model->toHtml('[b]text[/i][/b]'));
    }

    public function test_it_does_not_create_a_link_when_url_contains_whitespace_or_backslashes(): void
    {
        $model = new BbcTextRecord();

        self::assertSame('label', $model->toHtml('[url=https://example.com/a b]label[/url]'));
        self::assertSame('label', $model->toHtml('[url=https://example.com\\evil]label[/url]'));
    }
}
