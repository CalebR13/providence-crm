<?php

namespace App\Services\EmailBroadcasts;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Builds the sendable email from a sanitized template. Preview, test sends
 * and real sends all go through shell() then render().
 */
final class BroadcastRenderer
{
    private const BLOCK_ELEMENTS = [
        'address', 'article', 'aside', 'blockquote', 'center', 'dd', 'div', 'dl', 'dt', 'fieldset',
        'figcaption', 'figure', 'footer', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'li',
        'main', 'nav', 'ol', 'p', 'pre', 'section', 'table', 'tbody', 'thead', 'tfoot', 'tr', 'ul',
    ];

    private const SKIPPED_ELEMENTS = ['head', 'style', 'script', 'title', 'noscript', 'template'];

    private BroadcastBodyRenderer $body;

    public function __construct(?BroadcastBodyRenderer $body = null)
    {
        $this->body = $body ?? new BroadcastBodyRenderer;
    }

    /**
     * Put the broadcast's message in the template's {{ content }} slot, then
     * add the hidden preheader and any missing compliance footer pieces.
     * Merge tags are left as tags.
     */
    public function shell(string $templateHtml, ?string $preheader, ?string $bodyMarkdown = null): string
    {
        $html = MergeTags::hasContentSlot($templateHtml)
            ? MergeTags::fillContentSlot($templateHtml, $this->body->render($templateHtml, (string) $bodyMarkdown))
            : $templateHtml;
        $preheader = trim((string) $preheader);

        if ($preheader !== '') {
            $block = '<div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;color:transparent;">'
                .e($preheader)
                .str_repeat('&#847;&zwnj;&nbsp;', 40)
                .'</div>';

            $html = preg_match('/<body\b[^>]*>/i', $html, $match, PREG_OFFSET_CAPTURE)
                ? substr_replace($html, $block, $match[0][1] + strlen($match[0][0]), 0)
                : $block.$html;
        }

        $used = MergeTags::usedTags($templateHtml);
        $lines = [];

        if (! in_array('postal_address', $used, true)) {
            $lines[] = '<span style="white-space:pre-line;">{{ postal_address }}</span>';
        }

        if (! in_array('unsubscribe_url', $used, true)) {
            $lines[] = '<a href="{{ unsubscribe_url }}" style="color:#6b7280;text-decoration:underline;">Unsubscribe</a>';
        }

        if ($lines !== []) {
            $footer = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">'
                .'<tr><td align="center" style="padding:24px 16px;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:18px;color:#6b7280;text-align:center;">'
                .implode('<br>', $lines)
                .'</td></tr></table>';

            $position = strripos($html, '</body>');
            $html = $position !== false
                ? substr_replace($html, $footer, $position, 0)
                : $html.$footer;
        }

        return $html;
    }

    /**
     * @param  array<string, mixed>  $variables
     */
    public function render(string $shell, string $subject, array $variables): RenderedEmail
    {
        $html = MergeTags::replace($shell, $variables, true);
        $subject = MergeTags::replace($subject, $variables, false);
        $subject = trim(preg_replace('/[\r\n]+/', ' ', $subject) ?? $subject);

        return new RenderedEmail($subject, $html, $this->htmlToText($html));
    }

    public function htmlToText(string $html): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded || ! $document->documentElement) {
            return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        $text = $this->nodeText($document->documentElement);

        // Normalize whitespace: trim each line, collapse runs of spaces and blank lines.
        $text = str_replace(["\r\n", "\r", "\u{00A0}", "\u{200C}", "\u{034F}"], ["\n", "\n", ' ', '', ''], $text);
        $lines = array_map(fn ($line) => trim(preg_replace('/[ \t]+/u', ' ', $line) ?? $line), explode("\n", $text));
        $text = preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)) ?? '';

        return trim($text);
    }

    private function nodeText(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            return preg_replace('/\s+/u', ' ', $node->textContent) ?? '';
        }

        if (! $node instanceof DOMElement) {
            return '';
        }

        $name = strtolower($node->nodeName);

        if (in_array($name, self::SKIPPED_ELEMENTS, true) || $this->isHidden($node)) {
            return '';
        }

        if ($name === 'br') {
            return "\n";
        }

        $inner = '';
        foreach ($node->childNodes as $child) {
            $inner .= $this->nodeText($child);
        }

        if ($name === 'a') {
            $href = trim($node->getAttribute('href'));
            $label = trim(preg_replace('/\s+/u', ' ', $inner) ?? $inner);

            if ($href === '' || $href === '#' || str_starts_with($href, 'mailto:') && $label === substr($href, 7)) {
                return $inner;
            }

            return $label === '' || $label === $href ? $href : $label.' ('.$href.')';
        }

        if ($name === 'li') {
            $parent = $node->parentNode;
            $marker = '- ';

            if ($parent instanceof DOMElement && strtolower($parent->nodeName) === 'ol') {
                $position = 1;

                for ($sibling = $node->previousSibling; $sibling; $sibling = $sibling->previousSibling) {
                    $position += $sibling instanceof DOMElement && strtolower($sibling->nodeName) === 'li' ? 1 : 0;
                }

                $marker = ((int) ($parent->getAttribute('start') ?: 1) + $position - 1).'. ';
            }

            return "\n".$marker.trim($inner);
        }

        if ($name === 'td' || $name === 'th') {
            return $inner.' ';
        }

        if (in_array($name, self::BLOCK_ELEMENTS, true)) {
            return "\n".$inner."\n";
        }

        return $inner;
    }

    private function isHidden(DOMElement $element): bool
    {
        return (bool) preg_match('/display\s*:\s*none/i', $element->getAttribute('style'));
    }
}
