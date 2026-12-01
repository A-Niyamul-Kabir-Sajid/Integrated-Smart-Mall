@props(['title', 'subtitle' => null, 'eyebrow' => null])

<div {{ $attributes->merge(['class' => 'flex flex-wrap items-end justify-between gap-5']) }}>
    <div class="min-w-0">
        @if ($eyebrow)
            <p class="mb-2 text-sm font-medium text-slate-500">{{ $eyebrow }}</p>
        @endif
        <h1 class="text-3xl font-semibold tracking-tight text-slate-950 sm:text-4xl">{{ $title }}</h1>
        @if ($subtitle)
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600 sm:text-base">{{ $subtitle }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex flex-wrap items-center gap-3">{{ $actions }}</div>
    @endisset
</div>
