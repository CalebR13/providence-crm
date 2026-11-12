<?php

namespace App\Http\Controllers;

use App\Models\EmailBroadcast;
use App\Models\EmailBroadcastRecipient;
use App\Models\EmailTemplate;
use App\Models\SegmentScope;
use App\Services\EmailBroadcasts\BroadcastDispatcher;
use App\Services\EmailBroadcasts\BroadcastEligibility;
use App\Services\EmailBroadcasts\BroadcastImageStore;
use App\Services\EmailBroadcasts\BroadcastProgress;
use App\Services\EmailBroadcasts\MergeTags;
use App\Services\EmailBroadcasts\SenderIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

/**
 * Broadcast history, the compose page, previews and the send lifecycle.
 * Sending itself is delegated to BroadcastDispatcher. Users see their own
 * broadcasts, or everyone's with broadcasts.view_all.
 */
class EmailBroadcastController extends Controller
{
    private const PREVIEW_HEADERS = [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Content-Security-Policy' => "default-src 'none'; img-src https: data:; style-src 'unsafe-inline'",
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Cache-Control' => 'no-store, private',
    ];

    public function index(Request $request): View
    {
        $user = $request->user();

        $broadcasts = EmailBroadcast::query()
            ->visibleToUser($user)
            ->with(['creator:id,name', 'template:id,name'])
            ->latest()
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('broadcasts.index', [
            'broadcasts' => $broadcasts,
            'canViewRecruiting' => $user->canViewSegment(SegmentScope::RECRUITING),
        ]);
    }

    public function show(Request $request, EmailBroadcast $broadcast): View|RedirectResponse
    {
        $this->authorizeBroadcast($request, $broadcast);

        if ($broadcast->isDraft()) {
            return redirect()->route('broadcasts.edit', $broadcast);
        }

        $broadcast = $this->refreshIfSending($broadcast);
        $broadcast->load(['creator:id,name', 'sender:id,name', 'template:id,name']);

        return view('broadcasts.show', [
            'broadcast' => $broadcast,
            ...$this->progressData($broadcast),
        ]);
    }

    public function progress(Request $request, EmailBroadcast $broadcast): View
    {
        $this->authorizeBroadcast($request, $broadcast);
        $broadcast = $this->refreshIfSending($broadcast);

        return view('broadcasts._broadcast-progress', [
            'broadcast' => $broadcast,
            ...$this->progressData($broadcast),
        ]);
    }

    public function edit(Request $request, EmailBroadcast $broadcast, BroadcastEligibility $eligibility, BroadcastDispatcher $dispatcher): View|RedirectResponse
    {
        $this->authorizeBroadcast($request, $broadcast);

        if (! $broadcast->isDraft()) {
            return redirect()->route('broadcasts.show', $broadcast);
        }

        $user = $request->user();
        $broadcast->load(['template', 'creator:id,name']);

        $templates = EmailTemplate::query()
            ->active()
            ->when($broadcast->email_template_id, fn ($query) => $query->orWhere('id', $broadcast->email_template_id))
            ->orderBy('name')
            ->get(['id', 'name', 'subject', 'preheader', 'archived_at']);

        $testIsCurrent = $broadcast->test_sent_at !== null
            && $broadcast->test_content_hash !== null
            && hash_equals($dispatcher->contentHash($broadcast), (string) $broadcast->test_content_hash);

        return view('broadcasts.edit', [
            'broadcast' => $broadcast,
            'templates' => $templates,
            'sender' => SenderIdentity::for($user),
            'summary' => $eligibility->summarize($broadcast),
            'previewRecipients' => $eligibility->eligibleRecipients($broadcast, 25),
            'testIsCurrent' => $testIsCurrent,
            'requirementErrors' => $dispatcher->sendRequirementErrors($broadcast),
        ]);
    }

    public function update(Request $request, EmailBroadcast $broadcast): RedirectResponse
    {
        $this->authorizeBroadcast($request, $broadcast);

        if (! $broadcast->isDraft()) {
            return redirect()
                ->route('broadcasts.show', $broadcast)
                ->withErrors(['broadcast' => 'Only draft broadcasts can be edited.']);
        }

        $currentTemplateId = $broadcast->email_template_id;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email_template_id' => [
                'nullable',
                'integer',
                Rule::exists('email_templates', 'id')->where(function ($query) use ($currentTemplateId) {
                    $query->whereNull('archived_at');

                    if ($currentTemplateId) {
                        $query->orWhere('id', $currentTemplateId);
                    }
                }),
            ],
            'subject' => ['nullable', 'string', 'max:255'],
            'preheader' => ['nullable', 'string', 'max:255'],
            'body_markdown' => ['nullable', 'string', 'max:100000'],
        ], [
            'email_template_id.exists' => 'Choose an active template.',
        ]);

        $validated['body_markdown'] = MergeTags::unescapeMarkdown(
            trim(str_replace(["\r\n", "\r"], "\n", (string) ($validated['body_markdown'] ?? ''))),
        );
        $errors = [];

        foreach (['subject', 'preheader', 'body_markdown'] as $field) {
            $value = (string) ($validated[$field] ?? '');
            $messages = [];

            if ($unknown = MergeTags::unknownTags($value)) {
                $messages[] = 'Unknown merge tags: '.implode(', ', array_map(fn ($tag) => '{{ '.$tag.' }}', $unknown)).'.';
            }

            if ($malformed = MergeTags::malformedTags($value)) {
                $messages[] = 'Check the merge tag syntax: '.implode(', ', $malformed).'.';
            }

            if ($messages !== []) {
                $errors[$field] = $messages;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $templateId = isset($validated['email_template_id']) ? (int) $validated['email_template_id'] : null;
        $subject = trim((string) ($validated['subject'] ?? ''));
        $preheader = trim((string) ($validated['preheader'] ?? ''));
        $body = $validated['body_markdown'];

        if ($templateId !== null && $templateId !== (int) $currentTemplateId) {
            $template = EmailTemplate::query()->find($templateId);

            if ($subject === '') {
                $subject = trim((string) $template?->subject);
            }

            if ($preheader === '') {
                $preheader = trim((string) $template?->preheader);
            }
        }

        $broadcast->update([
            'name' => $validated['name'],
            'email_template_id' => $templateId,
            'subject' => $subject !== '' ? $subject : null,
            'preheader' => $preheader !== '' ? $preheader : null,
            'body_markdown' => $body !== '' ? $body : null,
        ]);

        return redirect()
            ->route('broadcasts.edit', $broadcast)
            ->with('status', 'Broadcast saved.');
    }

    /**
     * Upload a picture for the draft's message. Returns its public URL for
     * the editor to insert.
     */
    public function uploadImage(Request $request, EmailBroadcast $broadcast, BroadcastImageStore $images): JsonResponse
    {
        $this->authorizeBroadcast($request, $broadcast);

        if (! $broadcast->isDraft()) {
            return response()->json(['message' => 'Only draft broadcasts can be edited.'], 422);
        }

        // This app renders validation errors as JSON only under api/*, so
        // answer the editor's fetch with JSON here.
        $validator = Validator::make($request->all(), [
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,gif,webp', 'max:'.(int) config('email_broadcasts.images.max_upload_kb')],
        ], [
            'image.required' => 'Choose a picture to upload.',
            'image.mimes' => 'Upload a JPEG, PNG, GIF or WebP picture.',
            'image.max' => 'That picture is too big. Use one under :max KB.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first('image'),
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        try {
            $image = $images->store($request->file('image'));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => "The picture couldn't be uploaded. Try again."], 500);
        }

        return response()->json($image);
    }

    public function destroy(Request $request, EmailBroadcast $broadcast): RedirectResponse
    {
        $this->authorizeBroadcast($request, $broadcast);

        if (! $broadcast->isDraft()) {
            return redirect()
                ->route('broadcasts.show', $broadcast)
                ->withErrors(['broadcast' => 'Only draft broadcasts can be deleted.']);
        }

        $broadcast->delete();

        return redirect()
            ->route('broadcasts.index')
            ->with('status', 'Draft deleted.');
    }

    /**
     * The rendered email, loaded in a sandboxed iframe and locked down with a
     * CSP so nothing in it can run or load remotely except https images.
     */
    public function preview(Request $request, EmailBroadcast $broadcast, BroadcastDispatcher $dispatcher): Response
    {
        $this->authorizeBroadcast($request, $broadcast);

        $recipient = $request->filled('recipient')
            ? $this->recipientOf($broadcast, $request->query('recipient'))
            : null;

        return response(
            $dispatcher->renderFor($broadcast, $recipient, $request->user())->html,
            200,
            self::PREVIEW_HEADERS,
        );
    }

    public function recipients(Request $request, EmailBroadcast $broadcast, BroadcastEligibility $eligibility): View
    {
        $this->authorizeBroadcast($request, $broadcast);

        $status = $request->string('status')->toString();
        $reason = $request->string('reason')->toString();
        $unknown = $request->boolean('unknown');
        $decisions = null;

        if ($broadcast->isDraft()) {
            // Draft rows are all pending; show the reason they would be skipped today.
            $decisions = $eligibility->evaluate($broadcast)['decisions'];

            $ids = collect($decisions)
                ->filter(fn (array $decision) => match (true) {
                    $reason === 'eligible' => $decision['skip_reason'] === null,
                    $reason !== '' => $decision['skip_reason'] === $reason,
                    default => true,
                })
                ->keys()
                ->all();

            $page = Paginator::resolveCurrentPage();
            $pageIds = array_slice($ids, ($page - 1) * 50, 50);
            $rows = EmailBroadcastRecipient::query()
                ->whereKey($pageIds)
                ->with('person:id,first_name,last_name,email')
                ->get()
                ->keyBy('id');

            $recipients = new LengthAwarePaginator(
                collect($pageIds)->map(fn (int $id) => $rows->get($id))->filter()->values(),
                count($ids),
                50,
                $page,
                ['path' => Paginator::resolveCurrentPath(), 'query' => $request->query()],
            );
        } else {
            $recipients = $broadcast->recipients()
                ->with('person:id,first_name,last_name,email')
                ->when($unknown, fn ($query) => $query->staleSending())
                ->when(! $unknown && array_key_exists($status, EmailBroadcastRecipient::STATUS_LABELS), fn ($query) => $query->where('status', $status))
                ->when($reason !== '', fn ($query) => $query->where('skip_reason', $reason))
                ->orderBy('person_id')
                ->orderBy('id')
                ->paginate(50)
                ->withQueryString();
        }

        return view('broadcasts.recipients', [
            'broadcast' => $broadcast,
            'recipients' => $recipients,
            'decisions' => $decisions,
            'filters' => ['status' => $status, 'reason' => $reason, 'unknown' => $unknown],
        ]);
    }

    public function sendTest(Request $request, EmailBroadcast $broadcast, BroadcastDispatcher $dispatcher): RedirectResponse
    {
        $this->authorizeBroadcast($request, $broadcast);

        $previewAs = $request->filled('recipient_id')
            ? $this->recipientOf($broadcast, $request->input('recipient_id'))
            : null;
        $user = $request->user();

        try {
            $dispatcher->sendTest($broadcast, $user, $previewAs);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['test' => "Couldn't send the test: ".$exception->getMessage()]);
        }

        return back()->with('status', 'Test sent to '.$user->email.'.');
    }

    public function send(Request $request, EmailBroadcast $broadcast, BroadcastDispatcher $dispatcher): RedirectResponse
    {
        $this->authorizeBroadcast($request, $broadcast);

        try {
            $dispatcher->queue($broadcast, $request->user());
        } catch (ValidationException $exception) {
            return redirect()
                ->route('broadcasts.edit', $broadcast)
                ->withErrors($exception->errors());
        }

        $broadcast->refresh();

        return redirect()
            ->route('broadcasts.show', $broadcast)
            ->with('status', 'Sending to '.trans_choice(':count person|:count people', $broadcast->eligible_count).'.');
    }

    public function cancel(Request $request, EmailBroadcast $broadcast, BroadcastDispatcher $dispatcher): RedirectResponse
    {
        $this->authorizeBroadcast($request, $broadcast);

        try {
            $skipped = $dispatcher->cancel($broadcast, $request->user());
        } catch (ValidationException $exception) {
            return redirect()->route('broadcasts.show', $broadcast)->withErrors($exception->errors());
        }

        return redirect()
            ->route('broadcasts.show', $broadcast)
            ->with('status', 'Broadcast cancelled. '.trans_choice(':count pending recipient was|:count pending recipients were', $skipped).' skipped.');
    }

    public function retryFailed(Request $request, EmailBroadcast $broadcast, BroadcastDispatcher $dispatcher): RedirectResponse
    {
        $this->authorizeBroadcast($request, $broadcast);

        try {
            $requeued = $dispatcher->retryFailed($broadcast, $request->user());
        } catch (ValidationException $exception) {
            return redirect()->route('broadcasts.show', $broadcast)->withErrors($exception->errors());
        }

        return redirect()
            ->route('broadcasts.show', $broadcast)
            ->with('status', 'Retrying '.trans_choice(':count failed recipient|:count failed recipients', $requeued).'.');
    }

    private function authorizeBroadcast(Request $request, EmailBroadcast $broadcast): void
    {
        abort_unless($broadcast->isVisibleTo($request->user()), 403);
    }

    /**
     * Counters are otherwise refreshed only when a chunk job finishes, so a
     * broadcast whose last worker died mid-chunk would stay "sending" forever.
     * Viewing it recomputes the counters and completes it once only stale
     * (unknown) rows remain.
     */
    private function refreshIfSending(EmailBroadcast $broadcast): EmailBroadcast
    {
        return $broadcast->isSending()
            ? app(BroadcastProgress::class)->refresh($broadcast)
            : $broadcast;
    }

    private function recipientOf(EmailBroadcast $broadcast, mixed $id): EmailBroadcastRecipient
    {
        abort_unless(is_scalar($id) && ctype_digit((string) $id), 404);

        return $broadcast->recipients()->whereKey((int) $id)->with('person')->firstOrFail();
    }

    /**
     * @return array{skippedByReason: array<string, int>, unknownCount: int}
     */
    private function progressData(EmailBroadcast $broadcast): array
    {
        $skippedByReason = $broadcast->recipients()
            ->where('status', EmailBroadcastRecipient::STATUS_SKIPPED)
            ->whereNotNull('skip_reason')
            ->selectRaw('skip_reason, count(*) as aggregate')
            ->groupBy('skip_reason')
            ->pluck('aggregate', 'skip_reason')
            ->map(fn ($count) => (int) $count)
            ->sortDesc()
            ->all();

        return [
            'skippedByReason' => $skippedByReason,
            'unknownCount' => $broadcast->recipients()->staleSending()->count(),
        ];
    }
}
