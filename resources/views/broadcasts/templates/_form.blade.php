{{-- Expects: $template (EmailTemplate), $action (URL), $method ('POST' | 'PATCH'), $submitLabel --}}
<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="space-y-5 px-6 py-5">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div>
        <x-input-label for="name" :value="'Template name'" />
        <input id="name" name="name" value="{{ old('name', $template->name) }}" class="crm-input" required maxlength="255" placeholder="Fall open house invitation">
        <p class="mt-2 text-xs text-slate-500">Only shown inside Bridge.</p>
        <x-input-error :messages="$errors->get('name')" class="mt-2" />
    </div>

    <div class="grid gap-5 md:grid-cols-2">
        <div>
            <x-input-label for="subject" :value="'Default subject'" />
            <input id="subject" name="subject" value="{{ old('subject', $template->subject) }}" class="crm-input" maxlength="255" placeholder="You're invited, @{{ first_name | default: &quot;friend&quot; }}">
            <p class="mt-2 text-xs text-slate-500">Can be changed on each broadcast. Merge tags work here.</p>
            <x-input-error :messages="$errors->get('subject')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="preheader" :value="'Default preheader'" />
            <input id="preheader" name="preheader" value="{{ old('preheader', $template->preheader) }}" class="crm-input" maxlength="255" placeholder="The short preview line shown after the subject">
            <p class="mt-2 text-xs text-slate-500">Hidden preview text shown in the inbox list.</p>
            <x-input-error :messages="$errors->get('preheader')" class="mt-2" />
        </div>
    </div>

    <div>
        <x-input-label for="source_html" :value="'Template HTML'" />
        <textarea id="source_html" name="source_html" rows="18" spellcheck="false" class="crm-textarea font-mono text-xs leading-5" placeholder="<!DOCTYPE html>&#10;<html>&#10;  ...&#10;</html>">{{ old('source_html', $template->source_html) }}</textarea>
        <x-input-error :messages="$errors->get('source_html')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="html_file" :value="'Or upload an .html file'" />
        <input id="html_file" name="html_file" type="file" accept=".html,.htm,text/html" class="mt-2 block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-slate-700 hover:file:bg-slate-200">
        <p class="mt-2 text-xs text-slate-500">An uploaded file replaces the HTML above. Up to 512 KB. Scripts, forms and embedded frames are removed and CSS is inlined when saved.</p>
        <x-input-error :messages="$errors->get('html_file')" class="mt-2" />
    </div>

    <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-5">
        <a href="{{ route('broadcasts.templates.index') }}" class="crm-button-secondary">Cancel</a>
        <button type="submit" class="crm-button-primary">{{ $submitLabel }}</button>
    </div>
</form>
