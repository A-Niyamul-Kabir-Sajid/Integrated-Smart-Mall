@php
    $isNew = ! $display->exists;
    $schedule = $display->schedule;
    $shown = old('shown', $schedule === null ? 'always' : $schedule['type']);
@endphp

<x-layouts.staff :title="($isNew ? __('Add ad or sign') : $display->text)" :mall="$mall">
    <div class="mx-auto max-w-2xl px-4 py-8">
        <a href="{{ route('mall-admin.map-displays.index', $mall) }}" class="text-sm font-medium text-brand-700 hover:underline">&larr; {{ __('Map ads and signs') }}</a>
        <h1 class="mt-2 text-2xl font-semibold">{{ $isNew ? __('Add ad or sign') : __('Edit :text', ['text' => $display->text]) }}</h1>
        <p class="mt-1 text-sm text-slate-600">{{ __('Where it stands, its size and its colours are set in the map service\'s 3D editor.') }}</p>

        @error('business') <p class="mt-4 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ $message }}</p> @enderror

        <form method="POST" enctype="multipart/form-data" action="{{ $isNew ? route('mall-admin.map-displays.store', $mall) : route('mall-admin.map-displays.update', [$mall, $display]) }}" class="mt-6 space-y-4 rounded-xl border border-slate-200 bg-white p-6">
            @csrf
            @unless ($isNew) @method('PUT') @endunless

            <fieldset>
                <legend class="text-sm font-medium">{{ __('Kind') }}</legend>
                <div class="mt-1 flex flex-wrap gap-4 text-sm">
                    @foreach ($kinds as $kind)
                        <label class="flex items-center gap-2">
                            <input type="radio" name="kind" value="{{ $kind->value }}" @checked(old('kind', $display->kind?->value) === $kind->value) class="accent-brand-600">
                            {{ __($kind->label()) }}
                        </label>
                    @endforeach
                </div>
                @error('kind') <p class="mt-1 text-sm text-rose-700">{{ $message }}</p> @enderror
            </fieldset>

            <x-form-field name="text" :label="__('Text')" :value="$display->text" required maxlength="60" :placeholder="__('e.g. Winter sale')" />
            <x-form-field name="subtitle" :label="__('Second line (optional)')" :value="$display->subtitle" maxlength="80" :placeholder="__('e.g. Level 1, all week')" />

            <div>
                <label for="shop_id" class="block text-sm font-medium">{{ __('Attach to shop (optional)') }}</label>
                <select id="shop_id" name="shop_id" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                    <option value="">{{ __('Mall advertisement / general (not attached to a shop)') }}</option>
                    @foreach ($shops ?? [] as $shop)
                        @php
                            $codes = $shop->units->pluck('unit_code')->filter()->implode(', ');
                        @endphp
                        <option value="{{ $shop->getKey() }}" @selected(old('shop_id', $display->shop_id) === $shop->getKey())>
                            {{ $shop->name }}@if ($codes !== '') ({{ $codes }})@endif
                        </option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-slate-500">{{ __('Leave empty for a mall advertisement, or pick a shop to attach this advertisement or sign to that shop.') }}</p>
                @error('shop_id') <p class="mt-1 text-sm text-rose-700">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="picture" class="block text-sm font-medium">{{ $picture ? __('Replace the picture (optional)') : __('Picture (optional)') }}</label>
                @if ($picture)
                    <img src="{{ $picture }}" alt="{{ __('Current picture') }}" class="mt-1 h-24 rounded object-cover">
                @endif
                <input id="picture" name="picture" type="file" accept="image/png,image/jpeg,image/webp" class="mt-1 block w-full text-sm">
                <p class="mt-1 text-xs text-slate-500">{{ __('PNG, JPEG or WebP, under :size KB.', ['size' => \App\Modules\MallOwnerAdmin\Services\MapDisplayService::MAX_PICTURE_KB]) }}</p>
                @error('picture') <p class="mt-1 text-sm text-rose-700">{{ $message }}</p> @enderror
                @if ($picture)
                    <label class="mt-2 flex items-center gap-2 text-sm">
                        <input type="checkbox" name="remove_picture" value="1" @checked(old('remove_picture')) class="size-4 accent-brand-600">
                        {{ __('Remove the picture') }}
                    </label>
                @endif
            </div>

            <fieldset>
                <legend class="text-sm font-medium">{{ __('Shown') }}</legend>
                <div class="mt-1 space-y-2 text-sm">
                    <label class="flex items-center gap-2"><input type="radio" name="shown" value="always" @checked($shown === 'always') class="accent-brand-600"> {{ __('All the time') }}</label>
                    <div class="flex flex-wrap items-center gap-2">
                        <label class="flex items-center gap-2"><input type="radio" name="shown" value="daily" @checked($shown === 'daily') class="accent-brand-600"> {{ __('Every day, from') }}</label>
                        <input type="time" name="opens" value="{{ old('opens', $schedule['opens'] ?? '10:00') }}" aria-label="{{ __('Opens') }}" class="rounded-lg px-2 py-1 ring-1 ring-slate-300">
                        <span>{{ __('to') }}</span>
                        <input type="time" name="closes" value="{{ old('closes', $schedule['closes'] ?? '22:00') }}" aria-label="{{ __('Closes') }}" class="rounded-lg px-2 py-1 ring-1 ring-slate-300">
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <label class="flex items-center gap-2"><input type="radio" name="shown" value="once" @checked($shown === 'once') class="accent-brand-600"> {{ __('Only from') }}</label>
                        <input type="datetime-local" name="starts_at" value="{{ old('starts_at', $schedule['start'] ?? '') }}" aria-label="{{ __('Starts') }}" class="rounded-lg px-2 py-1 ring-1 ring-slate-300">
                        <span>{{ __('until') }}</span>
                        <input type="datetime-local" name="ends_at" value="{{ old('ends_at', $schedule['end'] ?? '') }}" aria-label="{{ __('Ends') }}" class="rounded-lg px-2 py-1 ring-1 ring-slate-300">
                    </div>
                </div>
                <p class="mt-1 text-xs text-slate-500">{{ __('Times are the mall\'s local time (:zone). A closing time before the opening time runs past midnight.', ['zone' => $mall->timezone]) }}</p>
                @foreach (['shown', 'opens', 'closes', 'starts_at', 'ends_at'] as $field)
                    @error($field) <p class="mt-1 text-sm text-rose-700">{{ $message }}</p> @enderror
                @endforeach
            </fieldset>

            @php($isHidden = (bool) old('hidden', $display->hidden))
            <div @class([
                'rounded-xl border p-3.5',
                'border-amber-300 bg-amber-50/80' => $isHidden,
                'border-slate-200 bg-slate-50/70' => ! $isHidden,
            ])>
                <label class="flex cursor-pointer items-start gap-2.5 text-sm">
                    <input type="checkbox" name="hidden" value="1" @checked($isHidden) class="mt-0.5 size-4 accent-brand-600">
                    <span>
                        <span class="font-medium text-slate-900">{{ __('Hide it from visitors (it keeps its place on the map)') }}</span>
                        @if ($isHidden)
                            <span class="mt-0.5 block text-xs text-amber-900">{{ __('Currently hidden: visitors will not see this ad or sign until you uncheck this box, even inside its scheduled hours.') }}</span>
                        @else
                            <span class="mt-0.5 block text-xs text-slate-500">{{ __('Check this to temporarily hide it without removing its placement on the 3D map.') }}</span>
                        @endif
                    </span>
                </label>
            </div>

            <button type="submit" class="rounded-lg bg-brand-600 px-5 py-2.5 font-medium text-white hover:bg-brand-700">{{ $isNew ? __('Add ad or sign') : __('Save ad or sign') }}</button>
        </form>

        @unless ($isNew)
            <form method="POST" action="{{ route('mall-admin.map-displays.remove', [$mall, $display]) }}" class="mt-6 rounded-xl border border-rose-200 bg-white p-6" onsubmit="return confirm(@js(__('Remove “:text” from every map? It cannot be brought back.', ['text' => $display->text])))">
                @csrf
                <h2 class="font-medium">{{ __('Remove from the maps') }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ __('It leaves every map, placed or not. The record stays here but can no longer be changed.') }}</p>
                <button type="submit" class="mt-3 rounded-lg border border-rose-600 px-4 py-2 text-sm font-medium text-rose-700 hover:bg-rose-50">{{ __('Remove') }}</button>
            </form>
        @endunless
    </div>
</x-layouts.staff>
