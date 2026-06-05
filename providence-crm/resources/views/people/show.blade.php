<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h2 class="text-3xl font-semibold text-white">{{ $person->full_name }}</h2>
                <p class="mt-2 text-sm text-slate-300">
                    {{ collect($person->roles)->join(', ') ?: 'No roles assigned' }}
                    @if ($person->recruiting_status)
                        · {{ str($person->recruiting_status)->replace('_', ' ')->title() }}
                    @endif
                </p>
            </div>
            <div class="flex gap-3">
                <a href="{{ route('people.edit', $person) }}" class="crm-button-secondary bg-white/10 text-white hover:bg-white/15">Edit</a>
                <form method="POST" action="{{ route('people.destroy', $person) }}" onsubmit="return confirm('Delete this person?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="crm-button-secondary bg-white/10 text-white hover:bg-red-500/80">Delete</button>
                </form>
            </div>
        </div>
    </x-slot>

    <div class="crm-shell">
        <div class="crm-panel p-6 sm:p-8">
            <x-flash-message />

            <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                <div>
                    <p class="crm-muted">Relationship status</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ str($person->relationship_status)->replace('_', ' ')->title() }}</p>
                </div>
                <div>
                    <p class="crm-muted">Completion status</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $person->completion_status ? str($person->completion_status)->replace('_', ' ')->title() : 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Church connection</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $person->church?->name ?? 'Unassigned' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Providence grad year</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $person->pbc_grad_year ?: 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Campus visit</p>
                    <p class="mt-2 text-lg font-semibold text-slate-950">{{ $person->campus_visit ? 'Yes' : 'No' }}</p>
                </div>
            </div>

            <div class="mt-8 grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                <div>
                    <p class="crm-muted">Email</p>
                    <p class="mt-2 text-slate-700">{{ $person->email ?: 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Phone</p>
                    <p class="mt-2 text-slate-700">{{ $person->phone ?: 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Birthday</p>
                    <p class="mt-2 text-slate-700">{{ $person->birthday?->format('M j, Y') ?: 'N/A' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Nationality</p>
                    <p class="mt-2 text-slate-700">{{ $person->nationality ?: 'N/A' }}</p>
                </div>
            </div>

            <div class="mt-8 grid gap-6 lg:grid-cols-2">
                <div>
                    <p class="crm-muted">Title / Spouse</p>
                    <p class="mt-2 whitespace-pre-line text-slate-700">{{ $person->title ?: 'No title' }}{{ $person->spouse_name ? "\nSpouse: {$person->spouse_name}" : '' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Lead information</p>
                    <p class="mt-2 whitespace-pre-line text-slate-700">{{ $person->lead_type ?: 'Lead type not set' }}{{ $person->lead_source ? "\nSource: {$person->lead_source}" : '' }}</p>
                </div>
            </div>

            <div class="mt-8 grid gap-6 lg:grid-cols-2">
                <div>
                    <p class="crm-muted">Location / address</p>
                    <p class="mt-2 whitespace-pre-line text-slate-700">{{ $person->location ?: 'N/A' }}{{ $person->personal_address ? "\n{$person->personal_address}" : '' }}</p>
                </div>
                <div>
                    <p class="crm-muted">Bio / notes</p>
                    <p class="mt-2 whitespace-pre-line text-slate-700">{{ $person->bio ?: 'No bio yet.' }}{{ $person->notes ? "\n\n{$person->notes}" : '' }}</p>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
