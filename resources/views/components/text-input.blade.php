@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'border-gray-300 text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm']) }}>
