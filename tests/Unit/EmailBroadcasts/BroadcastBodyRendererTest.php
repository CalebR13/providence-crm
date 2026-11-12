<?php

namespace Tests\Unit\EmailBroadcasts;

use App\Services\EmailBroadcasts\BroadcastBodyRenderer;
use App\Services\EmailBroadcasts\BroadcastRenderer;
use App\Services\EmailBroadcasts\TemplateSanitizer;
use Tests\TestCase;

class BroadcastBodyRendererTest extends TestCase
{
    private const TEMPLATE = '<html><body><table><tr>'
        .'<td style="font-family:Georgia, &quot;Times New Roman&quot;, serif; font-size:17px; line-height:26px; color:#222222; padding:32px">{{ content }}</td>'
        .'</tr></table><p>{{ postal_address }} <a href="{{ unsubscribe_url }}">Unsubscribe</a></p></body></html>';

    public function test_merge_tags_survive_the_editors_markdown_escaping_and_link_targets(): void
    {
        // As the Milkdown editor serializes them.
        $markdown = "Hi {{ first\\_name | default: \"friend\" }},\n\n[Leave this list](<{{ unsubscribe_url }}>)";

        $renderer = new BroadcastRenderer;
        $rendered = $renderer->render($renderer->shell(self::TEMPLATE, null, $markdown), 'Subject', [
            'first_name' => '',
            'unsubscribe_url' => 'https://bridge.test/u/abc?x=1&y=2',
            'postal_address' => '1 Main St',
        ]);

        $this->assertStringContainsString('>Hi friend,</p>', $rendered->html);
        $this->assertStringContainsString('href="https://bridge.test/u/abc?x=1&amp;y=2"', $rendered->html);
        $this->assertStringNotContainsString('{{', $rendered->html);
        $this->assertStringNotContainsString('BRIDGEBODYTAG', $rendered->html);
    }

    public function test_raw_html_is_escaped_and_unsafe_links_are_dropped(): void
    {
        $html = (new BroadcastBodyRenderer)->render(self::TEMPLATE, "<script>alert(1)</script> <img src=x onerror=alert(1)>\n\n[click](javascript:alert(1)) [ok](https://example.com)");

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsStringIgnoringCase('javascript:', $html);
        $this->assertStringContainsString('href="https://example.com"', $html);
    }

    public function test_elements_get_inline_styles_with_the_slot_cells_font_and_colour(): void
    {
        $html = (new BroadcastBodyRenderer)->render(self::TEMPLATE, "# Title\n\nFirst **bold** paragraph.\n\n- one\n- two\n\n1. first\n\n![Choir](https://images.example.com/broadcasts/2026/11/abc-1200x800.jpg)\n\n![Tiny](https://images.example.com/icon-48x48.png)");

        $this->assertMatchesRegularExpression('/<h1 style="[^"]*font-size:28px;[^"]*font-family:Georgia, \'Times New Roman\', serif;color:#222222;[^"]*margin-top:0;"/', $html);
        $this->assertMatchesRegularExpression('/<p style="margin:0 0 16px;font-family:Georgia, \'Times New Roman\', serif;color:#222222;font-size:17px;line-height:26px;">First <strong>bold<\/strong>/', $html);
        $this->assertStringContainsString('<ul style="margin:0 0 16px;padding:0 0 0 24px;', $html);
        $this->assertStringContainsString('<ol style="margin:0 0 16px;padding:0 0 0 24px;', $html);
        $this->assertStringNotContainsString('padding:32px', $html);

        // Width attribute for Outlook, capped at the display width.
        $this->assertMatchesRegularExpression('/<img src="[^"]*abc-1200x800\.jpg" alt="Choir" width="560" style="display:block;max-width:100%;/', $html);
        $this->assertMatchesRegularExpression('/<img src="[^"]*icon-48x48\.png" alt="Tiny" width="48"/', $html);
        $this->assertMatchesRegularExpression('/margin-bottom:0;"><img src="[^"]*icon-48x48/', $html);
    }

    public function test_insecure_image_urls_are_reported(): void
    {
        $renderer = new BroadcastBodyRenderer;

        $this->assertSame([], $renderer->insecureImageUrls('![a](https://example.com/a.png) text'));
        $this->assertSame(
            ['http://example.com/a.png', 'images/b.png'],
            $renderer->insecureImageUrls("![a](http://example.com/a.png)\n\n![b](images/b.png)"),
        );
    }

    public function test_shell_fills_the_slot_and_leaves_templates_without_one_alone(): void
    {
        $renderer = new BroadcastRenderer;

        $shell = $renderer->shell(self::TEMPLATE, null, 'Hello there');
        $this->assertStringContainsString('<p style="margin:0 0 16px;', $shell);
        $this->assertStringContainsString('>Hello there</p></td>', $shell);
        $this->assertStringNotContainsString('{{ content }}', $shell);

        $this->assertStringContainsString('padding:32px"></td>', $renderer->shell(self::TEMPLATE, null, null));

        $designed = '<html><body><p>Fully designed</p><p>{{ postal_address }}</p><a href="{{ unsubscribe_url }}">U</a></body></html>';
        $this->assertSame($designed, $renderer->shell($designed, null, 'Ignored'));
    }

    public function test_plain_text_version_keeps_list_markers(): void
    {
        $renderer = new BroadcastRenderer;
        $rendered = $renderer->render($renderer->shell(self::TEMPLATE, null, "- apples\n- pears\n\n3. third\n4. fourth"), 'S', []);

        $this->assertStringContainsString("- apples\n- pears", $rendered->text);
        $this->assertStringContainsString("3. third\n4. fourth", $rendered->text);
    }

    public function test_sanitized_templates_keep_one_content_slot_and_warn_about_placement(): void
    {
        $sanitizer = new TemplateSanitizer;

        $ok = $sanitizer->sanitize(self::TEMPLATE);
        $this->assertTrue($ok->isValid());
        $this->assertStringContainsString('{{ content }}</td>', $ok->html);
        $this->assertSame([], array_values(array_filter($ok->warnings, fn ($warning) => str_contains($warning, 'content'))));

        $twice = $sanitizer->sanitize('<html><body><div>{{ content }}</div><div>{{ content }}</div></body></html>');
        $this->assertFalse($twice->isValid());
        $this->assertStringContainsString('only once', implode(' ', $twice->errors));

        $inParagraph = $sanitizer->sanitize('<html><body><p>{{ content }}</p>{{ postal_address }}<a href="{{ unsubscribe_url }}">U</a></body></html>');
        $this->assertTrue($inParagraph->isValid());
        $this->assertStringContainsString('inside a <p>', implode(' ', $inParagraph->warnings));
    }
}
