@props(['mall'])

@inject('announcementService', 'App\Modules\MallOwnerAdmin\Services\AnnouncementService')
@php($news = $announcementService->publicFor($mall, 3))

<section class="mx-auto max-w-7xl px-0" aria-labelledby="news-heading" data-integration="announcements">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div><p class="text-sm font-semibold uppercase tracking-wider text-brand-600">{{ __('Latest') }}</p><h2 id="news-heading" class="mt-1 text-2xl font-semibold tracking-tight">{{ __('News & events') }}</h2></div>
        <a href="{{ route('announcements.index', $mall->slug) }}" class="font-semibold text-brand-700 hover:text-brand-900">{{ __('All news & events') }} <span aria-hidden="true">→</span></a>
    </div>
    @if ($news['events']->isEmpty() && $news['notices']->isEmpty())
        <p class="mt-5 rounded-2xl border border-dashed border-slate-300 bg-white p-6 text-sm text-slate-600">{{ __('Nothing to announce right now.') }}</p>
    @else
        <ul class="mt-6 grid gap-3 md:grid-cols-3">
            @foreach ($news['events'] as $event)
                <li class="rounded-2xl border border-saffron-400/40 bg-saffron-100 p-5"><p class="text-xs font-semibold uppercase tracking-wider text-saffron-800">{{ __('Event') }} · <time datetime="{{ $event->starts_at->toIso8601String() }}">{{ $event->starts_at->timezone($mall->timezone)->format('D d M, H:i') }}</time></p><p class="mt-3 font-semibold">{{ $event->title }}</p>@if ($event->location_note)<p class="mt-1 text-sm text-slate-600">{{ $event->location_note }}</p>@endif</li>
            @endforeach
            @foreach ($news['notices'] as $notice)
                <li class="rounded-2xl border border-slate-200 bg-white p-5"><p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ __('Notice') }} · {{ $notice->published_at->timezone($mall->timezone)->format('d M') }}</p><p class="mt-3 font-semibold">{{ $notice->title }}</p><p class="mt-1 text-sm text-slate-600">{{ \Illuminate\Support\Str::limit($notice->body, 110) }}</p></li>
            @endforeach
        </ul>
    @endif
</section>
