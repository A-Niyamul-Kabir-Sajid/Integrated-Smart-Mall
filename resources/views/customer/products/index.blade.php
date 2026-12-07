@php
    $activeShop ??= null;
    $shopSlug = $filters['shop'] ?? null;
    $availableOnly = request()->boolean('available_only');
    $activeCategory = filled($filters['category'] ?? null)
        ? $categories->firstWhere('slug', $filters['category'])
        : null;
    $hasRefinements = filled($filters['q'] ?? null)
        || filled($filters['category'] ?? null)
        || filled($filters['min_price'] ?? null)
        || filled($filters['max_price'] ?? null)
        || $availableOnly
        || (($filters['sort'] ?? 'name') !== 'name');

    $without = function (string ...$keys) use ($mall): string {
        $params = collect(request()->query())->except([...$keys, 'page'])->all();

        return route('products.index', ['publicMall' => $mall->slug, ...$params]);
    };

    $activeShopUnit = $activeShop?->units->where('status', '!=', 'archived')->first();
    $pageTitle = $activeShop ? __('Products').' · '.$activeShop->name : __('Products');
@endphp

<x-layouts.customer :title="$pageTitle" :mall="$mall">
    <div class="mx-auto max-w-[1200px] px-4 py-8 sm:px-8">
        {{-- Context Header --}}
        @if ($activeShop)
            <nav aria-label="{{ __('Breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-sm text-muted">
                <a href="{{ route('shops.show', ['publicMall' => $mall->slug, 'publicShop' => $activeShop->slug]) }}" class="inline-flex items-center gap-1.5 font-medium text-brand-700 hover:underline">
                    &larr; {{ __('Back to :shop', ['shop' => $activeShop->name]) }}
                </a>
                <span aria-hidden="true" class="text-slate-300">/</span>
                <span class="text-slate-600">{{ __('Products') }}</span>
            </nav>

            <div class="mt-4 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-brand-700">
                        {{ __('Shop catalogue') }}
                        @if ($activeShopUnit)
                            · {{ __($activeShopUnit->floor->name) }} · {{ $activeShopUnit->unit_code }}
                        @endif
                    </p>
                    <h1 class="mt-1 text-2xl font-semibold tracking-[-0.02em] text-ink sm:text-3xl">{{ $activeShop->name }}</h1>
                    <p class="mt-1 text-sm text-muted">{{ __('Browse products and prices offered by :shop in :mall.', ['shop' => $activeShop->name, 'mall' => $mall->name]) }}</p>
                </div>
                <a href="{{ $without('shop') }}" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-ink transition hover:border-brand-500 hover:text-brand-700">
                    {{ __('Browse all mall products') }}
                </a>
            </div>
        @else
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-semibold tracking-[-0.02em] text-ink sm:text-3xl">{{ __('Find a product') }}</h1>
                    <p class="mt-1 text-sm text-muted">{{ __('See which shops in :mall sell it, and at what price.', ['mall' => $mall->name]) }}</p>
                </div>
            </div>
        @endif

        {{-- Minimal Search & Filter Panel --}}
        <form method="GET" action="{{ route('products.index', ['publicMall' => $mall->slug]) }}" class="mt-6 rounded-[20px] border border-slate-200/90 bg-white p-4 shadow-card sm:p-5" role="search">
            @if (filled($shopSlug))
                <input type="hidden" name="shop" value="{{ $shopSlug }}">
            @endif

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-12">
                <div class="sm:col-span-2 lg:col-span-5">
                    <label for="product-q" class="block text-xs font-medium text-muted">{{ __('Search products') }}</label>
                    <div class="relative mt-1.5">
                        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">
                            <x-icon name="search" class="size-4" />
                        </span>
                        <input id="product-q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100"
                            placeholder="{{ $activeShop ? __('Search in :shop…', ['shop' => $activeShop->name]) : __('e.g. water, charger, T-shirt') }}"
                            class="w-full rounded-xl border border-slate-200 bg-surface/60 py-2.5 pl-9 pr-3 text-sm text-ink placeholder:text-slate-400 transition focus:border-brand-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                    </div>
                </div>

                <div class="lg:col-span-3">
                    <label for="product-category" class="block text-xs font-medium text-muted">{{ __('Category') }}</label>
                    <select id="product-category" name="category" class="mt-1.5 w-full rounded-xl border border-slate-200 bg-surface/60 px-3 py-2.5 text-sm text-ink transition focus:border-brand-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                        <option value="">{{ __('All categories') }}</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->slug }}" @selected(($filters['category'] ?? null) === $category->slug)>{{ __($category->name) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <label for="product-sort" class="block text-xs font-medium text-muted">{{ __('Sort by') }}</label>
                    <select id="product-sort" name="sort" class="mt-1.5 w-full rounded-xl border border-slate-200 bg-surface/60 px-3 py-2.5 text-sm text-ink transition focus:border-brand-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                        @foreach (['name' => __('Name A–Z'), 'price_asc' => __('Lowest price'), 'price_desc' => __('Highest price')] as $sort => $label)
                            <option value="{{ $sort }}" @selected(($filters['sort'] ?? 'name') === $sort)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="flex items-end sm:col-span-2 lg:col-span-2">
                    <button type="submit" class="inline-flex h-[42px] w-full items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 text-sm font-semibold text-white transition hover:bg-brand-700">
                        {{ __('Search') }}
                    </button>
                </div>
            </div>

            {{-- Secondary Refinement Row --}}
            <div class="mt-4 flex flex-wrap items-center justify-between gap-4 border-t border-slate-100 pt-4">
                <div class="flex flex-wrap items-center gap-4">
                    <div class="flex items-center gap-2">
                        <label for="min-price" class="text-xs font-medium text-muted">{{ __('Min ৳') }}</label>
                        <input id="min-price" name="min_price" type="number" min="0" step="1" value="{{ $filters['min_price'] ?? '' }}" placeholder="0"
                            class="w-24 rounded-lg border border-slate-200 bg-surface/60 px-2.5 py-1.5 text-sm tabular-nums text-ink focus:border-brand-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                        <span class="text-xs text-slate-400" aria-hidden="true">&ndash;</span>
                        <label for="max-price" class="text-xs font-medium text-muted">{{ __('Max ৳') }}</label>
                        <input id="max-price" name="max_price" type="number" min="0" step="1" value="{{ $filters['max_price'] ?? '' }}" placeholder="{{ __('Any') }}"
                            class="w-24 rounded-lg border border-slate-200 bg-surface/60 px-2.5 py-1.5 text-sm tabular-nums text-ink focus:border-brand-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                    </div>

                    <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-surface/60 px-3 py-1.5 text-xs font-medium text-slate-700 transition hover:border-slate-300">
                        <input type="checkbox" name="available_only" value="1" @checked($availableOnly) class="size-3.5 rounded accent-brand-600">
                        {{ __('In stock only') }}
                    </label>
                </div>

                @if ($hasRefinements)
                    <a href="{{ route('products.index', array_filter(['publicMall' => $mall->slug, 'shop' => $shopSlug])) }}" class="text-xs font-semibold text-brand-700 hover:underline">
                        {{ __('Clear filters') }}
                    </a>
                @endif
            </div>
        </form>

        @error('max_price')
            <p class="mt-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-sm text-rose-700" role="alert">{{ $message }}</p>
        @enderror
        @error('sort')
            <p class="mt-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-sm text-rose-700" role="alert">{{ $message }}</p>
        @enderror

        {{-- Results Summary & Active Filter Chips --}}
        <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm font-medium text-slate-600" aria-live="polite">
                {{ trans_choice(':count product found|:count products found', $products->total(), ['count' => $products->total()]) }}
            </p>

            @if ($activeShop || $activeCategory || filled($filters['q'] ?? null) || filled($filters['min_price'] ?? null) || filled($filters['max_price'] ?? null) || $availableOnly)
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    @if ($activeShop)
                        <a href="{{ $without('shop') }}" class="inline-flex items-center gap-1.5 rounded-full border border-brand-200 bg-brand-50 px-3 py-1 font-medium text-brand-800 hover:bg-brand-100">
                            {{ __('Shop: :name', ['name' => $activeShop->name]) }}
                            <span aria-hidden="true">&times;</span>
                        </a>
                    @endif
                    @if (filled($filters['q'] ?? null))
                        <a href="{{ $without('q') }}" class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-3 py-1 font-medium text-slate-700 hover:border-slate-300">
                            “{{ $filters['q'] }}”
                            <span aria-hidden="true">&times;</span>
                        </a>
                    @endif
                    @if ($activeCategory)
                        <a href="{{ $without('category') }}" class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-3 py-1 font-medium text-slate-700 hover:border-slate-300">
                            {{ __($activeCategory->name) }}
                            <span aria-hidden="true">&times;</span>
                        </a>
                    @endif
                    @if (filled($filters['min_price'] ?? null) || filled($filters['max_price'] ?? null))
                        <a href="{{ $without('min_price', 'max_price') }}" class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-3 py-1 font-medium text-slate-700 hover:border-slate-300">
                            ৳{{ $filters['min_price'] ?? '0' }} – {{ filled($filters['max_price'] ?? null) ? '৳'.$filters['max_price'] : __('Any') }}
                            <span aria-hidden="true">&times;</span>
                        </a>
                    @endif
                    @if ($availableOnly)
                        <a href="{{ $without('available_only') }}" class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 font-medium text-emerald-800 hover:bg-emerald-100">
                            {{ __('In stock only') }}
                            <span aria-hidden="true">&times;</span>
                        </a>
                    @endif
                </div>
            @endif
        </div>

        {{-- Product Grid --}}
        @if ($products->isEmpty())
            <div class="mt-4 rounded-[22px] border border-slate-200 bg-white px-6 py-12 text-center shadow-card">
                <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-surface text-slate-400">
                    <x-icon name="search" class="size-6" />
                </span>
                <p class="mt-4 text-base font-semibold text-ink">{{ __('No shop in this mall lists a matching product.') }}</p>
                <p class="mt-1 text-sm text-muted">{{ __('Try broadening your search terms, price range or availability filter.') }}</p>
                @if ($hasRefinements || filled($shopSlug))
                    <a href="{{ route('products.index', ['publicMall' => $mall->slug]) }}" class="mt-5 inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-brand-700 transition hover:border-brand-500 hover:bg-brand-50">
                        {{ __('Show all mall products') }}
                    </a>
                @endif
            </div>
        @else
            <ul class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($products as $product)
                    @php
                        $primaryImage = $product->images->first();
                        $inStock = (bool) ($product->has_available_offer ?? false);
                        $cardShops = $product->listings->pluck('shop')->filter()->unique('shop_id')->values();
                    @endphp
                    <li class="group relative flex flex-col overflow-hidden rounded-2xl border border-slate-200/90 bg-white transition hover:border-brand-400 hover:shadow-card">
                        @if ($primaryImage)
                            <div class="aspect-[16/10] w-full overflow-hidden border-b border-slate-100 bg-surface">
                                <img src="{{ Storage::disk('public')->url($primaryImage->object_key) }}" alt="{{ $primaryImage->alt_text }}" class="h-full w-full object-cover transition duration-300 group-hover:scale-[1.02]" loading="lazy">
                            </div>
                        @endif

                        <div class="flex flex-1 flex-col gap-3.5 p-5">
                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <p class="truncate text-xs font-medium text-muted">
                                        {{ __($product->category->name) }}{{ $product->brand ? ' · '.$product->brand : '' }}
                                    </p>
                                    <span @class([
                                        'inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium',
                                        'bg-emerald-50 text-emerald-700' => $inStock,
                                        'bg-slate-100 text-slate-600' => ! $inStock,
                                    ])>
                                        <span @class(['size-1.5 rounded-full', 'bg-emerald-500' => $inStock, 'bg-slate-400' => ! $inStock]) aria-hidden="true"></span>
                                        {{ $inStock ? __('In stock') : __('Out of stock') }}
                                    </span>
                                </div>

                                <h2 class="mt-2 text-base font-semibold leading-snug text-ink group-hover:text-brand-700">
                                    <a href="{{ route('products.show', ['publicMall' => $mall->slug, 'publicProduct' => $product->product_id]) }}" class="after:absolute after:inset-0">
                                        {{ $product->name }}
                                    </a>
                                </h2>

                                @if (! $activeShop && $cardShops->isNotEmpty())
                                    <div class="relative z-10 mt-2 flex items-center gap-1.5 text-xs">
                                        <x-icon name="shops" class="size-3.5 shrink-0 text-slate-400" />
                                        @if ($cardShops->count() === 1)
                                            @php($onlyShop = $cardShops->first())
                                            <a href="{{ route('shops.show', ['publicMall' => $mall->slug, 'publicShop' => $onlyShop->slug]) }}" class="truncate font-medium text-brand-700 hover:underline">
                                                {{ __('Sold by :shop', ['shop' => $onlyShop->name]) }}
                                            </a>
                                        @else
                                            <span class="font-medium text-slate-600">
                                                {{ trans_choice('Sold by :count shop|Sold by :count shops', $cardShops->count(), ['count' => $cardShops->count()]) }}
                                            </span>
                                        @endif
                                    </div>
                                @endif

                                @if ($product->description)
                                    <p class="mt-1.5 line-clamp-2 text-xs leading-5 text-slate-500">{{ $product->description }}</p>
                                @endif
                            </div>

                            <div class="mt-auto flex items-baseline justify-between gap-3 border-t border-slate-100 pt-3.5">
                                <p class="text-sm">
                                    <span class="text-base font-semibold tabular-nums text-ink">{{ __('from ৳:price', ['price' => number_format((float) $product->min_price, 0)]) }}</span>
                                    <span class="text-xs text-muted">· {{ trans_choice(':count offer|:count offers', $product->offer_count, ['count' => $product->offer_count]) }}</span>
                                </p>
                                <span class="text-xs font-semibold text-brand-700 transition group-hover:translate-x-0.5" aria-hidden="true">&rarr;</span>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>

            <div class="mt-8">{{ $products->links() }}</div>
        @endif

        <p class="mt-6 text-xs text-muted">{{ __('Prices and availability are maintained by each shop and may change.') }}</p>
    </div>
</x-layouts.customer>
