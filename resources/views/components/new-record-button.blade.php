@props([
    'href',
    'type' => 'person',
    'label' => null,
    'variant' => 'primary',
    'drawerHref' => null,
    'drawerKey' => null,
])

@php
    $label ??= match ($type) {
        'recruit' => 'New Recruit',
        'church' => 'New Church',
        'activity' => 'New Activity',
        'academic' => 'New Student',
        'ministry' => 'New Ministry Leader',
        'guest-speaker' => 'New Guest Speaker',
        default => 'New Person',
    };

    $classes = match ($variant) {
        'dark-secondary' => 'crm-button-secondary gap-2 bg-white/10 text-white hover:bg-white/15',
        'link' => 'inline-flex items-center gap-1.5 text-sm font-semibold text-sky-700 transition hover:text-sky-900',
        default => 'crm-button-primary gap-2',
    };

    $drawerHref ??= match ($type) {
        'recruit' => route('recruiting.intake.drawer.create'),
        'church' => route('churches.drawer.create'),
        'activity' => route('activities.drawer.create'),
        default => route('people.drawer.create'),
    };

    $drawerKey ??= match ($type) {
        'recruit' => 'recruiting.intake.create',
        'church' => 'churches.create',
        'activity' => 'activities.create',
        default => 'people.create',
    };
@endphp

<a href="{{ $href }}" hx-get="{{ $drawerHref }}" hx-target="#record-drawer" hx-swap="innerHTML" data-record-drawer-link data-drawer-key="{{ $drawerKey }}" {{ $attributes->merge(['class' => $classes]) }}>
    @switch($type)
        @case('church')
            <x-lucide-church class="h-4 w-4" />
            @break

        @case('activity')
            <x-lucide-calendar-plus class="h-4 w-4" />
            @break

        @case('recruit')
            <x-lucide-user-plus class="h-4 w-4" />
            @break

        @default
            <x-lucide-user-plus class="h-4 w-4" />
    @endswitch

    <span>{{ $label }}</span>
</a>
