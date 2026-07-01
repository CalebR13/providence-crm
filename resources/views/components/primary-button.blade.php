<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center rounded-lg border border-transparent bg-cyan-700 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white shadow-sm shadow-cyan-950/20 transition ease-in-out duration-150 hover:bg-cyan-600 focus:bg-cyan-600 focus:outline-none focus:ring-2 focus:ring-cyan-400 focus:ring-offset-2 active:bg-cyan-800']) }}>
    {{ $slot }}
</button>
