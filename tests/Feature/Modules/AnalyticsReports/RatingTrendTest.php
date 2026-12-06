<?php

namespace Tests\Feature\Modules\AnalyticsReports;

use App\Modules\AnalyticsReports\Services\Reporting\FeedbackInsights;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * The rating trend of the dashboards (stars per 30 days with a two-sided t-test) against values computed
 * independently with numpy least squares and a t distribution integrated numerically, and its thresholds:
 * at least 8 published reviews, spread over at least 28 days, significant below p = 0.10.
 */
class RatingTrendTest extends TestCase
{
    /**
     * @param  list<int>  $days  days after the first review
     * @param  list<int>  $ratings
     * @return list<array{shop: string, rating: int, body: string, at: CarbonImmutable}>
     */
    private function reviews(array $days, array $ratings): array
    {
        $first = CarbonImmutable::parse('2026-08-01 08:00:00', 'UTC');

        return array_map(fn (int $day, int $rating): array => ['shop' => 'S', 'rating' => $rating, 'body' => 'A review.', 'at' => $first->addDays($day)], $days, $ratings);
    }

    private function trend(array $days, array $ratings): array
    {
        return (new FeedbackInsights)->trend($this->reviews($days, $ratings));
    }

    public function test_a_clear_decline_matches_the_independent_calculation(): void
    {
        // Reference: slope -1.5734 stars per 30 days, p = 0.000541 (8 degrees of freedom).
        $trend = $this->trend([0, 5, 10, 14, 20, 25, 28, 35, 41, 50], [5, 4, 5, 4, 4, 3, 4, 3, 3, 2]);

        $this->assertTrue($trend['available']);
        $this->assertSame(10, $trend['reviews']);
        $this->assertSame(-1.57, $trend['slope_per_30_days']);
        $this->assertSame(0.0005, $trend['p_value']);
        $this->assertTrue($trend['significant']);
        $this->assertSame('down', $trend['direction']);
    }

    public function test_a_weak_rise_is_reported_but_not_called_significant(): void
    {
        // Reference: slope +0.4632 stars per 30 days, p = 0.5679 (6 degrees of freedom).
        $trend = $this->trend([0, 4, 9, 13, 18, 22, 27, 31], [3, 4, 3, 5, 4, 3, 4, 4]);

        $this->assertSame(0.46, $trend['slope_per_30_days']);
        $this->assertSame(0.5679, $trend['p_value']);
        $this->assertFalse($trend['significant']);
        $this->assertSame('up', $trend['direction']);
    }

    public function test_eight_reviews_over_exactly_28_days_are_enough(): void
    {
        // Reference: slope -0.3883 stars per 30 days, p = 0.7035.
        $trend = $this->trend([0, 3, 7, 10, 14, 17, 21, 28], [4, 5, 3, 4, 4, 5, 3, 4]);

        $this->assertTrue($trend['available']);
        $this->assertSame(-0.39, $trend['slope_per_30_days']);
        $this->assertSame(0.7035, $trend['p_value']);
    }

    public function test_seven_reviews_or_less_than_28_days_give_no_trend_and_say_why(): void
    {
        $tooFew = $this->trend([0, 10, 20, 30, 40, 50, 60], [5, 4, 4, 3, 3, 2, 1]);
        $this->assertFalse($tooFew['available']);
        $this->assertNull($tooFew['slope_per_30_days']);
        $this->assertStringContainsString('at least 8 published reviews', $tooFew['reason']);

        $tooShort = $this->trend([0, 3, 7, 10, 14, 17, 21, 27], [5, 5, 4, 4, 3, 3, 2, 1]);
        $this->assertFalse($tooShort['available']);
        $this->assertStringContainsString('less than 28 days', $tooShort['reason']);
    }

    public function test_identical_ratings_are_a_flat_trend_with_p_equal_to_one(): void
    {
        $trend = $this->trend([0, 10, 20, 30, 40, 50, 60, 70, 80, 90], array_fill(0, 10, 5));

        $this->assertSame(0.0, $trend['slope_per_30_days']);
        $this->assertSame(1.0, $trend['p_value']);
        $this->assertFalse($trend['significant']);
        $this->assertSame('flat', $trend['direction']);
    }
}
