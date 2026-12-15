<?php

namespace App\Modules\MapsNavigation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The text of a QR code the visitor scanned to set where they are.
 */
class SetVisitorLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => __('No QR code was read. Scan the code on a location sign.'),
            'code.max' => __('This is not a Smart Mall location code. Scan the QR code on a location sign.'),
        ];
    }
}
