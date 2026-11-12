<?php

namespace App\Services\EmailBroadcasts;

use DOMDocument;
use DOMElement;
use DOMText;
use DOMXPath;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\MarkdownConverter;

/**
 * Turns a broadcast's Markdown message into email-safe HTML for the
 * template's {{ content }} slot. Raw HTML in the Markdown is escaped, unsafe
 * links are dropped, and every element gets inline styles. Font and colour
 * are copied from the element around the slot so the message matches the
 * template's design. Merge tags are kept as tags for per-recipient filling.
 */
final class BroadcastBodyRenderer
{
    /**
     * Shown in a template's preview, where no broadcast message exists yet.
     */
    public const SAMPLE_MARKDOWN = "## Your message goes here\n\nEach broadcast writes its own message in this area, with **bold**, *italic*, headings, lists, links and pictures.\n\n- Merge tags work here too, like {{ first_name | default: \"friend\" }}\n- The rest of this template stays the same for every broadcast";

    private const INHERITED_PROPERTIES = ['font-family', 'color', 'font-size', 'line-height'];

    /**
     * Inline styles per element. Font and colour are added from the template.
     */
    private const ELEMENT_STYLES = [
        'p' => 'margin:0 0 16px;',
        'h1' => 'margin:0 0 16px;font-size:28px;line-height:34px;font-weight:bold;',
        'h2' => 'margin:24px 0 12px;font-size:22px;line-height:28px;font-weight:bold;',
        'h3' => 'margin:20px 0 8px;font-size:18px;line-height:24px;font-weight:bold;',
        'h4' => 'margin:16px 0 8px;font-size:16px;line-height:22px;font-weight:bold;',
        'h5' => 'margin:16px 0 8px;font-size:16px;line-height:22px;font-weight:bold;',
        'h6' => 'margin:16px 0 8px;font-size:16px;line-height:22px;font-weight:bold;',
        'ul' => 'margin:0 0 16px;padding:0 0 0 24px;',
        'ol' => 'margin:0 0 16px;padding:0 0 0 24px;',
        'li' => 'margin:0 0 6px;',
        'blockquote' => 'margin:0 0 16px;padding:0 0 0 16px;border-left:4px solid #cbd5e1;',
        'hr' => 'border:0;border-top:1px solid #e2e8f0;margin:24px 0;height:0;',
        'pre' => 'margin:0 0 16px;padding:12px;background-color:#f1f5f9;white-space:pre-wrap;font-family:Menlo,Consolas,monospace;font-size:14px;line-height:20px;',
        'code' => 'font-family:Menlo,Consolas,monospace;font-size:90%;',
        'a' => 'text-decoration:underline;',
        'img' => 'display:block;max-width:100%;height:auto;border:0;outline:none;text-decoration:none;',
    ];

    /**
     * Elements that take the template's font and colour (headings keep their own size).
     */
    private const TEXT_ELEMENTS = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'blockquote', 'a'];

    private const SIZED_ELEMENTS = ['p', 'ul', 'ol', 'li', 'blockquote'];

    /**
     * Uploaded images are named "...-{width}x{height}.{ext}", which gives
     * Outlook a width attribute (it ignores max-width).
     */
    private const IMAGE_SIZE_PATTERN = '/-(\d{1,5})x(\d{1,5})\.(?:jpe?g|png|gif)(?:$|[?#])/i';

    public function render(string $templateHtml, string $markdown): string
    {
        $markdown = trim(str_replace(["\r\n", "\r"], "\n", $markdown));

        if ($markdown === '') {
            return '';
        }

        [$markdown, $tokens] = $this->tokenize($markdown);

        $html = $this->converter()->convert($markdown)->getContent();
        $html = $this->style($html, $this->slotStyles($templateHtml));

        // Tokens may sit in attributes, so restore tags in their escaped form;
        // MergeTags accepts &quot; around defaults.
        return trim(strtr($html, array_map(fn (string $tag) => e($tag), $tokens)));
    }

    /**
     * Image sources in the message that are not https:// URLs.
     *
     * @return list<string>
     */
    public function insecureImageUrls(string $markdown): array
    {
        [$markdown] = $this->tokenize($markdown);
        $html = $this->converter()->convert($markdown)->getContent();

        preg_match_all('/<img\b[^>]*\bsrc="([^"]*)"/i', $html, $matches);

        return array_values(array_unique(array_filter(
            array_map(fn (string $src) => html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $matches[1]),
            fn (string $src) => ! preg_match('/^https:\/\//i', $src),
        )));
    }

    /**
     * The editor escapes Markdown characters inside tags ({{ first\_name }})
     * and wraps tag link targets in <...>. Unescape the tags, then swap them
     * for plain tokens so Markdown cannot change or URL-encode them.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    private function tokenize(string $markdown): array
    {
        $markdown = MergeTags::unescapeMarkdown($markdown);

        $tokens = [];
        $nonce = bin2hex(random_bytes(4));

        $markdown = MergeTags::replaceWith($markdown, function (string $tag) use (&$tokens, $nonce): string {
            $token = 'BRIDGEBODYTAG'.$nonce.count($tokens).'X';
            $tokens[$token] = $tag;

            return $token;
        });

        return [$markdown, $tokens];
    }

    private function converter(): MarkdownConverter
    {
        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
        ]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new StrikethroughExtension);

        return new MarkdownConverter($environment);
    }

    /**
     * Font and colour declarations from the nearest elements around the slot.
     *
     * @return array<string, string>
     */
    private function slotStyles(string $templateHtml): array
    {
        if (! MergeTags::hasContentSlot($templateHtml)) {
            return [];
        }

        $document = $this->load($templateHtml);
        $xpath = new DOMXPath($document);
        $found = [];

        foreach ($xpath->query('//text()') ?: [] as $text) {
            if (! $text instanceof DOMText || ! MergeTags::hasContentSlot($text->textContent)) {
                continue;
            }

            for ($node = $text->parentNode; $node instanceof DOMElement; $node = $node->parentNode) {
                foreach ($this->parseStyle($node->getAttribute('style')) as $property => $value) {
                    if (in_array($property, self::INHERITED_PROPERTIES, true) && ! isset($found[$property])) {
                        $found[$property] = $value;
                    }
                }
            }

            break;
        }

        return $found;
    }

    /**
     * @param  array<string, string>  $inherited
     */
    private function style(string $html, array $inherited): string
    {
        $document = $this->load('<div id="bridge-broadcast-body">'.$html.'</div>');
        $wrapper = $document->getElementById('bridge-broadcast-body');

        if (! $wrapper) {
            return $html;
        }

        $font = $this->declarations($inherited, ['font-family', 'color']);
        $size = $this->declarations($inherited, ['font-size', 'line-height']);

        foreach (iterator_to_array($wrapper->getElementsByTagName('*')) as $element) {
            $name = strtolower($element->nodeName);
            $style = self::ELEMENT_STYLES[$name] ?? '';

            if (in_array($name, self::TEXT_ELEMENTS, true)) {
                $style .= $font;
            }

            if (in_array($name, self::SIZED_ELEMENTS, true)) {
                $style .= $size;
            }

            if ($name === 'img') {
                $this->sizeImage($element);
            }

            if ($style !== '') {
                $element->setAttribute('style', $style);
            }
        }

        // The slot usually sits in a padded cell; drop the outer margins.
        $children = array_values(array_filter(iterator_to_array($wrapper->childNodes), fn ($node) => $node instanceof DOMElement));

        if ($children !== []) {
            $first = $children[0];
            $last = $children[array_key_last($children)];
            $first->setAttribute('style', $first->getAttribute('style').'margin-top:0;');
            $last->setAttribute('style', $last->getAttribute('style').'margin-bottom:0;');
        }

        $output = '';

        foreach ($wrapper->childNodes as $child) {
            $output .= $document->saveHTML($child);
        }

        return $output;
    }

    private function sizeImage(DOMElement $image): void
    {
        if (preg_match(self::IMAGE_SIZE_PATTERN, $image->getAttribute('src'), $match)) {
            $maxWidth = (int) config('email_broadcasts.images.display_width', 560);
            $image->setAttribute('width', (string) min((int) $match[1], $maxWidth));
        }

        if (! $image->hasAttribute('alt')) {
            $image->setAttribute('alt', '');
        }
    }

    /**
     * @param  array<string, string>  $values
     * @param  list<string>  $properties
     */
    private function declarations(array $values, array $properties): string
    {
        $css = '';

        foreach ($properties as $property) {
            if (isset($values[$property])) {
                $css .= $property.':'.$values[$property].';';
            }
        }

        return $css;
    }

    /**
     * @return array<string, string>
     */
    private function parseStyle(string $style): array
    {
        $declarations = [];

        foreach (explode(';', $style) as $declaration) {
            [$property, $value] = array_pad(explode(':', $declaration, 2), 2, '');
            $property = strtolower(trim($property));
            $value = trim(preg_replace('/\s*!important\s*$/i', '', $value) ?? $value);
            // Single-quote font names so the attribute keeps its double quotes.
            $value = str_replace('"', "'", $value);

            // Values are copied into style attributes; keep only plain CSS.
            if ($property !== '' && $value !== '' && ! preg_match('/[<>{}\\\\]|expression|url\s*\(/i', $value)) {
                $declarations[$property] = $value;
            }
        }

        return $declarations;
    }

    private function load(string $html): DOMDocument
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $document;
    }
}
