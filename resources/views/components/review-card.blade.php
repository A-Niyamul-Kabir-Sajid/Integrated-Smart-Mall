@props(['review', 'shopName' => null, 'timezone' => 'Asia/Dhaka'])

@php
    $authorName = $review->author?->display_name ?? __('Customer');
    $initials = str($authorName)->explode(' ')->filter()->take(2)->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('') ?: 'C';
@endphp

<article {{ $attributes->class(['rounded-2xl border border-slate-200/80 bg-white p-5']) }} aria-label="{{ __('Review by :name', ['name' => $review->author?->display_name ?? __('a customer')]) }}">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="flex items-center gap-3">
            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-100 text-xs font-semibold text-slate-700" aria-hidden="true">{{ $initials }}</span>
            <div class="min-w-0">
                <p class="text-sm font-semibold text-ink">{{ $authorName }}</p>
                <div class="mt-0.5 flex flex-wrap items-center gap-2">
                    <x-rating-stars :rating="$review->rating" class="text-sm" />
                    @if ($review->isVerified())
                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700">{{ __('Verified purchase') }}</span>
                    @endif
                </div>
            </div>
        </div>
        <time datetime="{{ $review->created_at->toIso8601String() }}" class="text-xs tabular-nums text-muted">{{ $review->created_at->timezone($timezone)->format('d M Y') }}</time>
    </div>

    @if ($review->title)
        <h3 class="mt-3 text-[15px] font-semibold text-ink">{{ $review->title }}</h3>
    @endif
    <p class="mt-1.5 whitespace-pre-line text-sm leading-6 text-slate-600">{{ $review->body }}</p>

    @foreach ($review->replies as $reply)
        <div class="mt-4 rounded-xl border border-slate-100 bg-surface px-4 py-3 text-sm">
            <p class="text-xs font-semibold text-ink">{{ __('Reply from :shop', ['shop' => $shopName ?? __('the shop')]) }}</p>
            <p class="mt-1 whitespace-pre-line text-sm leading-6 text-slate-600">{{ $reply->body }}</p>
        </div>
    @endforeach

    {{ $slot }}
</article>
