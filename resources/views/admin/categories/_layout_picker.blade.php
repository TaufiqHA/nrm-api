@php
    $layoutOptions = \App\Models\Category::layoutLabels();
    $selectedLayout = old('menu_layout', $selected ?? \App\Models\Category::LAYOUT_VIDEO_LIRIK);
@endphp

<div>
    <span class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-2">Layout Menu</span>
    <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
        @foreach ($layoutOptions as $value => $label)
            <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-800 bg-slate-950 px-3 py-2.5 text-xs text-slate-300 transition-colors has-[:checked]:border-blue-500 has-[:checked]:bg-blue-600/20 has-[:checked]:text-blue-300">
                <input type="radio"
                       name="menu_layout"
                       value="{{ $value }}"
                       data-layout-option
                       class="mt-0.5 border-slate-700 bg-slate-950 text-blue-600 focus:ring-blue-500"
                       @checked($selectedLayout === $value)>
                <span class="font-medium">{{ $label }}</span>
            </label>
        @endforeach
    </div>
    @error('menu_layout')
        <p class="mt-1 text-xs text-rose-400">{{ $message }}</p>
    @enderror
</div>
