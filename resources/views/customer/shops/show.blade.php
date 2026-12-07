@php
    $weekdays = [1 => __('Monday'), 2 => __('Tuesday'), 3 => __('Wednesday'), 4 => __('Thursday'), 5 => __('Friday'), 6 => __('Saturday'), 7 => __('Sunday')];
    $units = $shop->units->where('status', '!=', 'archived')->values();
    $primaryUnit = $units->first();
    $isClosedPermanently = $shop->status->value === 'closed';
    $todayIntervals = $weeklySchedule[$todayWeekday] ?? [];
    $shopReviews ??= null;
    $shopReviewsShown ??= 5;
    $shopReviewsStep ??= 5;
    $shopReviewsMax ??= 50;
    $shopProducts ??= null;
@endphp

<x-layouts.customer :title="$shop->name" :mall="$mall">
    <div class="mx-auto max-w-[1200px] px-4 py-8 sm:px-8">
        {{-- Minimal Breadcrumb --}}
        <nav aria-label="{{ __('Breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-sm text-muted">
            <a href="{{ route('shops.index', ['publicMall' => $mall->slug]) }}" class="inline-flex items-center gap-1.5 font-medium text-brand-700 hover:underline">&larr; {{ __('All shops') }}</a>
            <span aria-hidden="true" class="text-slate-300">/</span>
            <span class="truncate text-slate-600">{{ $shop->name }}</span>
        </nav>

        {{-- Storefront Hero Card --}}
        <section class="mt-5 overflow-hidden rounded-[22px] border border-slate-200/90 bg-white shadow-card">
            <div class="h-1.5 bg-gradient-to-r from-brand-800 via-brand-600 to-brand-500" aria-hidden="true"></div>
            <div class="p-6 sm:p-8">
                <div class="flex flex-wrap items-start justify-between gap-6">
                    <div class="flex min-w-0 flex-1 items-start gap-4">
                        <span class="hidden size-14 shrink-0 place-items-center rounded-2xl bg-brand-50 text-brand-600 sm:grid">
                            <x-category-icon :slug="$shop->category?->slug" class="size-7" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-semibold uppercase tracking-wider text-brand-700">{{ __($shop->category->name) }}</p>
                            <div class="mt-1 flex flex-wrap items-center gap-3">
                                <h1 class="text-2xl font-semibold tracking-[-0.02em] text-ink sm:text-3xl">{{ $shop->name }}</h1>
                                <x-open-badge :open="$isOpenNow" :closed-permanently="$isClosedPermanently" />
                                @if (isset($ratingSummary) && $ratingSummary->reviewCount > 0)
                                    <a href="#reviews" class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-surface px-2.5 py-0.5 text-xs font-medium text-ink transition hover:border-brand-400">
                                        <span class="text-amber-500" aria-hidden="true">&#9733;</span>
                                        <span class="font-semibold tabular-nums">{{ number_format($ratingSummary->averageRating, 1) }}</span>
                                        <span class="text-muted">({{ $ratingSummary->reviewCount }})</span>
                                    </a>
                                @endif
                            </div>
                            @if ($shop->description)
                                <p class="mt-3 max-w-2xl text-[15px] leading-relaxed text-slate-600">{{ $shop->description }}</p>
                            @endif
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5">
                        @if ($primaryUnit && Route::has('maps.show'))
                            <a href="{{ route('maps.show', ['publicMall' => $mall->slug, 'to' => 'unit:'.$primaryUnit->unit_code]) }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-700">
                                <x-icon name="map" class="size-4" />
                                {{ __('Directions') }}
                            </a>
                        @endif

                        @isset($favouritesEnabled)
                            @auth
                                <form method="POST" action="{{ route($shopIsSaved ? 'favourites.shops.destroy' : 'favourites.shops.store', $shop->shop_id) }}" data-integration="favourites">
                                    @csrf
                                    @if ($shopIsSaved) @method('DELETE') @endif
                                    <button type="submit" aria-pressed="{{ $shopIsSaved ? 'true' : 'false' }}" @class([
                                        'inline-flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-sm font-semibold transition',
                                        'border-brand-200 bg-brand-50 text-brand-700 hover:bg-brand-100' => $shopIsSaved,
                                        'border-slate-200 bg-white text-ink hover:border-brand-500 hover:text-brand-700' => ! $shopIsSaved,
                                    ])>
                                        <x-icon name="heart" :class="'size-4'.($shopIsSaved ? ' fill-current' : '')" />
                                        {{ $shopIsSaved ? __('Saved ✓') : __('Save shop') }}
                                    </button>
                                </form>
                            @else
                                <a href="{{ route('login') }}" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-ink transition hover:border-brand-500 hover:text-brand-700">
                                    <x-icon name="heart" class="size-4 text-slate-500" />
                                    {{ __('Sign in to save') }}
                                </a>
                            @endauth
                        @endisset
                    </div>
                </div>

                {{-- Key Facts Strip --}}
                <dl class="mt-6 grid gap-5 border-t border-slate-100 pt-5 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    <div class="flex items-start gap-3">
                        <x-icon name="pin" class="mt-0.5 shrink-0 text-brand-600" />
                        <div class="min-w-0">
                            <dt class="text-xs font-semibold uppercase tracking-wide text-muted">{{ __('Location') }}</dt>
                            @forelse ($units as $unit)
                                <dd class="mt-1 text-slate-700">
                                    <span class="font-medium text-ink">{{ __($unit->floor->name) }} · {{ __('Unit :code', ['code' => $unit->unit_code]) }}</span>
                                    @if (Route::has('maps.show'))
                                        · <a href="{{ route('maps.show', ['publicMall' => $mall->slug, 'to' => 'unit:'.$unit->unit_code]) }}" class="font-medium text-brand-700 hover:underline">{{ __('Show on map') }}</a>
                                    @endif
                                </dd>
                            @empty
                                <dd class="mt-1 text-slate-500">{{ __('Location not published') }}</dd>
                            @endforelse
                        </div>
                    </div>

                    @if ($shop->contact_phone)
                        <div class="flex items-start gap-3">
                            <x-icon name="phone" class="mt-0.5 shrink-0 text-brand-600" />
                            <div class="min-w-0">
                                <dt class="text-xs font-semibold uppercase tracking-wide text-muted">{{ __('Contact') }}</dt>
                                <dd class="mt-1"><a href="tel:{{ $shop->contact_phone }}" class="font-medium text-brand-700 hover:underline">{{ $shop->contact_phone }}</a></dd>
                            </div>
                        </div>
                    @endif

                    @if (! $isClosedPermanently && ! ($oneTimeHours ?? null))
                        <div class="min-w-0">
                            <dt class="text-xs font-semibold uppercase tracking-wide text-muted">{{ __('Today') }} · {{ $weekdays[$todayWeekday] }}</dt>
                            <dd class="mt-1 font-medium tabular-nums text-ink">{{ $todayIntervals === [] ? __('Closed') : implode(', ', $todayIntervals) }}</dd>
                        </div>
                    @endif
                </dl>
            </div>
        </section>

        {{-- Active Promotions Banner (renders only when the shop has active public offers) --}}
        <div class="mt-6 empty:hidden">
            <x-shop-actions :shop="$shop" :mall="$mall" only="promotions" />
        </div>

        {{-- Main Two-Column Content --}}
        <div class="mt-8 grid items-start gap-8 lg:grid-cols-12">
            {{-- Primary Column: Products + Reviews --}}
            <div class="space-y-8 lg:col-span-8">
                {{-- Products at this shop --}}
                <section class="rounded-[22px] border border-slate-200/90 bg-white p-6 shadow-card sm:p-7" aria-labelledby="products-heading" data-integration="products">
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <div class="flex items-center gap-2.5">
                                <h2 id="products-heading" class="text-xl font-semibold tracking-[-0.015em] text-ink">{{ __('Products at this shop') }}</h2>
                                @if ($shopProducts && $shopProducts->total() > 0)
                                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold tabular-nums text-slate-700">{{ $shopProducts->total() }}</span>
                                @endif
                            </div>
                            <p class="mt-1 text-sm text-muted">{{ __('Current catalogue and prices maintained by :shop.', ['shop' => $shop->name]) }}</p>
                        </div>
                        @if (Route::has('products.index'))
                            <a href="{{ route('products.index', ['publicMall' => $mall->slug, 'shop' => $shop->slug]) }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:text-brand-800 hover:underline">
                                {{ __("See this shop's products and prices") }}
                                <span aria-hidden="true">&rarr;</span>
                            </a>
                        @endif
                    </div>

                    @if ($shopProducts && $shopProducts->isNotEmpty())
                        <ul class="mt-5 grid gap-4 sm:grid-cols-2">
                            @foreach ($shopProducts as $product)
                                @php
                                    $primaryImage = $product->images->first();
                                    $inStock = (bool) ($product->has_available_offer ?? false);
                                @endphp
                                <li class="group relative flex flex-col overflow-hidden rounded-2xl border border-slate-200/90 bg-white transition hover:border-brand-400 hover:shadow-card">
                                    @if ($primaryImage)
                                        <div class="aspect-[16/10] w-full overflow-hidden border-b border-slate-100 bg-surface">
                                            <img src="{{ Storage::disk('public')->url($primaryImage->object_key) }}" alt="{{ $primaryImage->alt_text }}" class="h-full w-full object-cover transition duration-300 group-hover:scale-[1.02]" loading="lazy">
                                        </div>
                                    @endif
                                    <div class="flex flex-1 flex-col gap-3 p-4">
                                        <div>
                                            <div class="flex items-center justify-between gap-2">
                                                <p class="truncate text-xs font-medium text-muted">{{ __($product->category->name) }}{{ $product->brand ? ' · '.$product->brand : '' }}</p>
                                                <span @class([
                                                    'inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium',
                                                    'bg-emerald-50 text-emerald-700' => $inStock,
                                                    'bg-slate-100 text-slate-600' => ! $inStock,
                                                ])>
                                                    <span @class(['size-1.5 rounded-full', 'bg-emerald-500' => $inStock, 'bg-slate-400' => ! $inStock]) aria-hidden="true"></span>
                                                    {{ $inStock ? __('In stock') : __('Out of stock') }}
                                                </span>
                                            </div>

                                            <h3 class="mt-2 text-[15px] font-semibold leading-snug text-ink group-hover:text-brand-700">
                                                <a href="{{ route('products.show', ['publicMall' => $mall->slug, 'publicProduct' => $product->product_id]) }}" class="after:absolute after:inset-0">{{ $product->name }}</a>
                                            </h3>

                                            @if ($product->description)
                                                <p class="mt-1 line-clamp-2 text-xs leading-5 text-slate-500">{{ $product->description }}</p>
                                            @endif
                                        </div>

                                        <div class="mt-auto flex items-baseline justify-between gap-2 border-t border-slate-100 pt-3">
                                            <span class="text-base font-semibold tabular-nums text-ink">
                                                @if ($product->offer_count > 1)
                                                    {{ __('from ৳:price', ['price' => number_format((float) $product->min_price, 0)]) }}
                                                @else
                                                    ৳{{ number_format((float) $product->min_price, 0) }}
                                                @endif
                                            </span>
                                            <span class="text-xs font-medium text-brand-700 group-hover:underline">{{ __('View details') }} &rarr;</span>
                                        </div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>

                        @if (Route::has('products.index') && $shopProducts->total() > $shopProducts->count())
                            <div class="mt-5 flex items-center justify-between gap-3 border-t border-slate-100 pt-5">
                                <p class="text-xs text-muted">{{ __('Showing :shown of :total products', ['shown' => $shopProducts->count(), 'total' => $shopProducts->total()]) }}</p>
                                <a href="{{ route('products.index', ['publicMall' => $mall->slug, 'shop' => $shop->slug]) }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-surface px-4 py-2 text-sm font-semibold text-ink transition hover:border-brand-500 hover:bg-white hover:text-brand-700">
                                    {{ __('View all :count products', ['count' => $shopProducts->total()]) }}
                                    <span aria-hidden="true">&rarr;</span>
                                </a>
                            </div>
                        @endif
                    @else
                        <div class="mt-5 rounded-2xl border border-slate-100 bg-surface px-5 py-8 text-center">
                            <p class="text-sm text-slate-600">
                                {{ $isClosedPermanently ? __('This shop is closed and does not currently list products.') : __('No products listed by this shop yet.') }}
                            </p>
                        </div>
                    @endif
                </section>

                {{-- Customer Reviews --}}
                @isset($ratingSummary)
                    <section id="reviews" class="rounded-[22px] border border-slate-200/90 bg-white p-6 shadow-card sm:p-7" aria-labelledby="reviews-heading" data-integration="reviews">
                        <div class="flex flex-wrap items-end justify-between gap-3">
                            <div>
                                <h2 id="reviews-heading" class="text-xl font-semibold tracking-[-0.015em] text-ink">{{ __('Reviews') }}</h2>
                                <p class="mt-1 text-sm text-muted">{{ __('Verified visitor experiences at :shop.', ['shop' => $shop->name]) }}</p>
                            </div>
                            <a href="{{ route('shops.reviews.index', ['publicMall' => $mall->slug, 'publicShop' => $shop->slug]) }}" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-brand-700 transition hover:border-brand-500 hover:bg-brand-50">
                                {{ $ratingSummary->reviewCount > 0 ? __('Read all reviews') : __('Be the first to review') }}
                            </a>
                        </div>

                        <div class="mt-5 rounded-2xl border border-slate-100 bg-surface p-5">
                            <x-rating-summary :summary="$ratingSummary" />
                        </div>

                        @if ($shopReviews && $shopReviews->isNotEmpty())
                            @php
                                $remainingReviews = max(0, $shopReviews->total() - $shopReviews->count());
                                $nextReviewsCount = min($shopReviewsMax, $shopReviewsShown + $shopReviewsStep);
                            @endphp
                            <div id="shop-reviews-list" class="mt-6 space-y-3.5">
                                @foreach ($shopReviews as $review)
                                    <x-review-card :review="$review" :shop-name="$shop->name" :timezone="$mall->timezone" />
                                @endforeach
                            </div>

                            <div id="shop-reviews-footer" class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-5">
                                <p class="text-xs text-muted">{{ __('Showing :shown of :total reviews', ['shown' => $shopReviews->count(), 'total' => $shopReviews->total()]) }}</p>
                                <div class="flex flex-wrap items-center gap-3">
                                    @if ($shopReviews->hasMorePages() && $nextReviewsCount > $shopReviewsShown)
                                        <a href="{{ route('shops.show', ['publicMall' => $mall->slug, 'publicShop' => $shop->slug, 'reviews' => $nextReviewsCount]) }}#reviews"
                                            data-show-more-reviews
                                            class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-ink transition hover:border-brand-500 hover:text-brand-700">
                                            {{ __('Show more reviews') }}
                                            <span class="text-xs font-medium text-muted">({{ trans_choice(':count more|:count more', $remainingReviews, ['count' => $remainingReviews]) }})</span>
                                        </a>
                                    @elseif ($shopReviews->hasMorePages())
                                        <a href="{{ route('shops.reviews.index', ['publicMall' => $mall->slug, 'publicShop' => $shop->slug]) }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-brand-700 transition hover:border-brand-500 hover:bg-brand-50">
                                            {{ __('Read all reviews') }} &rarr;
                                        </a>
                                    @endif
                                </div>
                            </div>
                        @elseif ($ratingSummary->reviewCount === 0)
                            <div class="mt-5 rounded-2xl border border-slate-100 bg-surface px-5 py-7 text-center">
                                <p class="text-sm text-slate-600">{{ __('No reviews yet. Be the first to share your experience.') }}</p>
                                <a href="{{ route('shops.reviews.index', ['publicMall' => $mall->slug, 'publicShop' => $shop->slug]) }}" class="mt-3 inline-flex items-center gap-1.5 text-sm font-semibold text-brand-700 hover:underline">{{ __('Write a review') }} &rarr;</a>
                            </div>
                        @endif
                    </section>
                @endisset
            </div>

            {{-- Right Sidebar: Hours, Directions, Services --}}
            <aside class="space-y-5 lg:sticky lg:top-24 lg:col-span-4">
                {{-- Opening Hours --}}
                <section class="rounded-[22px] border border-slate-200/90 bg-white p-6 shadow-card" aria-labelledby="hours-heading">
                    <h2 id="hours-heading" class="flex items-center gap-2.5 text-base font-semibold text-ink">
                        <x-icon name="clock" class="shrink-0 text-brand-600" />
                        {{ __('Opening hours') }}
                    </h2>
                    <p class="mt-1 text-xs text-muted">{{ __('Times are in :zone.', ['zone' => $mall->timezone]) }}</p>

                    @if ($oneTimeHours ?? null)
                        <p class="mt-4 rounded-xl bg-surface px-3.5 py-3 text-sm text-slate-700">{{ $oneTimeHours }}. {{ __('Closed at other times.') }}</p>
                    @else
                        <table class="mt-4 w-full text-sm">
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($weeklySchedule as $weekday => $intervals)
                                    <tr @class(['font-semibold text-brand-700' => $weekday === $todayWeekday, 'text-slate-600' => $weekday !== $todayWeekday]) @if ($weekday === $todayWeekday) aria-current="date" @endif>
                                        <th scope="row" class="py-2 pr-3 text-left font-[inherit]">{{ $weekdays[$weekday] }}</th>
                                        <td class="py-2 text-right tabular-nums">{{ $intervals === [] ? __('Closed') : implode(', ', $intervals) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>

                {{-- Indoor Directions --}}
                <section class="rounded-[22px] border border-slate-200/90 bg-white p-6 shadow-card" aria-labelledby="directions-heading" data-integration="navigation">
                    <h2 id="directions-heading" class="flex items-center gap-2.5 text-base font-semibold text-ink">
                        <x-icon name="map" class="shrink-0 text-brand-600" />
                        {{ __('Directions') }}
                    </h2>
                    @if ($primaryUnit && Route::has('maps.show'))
                        <p class="mt-2 text-sm text-slate-600">{{ __('Find :shop on the interactive mall map and get step-by-step indoor directions.', ['shop' => $shop->name]) }}</p>
                        <div class="mt-3 rounded-xl border border-slate-100 bg-surface px-3.5 py-2.5 text-xs text-slate-700">
                            @foreach ($units as $unit)
                                <p @class(['mt-1' => ! $loop->first])><span class="font-semibold text-ink">{{ __($unit->floor->name) }}</span> · {{ __('Unit :code', ['code' => $unit->unit_code]) }}</p>
                            @endforeach
                        </div>
                        <a href="{{ route('maps.show', ['publicMall' => $mall->slug, 'to' => 'unit:'.$primaryUnit->unit_code]) }}" class="mt-4 flex w-full items-center justify-center gap-2 rounded-xl border border-brand-600 bg-white px-4 py-2.5 text-sm font-semibold text-brand-700 transition hover:bg-brand-50">
                            {{ __('Open on mall map') }}
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    @elseif (Route::has('maps.show'))
                        <p class="mt-2 text-sm text-slate-600">{{ __('Location not published yet. Browse the mall map to explore floors and entrances.') }}</p>
                        <a href="{{ route('maps.show', ['publicMall' => $mall->slug]) }}" class="mt-4 flex w-full items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-ink transition hover:border-brand-500 hover:text-brand-700">
                            {{ __('Open mall map') }}
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    @else
                        <p class="mt-2 text-sm text-slate-600">{{ __('Indoor directions to this shop will appear here.') }}</p>
                    @endif
                </section>

                {{-- Order & Contact Services --}}
                <x-shop-actions :shop="$shop" :mall="$mall" only="services" />
            </aside>
        </div>
    </div>

    <script>
        (() => {
            const reviewsSection = document.getElementById('reviews');
            if (!reviewsSection) return;
            reviewsSection.addEventListener('click', async (event) => {
                const trigger = event.target.closest('[data-show-more-reviews]');
                if (!trigger || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
                event.preventDefault();
                trigger.setAttribute('aria-busy', 'true');
                trigger.classList.add('opacity-60', 'pointer-events-none');
                try {
                    const response = await fetch(trigger.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    if (!response.ok) { window.location.href = trigger.href; return; }
                    const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
                    const nextList = doc.getElementById('shop-reviews-list');
                    const nextFooter = doc.getElementById('shop-reviews-footer');
                    const currentList = document.getElementById('shop-reviews-list');
                    const currentFooter = document.getElementById('shop-reviews-footer');
                    if (nextList && currentList) currentList.replaceWith(nextList);
                    if (nextFooter && currentFooter) currentFooter.replaceWith(nextFooter);
                    window.history.replaceState(null, '', trigger.href);
                } catch {
                    window.location.href = trigger.href;
                }
            });
        })();
    </script>
</x-layouts.customer>
