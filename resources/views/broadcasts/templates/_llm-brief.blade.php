{{-- A copyable prompt for asking Claude or ChatGPT to design a template Bridge accepts. --}}
@php
    // Built without literal double braces so Blade does not treat them as echoes.
    $open = '{'.'{';
    $close = '}'.'}';
    $tag = fn (string $name, ?string $default = null): string => $open.' '.$name.($default !== null ? ' | default: "'.$default.'"' : '').' '.$close;

    $tagLines = collect(\App\Services\EmailBroadcasts\MergeTags::definitions())
        ->map(fn (array $definition, string $name) => '- '.$tag($name).' : '.$definition['description'])
        ->implode("\n");

    $firstNameTag = $tag('first_name', 'friend');
    $unsubscribeTag = $tag('unsubscribe_url');
    $postalTag = $tag('postal_address');
    $senderTag = $tag('sender_name');

    $brief = <<<BRIEF
You are designing a marketing email that will be sent from our CRM, Bridge. Follow these technical rules exactly. After the rules, I will describe the email I want.

OUTPUT
- Output a single, complete HTML email document, starting with <!DOCTYPE html> and ending with </html>.
- Output only the HTML. No explanations, no Markdown code fences.

LAYOUT AND CSS
- Use a table-based layout (role="presentation" tables) centered in the page, with a maximum content width of 600px. It must look good on phones.
- Put all styling in inline style="" attributes. Use a single <style> block in the <head> only for @media queries (mobile adjustments) and dark-mode tweaks.
- Use web-safe font stacks only, such as Arial, Helvetica, sans-serif or Georgia, 'Times New Roman', serif. Do not use web fonts, @import or <link> tags.
- Use colors that remain readable if an email client applies dark mode: avoid pure white text on transparent backgrounds, give important sections an explicit background color, and keep good contrast.

NOT ALLOWED
- No JavaScript, no forms or inputs, no buttons other than styled <a> links, no iframes, no video embeds, no external CSS files.

IMAGES
- Use images only with absolute https:// URLs. Always set width (and height where known) and a meaningful alt attribute, plus style="display:block; max-width:100%; height:auto;".
- If I do not provide image URLs, use https://placehold.co placeholder URLs; I will replace them.

PERSONALIZATION (MERGE TAGS)
Use ONLY these merge tags, with exactly this syntax. Do not invent any other placeholders, variables or template syntax.
{$tagLines}

To show a fallback when a value is blank, write: {$firstNameTag}
Example greeting: Hi {$firstNameTag},

FOOTER (REQUIRED)
End the email with a small, centered footer that includes:
- an unsubscribe link written exactly as: <a href="{$unsubscribeTag}">Unsubscribe</a>
- our mailing address written exactly as: {$postalTag}

SKELETON TO START FROM
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Email title</title>
  <style>
    @media (max-width: 620px) { .container { width: 100% !important; } .px { padding-left: 16px !important; padding-right: 16px !important; } }
  </style>
</head>
<body style="margin:0; padding:0; background-color:#f1f5f9;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f1f5f9;">
    <tr>
      <td align="center" style="padding:24px 8px;">
        <table role="presentation" class="container" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px; max-width:600px; background-color:#ffffff;">
          <tr>
            <td class="px" style="padding:32px; font-family:Arial, Helvetica, sans-serif; font-size:16px; line-height:24px; color:#1e293b;">
              <p style="margin:0 0 16px;">Hi {$firstNameTag},</p>
              <p style="margin:0 0 16px;">Body copy goes here.</p>
              <p style="margin:0;">{$senderTag}</p>
            </td>
          </tr>
          <tr>
            <td align="center" style="padding:16px 32px 32px; font-family:Arial, Helvetica, sans-serif; font-size:12px; line-height:18px; color:#64748b;">
              {$postalTag}<br>
              <a href="{$unsubscribeTag}" style="color:#64748b; text-decoration:underline;">Unsubscribe</a>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>

MY EMAIL
(Describe the purpose, audience, sections, wording, colors, images and call-to-action links here.)
BRIEF;
@endphp

<section class="crm-panel overflow-hidden" x-data="{ copied: false, async copy() { await navigator.clipboard.writeText(this.$refs.brief.textContent); this.copied = true; setTimeout(() => this.copied = false, 1500) } }">
    <div class="flex flex-col gap-3 border-b border-slate-200 px-6 py-5 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Design with AI</p>
            <h3 class="mt-2 text-lg font-semibold text-slate-950">Brief for Claude or ChatGPT</h3>
            <p class="mt-1 max-w-2xl text-sm text-slate-500">Copy this brief, paste it into Claude or ChatGPT, replace the last section with what you want, then paste the HTML it returns here.</p>
        </div>
        <button type="button" @click="copy()" class="crm-button-secondary shrink-0 gap-2">
            <x-lucide-copy class="h-4 w-4" x-show="! copied" />
            <x-lucide-check class="h-4 w-4 text-emerald-600" x-show="copied" x-cloak />
            <span x-text="copied ? 'Copied' : 'Copy brief'">Copy brief</span>
        </button>
    </div>
    <pre x-ref="brief" class="max-h-96 overflow-auto whitespace-pre-wrap bg-slate-50 px-6 py-4 font-mono text-xs leading-5 text-slate-700">{{ $brief }}</pre>
</section>
