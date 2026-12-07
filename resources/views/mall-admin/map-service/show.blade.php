<x-layouts.staff area="admin" :title="__('Map service')" :mall="$mall">
    <div class="mx-auto max-w-4xl space-y-6 px-4 py-8 sm:px-8">
        <div>
            <p class="text-sm text-slate-500">{{ __('Mall administration') }}</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight">{{ $mall->name }} · {{ __('Map service') }}</h1>
            <p class="mt-1 text-sm text-slate-600">{{ __('Connect, test, replace, or disconnect the API key that links this mall to the separate indoor map service. Key creation, revocation, map grants, publication, shop-editor designation, and allowed embed sites remain managed in the map service.') }}</p>
        </div>

        @include('mall-admin.map-service._connection', ['mall' => $mall, 'summary' => $summary, 'compact' => false])
    </div>
</x-layouts.staff>
