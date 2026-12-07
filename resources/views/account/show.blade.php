<x-layouts.customer :title="__('Your account')">
    @php
        $accountSections = [
            [
                'id' => 'account-shopping',
                'title' => __('Shopping'),
                'links' => [
                    ['orders.index', __('Orders'), 'bag'],
                    ['account.purchases.index', __('Purchases'), 'receipt'],
                    ['account.saved', __('Saved'), 'heart'],
                    ['account.lists.index', __('Shopping lists'), 'clipboard'],
                    ['account.reviews', __('Your reviews'), 'star'],
                ],
            ],
            [
                'id' => 'account-settings',
                'title' => __('Account settings'),
                'links' => [
                    ['account.preferences.edit', __('Preferences'), 'wrench'],
                    ['account.password.edit', __('Change password'), 'shield'],
                ],
            ],
            [
                'id' => 'account-help',
                'title' => __('Mall services'),
                'links' => [
                    ['support.index', __('Support'), 'message'],
                    ['account.complaints.index', __('Complaints'), 'warning'],
                    ['shop-applications.index', __('Shop applications'), 'shops'],
                ],
            ],
        ];

        $profileDetails = [
            [__('Name'), $user->display_name],
            [__('Email'), $user->email ?? '?'],
            [__('Mobile number'), $user->phone ?? '?'],
            [__('Member since'), $user->created_at->timezone('Asia/Dhaka')->format('d M Y')],
        ];
    @endphp

    <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 sm:py-12 lg:px-8">
        <h1 class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ __('Your account') }}</h1>

        <div class="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
            <section class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" aria-labelledby="account-profile">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                    <h2 id="account-profile" class="text-lg font-semibold">{{ __('Profile details') }}</h2>
                    <a href="{{ route('account.profile.edit') }}" class="inline-flex min-h-11 items-center rounded-lg bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700">
                        {{ __('Edit profile') }}
                    </a>
                </div>

                <dl class="divide-y divide-slate-100">
                    @foreach ($profileDetails as [$label, $value])
                        <div class="grid gap-1 px-5 py-4 sm:grid-cols-[8rem_minmax(0,1fr)] sm:gap-4">
                            <dt class="text-sm text-slate-600">{{ $label }}</dt>
                            <dd class="min-w-0 text-sm font-medium wrap-anywhere text-slate-900">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            <nav aria-label="{{ __('Account links') }}" class="grid min-w-0 gap-3">
                @foreach ($accountSections as $section)
                    @php($links = array_filter($section['links'], fn ($link) => Route::has($link[0])))
                    @if ($links !== [])
                        <section class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" aria-labelledby="{{ $section['id'] }}">
                            <h2 id="{{ $section['id'] }}" class="border-b border-slate-100 px-5 py-3 text-sm font-semibold text-slate-900">
                                {{ $section['title'] }}
                            </h2>
                            <ul class="grid gap-1 p-2 sm:grid-cols-2">
                                @foreach ($links as [$route, $label, $icon])
                                    <li class="min-w-0">
                                        <a href="{{ route($route) }}" class="group flex min-h-11 items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-slate-700 hover:bg-brand-50 hover:text-brand-900 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-700">
                                            <x-icon :name="$icon" class="size-5 shrink-0 text-brand-700" />
                                            <span class="min-w-0 flex-1 wrap-anywhere">{{ $label }}</span>
                                            <x-icon name="arrow-right" class="size-4 shrink-0 text-slate-400 group-hover:text-brand-700" />
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                @endforeach
            </nav>
        </div>

        @if (isset($moderatedMalls) && $moderatedMalls->isNotEmpty() && Route::has('moderation.index'))
            <section class="mt-8" aria-labelledby="moderation-heading">
                <h2 id="moderation-heading" class="text-lg font-semibold">{{ __('Malls you administer') }}</h2>
                <ul class="mt-3 divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white">
                    @foreach ($moderatedMalls as $mall)
                        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-5 py-3">
                            <span class="font-medium">{{ $mall->name }}</span>
                            <span class="flex flex-wrap gap-x-4 gap-y-2">
                                @if (Route::has('mall-admin.dashboard'))
                                    <a href="{{ route('mall-admin.dashboard', $mall) }}" class="text-sm font-medium text-brand-700 hover:underline">{{ __('Administration') }}</a>
                                @endif
                                @if (Route::has('shop-applications.admin.index'))
                                    <a href="{{ route('shop-applications.admin.index', $mall) }}" class="text-sm font-medium text-brand-700 hover:underline">{{ __('Shop applications') }}</a>
                                @endif
                                @if (Route::has('facilities.admin.index'))
                                    <a href="{{ route('facilities.admin.index', $mall) }}" class="text-sm font-medium text-brand-700 hover:underline">{{ __('Facilities') }}</a>
                                @endif
                                <a href="{{ route('moderation.index', $mall) }}" class="text-sm font-medium text-brand-700 hover:underline">{{ __('Review moderation') }}</a>
                            </span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($shopMemberships->isNotEmpty())
            <section class="mt-8" aria-labelledby="shops-heading">
                <h2 id="shops-heading" class="text-lg font-semibold">{{ __('Shops you work in') }}</h2>
                <ul class="mt-3 divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white">
                    @foreach ($shopMemberships as $membership)
                        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-5 py-3">
                            <span><span class="font-medium">{{ $membership->shop->name }}</span> <span class="text-sm text-slate-500">· {{ __($membership->role->name) }}</span></span>
                            <span class="flex flex-wrap gap-x-4 gap-y-2">
                                @if (Route::has('workspace.dashboard'))
                                    <a href="{{ route('workspace.dashboard', $membership->shop_id) }}" class="text-sm font-medium text-brand-700 hover:underline">{{ __('Workspace') }}</a>
                                @endif
                                @if (Route::has('workspace.reviews.index'))
                                    <a href="{{ route('workspace.reviews.index', $membership->shop_id) }}" class="text-sm font-medium text-brand-700 hover:underline">{{ __('Reviews') }}</a>
                                @endif
                                @if (Route::has('workspace.catalogue.index'))
                                    <a href="{{ route('workspace.catalogue.index', $membership->shop_id) }}" class="text-sm font-medium text-brand-700 hover:underline">{{ __('Manage catalogue') }}</a>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-layouts.customer>
