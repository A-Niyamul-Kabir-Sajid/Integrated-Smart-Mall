<?php

namespace Tests\Unit;

use App\Services\Glb\GlbFile;
use App\Services\Glb\GlbPlanRenderer;
use App\Services\Glb\StoreyDetection;
use App\Services\Glb\StoreyDetector;
use PHPUnit\Framework\TestCase;
use Tests\Fixtures\GlbBuilder;

class GlbPlanRendererTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir().'/glb-plan-test-'.bin2hex(random_bytes(4));
        mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDir)) {
            foreach (glob($this->tempDir.'/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->tempDir);
        }
        parent::tearDown();
    }

    public function test_two_storey_glb_renders_distinct_non_occluded_plans_with_consistent_landmarks(): void
    {
        // Note: in glTF (gx, gy, gz), mall (x, y, z) = (gx, -gz, gy).
        // Floor G at z = 0 m: room x in [0, 20], y in [0, 8] (gz in [-8, 0]), with a doorway gap on the north wall at x in [9, 11], y = 8 (gz = -8), plus ceiling at z = 3.0 m.
        // Floor F1 at z = 3.4 m: shifted layout x in [4, 24], y in [2, 10] (gz in [-10, -2]), with a doorway gap on the south wall at x in [13, 15], y = 2 (gz = -2), plus ceiling at z = 6.4 m.
        $bytes = (new GlbBuilder)
            ->floor(0, -8, 20, 0, 0.0)
            ->ceiling(0, -8, 20, 0, 3.0)
            ->wall(0, 0, 20, 0, 0.0, 3.0)
            ->wall(20, 0, 20, -8, 0.0, 3.0)
            ->wall(0, -8, 9, -8, 0.0, 3.0)
            ->wall(11, -8, 20, -8, 0.0, 3.0)
            ->wall(0, -8, 0, 0, 0.0, 3.0)
            ->floor(4, -10, 24, -2, 3.4)
            ->ceiling(4, -10, 24, -2, 6.4)
            ->wall(4, -2, 13, -2, 3.4, 6.4)
            ->wall(15, -2, 24, -2, 3.4, 6.4)
            ->wall(24, -2, 24, -10, 3.4, 6.4)
            ->wall(24, -10, 4, -10, 3.4, 6.4)
            ->wall(4, -10, 4, -2, 3.4, 6.4)
            ->bytes();

        $glb = GlbFile::fromBytes($bytes);
        $detection = (new StoreyDetector)->detect($glb);
        $this->assertTrue($detection->isMultiple());
        $this->assertCount(2, $detection->elevations);

        $plans = (new GlbPlanRenderer)->render($glb, $detection, $detection->elevations, [
            ['file' => 'floors/G_plan.png', 'abs' => $this->tempDir.'/G_plan.png'],
            ['file' => 'floors/F1_plan.png', 'abs' => $this->tempDir.'/F1_plan.png'],
        ]);

        $this->assertNotNull($plans[0]);
        $this->assertNotNull($plans[1]);
        $this->assertSame($plans[0]['world_origin_x_m'], $plans[1]['world_origin_x_m']);
        $this->assertSame($plans[0]['world_origin_y_m'], $plans[1]['world_origin_y_m']);
        $this->assertSame($plans[0]['metres_per_pixel'], $plans[1]['metres_per_pixel']);

        $gPng = imagecreatefrompng($this->tempDir.'/G_plan.png');
        $f1Png = imagecreatefrompng($this->tempDir.'/F1_plan.png');
        $this->assertNotFalse($gPng);
        $this->assertNotFalse($f1Png);

        try {
            // Landmark checks using exact plan_transform: px = (x - x0)/mpp, py = (y1 - y)/mpp.
            // G interior (5, 4) -> floor colour (#F4F1EA), not occluded by G ceiling.
            $this->assertRgbClose($this->pixelAt($gPng, $plans[0], 5.0, 4.0), [244, 241, 234], 'G interior floor');
            // G doorway gap at (10, 8) -> NOT wall colour.
            $this->assertRgbNotClose($this->pixelAt($gPng, $plans[0], 10.0, 8.0), [58, 63, 71], 'G doorway remains open');
            // G south wall at (5, 0) -> wall colour (#3A3F47).
            $this->assertRgbClose($this->pixelAt($gPng, $plans[0], 5.0, 0.0), [58, 63, 71], 'G south wall');
            // G must NOT contain F1-only floor area at (22, 9).
            $this->assertAlphaTransparent($this->pixelAt($gPng, $plans[0], 22.0, 9.0), 'F1 area absent on G');

            // F1 interior (22, 9) -> floor colour (#F4F1EA).
            $this->assertRgbClose($this->pixelAt($f1Png, $plans[1], 22.0, 9.0), [244, 241, 234], 'F1 interior floor');
            // F1 doorway gap at (14, 2) -> NOT wall colour.
            $this->assertRgbNotClose($this->pixelAt($f1Png, $plans[1], 14.0, 2.0), [58, 63, 71], 'F1 doorway remains open');
            // F1 north wall at (14, 10) -> wall colour (#3A3F47).
            $this->assertRgbClose($this->pixelAt($f1Png, $plans[1], 14.0, 10.0), [58, 63, 71], 'F1 north wall');
            // F1 must NOT contain G-only floor area at (1, 1).
            $this->assertAlphaTransparent($this->pixelAt($f1Png, $plans[1], 1.0, 1.0), 'G area absent on F1');
        } finally {
            imagedestroy($gPng);
            imagedestroy($f1Png);
        }
    }

    public function test_single_storey_and_inconclusive_scans_both_produce_usable_plan_pngs(): void
    {
        $singleBytes = (new GlbBuilder)->floor(0, -6, 10, 0, 0.5)->room(0, -6, 10, 0, 0.5, 3.3)->ceiling(0, -6, 10, 0, 3.3)->bytes();
        $singleGlb = GlbFile::fromBytes($singleBytes);
        $singleDet = (new StoreyDetector)->detect($singleGlb);
        $this->assertSame(StoreyDetection::SINGLE, $singleDet->outcome);

        $singlePlans = (new GlbPlanRenderer)->render($singleGlb, $singleDet, $singleDet->elevations, [
            ['file' => 'floors/G_plan.png', 'abs' => $this->tempDir.'/single.png'],
        ]);
        $this->assertNotNull($singlePlans[0]);
        $this->assertFileExists($this->tempDir.'/single.png');

        $sparseBytes = (new GlbBuilder)->floor(0, -1, 1, 0, 0.3)->wall(0, 0, 1, 0, 0.3, 2.0)->bytes();
        $sparseGlb = GlbFile::fromBytes($sparseBytes);
        $sparseDet = (new StoreyDetector)->detect($sparseGlb);
        $this->assertSame(StoreyDetection::INCONCLUSIVE, $sparseDet->outcome);

        $sparsePlans = (new GlbPlanRenderer)->render($sparseGlb, $sparseDet, [0.0], [
            ['file' => 'floors/G_plan.png', 'abs' => $this->tempDir.'/sparse.png'],
        ]);
        $this->assertNotNull($sparsePlans[0]);
        $this->assertFileExists($this->tempDir.'/sparse.png');
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array{red: int, green: int, blue: int, alpha: int}
     */
    private function pixelAt(\GdImage $im, array $plan, float $x, float $y): array
    {
        $px = (int) round(($x - $plan['world_origin_x_m']) / $plan['metres_per_pixel']);
        $py = (int) round(($plan['world_origin_y_m'] - $y) / $plan['metres_per_pixel']);
        $px = max(0, min($plan['width_px'] - 1, $px));
        $py = max(0, min($plan['height_px'] - 1, $py));

        return imagecolorsforindex($im, imagecolorat($im, $px, $py)) ?: ['red' => 0, 'green' => 0, 'blue' => 0, 'alpha' => 127];
    }

    /**
     * @param  array{red: int, green: int, blue: int, alpha: int}  $actual
     * @param  list<int>  $expected
     */
    private function assertRgbClose(array $actual, array $expected, string $message): void
    {
        $this->assertSame(0, $actual['alpha'], $message.' (expected opaque)');
        $this->assertEqualsWithDelta($expected[0], $actual['red'], 2, $message.' red');
        $this->assertEqualsWithDelta($expected[1], $actual['green'], 2, $message.' green');
        $this->assertEqualsWithDelta($expected[2], $actual['blue'], 2, $message.' blue');
    }

    /**
     * @param  array{red: int, green: int, blue: int, alpha: int}  $actual
     * @param  list<int>  $unexpected
     */
    private function assertRgbNotClose(array $actual, array $unexpected, string $message): void
    {
        $diff = abs($actual['red'] - $unexpected[0]) + abs($actual['green'] - $unexpected[1]) + abs($actual['blue'] - $unexpected[2]);
        $this->assertTrue($actual['alpha'] > 0 || $diff > 20, $message);
    }

    /**
     * @param  array{red: int, green: int, blue: int, alpha: int}  $actual
     */
    private function assertAlphaTransparent(array $actual, string $message): void
    {
        $this->assertSame(127, $actual['alpha'], $message);
    }
}
