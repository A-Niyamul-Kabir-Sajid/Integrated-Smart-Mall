<?php

namespace App\Modules\ChatbotRag\Services\Assistant\Tools;

use App\Modules\ChatbotRag\DTOs\ToolResultData;
use App\Modules\ChatbotRag\Enums\AnswerOutcome;
use App\Modules\ChatbotRag\Services\Text\LanguageDetector;
use App\Modules\ChatbotRag\Services\Text\TextAnalyzer;
use App\Modules\MallShopDirectory\Models\Mall;
use Carbon\CarbonImmutable;

/**
 * Answers everyday general questions directly and deterministically: current day, date, time and
 * calendar facts in the mall's time zone, basic mall identity/address, and simple arithmetic or
 * discount percentages. Also guards which unanswered questions are eligible for a general-knowledge
 * model fallback versus mall-specific or real-time forecast queries that must go to the desk.
 */
class GeneralInfoTool
{
    private const DATE_AND_TIME = '/\b(date and time|day and time|time and date)\b|(?:তারিখ\s*(?:ও|এবং|আর)\s*(?:সময়|সময়)|(?:সময়|সময়)\s*(?:ও|এবং|আর)\s*তারিখ)/u';

    private const TOMORROW = '/\b(?:what|which)\s+(?:day|date)\s+(?:is|will\s+be)\s+tomorrow\b|\btomorrow(?:\'s)?\s+(?:day|date)\b|\b(?:what(?:\'s|\s+is)|tell\s+me)\s+(?:the\s+)?(?:day|date)\s+(?:for\s+)?tomorrow\b|(?:আগামীকাল|(?<!গত)কালকের|(?<!গত)কাল)\s*(?:কি|কী|কোন)\s*বার|(?:আগামীকাল|(?<!গত)কালকের|(?<!গত)কাল)\s*(?:কত\s*)?তারিখ/u';

    private const YESTERDAY = '/\b(?:what|which)\s+(?:day|date)\s+was\s+yesterday\b|\byesterday(?:\'s)?\s+(?:day|date)\b|\b(?:what(?:\'s|\s+was)|tell\s+me)\s+(?:the\s+)?(?:day|date)\s+(?:for\s+)?yesterday\b|গতকাল(?:কের)?\s*(?:কি|কী|কোন)\s*বার|গতকাল(?:কের)?\s*(?:কত\s*)?তারিখ/u';

    private const TODAY = '/\b(?:what|which)\s+(?:day|date)\s+is\s+(?:it\s+)?today\b|\b(?:what|which)\s+(?:day|date)\s+is\s+it\b|\bwhat(?:\'s|\s+is)\s+(?:today(?:\'s)?|the)\s+(?:day|date)\b|\bwhat\s+day\s+of\s+(?:the\s+)?week\b|\bwhat(?:\'s|\s+is)\s+today\b|\b(?:today(?:\'s)?\s+(?:day|date)|current\s+date)\b|\btell\s+me\s+(?:today(?:\'s)?|the)\s+(?:day|date)\b|আজ(?:কে|কের)?\s*(?:কি|কী|কোন)\s*বার|আজ(?:কে|কের)?\s*(?:কত\s*)?তারিখ/u';

    private const CURRENT_TIME = '/\bwhat\s+time\s+is\s+it(?:\s+(?:now|right\s+now|currently|here))?\b|\bwhat(?:\'s|\s+is)\s+the\s+(?:current\s+|local\s+)?time(?:\s+(?:now|right\s+now|here))?\b|\btell\s+me\s+the\s+(?:current\s+|local\s+)?time\b|^(?:current\s+time|local\s+time|time\s+now|time\s+right\s+now)[\s.!?]*$|(?:এখন\s*|বর্তমান\s*)?(?:কয়টা|কয়টা)\s*বাজে|(?:এখন\s*|বর্তমান\s*)?(?:সময়|সময়)\s*কত/u';

    private const CURRENT_MONTH = '/\b(?:what|which)\s+month\s+is\s+(?:it|this)\b|\bcurrent\s+month\b|এখন\s*কোন\s*মাস/u';

    private const CURRENT_YEAR = '/\b(?:what|which)\s+year\s+is\s+(?:it|this)\b|\bcurrent\s+year\b|এখন\s*(?:কত|কোন)\s*সাল/u';

    private const LEAP_YEAR = '/\bis\s+(?:this(?:\s+year)?|the\s+current\s+year|(\d{4}))\s+(?:a\s+)?leap\s+year\b/u';

    private const DAYS_IN_WEEK = '/\bhow\s+many\s+days\s+(?:are\s+)?(?:there\s+)?in\s+(?:a|one)\s+week\b/u';

    private const MONTHS_IN_YEAR = '/\bhow\s+many\s+months\s+(?:are\s+)?(?:there\s+)?in\s+(?:a|one)\s+year\b/u';

    private const DAYS_IN_MONTH = '/\bhow\s+many\s+days\s+(?:are\s+)?(?:there\s+)?in\s+(?:this|the\s+current)\s+month\b/u';

    private const MALL_IDENTITY = '/\b(?:which|what)\s+mall\s+is\s+this\b|\bwhat(?:\'s|\s+is)\s+the\s+name\s+of\s+(?:this|the)\s+mall\b|^where\s+am\s+i[\s.!?]*$|(?:এটা|এটি)\s*কোন\s*মল|এই\s*মলের\s*নাম\s*(?:কি|কী)/u';

    private const MALL_ADDRESS = '/\bwhat(?:\'s|\s+is)\s+(?:this\s+|the\s+)?mall(?:\'s)?\s+address\b|\bwhere\s+is\s+(?:this|the)\s+mall(?:\s+located)?\b|^mall\s+(?:address|location)[\s.!?]*$|(?:এই\s*)?মলের\s*ঠিকানা|(?:এই\s*)?মল\s*(?:কোথায়|কোথায়)/u';

    private const PERCENT_EXPR = '/^(?:(?:what(?:\'s|\s+is)|how\s+much\s+is|calculate|compute|solve)\s+)?(\d+(?:\.\d+)?)\s*%\s*(of|off)\s*(?:(?:bdt|tk|taka|৳)\s*)?(\d+(?:,\d{3})*(?:\.\d+)?)[\s.!?।]*$/u';

    private const ARITHMETIC_EXPR = '/^(?:(?:what(?:\'s|\s+is)|how\s+much\s+is|calculate|compute|solve)\s+)?(\d+(?:,\d{3})*(?:\.\d+)?)\s*([+\-*x×\/÷])\s*(\d+(?:,\d{3})*(?:\.\d+)?)[\s.!?।]*$/u';

    /**
     * Questions that ask about mall-specific facts, availability, facilities, internal procedures
     * or real-time forecasts must never be guessed by a general-knowledge fallback.
     */
    private const MALL_OR_FORECAST_GUARD = '/\b(this mall|the mall|in the mall|at the mall|mall\'s|on the roof|rooftop|basement|parking|floor|unit|shop|shops|store|stores|tenant|escalator|elevator|lift|wifi|wi-fi|loading dock|gate code|code word|handbook|fit-out|lost and found|bowling alley|skating rink|cinema|food court|opening hours|closing time|return policy|refund|smoke|smoking|pets?|umbrella|helicopter|is there|are there|do you have|does (?:the|this) mall have|can i (?:park|bring|borrow|land|smoke|return)|weather|rain|raining|forecast|temperature|humidity|storm|traffic|stock price|live score)\b|মল|মলে|মলের|দোকান|পার্কিং|ওয়াইফাই|হেলিকপ্টার|ছাদে|বৃষ্টি|আবহাওয়া/u';

    private const BANGLA_DAYS = [
        0 => 'রবিবার',
        1 => 'সোমবার',
        2 => 'মঙ্গলবার',
        3 => 'বুধবার',
        4 => 'বৃহস্পতিবার',
        5 => 'শুক্রবার',
        6 => 'শনিবার',
    ];

    private const BANGLA_MONTHS = [
        1 => 'জানুয়ারি',
        2 => 'ফেব্রুয়ারি',
        3 => 'মার্চ',
        4 => 'এপ্রিল',
        5 => 'মে',
        6 => 'জুন',
        7 => 'জুলাই',
        8 => 'আগস্ট',
        9 => 'সেপ্টেম্বর',
        10 => 'অক্টোবর',
        11 => 'নভেম্বর',
        12 => 'ডিসেম্বর',
    ];

    private const ASCII_TO_BANGLA_DIGITS = ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯'];

    public function __construct(private TextAnalyzer $analyzer) {}

    public function canHandle(string $normalisedQuestion): bool
    {
        return preg_match(self::DATE_AND_TIME, $normalisedQuestion) === 1
            || preg_match(self::TOMORROW, $normalisedQuestion) === 1
            || preg_match(self::YESTERDAY, $normalisedQuestion) === 1
            || preg_match(self::TODAY, $normalisedQuestion) === 1
            || preg_match(self::CURRENT_TIME, $normalisedQuestion) === 1
            || preg_match(self::CURRENT_MONTH, $normalisedQuestion) === 1
            || preg_match(self::CURRENT_YEAR, $normalisedQuestion) === 1
            || preg_match(self::LEAP_YEAR, $normalisedQuestion) === 1
            || preg_match(self::DAYS_IN_WEEK, $normalisedQuestion) === 1
            || preg_match(self::MONTHS_IN_YEAR, $normalisedQuestion) === 1
            || preg_match(self::DAYS_IN_MONTH, $normalisedQuestion) === 1
            || preg_match(self::MALL_IDENTITY, $normalisedQuestion) === 1
            || preg_match(self::MALL_ADDRESS, $normalisedQuestion) === 1
            || preg_match(self::PERCENT_EXPR, $normalisedQuestion) === 1
            || preg_match(self::ARITHMETIC_EXPR, $normalisedQuestion) === 1;
    }

    public function isMallOrForecastQuestion(string $question, Mall $mall): bool
    {
        $text = $this->analyzer->normalise($question);

        if (preg_match(self::MALL_OR_FORECAST_GUARD, $text) === 1) {
            return true;
        }

        $mallName = $this->analyzer->normalise((string) $mall->name);

        return $mallName !== '' && str_contains($text, $mallName);
    }

    public function run(Mall $mall, string $question, string $language): ToolResultData
    {
        $text = $this->analyzer->normalise($question);
        $now = CarbonImmutable::now($mall->timezone ?: config('app.timezone', 'UTC'));

        if (preg_match(self::DATE_AND_TIME, $text) === 1) {
            return $this->answer($this->formatDateAndTime($now, $mall, $language));
        }

        if (preg_match(self::YESTERDAY, $text) === 1) {
            $yesterday = $now->subDay();

            return $this->answer($language === LanguageDetector::BANGLA
                ? sprintf('গতকাল %s ছিল।', $this->banglaDate($yesterday))
                : sprintf('Yesterday was %s.', $yesterday->format('l, j F Y')));
        }

        if (preg_match(self::TOMORROW, $text) === 1) {
            $tomorrow = $now->addDay();

            return $this->answer($language === LanguageDetector::BANGLA
                ? sprintf('আগামীকাল %s।', $this->banglaDate($tomorrow))
                : sprintf('Tomorrow is %s.', $tomorrow->format('l, j F Y')));
        }

        if (preg_match(self::TODAY, $text) === 1) {
            return $this->answer($language === LanguageDetector::BANGLA
                ? sprintf('আজ %s।', $this->banglaDate($now))
                : sprintf('Today is %s.', $now->format('l, j F Y')));
        }

        if (preg_match(self::CURRENT_TIME, $text) === 1) {
            return $this->answer($this->formatCurrentTime($now, $mall, $language));
        }

        if (preg_match(self::CURRENT_MONTH, $text) === 1) {
            return $this->answer($language === LanguageDetector::BANGLA
                ? sprintf('এখন %s %s (%s)।', self::BANGLA_MONTHS[$now->month], $this->banglaDigits((string) $now->year), $this->banglaDate($now))
                : sprintf('It is currently %s (%s).', $now->format('F Y'), $now->format('l, j F Y')));
        }

        if (preg_match(self::CURRENT_YEAR, $text) === 1) {
            return $this->answer($language === LanguageDetector::BANGLA
                ? sprintf('বর্তমান সাল %s (%s)।', $this->banglaDigits((string) $now->year), $this->banglaDate($now))
                : sprintf('The current year is %s (%s).', $now->format('Y'), $now->format('l, j F Y')));
        }

        if (preg_match(self::LEAP_YEAR, $text, $match) === 1) {
            $year = ! empty($match[1]) ? (int) $match[1] : $now->year;
            $isLeap = CarbonImmutable::create($year, 1, 1)->isLeapYear();

            return $this->answer($isLeap
                ? __('Yes, :year is a leap year (366 days).', ['year' => $year], $language)
                : __('No, :year is not a leap year (365 days).', ['year' => $year], $language));
        }

        if (preg_match(self::DAYS_IN_WEEK, $text) === 1) {
            return $this->answer(__('There are 7 days in a week.', [], $language));
        }

        if (preg_match(self::MONTHS_IN_YEAR, $text) === 1) {
            return $this->answer(__('There are 12 months in a year.', [], $language));
        }

        if (preg_match(self::DAYS_IN_MONTH, $text) === 1) {
            return $this->answer($language === LanguageDetector::BANGLA
                ? sprintf('%s %s মাসে %s দিন আছে।', self::BANGLA_MONTHS[$now->month], $this->banglaDigits((string) $now->year), $this->banglaDigits((string) $now->daysInMonth))
                : sprintf('%s has %d days.', $now->format('F Y'), $now->daysInMonth));
        }

        if (preg_match(self::MALL_IDENTITY, $text) === 1) {
            $location = $this->mallLocation($mall);

            if ($location !== null) {
                return $this->answer(__('You are using the assistant for :mall, located at :location.', ['mall' => $mall->name, 'location' => $location], $language));
            }

            return $this->answer(__('You are using the assistant for :mall.', ['mall' => $mall->name], $language));
        }

        if (preg_match(self::MALL_ADDRESS, $text) === 1) {
            $location = $this->mallLocation($mall);

            if ($location !== null) {
                return $this->answer(__(':mall is located at :location.', ['mall' => $mall->name, 'location' => $location], $language));
            }

            return ToolResultData::nothing();
        }

        if (($calculation = $this->calculate($text, $language)) !== null) {
            return $this->answer($calculation);
        }

        return ToolResultData::nothing();
    }

    private function answer(string $text): ToolResultData
    {
        return new ToolResultData(AnswerOutcome::Answered, fixedText: $text);
    }

    private function formatCurrentTime(CarbonImmutable $now, Mall $mall, string $language): string
    {
        $tz = $mall->timezone ?: $now->timezoneName;

        if ($language === LanguageDetector::BANGLA) {
            return sprintf('মলের ঘড়িতে এখন %s (%s)।', $this->banglaDigits($now->format('H:i')), $tz);
        }

        return sprintf("It is currently %s (%s) by the mall's clock (%s).", $now->format('g:i A'), $now->format('H:i'), $tz);
    }

    private function formatDateAndTime(CarbonImmutable $now, Mall $mall, string $language): string
    {
        $tz = $mall->timezone ?: $now->timezoneName;

        if ($language === LanguageDetector::BANGLA) {
            return sprintf('এখন %s, সময় %s (%s)।', $this->banglaDate($now), $this->banglaDigits($now->format('H:i')), $tz);
        }

        return sprintf('It is %s, %s (%s, %s).', $now->format('l, j F Y'), $now->format('g:i A'), $now->format('H:i'), $tz);
    }

    private function banglaDate(CarbonImmutable $date): string
    {
        return sprintf(
            '%s, %s %s %s',
            self::BANGLA_DAYS[$date->dayOfWeek],
            $this->banglaDigits((string) $date->day),
            self::BANGLA_MONTHS[$date->month],
            $this->banglaDigits((string) $date->year),
        );
    }

    private function banglaDigits(string $value): string
    {
        return strtr($value, self::ASCII_TO_BANGLA_DIGITS);
    }

    private function mallLocation(Mall $mall): ?string
    {
        $parts = array_values(array_filter([
            filled($mall->address) ? trim((string) $mall->address) : null,
            filled($mall->city) ? trim((string) $mall->city) : null,
        ]));

        if ($parts === []) {
            return null;
        }

        if (count($parts) === 2 && str_contains(mb_strtolower($parts[0]), mb_strtolower($parts[1]))) {
            return $parts[0];
        }

        return implode(', ', $parts);
    }

    private function calculate(string $text, string $language): ?string
    {
        if (preg_match(self::PERCENT_EXPR, $text, $match) === 1) {
            $percent = (float) $match[1];
            $mode = $match[2];
            $base = (float) str_replace(',', '', $match[3]);

            if (! is_finite($percent) || ! is_finite($base) || $percent > 1_000_000 || $base > 1_000_000_000) {
                return null;
            }

            $part = ($percent / 100) * $base;

            if ($mode === 'off') {
                $final = $base - $part;

                return $language === LanguageDetector::BANGLA
                    ? sprintf('%s-এর উপর %s%% ছাড়ে দাম হয় %s (সাশ্রয় %s)।', $this->banglaDigits($this->formatNumber($base)), $this->banglaDigits($this->formatNumber($percent)), $this->banglaDigits($this->formatNumber($final)), $this->banglaDigits($this->formatNumber($part)))
                    : sprintf('%s%% off %s is %s (you save %s).', $this->formatNumber($percent), $this->formatNumber($base), $this->formatNumber($final), $this->formatNumber($part));
            }

            return $language === LanguageDetector::BANGLA
                ? sprintf('%s-এর %s%% হলো %s।', $this->banglaDigits($this->formatNumber($base)), $this->banglaDigits($this->formatNumber($percent)), $this->banglaDigits($this->formatNumber($part)))
                : sprintf('%s%% of %s is %s.', $this->formatNumber($percent), $this->formatNumber($base), $this->formatNumber($part));
        }

        if (preg_match(self::ARITHMETIC_EXPR, $text, $match) !== 1) {
            return null;
        }

        $left = (float) str_replace(',', '', $match[1]);
        $op = $match[2];
        $right = (float) str_replace(',', '', $match[3]);

        if (! is_finite($left) || ! is_finite($right) || abs($left) > 1_000_000_000 || abs($right) > 1_000_000_000) {
            return null;
        }

        if (in_array($op, ['/', '÷'], true) && $right == 0.0) {
            return __('Division by zero is undefined.', [], $language);
        }

        $result = match ($op) {
            '+' => $left + $right,
            '-' => $left - $right,
            '*', 'x', '×' => $left * $right,
            '/', '÷' => $left / $right,
            default => null,
        };

        if ($result === null || ! is_finite($result)) {
            return null;
        }

        $symbol = match ($op) {
            '*', 'x' => '×',
            '/' => '÷',
            default => $op,
        };

        $formatted = sprintf('%s %s %s = %s', $this->formatNumber($left), $symbol, $this->formatNumber($right), $this->formatNumber($result));

        return $language === LanguageDetector::BANGLA
            ? $this->banglaDigits($formatted).'।'
            : $formatted.'.';
    }

    private function formatNumber(float $number): string
    {
        if (abs($number - round($number)) < 1e-9) {
            return number_format(round($number), 0);
        }

        return rtrim(rtrim(number_format($number, 4), '0'), '.');
    }
}
