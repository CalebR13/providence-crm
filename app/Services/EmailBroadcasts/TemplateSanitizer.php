<?php

namespace App\Services\EmailBroadcasts;

use DOMAttr;
use DOMComment;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Throwable;
use TijsVerkoyen\CssToInlineStyles\CssToInlineStyles;

/**
 * Cleans an uploaded or pasted HTML email: removes active content, inlines
 * CSS, and reports problems. Merge tags are protected from DOM processing
 * so attributes such as href="{{ unsubscribe_url }}" survive unchanged.
 */
final class TemplateSanitizer
{
    private const REMOVED_ELEMENTS = [
        'script', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet',
        'form', 'input', 'button', 'select', 'textarea', 'base', 'link',
    ];

    private const URL_ATTRIBUTES = [
        'href', 'src', 'action', 'formaction', 'background', 'poster', 'lowsrc',
        'dynsrc', 'longdesc', 'cite', 'srcset', 'xlink:href',
    ];

    private const IMAGE_URL_ATTRIBUTES = ['src', 'background', 'srcset', 'lowsrc'];

    private const DANGEROUS_CSS = '/expression\s*\(|javascript\s*:|vbscript\s*:|behavior\s*:|-moz-binding/i';

    public function sanitize(string $sourceHtml): SanitizedTemplate
    {
        $sourceHtml = preg_replace('/^\xEF\xBB\xBF/', '', $sourceHtml) ?? $sourceHtml;

        if (trim($sourceHtml) === '') {
            return new SanitizedTemplate('', ['The template HTML is empty.']);
        }

        $maxBytes = (int) config('email_broadcasts.max_template_bytes', 512 * 1024);

        if (strlen($sourceHtml) > $maxBytes) {
            return new SanitizedTemplate('', [sprintf(
                'The template is %s KB, larger than the %s KB limit. Host images online instead of embedding them.',
                number_format(strlen($sourceHtml) / 1024),
                number_format($maxBytes / 1024),
            )]);
        }

        if (! mb_check_encoding($sourceHtml, 'UTF-8')) {
            return new SanitizedTemplate('', ['The template is not UTF-8 text. Save the file as UTF-8 and upload it again.']);
        }

        $errors = [];

        if ($unknown = MergeTags::unknownTags($sourceHtml, allowContentSlot: true)) {
            $errors[] = 'Unknown merge tags: '.implode(', ', array_map(fn ($tag) => '{{ '.$tag.' }}', $unknown))
                .'. Use only the merge tags listed on this page.';
        }

        if ($malformed = MergeTags::malformedTags($sourceHtml)) {
            $errors[] = 'Merge tag syntax not recognized: '.implode(', ', $malformed)
                .'. Use {{ tag }} or {{ tag | default: "fallback" }}.';
        }

        if (MergeTags::contentSlotCount($sourceHtml) > 1) {
            $errors[] = 'Use {{ content }} only once. It marks the single place where each broadcast\'s message goes.';
        }

        if ($errors !== []) {
            return new SanitizedTemplate('', $errors);
        }

        [$html, $tokens] = $this->tokenize($sourceHtml);

        $doctype = preg_match('/^\s*(?:<\?xml[^>]*>\s*)?(?:<!--.*?-->\s*)*(<!DOCTYPE[^>]*>)/is', $html, $match)
            ? $match[1]
            : '<!DOCTYPE html>';

        if (! preg_match('/<(html|body)[\s>]/i', $html)) {
            $html = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>';
        }

        $warnings = [];

        try {
            // Applies <style> rules as inline styles; the <style> blocks (and media queries) are kept.
            $html = (new CssToInlineStyles)->convert($html);
        } catch (Throwable) {
            $warnings[] = 'The CSS could not be inlined automatically. Some email clients may ignore <style> rules.';
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $loaded && $document->documentElement
            ? $document->getElementsByTagName('body')->item(0)
            : null;

        if (! $body) {
            return new SanitizedTemplate('', ['The template could not be read as HTML.']);
        }

        foreach (iterator_to_array($document->childNodes) as $node) {
            if ($node->nodeType === XML_PI_NODE) {
                $document->removeChild($node);
            }
        }

        $removed = $this->removeElements($document);
        $removed = $this->mergeCounts($removed, $this->cleanAttributes($document));
        $warnings = array_merge($warnings, $this->describeRemovals($removed));
        $warnings = array_merge($warnings, $this->imageWarnings($document));
        $warnings = array_merge($warnings, $this->contentSlotWarnings($document, $tokens));

        $output = $document->saveHTML($document->documentElement);

        if ($output === false) {
            return new SanitizedTemplate('', ['The template could not be read as HTML.']);
        }

        $output = $doctype."\n".$this->restoreTokens($output, $tokens);

        $used = MergeTags::usedTags($output);

        if (! in_array('unsubscribe_url', $used, true)) {
            $warnings[] = 'No {{ unsubscribe_url }} link was found. Bridge will add a standard unsubscribe footer.';
        }

        if (! in_array('postal_address', $used, true)) {
            $warnings[] = 'No {{ postal_address }} was found. Bridge will add the postal address to the footer.';
        }

        return new SanitizedTemplate($output, [], $warnings);
    }

    /**
     * @return array{0: string, 1: array<string, string>}
     */
    private function tokenize(string $html): array
    {
        $nonce = strtoupper(bin2hex(random_bytes(4)));
        $tokens = [];

        $html = MergeTags::replaceWith($html, function (string $tag) use (&$tokens, $nonce): string {
            $token = 'BRIDGEMERGETAG'.$nonce.count($tokens).'X';
            $tokens[$token] = $tag;

            return $token;
        });

        return [$html, $tokens];
    }

    /**
     * Restore tags in a normalized form that is valid in both text and
     * attribute context: {{ name }} or {{ name | default: &quot;x&quot; }}.
     *
     * @param  array<string, string>  $tokens
     */
    private function restoreTokens(string $html, array $tokens): string
    {
        $normalized = array_map(function (string $tag): string {
            preg_match('/\{\{\s*([A-Za-z_][A-Za-z0-9_]*)\s*(?:\|\s*default\s*:\s*(?:"([^"]*)"|&quot;(.*?)&quot;)\s*)?\}\}/i', $tag, $match, PREG_UNMATCHED_AS_NULL);

            $name = strtolower((string) $match[1]);
            $default = $match[2] ?? $match[3] ?? null;

            if ($default === null) {
                return '{{ '.$name.' }}';
            }

            $default = htmlspecialchars(html_entity_decode($default, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8');

            return '{{ '.$name.' | default: &quot;'.$default.'&quot; }}';
        }, $tokens);

        return strtr($html, $normalized);
    }

    /**
     * @return array<string, int>
     */
    private function removeElements(DOMDocument $document): array
    {
        $xpath = new DOMXPath($document);
        $counts = [];

        $query = implode('|', array_map(fn ($name) => '//'.$name, self::REMOVED_ELEMENTS))
            .'|//meta[translate(@http-equiv, "REFSH", "refsh")="refresh"]';

        foreach (iterator_to_array($xpath->query($query)) as $element) {
            /** @var DOMElement $element */
            $label = $element->nodeName === 'meta' ? '<meta http-equiv="refresh">' : '<'.$element->nodeName.'>';
            $key = $label.' element|'.$label.' elements';
            $counts[$key] = ($counts[$key] ?? 0) + 1;
            $element->parentNode?->removeChild($element);
        }

        // Conditional comments are not parsed, so check them for active content too.
        foreach (iterator_to_array($xpath->query('//comment()')) as $comment) {
            /** @var DOMComment $comment */
            if (preg_match('/<\s*(script|iframe|object|embed|applet|form|frame)\b|javascript\s*:/i', $comment->data)) {
                $counts['HTML comment with active content|HTML comments with active content'] = ($counts['HTML comment with active content|HTML comments with active content'] ?? 0) + 1;
                $comment->parentNode?->removeChild($comment);
            }
        }

        foreach (iterator_to_array($xpath->query('//style')) as $style) {
            /** @var DOMElement $style */
            $css = $style->textContent;
            $clean = preg_replace('/@import\b[^;]*;?/i', '', $css) ?? $css;

            if ($clean !== $css) {
                $counts['CSS @import rule|CSS @import rules'] = ($counts['CSS @import rule|CSS @import rules'] ?? 0) + 1;
            }

            if (preg_match(self::DANGEROUS_CSS, $clean)) {
                $counts['<style> element with script-like CSS|<style> elements with script-like CSS'] = ($counts['<style> element with script-like CSS|<style> elements with script-like CSS'] ?? 0) + 1;
                $style->parentNode?->removeChild($style);

                continue;
            }

            if ($clean !== $css) {
                $style->textContent = $clean;
            }
        }

        return $counts;
    }

    /**
     * @return array<string, int>
     */
    private function cleanAttributes(DOMDocument $document): array
    {
        $xpath = new DOMXPath($document);
        $counts = [];

        foreach (iterator_to_array($xpath->query('//@*')) as $attribute) {
            /** @var DOMAttr $attribute */
            $element = $attribute->ownerElement;

            if (! $element) {
                continue;
            }

            $name = strtolower($attribute->nodeName);
            $value = $attribute->value;
            $reason = null;

            if (str_starts_with($name, 'on')) {
                $reason = 'event handler (on…) attribute|event handler (on…) attributes';
            } elseif ($name === 'srcdoc') {
                $reason = 'srcdoc attribute|srcdoc attributes';
            } elseif ($name === 'style' && preg_match(self::DANGEROUS_CSS, $value)) {
                $reason = 'style attribute with script-like CSS|style attributes with script-like CSS';
            } elseif (in_array($name, self::URL_ATTRIBUTES, true) && $this->isUnsafeUrl($value, in_array($name, self::IMAGE_URL_ATTRIBUTES, true))) {
                $reason = 'unsafe javascript:, vbscript: or data: URL|unsafe javascript:, vbscript: or data: URLs';
            }

            if ($reason !== null) {
                $counts[$reason] = ($counts[$reason] ?? 0) + 1;
                $element->removeAttributeNode($attribute);
            }
        }

        return $counts;
    }

    private function isUnsafeUrl(string $value, bool $imageAttribute): bool
    {
        $normalized = strtolower(preg_replace('/[\s\x00-\x1F\x7F]+/', '', $value) ?? $value);

        if (preg_match('/(?:^|,)(?:javascript|vbscript|livescript):/', $normalized)) {
            return true;
        }

        if (str_contains($normalized, 'data:')) {
            return ! $imageAttribute
                || ! preg_match('/^data:image\/(?:png|jpe?g|gif|webp);/', $normalized);
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function imageWarnings(DOMDocument $document): array
    {
        $insecure = 0;
        $relative = 0;

        foreach ($document->getElementsByTagName('img') as $image) {
            $src = trim($image->getAttribute('src'));

            if ($src === '' || str_starts_with($src, 'BRIDGEMERGETAG') || preg_match('/^(https:\/\/|data:image\/|cid:)/i', $src)) {
                continue;
            }

            if (preg_match('/^http:\/\//i', $src)) {
                $insecure++;
            } else {
                $relative++;
            }
        }

        $warnings = [];

        if ($insecure > 0) {
            $warnings[] = sprintf('%d %s an http:// URL. Use https:// so images are not blocked.', $insecure, $insecure === 1 ? 'image uses' : 'images use');
        }

        if ($relative > 0) {
            $warnings[] = sprintf('%d %s a relative URL and will not load in email. Use full https:// URLs.', $relative, $relative === 1 ? 'image uses' : 'images use');
        }

        return $warnings;
    }

    /**
     * The message is inserted as block HTML (paragraphs, headings, lists),
     * so the slot must sit on its own in a block container such as a <td>.
     *
     * @param  array<string, string>  $tokens
     * @return list<string>
     */
    private function contentSlotWarnings(DOMDocument $document, array $tokens): array
    {
        $slotTokens = array_keys(array_filter($tokens, fn (string $tag) => MergeTags::hasContentSlot($tag)));

        if ($slotTokens === []) {
            return [];
        }

        $token = $slotTokens[0];
        $xpath = new DOMXPath($document);

        foreach ($xpath->query('//@*') ?: [] as $attribute) {
            if (str_contains($attribute->nodeValue ?? '', $token)) {
                return ['{{ content }} is inside an HTML attribute, so the message will not show. Put it in the body, on its own inside a table cell or <div>.'];
            }
        }

        foreach ($xpath->query('//text()') ?: [] as $text) {
            if (! str_contains($text->textContent, $token)) {
                continue;
            }

            $parent = $text->parentNode;
            $name = $parent instanceof DOMElement ? strtolower($parent->nodeName) : '';

            if (! in_array($name, ['td', 'th', 'div', 'body', 'section', 'article', 'main', 'center'], true)) {
                return ['{{ content }} is inside a <'.$name.'>. The message adds its own paragraphs, headings and lists, so put {{ content }} on its own inside a table cell or <div>.'];
            }

            if (trim(str_replace($token, '', $text->textContent)) !== '') {
                return ['{{ content }} shares a line with other text. Put it on its own inside a table cell or <div> so the message lays out cleanly.'];
            }
        }

        return [];
    }

    /**
     * @param  array<string, int>  $counts  Keyed by "singular|plural" label.
     * @return list<string>
     */
    private function describeRemovals(array $counts): array
    {
        $warnings = [];

        foreach ($counts as $label => $count) {
            [$singular, $plural] = explode('|', $label, 2);
            $warnings[] = sprintf('Removed %d %s.', $count, $count === 1 ? $singular : $plural);
        }

        return $warnings;
    }

    /**
     * @param  array<string, int>  $first
     * @param  array<string, int>  $second
     * @return array<string, int>
     */
    private function mergeCounts(array $first, array $second): array
    {
        foreach ($second as $key => $count) {
            $first[$key] = ($first[$key] ?? 0) + $count;
        }

        return $first;
    }
}
