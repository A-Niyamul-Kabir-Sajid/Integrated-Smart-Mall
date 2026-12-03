@props(['active' => false])

<a {{ $attributes->class([
    'rounded-[10px] px-3 py-2',
    'bg-brand-50 font-semibold text-brand-700' => $active,
    'font-medium text-slate-700 hover:bg-slate-100 hover:text-ink' => ! $active,
]) }} @if ($active) aria-current="page" @endif>
    {{ $slot }}
</a>
