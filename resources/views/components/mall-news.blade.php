@props(['mall'])

@inject('announcementService', 'App\Modules\MallOwnerAdmin\Services\AnnouncementService')
@php($news = $announcementService->publicFor($mall, 3))

<section class="flex flex-col gap-5" aria-labelledby="news-heading" data-integration="announcements">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <h2 id="news-heading" class="text-2xl font-semibold leading-8 tracking-[-0.015em]">{{ __('News & events') }}</h2>
        <a href="{{ route('announcements.index', $mall->slug) }}" class="text-[15px] font-semibold text-brand-600 hover:text-brand-700">{{ __('All news & events') }}</a>
    </div>
    @if ($news['events']->isEmpty() && $news['notices']->isEmpty())
        <p class="rounded-[18px] border border-dashed border-slate-300 bg-white p-6 text-sm text-slate-600">{{ __('Nothing to announce right now.') }}</p>
    @else
        <ul class="grid gap-4 [grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr))]">
            @foreach ($news['events'] as $event)
                @php($starts = $event->starts_at->timezone($mall->timezone))
                <li class="flex gap-4 rounded-[18px] border border-slate-200 bg-white p-[18px]">
                    <time datetime="{{ $event->starts_at->toIso8601String() }}" class="flex w-16 shrink-0 flex-col items-center justify-center rounded-[14px] bg-saffron-100 py-2 text-saffron-800"><span class="text-xs font-semibold uppercase">{{ $starts->translatedFormat('M') }}</span><span class="text-[22px] font-bold leading-7">{{ $starts->format('d') }}</span></time>
                    <span class="flex min-w-0 flex-col gap-1">
                        <span class="text-xs font-semibold uppercase tracking-[0.06em] text-saffron-800">{{ __('Event') }}</span>
                        <span class="text-base font-semibold">{{ $event->title }}</span>
                        <span class="text-[13px] text-muted">{{ collect([$event->location_note, $starts->format('H:i')])->filter()->implode(' · ') }}</span>
                    </span>
                </li>
            @endforeach
            @foreach ($news['notices'] as $notice)
                <li class="flex gap-4 rounded-[18px] border border-slate-200 bg-white p-[18px]">
                    <span class="grid w-16 shrink-0 place-items-center rounded-[14px] bg-blue-50 text-blue-700"><x-icon name="megaphone" class="size-6" /></span>
                    <span class="flex min-w-0 flex-col gap-1">
                        <span class="text-xs font-semibold uppercase tracking-[0.06em] text-blue-700">{{ __('Notice') }}</span>
                        <span class="text-base font-semibold">{{ $notice->title }}</span>
                        <span class="text-[13px] text-muted">{{ __('Posted :date', ['date' => $notice->published_at->timezone($mall->timezone)->translatedFormat('d M')]) }}</span>
                        <span class="line-clamp-2 text-sm text-slate-600">{{ $notice->body }}</span>
                    </span>
                </li>
            @endforeach
        </ul>
    @endif
</section>
