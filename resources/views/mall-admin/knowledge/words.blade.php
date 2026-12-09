<x-layouts.staff :title="__('Words that mean the same')" :mall="$mall">
    <div class="mx-auto max-w-5xl px-4 py-8">
        <p class="text-sm text-slate-500">
            <a href="{{ route('assistant.admin.knowledge.index', $mall) }}" class="text-brand-700 hover:underline">{{ __('Assistant knowledge') }}</a>
        </p>
        <h1 class="text-2xl font-semibold">{{ $mall->name }} · {{ __('Words that mean the same') }}</h1>
        <p class="mt-1 text-sm text-slate-600">{{ __('The assistant finds a passage by its words. If visitors call something by a name your documents do not use, link the names here: a question about any of them then finds passages that use the others. Common names (toilet, washroom, restroom; lift, elevator; ATM, cash machine) are already linked.') }}</p>

        @error('business') <p class="mt-4 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ $message }}</p> @enderror
        @error('words') <p class="mt-4 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ $message }}</p> @enderror

        <form method="POST" action="{{ route('assistant.admin.knowledge.words.store', $mall) }}" class="mt-6 rounded-xl border border-slate-200 bg-white p-4">
            @csrf
            <label for="word-group-new" class="text-sm font-medium text-slate-700">{{ __('New group') }}</label>
            <p id="word-group-new-hint" class="text-xs text-slate-500">{{ __('Words or short phrases separated by commas, in English or Bangla. Example: sky court, food court, rooftop dining') }}</p>
            <div class="mt-2 flex flex-wrap gap-2">
                <input id="word-group-new" name="words" type="text" maxlength="600" required aria-describedby="word-group-new-hint"
                       value="{{ old('editing') ? '' : old('words') }}"
                       class="min-w-0 flex-1 rounded-lg bg-white px-3 py-2 ring-1 ring-slate-300 focus:ring-2 focus:ring-brand-500">
                <button type="submit" class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">{{ __('Add group') }}</button>
            </div>
        </form>

        <h2 class="mt-8 text-lg font-semibold">{{ __('This mall\'s groups') }} <span class="text-sm font-normal text-slate-500">({{ $groups->count() }} / {{ $maxGroups }})</span></h2>

        @if ($groups->isEmpty())
            <p class="mt-3 rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-slate-600">{{ __('No group yet. The assistant uses its common list only.') }}</p>
        @else
            <ul class="mt-3 divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white">
                @foreach ($groups as $group)
                    <li class="flex flex-wrap items-center gap-2 px-4 py-3">
                        <form method="POST" action="{{ route('assistant.admin.knowledge.words.update', [$mall, $group]) }}" class="flex min-w-0 flex-1 flex-wrap gap-2">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="editing" value="{{ $group->word_group_id }}">
                            <label for="word-group-{{ $group->word_group_id }}" class="sr-only">{{ __('Words in this group') }}</label>
                            <input id="word-group-{{ $group->word_group_id }}" name="words" type="text" maxlength="600" required
                                   value="{{ old('editing') === $group->word_group_id ? old('words') : implode(', ', $group->words) }}"
                                   class="min-w-0 flex-1 rounded-lg bg-white px-3 py-2 ring-1 ring-slate-300 focus:ring-2 focus:ring-brand-500">
                            <button type="submit" class="rounded-lg border border-brand-600 px-3 py-2 text-sm font-medium text-brand-700 hover:bg-brand-50">{{ __('Save') }}</button>
                        </form>
                        <form method="POST" action="{{ route('assistant.admin.knowledge.words.destroy', [$mall, $group]) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="rounded-lg border border-rose-300 px-3 py-2 text-sm font-medium text-rose-700 hover:bg-rose-50">{{ __('Remove') }}</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-layouts.staff>
