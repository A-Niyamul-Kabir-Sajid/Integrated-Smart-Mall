@php
    // Days of the shared schedule: 0 Sunday … 6 Saturday, listed from Monday.
    $days = [1 => __('Monday'), 2 => __('Tuesday'), 3 => __('Wednesday'), 4 => __('Thursday'), 5 => __('Friday'), 6 => __('Saturday'), 0 => __('Sunday')];
    $types = [
        'closed' => __('Closed (no opening hours)'),
        'always' => __('Always open'),
        'once' => __('One time only'),
        'daily' => __('Every day'),
        'weekly' => __('Weekly, on chosen days'),
        'per_day' => __('Each day its own hours'),
    ];
    $chosenType = old('schedule_type', $hoursForm['type']);
    $timeInput = 'w-full rounded-lg px-3 py-2 ring-1 ring-slate-300 focus:ring-2 focus:ring-brand-500';
@endphp

<x-layouts.staff :title="__('Shop profile')">
    <div class="mx-auto max-w-3xl px-4 py-8">
        <a href="{{ route('workspace.dashboard', $shop) }}" class="text-sm font-medium text-brand-700 hover:underline">&larr; {{ $shop->name }}</a>
        <h1 class="mt-2 text-2xl font-semibold">{{ __('Shop profile and opening hours') }}</h1>

        @error('business') <p class="mt-4 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ $message }}</p> @enderror

        <form method="POST" action="{{ route('workspace.profile.update', $shop) }}" class="mt-6 space-y-4 rounded-xl border border-slate-200 bg-white p-6">
            @csrf
            @method('PUT')
            <h2 class="text-lg font-semibold">{{ __('Profile') }}</h2>
            <x-form-field name="name" :label="__('Shop name')" :value="$shop->name" required maxlength="150" />
            <x-form-field name="contact_phone" :label="__('Contact number')" :value="$shop->contact_phone" maxlength="30" />
            <div>
                <label for="description" class="block text-sm font-medium">{{ __('Description') }}</label>
                <textarea id="description" name="description" rows="3" maxlength="1000" class="mt-1 w-full rounded-lg px-3 py-2 ring-1 ring-slate-300 focus:ring-2 focus:ring-brand-500">{{ old('description', $shop->description) }}</textarea>
                @error('description') <p class="mt-1 text-sm text-rose-700">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="rounded-lg bg-brand-600 px-5 py-2 font-medium text-white hover:bg-brand-700">{{ __('Save profile') }}</button>
        </form>

        <form method="POST" action="{{ route('workspace.hours.update', $shop) }}" class="mt-6 rounded-xl border border-slate-200 bg-white p-6" data-hours-form>
            @csrf
            @method('PUT')
            <h2 class="text-lg font-semibold">{{ __('Opening hours') }}</h2>
            <p class="mt-1 text-sm text-slate-600">{{ __('Now: :hours.', ['hours' => $currentHours]) }}</p>
            <p class="mt-1 text-sm text-slate-600">{{ __('Times are in the mall timezone (:zone). A closing time earlier than the opening time runs past midnight into the next day. A day has up to :max intervals, for example a lunch break.', ['zone' => $shop->mall->timezone, 'max' => count($hoursForm['daily'])]) }}</p>
            <p class="mt-1 text-sm text-slate-600">{{ __('The mall map shows the same hours on the shop\'s entrances.') }}</p>

            <fieldset class="mt-4">
                <legend class="text-sm font-medium">{{ __('When is the shop open?') }}</legend>
                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                    @foreach ($types as $type => $label)
                        <label class="flex items-center gap-2 text-sm">
                            <input type="radio" name="schedule_type" value="{{ $type }}" @checked($chosenType === $type) class="size-4 accent-brand-600" data-schedule-choice>
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
                @error('schedule_type') <p class="mt-1 text-sm text-rose-700">{{ $message }}</p> @enderror
            </fieldset>

            <fieldset class="mt-5 rounded-lg border border-slate-200 p-4" data-schedule-part="once">
                <legend class="px-1 text-sm font-medium">{{ __('One time only') }}</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="once-start" class="block text-xs text-slate-600">{{ __('From') }}</label>
                        <input id="once-start" type="datetime-local" name="once_start" value="{{ old('once_start', $hoursForm['once_start']) }}" class="mt-1 {{ $timeInput }}">
                        @error('once_start') <p class="mt-1 text-sm text-rose-700">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="once-end" class="block text-xs text-slate-600">{{ __('Until') }}</label>
                        <input id="once-end" type="datetime-local" name="once_end" value="{{ old('once_end', $hoursForm['once_end']) }}" class="mt-1 {{ $timeInput }}">
                        @error('once_end') <p class="mt-1 text-sm text-rose-700">{{ $message }}</p> @enderror
                    </div>
                </div>
            </fieldset>

            @foreach (['daily' => __('Every day'), 'weekly' => __('Weekly, on chosen days')] as $part => $legend)
                <fieldset class="mt-5 rounded-lg border border-slate-200 p-4" data-schedule-part="{{ $part }}">
                    <legend class="px-1 text-sm font-medium">{{ $legend }}</legend>
                    @if ($part === 'weekly')
                        <div class="mb-3 flex flex-wrap gap-3">
                            @foreach ($days as $day => $dayLabel)
                                <label class="flex items-center gap-1.5 text-sm">
                                    <input type="checkbox" name="weekly_days[]" value="{{ $day }}" @checked(in_array($day, array_map('intval', (array) old('weekly_days', $hoursForm['weekly_days'])), true)) class="size-4 accent-brand-600">
                                    {{ $dayLabel }}
                                </label>
                            @endforeach
                        </div>
                    @endif
                    <div class="space-y-2" data-interval-list>
                        @foreach ($hoursForm[$part] as $row => $interval)
                            <div class="grid grid-cols-2 gap-3" data-interval>
                                <div>
                                    <label for="{{ $part }}-{{ $row }}-opens" class="block text-xs text-slate-600">{{ __('Opens') }} {{ $row + 1 }}</label>
                                    <input id="{{ $part }}-{{ $row }}-opens" type="time" name="{{ $part }}[{{ $row }}][opens]" value="{{ old("$part.$row.opens", $interval['opens']) }}" class="mt-1 {{ $timeInput }}">
                                </div>
                                <div>
                                    <label for="{{ $part }}-{{ $row }}-closes" class="block text-xs text-slate-600">{{ __('Closes') }} {{ $row + 1 }}</label>
                                    <input id="{{ $part }}-{{ $row }}-closes" type="time" name="{{ $part }}[{{ $row }}][closes]" value="{{ old("$part.$row.closes", $interval['closes']) }}" class="mt-1 {{ $timeInput }}">
                                </div>
                            </div>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach

            <fieldset class="mt-5 rounded-lg border border-slate-200 p-4" data-schedule-part="per_day">
                <legend class="px-1 text-sm font-medium">{{ __('Each day its own hours') }}</legend>
                <p class="mb-3 text-xs text-slate-600">{{ __('Leave a day empty when the shop is closed that day.') }}</p>
                <div class="space-y-4">
                    @foreach ($days as $day => $dayLabel)
                        <div class="grid gap-3 sm:grid-cols-[7rem_1fr]">
                            <p class="pt-6 text-sm font-medium">{{ $dayLabel }}</p>
                            <div class="space-y-2" data-interval-list>
                                @foreach ($hoursForm['per_day'][$day] as $row => $interval)
                                    <div class="grid grid-cols-2 gap-3" data-interval>
                                        <div>
                                            <label for="per-day-{{ $day }}-{{ $row }}-opens" class="block text-xs text-slate-600">{{ __('Opens') }} {{ $row + 1 }}</label>
                                            <input id="per-day-{{ $day }}-{{ $row }}-opens" type="time" name="per_day[{{ $day }}][{{ $row }}][opens]" value="{{ old("per_day.$day.$row.opens", $interval['opens']) }}" class="mt-1 {{ $timeInput }}">
                                        </div>
                                        <div>
                                            <label for="per-day-{{ $day }}-{{ $row }}-closes" class="block text-xs text-slate-600">{{ __('Closes') }} {{ $row + 1 }}</label>
                                            <input id="per-day-{{ $day }}-{{ $row }}-closes" type="time" name="per_day[{{ $day }}][{{ $row }}][closes]" value="{{ old("per_day.$day.$row.closes", $interval['closes']) }}" class="mt-1 {{ $timeInput }}">
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </fieldset>

            <button type="submit" class="mt-5 rounded-lg bg-brand-600 px-5 py-2 font-medium text-white hover:bg-brand-700">{{ __('Save opening hours') }}</button>
        </form>

        <script>
            // Shows only the part of the hours form for the chosen type, and one empty interval row
            // at a time with "Add an interval" for more. Without JavaScript every part is shown.
            (() => {
                const form = document.querySelector('[data-hours-form]');
                if (!form) return;
                const parts = form.querySelectorAll('[data-schedule-part]');
                const show = () => {
                    const chosen = form.querySelector('[data-schedule-choice]:checked')?.value;
                    parts.forEach((part) => { part.hidden = part.dataset.schedulePart !== chosen; });
                };
                form.querySelectorAll('[data-schedule-choice]').forEach((choice) => choice.addEventListener('change', show));
                show();

                form.querySelectorAll('[data-interval-list]').forEach((list) => {
                    const rows = [...list.querySelectorAll('[data-interval]')];
                    const filled = (row) => [...row.querySelectorAll('input')].some((input) => input.value !== '');
                    const lastFilled = rows.reduce((last, row, at) => (filled(row) ? at : last), -1);
                    rows.forEach((row, at) => { row.hidden = at > Math.max(lastFilled, 0); });
                    const add = document.createElement('button');
                    add.type = 'button';
                    add.className = 'text-sm font-medium text-brand-700 hover:underline';
                    add.textContent = @json(__('Add an interval'));
                    const update = () => { add.hidden = rows.every((row) => !row.hidden); };
                    add.addEventListener('click', () => { rows.find((row) => row.hidden).hidden = false; update(); });
                    list.append(add);
                    update();
                });
            })();
        </script>
    </div>
</x-layouts.staff>
