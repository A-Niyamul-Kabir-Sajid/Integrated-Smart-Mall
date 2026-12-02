@props(['sections', 'inverse' => false, 'label'])

{{-- The grouped side menu of the shop workspace and mall admin (sections from WorkspaceNavigation / AdminNavigation). --}}
<nav {{ $attributes->class('space-y-4') }} aria-label="{{ $label }}">
    @foreach ($sections as $section)
        <div>
            @if ($section['label'])
                <p @class(['mb-1 px-3 text-[11px] font-semibold uppercase tracking-[0.08em]', 'text-[#8fc9c1]' => $inverse, 'text-slate-500' => ! $inverse])>{{ $section['label'] }}</p>
            @endif
            <ul class="space-y-0.5">
                @foreach ($section['items'] as $item)
                    @php($current = request()->routeIs(...explode('|', $item['pattern'])))
                    <li>
                        <a href="{{ $item['url'] }}" @if ($current) aria-current="page" @endif @class([
                            'flex items-center gap-2.5 rounded-[10px] px-3 py-2 text-sm transition',
                            'bg-white/15 font-semibold text-white' => $inverse && $current,
                            'font-medium text-[#cdeae5] hover:bg-white/10 hover:text-white' => $inverse && ! $current,
                            'bg-brand-50 font-semibold text-brand-700' => ! $inverse && $current,
                            'font-medium text-slate-700 hover:bg-slate-100 hover:text-slate-950' => ! $inverse && ! $current,
                        ])>
                            <x-icon :name="$item['icon']" class="size-[18px] shrink-0" />
                            <span class="min-w-0 flex-1 truncate">{{ $item['label'] }}</span>
                            @if ($item['badge'] > 0)
                                <span @class(['rounded-full px-1.5 text-xs font-bold leading-5', 'bg-saffron-400 text-saffron-900' => $inverse, 'bg-amber-100 text-amber-800' => ! $inverse])>
                                    {{ $item['badge'] }}<span class="sr-only"> {{ __('waiting') }}</span>
                                </span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</nav>
