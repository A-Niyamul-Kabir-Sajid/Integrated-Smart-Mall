@php
    $uniqueShops = $offers->pluck('shop')->unique('shop_id')->values();
    $singleShop = $uniqueShops->count() === 1 ? $uniqueShops->first() : null;
    $singleUnit = $singleShop?->units->where('status', '!=', 'archived')->first();
    $minPrice = $offers->min('price_amount');
@endphp

<x-layouts.customer :title="$product->name" :mall="$mall">
    <div class="mx-auto max-w-[1100px] space-y-6 px-4 py-8 sm:px-8">
        {{-- Breadcrumb --}}
        <nav aria-label="{{ __('Breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-sm text-muted">
            <a href="{{ route('products.index', ['publicMall' => $mall->slug]) }}" class="inline-flex items-center gap-1.5 font-medium text-brand-700 hover:underline">&larr; {{ __('All products') }}</a>
            @if ($singleShop)
                <span aria-hidden="true" class="text-slate-300">/</span>
                <a href="{{ route('shops.show', ['publicMall' => $mall->slug, 'publicShop' => $singleShop->slug]) }}" class="font-medium text-brand-700 hover:underline">{{ $singleShop->name }}</a>
            @endif
            <span aria-hidden="true" class="text-slate-300">/</span>
            <span class="truncate text-slate-600">{{ $product->name }}</span>
        </nav>

        {{-- Product Hero Card --}}
        <section class="rounded-[22px] border border-slate-200/90 bg-white p-6 shadow-card sm:p-7">
            <p class="text-xs font-semibold uppercase tracking-wider text-brand-700">{{ __($product->category->name) }}{{ $product->brand ? ' · '.$product->brand : '' }}</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-[-0.02em] text-ink sm:text-3xl">{{ $product->name }}</h1>
            @if ($product->description)
                <p class="mt-2 max-w-3xl text-[15px] leading-relaxed text-slate-600">{{ $product->description }}</p>
            @endif
            @if ($product->images->isNotEmpty())
                <div class="mt-5 flex gap-3 overflow-x-auto pb-1">
                    @foreach ($product->images as $image)
                        <img src="{{ Storage::disk('public')->url($image->object_key) }}" alt="{{ $image->alt_text }}" class="h-32 w-32 shrink-0 rounded-xl border border-slate-200 object-cover" loading="lazy">
                    @endforeach
                </div>
            @endif

            @if ($singleShop)
                <div class="mt-5 flex flex-wrap items-center justify-between gap-4 border-t border-slate-200/80 pt-5">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand-50 text-brand-600">
                            <x-icon name="shops" class="size-5" />
                        </span>
                        <div class="min-w-0">
                            <p class="text-xs font-medium text-muted">{{ __('Sold by') }}</p>
                            <p class="truncate text-sm font-semibold text-ink">
                                {{ $singleShop->name }}
                                @if ($singleUnit)
                                    <span class="font-normal text-muted">· {{ __($singleUnit->floor->name) }} · {{ $singleUnit->unit_code }}</span>
                                @endif
                            </p>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <a href="{{ route('shops.show', ['publicMall' => $mall->slug, 'publicShop' => $singleShop->slug]) }}" class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-700">
                            {{ __('Visit shop') }}
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                        @if ($singleUnit && Route::has('maps.show'))
                            <a href="{{ route('maps.show', ['publicMall' => $mall->slug, 'to' => 'unit:'.$singleUnit->unit_code]) }}" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-ink transition hover:border-brand-500 hover:text-brand-700">
                                <x-icon name="map" class="size-4 text-brand-600" />
                                {{ __('Show on map') }}
                            </a>
                        @endif
                    </div>
                </div>
            @else
                <div class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-slate-200/80 pt-5">
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <span class="font-medium text-ink">{{ trans_choice('Available at :count shop|Available at :count shops', $uniqueShops->count(), ['count' => $uniqueShops->count()]) }}</span>
                        @if ($minPrice !== null)
                            <span class="text-muted">· {{ __('from ৳:price', ['price' => number_format((float) $minPrice, 2)]) }}</span>
                        @endif
                    </div>
                    <a href="#offers" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-brand-700 transition hover:border-brand-500 hover:bg-brand-50">
                        {{ __('View all shops') }}
                        <span aria-hidden="true">&darr;</span>
                    </a>
                </div>
            @endif
        </section>

        {{-- Offers / Shops Section Card --}}
        <form id="offers" method="GET" action="{{ route('products.compare', ['publicMall' => $mall->slug]) }}" class="overflow-hidden rounded-[22px] border border-slate-200/90 bg-white shadow-card">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200/80 bg-surface/60 px-6 py-4">
                <h2 class="text-lg font-semibold text-ink">{{ trans_choice('Sold by :count shop|Sold by :count shops', $uniqueShops->count(), ['count' => $uniqueShops->count()]) }}</h2>
                <button type="submit" class="rounded-xl border border-brand-600 bg-white px-4 py-2 text-sm font-semibold text-brand-700 transition hover:bg-brand-50">{{ __('Compare selected (up to 4)') }}</button>
            </div>

            @if ($errors->has('listings') || $errors->has('listings.*'))
                <div class="space-y-2 border-b border-slate-100 px-6 py-4">
                    @error('listings') <p class="rounded-xl bg-rose-50 px-4 py-2.5 text-sm text-rose-800" role="alert">{{ $message }}</p> @enderror
                    @error('listings.*') <p class="rounded-xl bg-rose-50 px-4 py-2.5 text-sm text-rose-800" role="alert">{{ $message }}</p> @enderror
                </div>
            @endif

            <ul class="divide-y divide-slate-200/70">
                @foreach ($offers as $offer)
                    @php($unit = $offer->shop->units->where('status', '!=', 'archived')->first())
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-3 px-6 py-4 transition hover:bg-surface/40">
                        <input type="checkbox" name="listings[]" value="{{ $offer->shop_product_id }}" @checked(in_array($offer->shop_product_id, (array) old('listings', []), true)) class="size-4 accent-brand-600" aria-label="{{ __('Compare :shop', ['shop' => $offer->shop->name]) }}">
                        <div class="min-w-44 flex-1">
                            <a href="{{ route('shops.show', ['publicMall' => $mall->slug, 'publicShop' => $offer->shop->slug]) }}" class="font-semibold text-brand-700 hover:underline">{{ $offer->shop->name }}</a>
                            <p class="mt-0.5 text-xs text-muted">{{ $offer->variant->label }}@if ($unit) · {{ __($unit->floor->name) }} · {{ $unit->unit_code }}@endif</p>
                        </div>
                        @if (isset($listingRatings[$offer->shop_product_id]))
                            @php($rating = $listingRatings[$offer->shop_product_id])
                            <a href="{{ route('listings.reviews.index', ['publicMall' => $mall->slug, 'publicListing' => $offer->shop_product_id]) }}" class="flex items-center gap-1 text-xs text-slate-600 hover:underline">
                                <x-rating-stars :rating="$rating->averageRating" />
                                <span>{{ $rating->reviewCount > 0 ? '('.$rating->reviewCount.')' : __('Reviews') }}</span>
                            </a>
                        @endif
                        <span @class([
                            'rounded-full px-2.5 py-0.5 text-xs font-medium',
                            'bg-emerald-50 text-emerald-700' => $offer->availability_status === 'available',
                            'bg-rose-50 text-rose-700' => $offer->availability_status === 'unavailable',
                            'bg-slate-100 text-slate-600' => $offer->availability_status === 'unknown',
                        ])>{{ ['available' => __('Available'), 'unavailable' => __('Out of stock'), 'unknown' => __('Availability unknown')][$offer->availability_status] }}</span>
                        <span class="w-24 text-right font-semibold tabular-nums text-ink">৳{{ number_format((float) $offer->price_amount, 2) }}</span>
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('shops.show', ['publicMall' => $mall->slug, 'publicShop' => $offer->shop->slug]) }}" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-ink transition hover:border-brand-500 hover:text-brand-700">
                                {{ __('Visit shop') }}
                            </a>
                            @if ($unit && Route::has('maps.show'))
                                <a href="{{ route('maps.show', ['publicMall' => $mall->slug, 'to' => 'unit:'.$unit->unit_code]) }}" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-600 transition hover:border-brand-500 hover:text-brand-700">
                                    {{ __('Show on map') }}
                                </a>
                            @endif
                            @if (Route::has('orders.create') && $offer->availability_status !== 'unavailable')
                                <a href="{{ route('orders.create', ['publicMall' => $mall->slug, 'publicShop' => $offer->shop->slug, 'listing' => $offer->shop_product_id]) }}" class="rounded-lg border border-brand-600 bg-white px-2.5 py-1 text-xs font-medium text-brand-700 transition hover:bg-brand-50" aria-label="{{ __('Order from :shop', ['shop' => $offer->shop->name]) }}">{{ __('Order') }}</a>
                            @endif
                            @isset($favouritesEnabled)
                                @auth
                                    @php($isSaved = in_array($offer->shop_product_id, $savedListingIds, true))
                                    <button type="submit" form="favourite-{{ $offer->shop_product_id }}" aria-pressed="{{ $isSaved ? 'true' : 'false' }}" aria-label="{{ $isSaved ? __('Remove :shop offer from saved items', ['shop' => $offer->shop->name]) : __('Save :shop offer', ['shop' => $offer->shop->name]) }}" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs font-medium text-brand-700 transition hover:bg-brand-50">
                                        {{ $isSaved ? __('Saved ✓') : __('Save') }}
                                    </button>
                                @endauth
                            @endisset
                        </div>
                    </li>
                @endforeach
            </ul>
        </form>

        {{-- Add to shopping list Card --}}
        @isset($favouritesEnabled)
            @auth
                {{-- Save forms live outside the comparison form; each button above targets its own form by id. --}}
                <section class="rounded-[22px] border border-slate-200/90 bg-white p-6 shadow-card" aria-labelledby="add-to-list-heading" data-integration="shopping-lists">
                    <div class="border-b border-slate-100 pb-3">
                        <h2 id="add-to-list-heading" class="text-base font-semibold text-ink">{{ __('Add to a shopping list') }}</h2>
                    </div>
                    @if ($shoppingLists->isEmpty())
                        <p class="mt-3 text-sm text-slate-600">{{ __('You have no shopping list for :mall yet.', ['mall' => $mall->name]) }}
                            <a href="{{ route('account.lists.index') }}" class="font-medium text-brand-700 hover:underline">{{ __('Create a shopping list') }}</a></p>
                    @else
                        {{-- One form; each button posts it to its own list with formaction. --}}
                        <form method="POST" action="{{ route('account.lists.items.store', $shoppingLists->first()) }}" class="mt-4 flex flex-wrap items-end gap-3">
                            @csrf
                            <input type="hidden" name="product_id" value="{{ $product->product_id }}">
                            <div>
                                <label for="list-quantity" class="block text-xs font-medium text-slate-600">{{ __('Quantity') }}</label>
                                <input id="list-quantity" name="quantity" type="number" min="1" max="99" value="1" class="mt-1 w-20 rounded-lg px-2 py-1.5 ring-1 ring-slate-300">
                            </div>
                            @foreach ($shoppingLists as $shoppingList)
                                <button type="submit" formaction="{{ route('account.lists.items.store', $shoppingList) }}" class="rounded-lg border border-brand-600 px-3 py-1.5 text-sm font-medium text-brand-700 hover:bg-brand-50">{{ __('Add to ":list"', ['list' => $shoppingList->name]) }}</button>
                            @endforeach
                        </form>
                    @endif
                    @error('business') <p class="mt-3 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ $message }}</p> @enderror
                </section>
                @foreach ($offers as $offer)
                    @php($isSaved = in_array($offer->shop_product_id, $savedListingIds, true))
                    <form id="favourite-{{ $offer->shop_product_id }}" method="POST" action="{{ route($isSaved ? 'favourites.listings.destroy' : 'favourites.listings.store', $offer->shop_product_id) }}" class="hidden" data-integration="favourites">
                        @csrf
                        @if ($isSaved) @method('DELETE') @endif
                    </form>
                @endforeach
            @else
                <p class="text-sm"><a href="{{ route('login') }}" class="font-medium text-brand-700 hover:underline">{{ __('Sign in to save offers') }}</a></p>
            @endauth
        @endisset

        <p class="text-xs text-muted">{{ __('Prices and availability are maintained by each shop and may change.') }}</p>
    </div>
</x-layouts.customer>
