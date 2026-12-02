<?php

namespace App\Modules\ChatbotRag\Services\Generation;

use App\Modules\ChatbotRag\DTOs\GeneratedAnswerData;
use App\Modules\ChatbotRag\DTOs\GenerationRequestData;
use App\Modules\ChatbotRag\Services\Text\LanguageDetector;

/**
 * Checks a model's answer before it is shown. A model is asked to use only the sources, but asking
 * is not enforcing: an answer is accepted only when it names sources it was given, states no figure
 * that is not in them, is in the visitor's language and has a sensible length. Anything else is
 * discarded and the template driver answers.
 */
class GeneratedAnswerValidator
{
    public const EMPTY = 'empty';

    public const TOO_LONG = 'too_long';

    public const UNKNOWN_SOURCE = 'unknown_source';

    public const UNCITED = 'uncited';

    public const UNSUPPORTED_FIGURE = 'unsupported_figure';

    public const WRONG_LANGUAGE = 'wrong_language';

    private const BANGLA_DIGITS = ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'];

    public function __construct(private LanguageDetector $languages) {}

    /**
     * @return string|null The reason the answer is rejected, or null when it may be shown
     */
    public function problem(GenerationRequestData $request, GeneratedAnswerData $answer): ?string
    {
        if (array_diff($answer->cited, $request->sourceNumbers()) !== []) {
            return self::UNKNOWN_SOURCE;
        }

        if (! $answer->answerable) {
            return null;
        }

        if (trim($answer->text) === '') {
            return self::EMPTY;
        }

        if (mb_strlen($answer->text) > (int) config('assistant.max_answer_characters', 1200)) {
            return self::TOO_LONG;
        }

        if ($answer->cited === []) {
            return self::UNCITED;
        }

        if ($this->languages->detect($answer->text, $request->language) !== $request->language) {
            return self::WRONG_LANGUAGE;
        }

        return $this->hasUnsupportedFigure($request, $answer) ? self::UNSUPPORTED_FIGURE : null;
    }

    /**
     * Every numeric figure must appear in the text of a source the answer actually cites.
     */
    private function hasUnsupportedFigure(GenerationRequestData $request, GeneratedAnswerData $answer): bool
    {
        $evidence = [];

        foreach ($request->sources as $source) {
            if (in_array($source->number, $answer->cited, true)) {
                $evidence[] = $source->text;
            }
        }

        return array_diff($this->figures($answer->text), $this->figures(implode(' ', $evidence))) !== [];
    }

    /**
     * Every number in the text in one spelling: ASCII digits, no thousands separators, no trailing
     * zeros after the decimal point ("1,450.00" and "১৪৫০" are both "1450"). Compare each clock
     * time as one figure, with or without a leading zero on the hour.
     *
     * @return list<string>
     */
    private function figures(string $text): array
    {
        preg_match_all('/\d+:\d{2}(?!\d)|\d+(?:,\d{3})*(?:\.\d+)?/', strtr($text, self::BANGLA_DIGITS), $matches);

        return array_map(function (string $figure): string {
            if (str_contains($figure, ':')) {
                [$hour, $minute] = explode(':', $figure, 2);

                return (int) $hour.':'.$minute;
            }

            $figure = str_replace(',', '', $figure);

            return str_contains($figure, '.') ? rtrim(rtrim($figure, '0'), '.') : $figure;
        }, $matches[0]);
    }
}
