<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-3xl font-semibold text-white">Broadcasts</h2>
            <p class="mt-2 text-sm text-slate-300">Bulk email to people in Bridge.</p>
        </div>
    </x-slot>

    @php
        $previewUrl = route('broadcasts.preview', $broadcast);
    @endphp

    <div
        class="crm-shell space-y-4"
        x-data="{ recipientId: '', reviewOpen: false, confirmed: false, previewBase: @js($previewUrl), get previewSrc() { return this.recipientId ? this.previewBase + '?recipient=' + encodeURIComponent(this.recipientId) : this.previewBase } }"
        @keydown.escape.window="reviewOpen = false"
    >
        @include('broadcasts._tabs', ['active' => 'broadcasts'])

        <x-flash-message />

        @include('broadcasts._broadcast-errors')

        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <a href="{{ route('broadcasts.index') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-slate-600 hover:text-slate-950">
                <x-lucide-arrow-left class="h-4 w-4" />
                All broadcasts
            </a>
            <div class="flex flex-wrap items-center gap-2">
                <form method="POST" action="{{ route('broadcasts.destroy', $broadcast) }}" onsubmit="return confirm('Delete this draft? The captured audience is discarded.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="crm-button-secondary gap-2 text-rose-700 hover:border-rose-300 hover:text-rose-800">
                        <x-lucide-trash-2 class="h-4 w-4" />
                        Delete draft
                    </button>
                </form>
                <button type="button" class="crm-button-primary gap-2" @click="reviewOpen = true; confirmed = false">
                    <x-lucide-send class="h-4 w-4" />
                    Review &amp; send
                </button>
            </div>
        </div>

        <div class="grid gap-6 xl:grid-cols-2">
            <div class="min-w-0 space-y-6">
                {{-- Compose --}}
                <section class="crm-panel overflow-hidden">
                    <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-6 py-5">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Draft</p>
                            <h3 class="mt-2 truncate text-xl font-semibold text-slate-950">{{ $broadcast->name }}</h3>
                        </div>
                        @include('broadcasts._broadcast-status', ['broadcast' => $broadcast])
                    </div>

                    <form method="POST" action="{{ route('broadcasts.update', $broadcast) }}" class="space-y-5 px-6 py-5">
                        @csrf
                        @method('PATCH')

                        <div>
                            <x-input-label for="name" :value="'Broadcast name'" />
                            <input id="name" name="name" value="{{ old('name', $broadcast->name) }}" class="crm-input" required maxlength="255">
                            <p class="mt-2 text-xs text-slate-500">Only shown inside Bridge.</p>
                            <x-input-error :messages="$errors->get('name')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="email_template_id" :value="'Template'" />
                            @if ($templates->isEmpty())
                                <div class="mt-2 rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-4 py-4 text-sm text-slate-600">
                                    No templates yet.
                                    <a href="{{ route('broadcasts.templates.create') }}" class="font-semibold text-sky-700 hover:text-sky-800">Create a template</a>
                                    first, then come back to this draft.
                                </div>
                            @else
                                <select id="email_template_id" name="email_template_id" class="crm-select">
                                    <option value="">Choose a template…</option>
                                    @foreach ($templates as $template)
                                        <option value="{{ $template->id }}" @selected((string) old('email_template_id', $broadcast->email_template_id) === (string) $template->id)>
                                            {{ $template->name }}{{ $template->isArchived() ? ' (archived)' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                                <p class="mt-2 text-xs text-slate-500">
                                    Choosing a template fills a blank subject and preview text from it.
                                    <a href="{{ route('broadcasts.templates.index') }}" class="font-semibold text-sky-700 hover:text-sky-800">Manage templates</a>
                                </p>
                            @endif
                            <x-input-error :messages="$errors->get('email_template_id')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="subject" :value="'Subject'" />
                            <input id="subject" name="subject" value="{{ old('subject', $broadcast->subject) }}" class="crm-input" maxlength="255" placeholder="You're invited, @{{ first_name | default: &quot;friend&quot; }}">
                            <p class="mt-2 text-xs text-slate-500">Merge tags work here.</p>
                            <x-input-error :messages="$errors->get('subject')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="preheader" :value="'Preview text'" />
                            <input id="preheader" name="preheader" value="{{ old('preheader', $broadcast->preheader) }}" class="crm-input" maxlength="255" placeholder="The short line shown after the subject in the inbox">
                            <x-input-error :messages="$errors->get('preheader')" class="mt-2" />
                        </div>

                        @php
                            $currentTemplate = $broadcast->template;
                            $templateHasMessageArea = $currentTemplate && \App\Services\EmailBroadcasts\MergeTags::hasContentSlot((string) $currentTemplate->html);
                        @endphp
                        <div>
                            <x-input-label for="body_markdown" :value="'Message'" />
                            @if ($currentTemplate && ! $templateHasMessageArea)
                                <p class="mt-2 flex items-start gap-2 rounded-2xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                                    <x-lucide-triangle-alert class="mt-0.5 h-4 w-4 shrink-0" />
                                    <span>The “{{ $currentTemplate->name }}” template has no message area, so it is sent exactly as designed. Leave this blank, or choose a template that has a message area.</span>
                                </p>
                            @endif
                            <x-markdown-editor
                                id="body_markdown"
                                name="body_markdown"
                                :value="old('body_markdown', $broadcast->body_markdown)"
                                :rows="12"
                                :email="true"
                                :image-upload-url="route('broadcasts.images.store', $broadcast)"
                                placeholder="Write the message for this broadcast…"
                            />
                            <p class="mt-2 text-xs text-slate-500">
                                Goes in the template’s message area. Use the toolbar for headings, lists, links and pictures, and <strong>Merge tag</strong> to personalize it.
                            </p>
                            <x-input-error :messages="$errors->get('body_markdown')" class="mt-2" />
                        </div>

                        <div class="flex items-center justify-end gap-3">
                            <p class="text-xs text-slate-500">Save to update the preview.</p>
                            <button type="submit" class="crm-button-primary gap-2">
                                <x-lucide-check class="h-4 w-4" />
                                Save
                            </button>
                        </div>
                    </form>
                </section>

                @include('broadcasts._compose-sender', ['sender' => $sender])

                @include('broadcasts._compose-audience', ['broadcast' => $broadcast, 'summary' => $summary])

                @include('broadcasts.templates._merge-tags')
            </div>

            <div class="min-w-0 space-y-6">
                {{-- Preview and test --}}
                <section class="crm-panel overflow-hidden">
                    <div class="space-y-4 border-b border-slate-200 px-6 py-5">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-sky-600">Preview</p>
                                <p class="mt-1 text-xs text-slate-500">Scripts and remote content other than https images are blocked.</p>
                            </div>
                            <a :href="previewSrc" href="{{ $previewUrl }}" target="_blank" rel="noopener" class="crm-button-secondary shrink-0 gap-2">
                                <x-lucide-eye class="h-4 w-4" />
                                Open
                            </a>
                        </div>

                        <div>
                            <x-input-label for="preview_as" :value="'Preview as'" />
                            <select id="preview_as" x-model="recipientId" class="crm-select" @disabled($previewRecipients->isEmpty())>
                                <option value="">Sample values</option>
                                @foreach ($previewRecipients as $recipient)
                                    <option value="{{ $recipient->id }}">{{ $recipient->person?->full_name ?: 'Unknown person' }} — {{ $recipient->person?->email }}</option>
                                @endforeach
                            </select>
                            @if ($previewRecipients->isEmpty())
                                <p class="mt-2 text-xs text-slate-500">No eligible recipients to preview as.</p>
                            @else
                                <p class="mt-2 text-xs text-slate-500">The first {{ $previewRecipients->count() }} eligible recipients.</p>
                            @endif
                        </div>

                        <div class="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                            <div class="text-sm">
                                @if ($broadcast->test_sent_at && $testIsCurrent)
                                    <p class="flex items-center gap-2 font-semibold text-emerald-700">
                                        <x-lucide-circle-check class="h-4 w-4" />
                                        Last test sent {{ $broadcast->test_sent_at->diffForHumans() }} — matches current content
                                    </p>
                                @elseif ($broadcast->test_sent_at)
                                    <p class="flex items-center gap-2 font-semibold text-amber-700">
                                        <x-lucide-triangle-alert class="h-4 w-4" />
                                        Content changed since the last test — send a new test
                                    </p>
                                @else
                                    <p class="flex items-center gap-2 text-slate-600">
                                        <x-lucide-circle-help class="h-4 w-4" />
                                        No test sent yet
                                    </p>
                                @endif
                            </div>
                            <form method="POST" action="{{ route('broadcasts.test', $broadcast) }}">
                                @csrf
                                <input type="hidden" name="recipient_id" :value="recipientId">
                                <button type="submit" class="crm-button-secondary shrink-0 gap-2 bg-white">
                                    <x-lucide-flask-conical class="h-4 w-4" />
                                    Send test to {{ auth()->user()->email }}
                                </button>
                            </form>
                        </div>
                    </div>
                    <iframe
                        sandbox
                        src="{{ $previewUrl }}"
                        :src="previewSrc"
                        title="Preview of {{ $broadcast->name }}"
                        class="block h-[720px] w-full bg-white"
                        loading="lazy"
                    ></iframe>
                </section>
            </div>
        </div>

        @include('broadcasts._compose-review', [
            'broadcast' => $broadcast,
            'sender' => $sender,
            'summary' => $summary,
            'requirementErrors' => $requirementErrors,
        ])
    </div>
</x-app-layout>
