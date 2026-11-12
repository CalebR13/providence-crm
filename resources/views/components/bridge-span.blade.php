{{-- Decorative suspension bridge linking two clusters of nodes (people and churches). Motion is CSS/SMIL and disabled under prefers-reduced-motion. --}}
@php
    $id = 'bridge-'.\Illuminate\Support\Str::random(6);
    $cables = [[164, 204], [198, 176], [232, 156], [266, 144], [300, 140], [334, 144], [368, 156], [402, 176], [436, 204]];
    $left = [[64, 214, 3.5], [96, 262, 2.5], [44, 284, 2], [118, 300, 3], [80, 330, 2]];
    $right = [[504, 210, 3.5], [538, 254, 2.5], [480, 288, 3], [556, 300, 2], [522, 334, 2]];
@endphp

<svg {{ $attributes->merge(['class' => 'bridge-span']) }} viewBox="0 110 600 250" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
    <defs>
        <linearGradient id="{{ $id }}-arc" x1="100" y1="0" x2="500" y2="0" gradientUnits="userSpaceOnUse">
            <stop offset="0" stop-color="#53c6f2" />
            <stop offset=".55" stop-color="#4693cd" />
            <stop offset="1" stop-color="#3a68ad" />
        </linearGradient>
        <linearGradient id="{{ $id }}-cable" x1="0" y1="140" x2="0" y2="240" gradientUnits="userSpaceOnUse">
            <stop offset="0" stop-color="#53c6f2" stop-opacity=".45" />
            <stop offset="1" stop-color="#53c6f2" stop-opacity="0" />
        </linearGradient>
        <linearGradient id="{{ $id }}-water" x1="0" y1="240" x2="0" y2="380" gradientUnits="userSpaceOnUse">
            <stop offset="0" stop-color="#53c6f2" stop-opacity=".12" />
            <stop offset="1" stop-color="#53c6f2" stop-opacity="0" />
        </linearGradient>
        <radialGradient id="{{ $id }}-glow">
            <stop offset="0" stop-color="#53c6f2" stop-opacity=".55" />
            <stop offset="1" stop-color="#53c6f2" stop-opacity="0" />
        </radialGradient>
        <path id="{{ $id }}-path" d="M80 240 L130 240 Q300 40 470 240 L520 240" />
        <path id="{{ $id }}-path-back" d="M520 240 L470 240 Q300 40 130 240 L80 240" />
    </defs>

    {{-- Reflection below the deck --}}
    <path d="M130 240 Q300 440 470 240" stroke="url(#{{ $id }}-water)" stroke-width="1" />

    {{-- Hangers --}}
    @foreach ($cables as $i => [$x, $y])
        <line class="bridge-draw" pathLength="1" style="animation-delay: {{ 900 + $i * 70 }}ms" x1="{{ $x }}" y1="{{ $y }}" x2="{{ $x }}" y2="240" stroke="url(#{{ $id }}-cable)" stroke-width="1" />
    @endforeach

    {{-- Deck and main arc --}}
    <line class="bridge-draw" pathLength="1" x1="70" y1="240" x2="530" y2="240" stroke="#94a3b8" stroke-opacity=".28" stroke-width="1" />
    <path class="bridge-draw" pathLength="1" style="animation-delay: 250ms" d="M130 240 Q300 40 470 240" stroke="url(#{{ $id }}-arc)" stroke-width="1.75" stroke-linecap="round" />

    {{-- Towers --}}
    <line class="bridge-draw" pathLength="1" style="animation-delay: 150ms" x1="130" y1="252" x2="130" y2="224" stroke="#53c6f2" stroke-opacity=".6" stroke-width="1.5" stroke-linecap="round" />
    <line class="bridge-draw" pathLength="1" style="animation-delay: 150ms" x1="470" y1="252" x2="470" y2="224" stroke="#3a68ad" stroke-opacity=".8" stroke-width="1.5" stroke-linecap="round" />

    {{-- Node clusters with faint ties back to each anchor --}}
    @foreach ([[$left, 130, '#53c6f2'], [$right, 470, '#4693cd']] as [$nodes, $anchor, $color])
        @foreach ($nodes as $i => [$x, $y, $r])
            <line x1="{{ $x }}" y1="{{ $y }}" x2="{{ $anchor }}" y2="240" stroke="{{ $color }}" stroke-opacity=".14" stroke-width="1" />
            <circle class="bridge-node" style="animation-delay: {{ $i * 900 }}ms" cx="{{ $x }}" cy="{{ $y }}" r="{{ $r * 3.5 }}" fill="url(#{{ $id }}-glow)" />
            <circle cx="{{ $x }}" cy="{{ $y }}" r="{{ $r }}" fill="{{ $color }}" fill-opacity=".9" />
        @endforeach
    @endforeach

    {{-- Anchors --}}
    <circle cx="130" cy="240" r="3" fill="#020617" stroke="#53c6f2" stroke-width="1.5" />
    <circle cx="470" cy="240" r="3" fill="#020617" stroke="#4693cd" stroke-width="1.5" />

    {{-- Travelling pulses --}}
    <g class="bridge-pulse">
        <circle r="10" fill="url(#{{ $id }}-glow)">
            <animateMotion dur="7s" begin="0s" repeatCount="indefinite" calcMode="spline" keyTimes="0;1" keySplines=".45 0 .55 1"><mpath href="#{{ $id }}-path" /></animateMotion>
        </circle>
        <circle r="1.75" fill="#e0f7ff">
            <animateMotion dur="7s" begin="0s" repeatCount="indefinite" calcMode="spline" keyTimes="0;1" keySplines=".45 0 .55 1"><mpath href="#{{ $id }}-path" /></animateMotion>
        </circle>
        <circle r="8" fill="url(#{{ $id }}-glow)" opacity=".7">
            <animateMotion dur="9s" begin="-4s" repeatCount="indefinite" calcMode="spline" keyTimes="0;1" keySplines=".45 0 .55 1"><mpath href="#{{ $id }}-path-back" /></animateMotion>
        </circle>
        <circle r="1.25" fill="#bae6fd" opacity=".8">
            <animateMotion dur="9s" begin="-4s" repeatCount="indefinite" calcMode="spline" keyTimes="0;1" keySplines=".45 0 .55 1"><mpath href="#{{ $id }}-path-back" /></animateMotion>
        </circle>
    </g>
</svg>
