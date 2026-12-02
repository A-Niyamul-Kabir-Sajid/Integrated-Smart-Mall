@if ($inverse)
    <span class="grid size-9 shrink-0 place-items-center rounded-[10px] bg-saffron-400 text-[13px] font-bold text-saffron-900" aria-hidden="true">{{ $initials }}</span>
@else
    <span class="grid size-9 shrink-0 place-items-center rounded-[10px] bg-saffron-100 text-saffron-800" aria-hidden="true"><x-category-icon :slug="$shop?->category?->slug" class="size-[18px]" /></span>
@endif
<span class="min-w-0 flex-1">
    <span class="block truncate text-sm font-semibold">{{ $name }}</span>
    @if ($hint)
        <span @class(['block truncate text-xs', 'text-[#a7d8d1]' => $inverse, 'text-slate-500' => ! $inverse])>{{ $hint }}</span>
    @endif
</span>
