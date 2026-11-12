<?php

namespace App\Services\EmailBroadcasts;

use App\Models\Person;

/**
 * Personalization tags for broadcast templates.
 *
 * Syntax: {{ tag }} and {{ tag | default: "fallback" }}. Templates are plain
 * text substitution only; they are never compiled as Blade.
 */
final class MergeTags
{
    /**
     * Template-only tag marking where each broadcast's own message goes. It
     * is not a recipient value and is replaced before merge tags are filled.
     */
    public const CONTENT_SLOT = 'content';

    private const CONTENT_SLOT_PATTERN = '/\{\{\s*content\s*\}\}/i';

    /**
     * Matches a supported tag. The default's quotes may be literal or HTML
     * escaped as &quot; (as produced by DOM serialization or e()).
     */
    private const TAG_PATTERN = '/\{\{\s*([A-Za-z_][A-Za-z0-9_]*)\s*(?:\|\s*default\s*:\s*(?:"([^"]*)"|&quot;(.*?)&quot;)\s*)?\}\}/i';

    /**
     * Matches anything shaped like {{ word ... }}, used to find unknown tags.
     */
    private const LOOSE_PATTERN = '/\{\{\s*([A-Za-z_][A-Za-z0-9_]*)\b[^{}]*\}\}/';

    /**
     * @return array<string, array{label: string, description: string, example: string}>
     */
    public static function definitions(): array
    {
        return [
            'first_name' => [
                'label' => 'First name',
                'description' => "The recipient's first name.",
                'example' => 'Jordan',
            ],
            'last_name' => [
                'label' => 'Last name',
                'description' => "The recipient's last name.",
                'example' => 'Rivera',
            ],
            'full_name' => [
                'label' => 'Full name',
                'description' => "The recipient's first and last name.",
                'example' => 'Jordan Rivera',
            ],
            'email' => [
                'label' => 'Email',
                'description' => "The recipient's email address.",
                'example' => 'jordan@example.com',
            ],
            'home_church' => [
                'label' => 'Home church',
                'description' => "The name of the recipient's home church.",
                'example' => 'Grace Baptist Church',
            ],
            'recruiter_name' => [
                'label' => 'Recruiter name',
                'description' => "The name of the recipient's assigned recruiter.",
                'example' => 'Sam Taylor',
            ],
            'recruiter_email' => [
                'label' => 'Recruiter email',
                'description' => "The email address of the recipient's assigned recruiter.",
                'example' => 'sam@example.com',
            ],
            'sender_name' => [
                'label' => 'Sender name',
                'description' => 'The name the broadcast is sent from.',
                'example' => 'Alex Morgan',
            ],
            'sender_email' => [
                'label' => 'Sender email',
                'description' => 'The address replies go to.',
                'example' => 'alex@example.com',
            ],
            'postal_address' => [
                'label' => 'Postal address',
                'description' => 'The organization mailing address from Settings (required by anti-spam law).',
                'example' => '123 Main Street, Anytown, ST 00000',
            ],
            'unsubscribe_url' => [
                'label' => 'Unsubscribe link',
                'description' => "The recipient's personal unsubscribe URL. Use it as a link href.",
                'example' => 'https://example.com/unsubscribe',
            ],
        ];
    }

    /**
     * Values for every tag for one recipient.
     *
     * @param  array{sender_name?: ?string, sender_email?: ?string, postal_address?: ?string, unsubscribe_url?: ?string}  $context
     * @return array<string, string>
     */
    public static function variablesFor(?Person $person, array $context): array
    {
        $church = $person?->homeChurch;
        $recruiter = $person?->recruitingProfile?->recruiter;

        $values = [
            'first_name' => $person?->first_name,
            'last_name' => $person?->last_name,
            'full_name' => $person?->full_name,
            'email' => $person?->email,
            'home_church' => $church?->name,
            'recruiter_name' => $recruiter?->name,
            // The recruiter's own From address when set; never the app-wide fallback.
            'recruiter_email' => $recruiter ? ($recruiter->mail_from_address ?: $recruiter->email) : null,
            'sender_name' => $context['sender_name'] ?? null,
            'sender_email' => $context['sender_email'] ?? null,
            'postal_address' => $context['postal_address'] ?? null,
            'unsubscribe_url' => $context['unsubscribe_url'] ?? null,
        ];

        return array_map(fn ($value) => trim((string) $value), $values);
    }

    /**
     * Example values for previews without a recipient. Context wins.
     *
     * @return array<string, string>
     */
    public static function sampleVariables(array $context): array
    {
        $values = array_map(fn (array $definition) => $definition['example'], self::definitions());

        foreach ($context as $key => $value) {
            if (array_key_exists($key, $values) && $value !== null) {
                $values[$key] = (string) $value;
            }
        }

        return $values;
    }

    /**
     * Fill merge tags. Tags that are neither defined nor provided are left as-is.
     *
     * @param  array<string, mixed>  $variables
     */
    public static function replace(string $template, array $variables, bool $escapeHtml = true): string
    {
        $definitions = self::definitions();
        $variables = array_change_key_case($variables, CASE_LOWER);

        return preg_replace_callback(self::TAG_PATTERN, function (array $match) use ($definitions, $variables, $escapeHtml): string {
            $name = strtolower($match[1]);

            if (! array_key_exists($name, $variables) && ! array_key_exists($name, $definitions)) {
                return $match[0];
            }

            $value = trim((string) ($variables[$name] ?? ''));

            if ($value === '') {
                $default = $match[2] ?? $match[3] ?? null;

                if ($default === null) {
                    return '';
                }

                // Defaults come from template source, which may already contain entities.
                $default = html_entity_decode($default, ENT_QUOTES | ENT_HTML5, 'UTF-8');

                return $escapeHtml ? e($default) : $default;
            }

            return $escapeHtml ? e($value) : $value;
        }, $template, flags: PREG_UNMATCHED_AS_NULL) ?? $template;
    }

    /**
     * Tag names that are not recipient merge tags. {{ content }} counts as
     * unknown unless $allowContentSlot (templates only).
     *
     * @return list<string>
     */
    public static function unknownTags(string $template, bool $allowContentSlot = false): array
    {
        $definitions = self::definitions();

        return array_values(array_filter(
            self::tagNames($template),
            fn (string $name) => ! array_key_exists($name, $definitions)
                && ! ($allowContentSlot && $name === self::CONTENT_SLOT),
        ));
    }

    /**
     * Remove Markdown backslash escapes inside tags. The message editor
     * writes {{ first_name }} as {{ first\_name }}.
     */
    public static function unescapeMarkdown(string $markdown): string
    {
        return preg_replace_callback(
            '/\{\{[^{}]*\}\}/',
            fn (array $match) => preg_replace('/\\\\([!-\/:-@\[-`{-~])/', '$1', $match[0]) ?? $match[0],
            $markdown,
        ) ?? $markdown;
    }

    /**
     * Number of {{ content }} slots in a template.
     */
    public static function contentSlotCount(string $template): int
    {
        return preg_match_all(self::CONTENT_SLOT_PATTERN, $template);
    }

    public static function hasContentSlot(string $template): bool
    {
        return self::contentSlotCount($template) > 0;
    }

    /**
     * Put $html where the template's {{ content }} slot is.
     */
    public static function fillContentSlot(string $template, string $html): string
    {
        return preg_replace_callback(self::CONTENT_SLOT_PATTERN, fn () => $html, $template, 1) ?? $template;
    }

    /**
     * @return list<string>
     */
    public static function usedTags(string $template): array
    {
        return self::tagNames($template);
    }

    /**
     * Tag-shaped strings ({{ word ... }}) that are not valid tag syntax,
     * such as {{ first_name | upper }}. They would otherwise be sent literally.
     *
     * @return list<string>
     */
    public static function malformedTags(string $template): array
    {
        preg_match_all(self::LOOSE_PATTERN, $template, $matches);

        return array_values(array_unique(array_filter(
            $matches[0],
            fn (string $tag) => preg_match(self::TAG_PATTERN, $tag) !== 1,
        )));
    }

    /**
     * Replace every supported tag with a callback result (used for tokenizing).
     */
    public static function replaceWith(string $template, callable $callback): string
    {
        return preg_replace_callback(self::TAG_PATTERN, fn (array $match) => $callback($match[0]), $template) ?? $template;
    }

    /**
     * @return list<string>
     */
    private static function tagNames(string $template): array
    {
        preg_match_all(self::LOOSE_PATTERN, $template, $matches);

        return array_values(array_unique(array_map('strtolower', $matches[1])));
    }
}
