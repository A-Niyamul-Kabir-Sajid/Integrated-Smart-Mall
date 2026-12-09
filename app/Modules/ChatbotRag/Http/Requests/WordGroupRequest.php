<?php

namespace App\Modules\ChatbotRag\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * One group of words that mean the same, written as a line: "powder room, toilet, ladies". The
 * route's administer-mall check and WordGroupService decide whether the administrator may save it;
 * the service also reads the line into its entries.
 */
class WordGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'words' => ['required', 'string', 'max:600'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'words.required' => __('Write the words that mean the same, separated by commas.'),
        ];
    }

    public function line(): string
    {
        return (string) $this->validated('words');
    }
}
