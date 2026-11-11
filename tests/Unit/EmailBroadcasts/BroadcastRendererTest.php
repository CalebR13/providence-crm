<?php

namespace Tests\Unit\EmailBroadcasts;

use App\Services\EmailBroadcasts\BroadcastRenderer;
use Tests\TestCase;

class BroadcastRendererTest extends TestCase
{
    public function test_preheader_is_injected_right_after_body(): void
    {
        $shell = (new BroadcastRenderer)->shell('<html><body class="x"><p>Hi</p>{{ postal_address }}<a href="{{ unsubscribe_url }}">U</a></body></html>', 'Hello {{ first_name | default: "friend" }} & co');

        $this->assertMatchesRegularExpression('/<body class="x"><div style="display:none;[^"]*">Hello \{\{ first_name \| default: &quot;friend&quot; \}\} &amp; co/', $shell);

        $rendered = (new BroadcastRenderer)->render($shell, 'Subject', []);
        $this->assertStringContainsString('>Hello friend &amp; co', $rendered->html);
    }

    public function test_footer_is_appended_only_for_missing_pieces(): void
    {
        $renderer = new BroadcastRenderer;

        $complete = '<html><body><p>{{ postal_address }}</p><a href="{{ unsubscribe_url }}">Leave</a></body></html>';
        $this->assertSame($complete, $renderer->shell($complete, null));

        $noUnsubscribe = $renderer->shell('<html><body><p>{{ postal_address }}</p></body></html>', null);
        $this->assertStringContainsString('<a href="{{ unsubscribe_url }}"', $noUnsubscribe);
        $this->assertSame(1, substr_count($noUnsubscribe, '{{ postal_address }}'));
        $this->assertStringEndsWith('</table></body></html>', $noUnsubscribe);

        $neither = $renderer->shell('<p>Fragment</p>', null);
        $this->assertStringContainsString('{{ postal_address }}', $neither);
        $this->assertStringContainsString('<a href="{{ unsubscribe_url }}"', $neither);
    }

    public function test_render_escapes_values_per_recipient_and_builds_text(): void
    {
        $renderer = new BroadcastRenderer;
        $shell = $renderer->shell('<html><head><style>p { color: red; }</style><title>T</title></head><body><h1>Hello {{ first_name }}</h1><p>Line one<br>Line two</p><p><a href="https://example.com/event">Register now</a> or visit https://example.com</p></body></html>', 'Hidden preview');

        $rendered = $renderer->render($shell, "Hi {{ first_name }}\n!", [
            'first_name' => '<b>Ann</b>',
            'postal_address' => '1 Main St',
            'unsubscribe_url' => 'https://bridge.test/unsubscribe/abc?x=1&y=2',
        ]);

        $this->assertSame('Hi <b>Ann</b> !', $rendered->subject);
        $this->assertStringContainsString('Hello &lt;b&gt;Ann&lt;/b&gt;', $rendered->html);
        $this->assertStringContainsString('href="https://bridge.test/unsubscribe/abc?x=1&amp;y=2"', $rendered->html);

        $this->assertStringContainsString('Hello <b>Ann</b>', $rendered->text);
        $this->assertStringContainsString("Line one\nLine two", $rendered->text);
        $this->assertStringContainsString('Register now (https://example.com/event)', $rendered->text);
        $this->assertStringContainsString('Unsubscribe (https://bridge.test/unsubscribe/abc?x=1&y=2)', $rendered->text);
        $this->assertStringContainsString('1 Main St', $rendered->text);
        $this->assertStringNotContainsString('color: red', $rendered->text);
        $this->assertStringNotContainsString('Hidden preview', $rendered->text);
    }

    public function test_link_text_equal_to_url_is_not_repeated(): void
    {
        $text = (new BroadcastRenderer)->htmlToText('<p><a href="https://example.com">https://example.com</a></p>');

        $this->assertSame('https://example.com', $text);
    }
}
