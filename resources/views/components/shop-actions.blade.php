@props(['shop', 'mall', 'only' => null])

@inject('promotionService', 'App\Modules\ShopOwnerOperations\Services\PromotionService')
@php($offers = ($only === null || $only === 'promotions') && $shop->status->value === 'active' ? $promotionService->publicOffers($shop) : collect())

@if (($only === null || $only === 'promotions') && $offers->isNotEmpty())
    <section class="rounded-[20px] border border-saffron-200 bg-saffron-100/60 p-5" aria-labelledby="offers-heading" data-integration="promotions">
        <div class="flex items-center gap-2">
            <span class="grid size-8 shrink-0 place-items-center rounded-xl bg-saffron-400/25 text-saffron-800"><x-icon name="percent" class="size-4" /></span>
            <h2 id="offers-heading" class="text-sm font-semibold tracking-tight text-saffron-900">{{ __('Offers') }}</h2>
        </div>
        <ul class="mt-3 grid gap-2.5 sm:grid-cols-2">
            @foreach ($offers as $offer)
                <li class="rounded-xl border border-saffron-200/80 bg-white/90 px-4 py-3 text-sm">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <span class="font-semibold text-ink">{{ $offer->title }}</span>
                        <span class="rounded-full bg-saffron-100 px-2.5 py-0.5 text-xs font-semibold text-saffron-800">
                            {{ $offer->discount_type->value === 'percent' ? rtrim(rtrim((string) $offer->discount_value, '0'), '.').'% '.__('off') : '৳'.number_format((float) $offer->discount_value, 2).' '.__('off') }}
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-muted">
                        @if ((float) $offer->min_subtotal > 0){{ __('on orders of ৳:amount or more', ['amount' => number_format((float) $offer->min_subtotal, 2)]) }} · @endif{{ __('until :date', ['date' => $offer->ends_at->timezone($mall->timezone)->format('d M Y')]) }}
                    </p>
                    @if ($offer->description)
                        <p class="mt-1.5 text-xs leading-relaxed text-slate-600">{{ $offer->description }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif

@if ($only === null || $only === 'services')
    @if ($shop->status->value === 'active' && Route::has('orders.create'))
        <section class="rounded-[22px] border border-slate-200/90 bg-white p-5 shadow-card" aria-label="{{ __('Order from this shop') }}" data-integration="orders">
            <div class="flex items-start gap-3">
                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand-50 text-brand-600"><x-icon name="bag" class="size-5" /></span>
                <div class="min-w-0 flex-1">
                    <h2 class="text-sm font-semibold text-ink">{{ __('Reserve or order ahead') }}</h2>
                    <p class="mt-1 text-xs leading-5 text-muted">{{ __('Reserve goods or order ahead and collect them at the shop.') }}</p>
                </div>
            </div>
            <div class="mt-4">
                @auth
                    <a href="{{ route('orders.create', ['publicMall' => $mall->slug, 'publicShop' => $shop->slug]) }}" class="flex w-full items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-700">{{ __('Order from this shop') }}</a>
                @else
                    <a href="{{ route('login') }}" class="flex w-full items-center justify-center gap-2 rounded-xl border border-brand-600 px-4 py-2.5 text-sm font-semibold text-brand-700 transition hover:bg-brand-50">{{ __('Sign in to order') }}</a>
                @endauth
            </div>
        </section>
    @endif

    @if (Route::has('support.create'))
        <section class="rounded-[22px] border border-slate-200/90 bg-white p-5 shadow-card" aria-label="{{ __('Contact the shop') }}" data-integration="support">
            <div class="flex items-start gap-3">
                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-700"><x-icon name="message" class="size-5" /></span>
                <div class="min-w-0 flex-1">
                    <h2 class="text-sm font-semibold text-ink">{{ __('Need help?') }}</h2>
                    <p class="mt-1 text-xs leading-5 text-muted">{{ __('Ask a question or report a problem; the shop answers in your account.') }}</p>
                </div>
            </div>
            <div class="mt-4">
                @auth
                    <a href="{{ route('support.create', ['publicMall' => $mall->slug, 'publicShop' => $shop->slug]) }}" class="flex w-full items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-ink transition hover:border-brand-500 hover:text-brand-700">{{ __('Contact the shop') }}</a>
                @else
                    <a href="{{ route('login') }}" class="flex w-full items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-brand-700 transition hover:border-brand-500 hover:bg-brand-50">{{ __('Sign in to contact the shop') }}</a>
                @endauth
            </div>
        </section>
    @endif
@endif
