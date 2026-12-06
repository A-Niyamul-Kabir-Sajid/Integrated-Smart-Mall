<x-layouts.staff :title="__('Map ads and signs')" :mall="$mall">
    <div class="mx-auto max-w-5xl px-4 py-8">
        <p class="text-sm text-slate-500">{{ __('Mall administration') }}</p>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold">{{ $mall->name }} · {{ __('Map ads and signs') }}</h1>
            <a href="{{ route('mall-admin.map-displays.create', $mall) }}" class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">{{ __('Add ad or sign') }}</a>
        </div>
        <p class="mt-1 text-sm text-slate-600">{{ __('Ads and signs shown on the mall\'s indoor map. Their text, picture and hours are kept here; an administrator places each one in the map service\'s 3D editor. Visitors see only placed ones that are not hidden, and only within their hours.') }}</p>

        @error('business') <p class="mt-4 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ $message }}</p> @enderror

        @if ($displays->isEmpty())
            <p class="mt-6 rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-slate-600">{{ __('No ads or signs yet.') }}</p>
        @else
            <div class="mt-6 overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                        <tr>
                            <th scope="col" class="px-4 py-2">{{ __('Picture') }}</th>
                            <th scope="col" class="px-4 py-2">{{ __('Text') }}</th>
                            <th scope="col" class="px-4 py-2">{{ __('Kind') }}</th>
                            <th scope="col" class="px-4 py-2">{{ __('Shown') }}</th>
                            <th scope="col" class="px-4 py-2"><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($displays as $display)
                            <tr @class(['opacity-60' => $display->isRemoved()])>
                                <td class="px-4 py-2">
                                    @if ($url = $service->pictureUrl($display))
                                        <img src="{{ $url }}" alt="" class="size-12 rounded object-cover">
                                    @else
                                        <span class="text-xs text-slate-400">{{ __('None') }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2">
                                    <span class="font-medium">{{ $display->text }}</span>
                                    @if ($display->subtitle !== '')
                                        <span class="block text-xs text-slate-500">{{ $display->subtitle }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2">{{ __($display->kind->label()) }}</td>
                                <td class="px-4 py-2">
                                    @if ($display->isRemoved())
                                        {{ __('Removed :date', ['date' => $display->removed_at->timezone($mall->timezone)->format('d M Y')]) }}
                                    @elseif ($display->hidden)
                                        {{ __('Hidden') }}
                                    @elseif ($display->schedule === null)
                                        {{ __('All the time') }}
                                    @elseif ($display->schedule['type'] === 'daily')
                                        {{ __('Every day :opens–:closes', ['opens' => $display->schedule['opens'], 'closes' => $display->schedule['closes']]) }}
                                    @else
                                        {{ __(':start to :end', ['start' => str_replace('T', ' ', $display->schedule['start']), 'end' => str_replace('T', ' ', $display->schedule['end'])]) }}
                                    @endif
                                </td>
                                <td class="px-4 py-2 text-right">
                                    @unless ($display->isRemoved())
                                        <a href="{{ route('mall-admin.map-displays.edit', [$mall, $display]) }}" class="font-medium text-brand-700 hover:underline" aria-label="{{ __('Edit :text', ['text' => $display->text]) }}">{{ __('Edit') }}</a>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-layouts.staff>
