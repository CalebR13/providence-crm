<?php

namespace Tests\Unit\EmailBroadcasts;

use App\Services\EmailBroadcasts\TemplateSanitizer;
use Tests\TestCase;

class TemplateSanitizerTest extends TestCase
{
    private const FOOTER = '<p>{{ postal_address }} <a href="{{ unsubscribe_url }}">Unsubscribe</a></p>';

    public function test_active_content_is_removed_with_warnings(): void
    {
        $result = $this->sanitize('<!DOCTYPE html><html><head><script>alert(1)</script><link rel="stylesheet" href="https://example.com/a.css"><meta http-equiv="refresh" content="0;url=https://evil.test"></head><body>'
            .'<p onclick="steal()" onmouseover="x()">Hello</p>'
            .'<script src="https://evil.test/x.js"></script>'
            .'<iframe src="https://evil.test"></iframe>'
            .'<form action="https://evil.test"><input name="q"><button>Go</button></form>'
            .'<a href="javascript:alert(1)">Bad</a> <a href=" JaVaScRiPt:alert(1)">Bad 2</a>'
            .'<img src="data:text/html;base64,PHNjcmlwdD4=" alt="x"> <img src="data:image/png;base64,iVBORw0KGgo=" alt="ok">'
            .self::FOOTER.'</body></html>');

        $this->assertTrue($result->isValid());
        $this->assertStringNotContainsStringIgnoringCase('<script', $result->html);
        $this->assertStringNotContainsStringIgnoringCase('<iframe', $result->html);
        $this->assertStringNotContainsStringIgnoringCase('<form', $result->html);
        $this->assertStringNotContainsStringIgnoringCase('<input', $result->html);
        $this->assertStringNotContainsStringIgnoringCase('<button', $result->html);
        $this->assertStringNotContainsStringIgnoringCase('<link', $result->html);
        $this->assertStringNotContainsStringIgnoringCase('refresh', $result->html);
        $this->assertStringNotContainsStringIgnoringCase('onclick', $result->html);
        $this->assertStringNotContainsStringIgnoringCase('onmouseover', $result->html);
        $this->assertStringNotContainsStringIgnoringCase('javascript:', $result->html);
        $this->assertStringNotContainsString('data:text/html', $result->html);
        $this->assertStringContainsString('data:image/png;base64,iVBORw0KGgo=', $result->html);
        $this->assertStringContainsString('Hello', $result->html);
        $this->assertStringContainsString('<!DOCTYPE html>', $result->html);

        $this->assertContains('Removed 2 <script> elements.', $result->warnings);
        $this->assertContains('Removed 1 <iframe> element.', $result->warnings);
        $this->assertContains('Removed 2 event handler (on…) attributes.', $result->warnings);
        $this->assertContains('Removed 3 unsafe javascript:, vbscript: or data: URLs.', $result->warnings);
    }

    public function test_style_blocks_are_kept_and_css_is_inlined(): void
    {
        $result = $this->sanitize('<html><head><style>.lead { color: #123456; } @media (max-width: 600px) { .lead { font-size: 20px; } }</style></head><body><p class="lead">Hi</p>'.self::FOOTER.'</body></html>');

        $this->assertTrue($result->isValid());
        $this->assertStringContainsString('<style>', $result->html);
        $this->assertStringContainsString('@media (max-width: 600px)', $result->html);
        $this->assertMatchesRegularExpression('/<p class="lead" style="color: #123456;">Hi<\/p>/', $result->html);
    }

    public function test_merge_tags_in_attributes_survive_dom_processing(): void
    {
        $result = $this->sanitize('<html><body><p>Hi {{ first_name | default: "friend" }},</p><a href="{{ unsubscribe_url }}" title="{{Sender_Name}}">Unsubscribe</a> {{ postal_address }}</body></html>');

        $this->assertTrue($result->isValid());
        $this->assertStringContainsString('<a href="{{ unsubscribe_url }}" title="{{ sender_name }}">', $result->html);
        $this->assertStringContainsString('Hi {{ first_name | default: &quot;friend&quot; }},', $result->html);
        $this->assertSame([], $result->warnings);
    }

    public function test_utf8_text_survives(): void
    {
        $result = $this->sanitize('<p>“Smart quotes” — café ✓</p>'.self::FOOTER);

        $this->assertTrue($result->isValid());
        $this->assertStringContainsString('“Smart quotes” — café ✓', $result->html);
        $this->assertStringContainsString('<body>', $result->html);
    }

    public function test_unknown_merge_tags_are_errors(): void
    {
        $result = $this->sanitize('<p>Hi {{ nickname }} and {{ shoe_size }}</p>'.self::FOOTER);

        $this->assertFalse($result->isValid());
        $this->assertStringContainsString('{{ nickname }}, {{ shoe_size }}', $result->errors[0]);
    }

    public function test_unsupported_tag_syntax_is_an_error(): void
    {
        $result = $this->sanitize('<p>Hi {{ first_name | upcase }}</p>'.self::FOOTER);

        $this->assertFalse($result->isValid());
        $this->assertStringContainsString('{{ first_name | upcase }}', $result->errors[0]);
    }

    public function test_empty_and_oversized_templates_are_errors(): void
    {
        $this->assertFalse($this->sanitize("  \n ")->isValid());

        config(['email_broadcasts.max_template_bytes' => 100]);
        $result = $this->sanitize('<p>'.str_repeat('a', 200).'</p>');

        $this->assertFalse($result->isValid());
        $this->assertStringContainsString('limit', $result->errors[0]);
    }

    public function test_missing_footer_tags_and_insecure_images_are_warnings(): void
    {
        $result = $this->sanitize('<p>Hello</p><img src="http://example.com/a.png" alt=""><img src="/images/b.png" alt="">');

        $this->assertTrue($result->isValid());
        $this->assertContains('No {{ unsubscribe_url }} link was found. Bridge will add a standard unsubscribe footer.', $result->warnings);
        $this->assertContains('No {{ postal_address }} was found. Bridge will add the postal address to the footer.', $result->warnings);
        $this->assertContains('1 image uses an http:// URL. Use https:// so images are not blocked.', $result->warnings);
        $this->assertContains('1 image uses a relative URL and will not load in email. Use full https:// URLs.', $result->warnings);
    }

    private function sanitize(string $html)
    {
        return (new TemplateSanitizer)->sanitize($html);
    }
}
