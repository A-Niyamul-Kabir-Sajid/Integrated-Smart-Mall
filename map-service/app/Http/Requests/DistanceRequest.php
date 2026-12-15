<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A distances question (ISM-206): from one place to up to 50 places at
 * once, each answered on its own, optionally step-free, by time (default)
 * or distance, with floors the visitor cannot see left out.
 */
class DistanceRequest extends FormRequest
{
    public const MAX_DESTINATIONS = 50;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('to'))) {
            $this->merge(['to' => [$this->input('to')]]);
        }
        if (is_string($this->input('hidden_floors'))) {
            $this->merge(['hidden_floors' => [$this->input('hidden_floors')]]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'string', 'max:200'],
            'to' => ['required', 'array', 'min:1', 'max:'.self::MAX_DESTINATIONS],
            'to.*' => ['required', 'string', 'max:200'],
            'step_free' => ['nullable', 'boolean'],
            'cost' => ['nullable', 'in:time,distance'],
            'hidden_floors' => ['nullable', 'array', 'max:50'],
            'hidden_floors.*' => ['string', 'max:20'],
        ];
    }

    /**
     * @return list<string>
     */
    public function destinations(): array
    {
        return array_values(array_map('strval', $this->validated('to')));
    }

    /**
     * @return list<string>
     */
    public function hiddenFloors(): array
    {
        return array_values(array_map('strval', $this->validated('hidden_floors') ?? []));
    }

    public function stepFree(): bool
    {
        return $this->boolean('step_free');
    }

    /**
     * @return 'time'|'distance'
     */
    public function cost(): string
    {
        return $this->validated('cost') === 'distance' ? 'distance' : 'time';
    }
}
