<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\EmailTemplate;
use App\Services\EmailBroadcasts\BroadcastBodyRenderer;
use App\Services\EmailBroadcasts\BroadcastRenderer;
use App\Services\EmailBroadcasts\MergeTags;
use App\Services\EmailBroadcasts\TemplateSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The shared library of designed HTML email templates. Anyone who can send
 * broadcasts can manage it (enforced by route middleware).
 */
class EmailTemplateController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status') === 'archived' ? 'archived' : 'active';

        $templates = EmailTemplate::query()
            ->when($status === 'archived', fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->active())
            ->with('updater:id,name')
            ->withCount('broadcasts')
            ->orderByDesc('updated_at')
            ->paginate(25)
            ->withQueryString();

        return view('broadcasts.templates.index', [
            'templates' => $templates,
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        return view('broadcasts.templates.create', [
            'template' => new EmailTemplate,
        ]);
    }

    public function store(Request $request, TemplateSanitizer $sanitizer): RedirectResponse
    {
        [$attributes, $warnings] = $this->validatedTemplate($request, $sanitizer);

        $template = EmailTemplate::create($attributes + [
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        return redirect()
            ->route('broadcasts.templates.edit', $template)
            ->with('status', 'Template created.')
            ->with('template_warnings', $warnings);
    }

    public function edit(EmailTemplate $template, TemplateSanitizer $sanitizer): View
    {
        $template->loadCount('broadcasts')->load(['creator:id,name', 'updater:id,name']);

        return view('broadcasts.templates.edit', [
            'template' => $template,
            'warnings' => session('template_warnings') ?? $sanitizer->sanitize($template->source_html)->warnings,
        ]);
    }

    public function update(Request $request, EmailTemplate $template, TemplateSanitizer $sanitizer): RedirectResponse
    {
        [$attributes, $warnings] = $this->validatedTemplate($request, $sanitizer);

        $template->update($attributes + [
            'updated_by' => $request->user()->id,
        ]);

        return redirect()
            ->route('broadcasts.templates.edit', $template)
            ->with('status', 'Template saved.')
            ->with('template_warnings', $warnings);
    }

    public function archive(EmailTemplate $template): RedirectResponse
    {
        $template->update(['archived_at' => now(), 'updated_by' => request()->user()->id]);

        return redirect()
            ->route('broadcasts.templates.edit', $template)
            ->with('status', 'Template archived. Existing broadcasts are not affected.');
    }

    public function restore(EmailTemplate $template): RedirectResponse
    {
        $template->update(['archived_at' => null, 'updated_by' => request()->user()->id]);

        return redirect()
            ->route('broadcasts.templates.edit', $template)
            ->with('status', 'Template restored.');
    }

    /**
     * The sanitized template with sample values. Loaded in a sandboxed iframe
     * and locked down with a CSP so nothing in it can run or load remotely
     * except https images.
     */
    public function preview(Request $request, EmailTemplate $template, BroadcastRenderer $renderer): Response
    {
        $user = $request->user();

        $rendered = $renderer->render(
            $renderer->shell($template->html, $template->preheader, BroadcastBodyRenderer::SAMPLE_MARKDOWN),
            (string) $template->subject,
            MergeTags::sampleVariables([
                'sender_name' => $user->mailFromName(),
                'sender_email' => $user->mailFromAddress(),
                'postal_address' => AppSetting::broadcastPostalAddress() ?? '(postal address not set in Settings)',
                'unsubscribe_url' => '#',
            ]),
        );

        return response($rendered->html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => "default-src 'none'; img-src https: data:; style-src 'unsafe-inline'",
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function validatedTemplate(Request $request, TemplateSanitizer $sanitizer): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'preheader' => ['nullable', 'string', 'max:255'],
            'source_html' => ['required_without:html_file', 'nullable', 'string'],
            'html_file' => ['nullable', 'file', 'max:512', 'extensions:html,htm,txt', 'mimetypes:text/html,text/plain'],
        ], [
            'source_html.required_without' => 'Paste the template HTML or upload an .html file.',
            'html_file.extensions' => 'Upload an .html or .htm file.',
            'html_file.mimetypes' => 'Upload an .html or .htm file.',
        ]);

        // An uploaded file wins over the textarea.
        $source = $request->hasFile('html_file')
            ? (string) $request->file('html_file')->get()
            : (string) $validated['source_html'];

        $errors = [];

        foreach (['subject', 'preheader'] as $field) {
            $value = (string) ($validated[$field] ?? '');

            if ($unknown = MergeTags::unknownTags($value)) {
                $errors[$field] = 'Unknown merge tags: '.implode(', ', array_map(fn ($tag) => '{{ '.$tag.' }}', $unknown)).'.';
            }
        }

        $result = $sanitizer->sanitize($source);

        if (! $result->isValid()) {
            $errors['source_html'] = $result->errors;
        }

        if ($errors !== []) {
            // Keep the uploaded HTML in the textarea so it can be fixed in place.
            $request->merge(['source_html' => $source]);

            throw ValidationException::withMessages($errors);
        }

        return [[
            'name' => $validated['name'],
            'subject' => $validated['subject'] ?? null,
            'preheader' => $validated['preheader'] ?? null,
            'source_html' => $source,
            'html' => $result->html,
        ], $result->warnings];
    }
}
