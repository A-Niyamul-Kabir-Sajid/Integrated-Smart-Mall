<?php

namespace Tests\Feature;

use App\Modules\AccountsAccess\Enums\RoleCode;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\AccountsAccess\Services\MembershipService;
use App\Modules\MallShopDirectory\Models\Mall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebFaviconTest extends TestCase
{
    use RefreshDatabase;

    public function test_smart_mall_favicon_assets_exist_and_have_valid_headers(): void
    {
        $svgPath = public_path('favicon.svg');
        $icoPath = public_path('favicon.ico');
        $pngPath = public_path('apple-touch-icon.png');

        $this->assertFileExists($svgPath);
        $this->assertFileExists($icoPath);
        $this->assertFileExists($pngPath);

        $svg = (string) file_get_contents($svgPath);
        $ico = (string) file_get_contents($icoPath);
        $png = (string) file_get_contents($pngPath);

        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('#0b7f74', $svg);
        $this->assertGreaterThan(100, strlen($ico));
        $this->assertSame("\x00\x00\x01\x00", substr($ico, 0, 4));
        $this->assertGreaterThan(100, strlen($png));
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($png, 0, 8));
    }

    public function test_customer_and_staff_layouts_render_the_smart_mall_favicon_links(): void
    {
        $mall = Mall::factory()->create();
        $admin = User::factory()->create();
        app(MembershipService::class)->grantMallRole($admin, $mall, RoleCode::MallAdmin);

        $homeHtml = $this->get(route('malls.show', ['publicMall' => $mall->slug]))->assertOk()->getContent();
        $this->assertStringContainsString('favicon.svg?v=1', $homeHtml);
        $this->assertStringContainsString('type="image/svg+xml"', $homeHtml);
        $this->assertStringContainsString('favicon.ico?v=1', $homeHtml);
        $this->assertStringContainsString('apple-touch-icon.png?v=1', $homeHtml);

        $adminHtml = $this->actingAs($admin)->get(route('mall-admin.floors.index', $mall))->assertOk()->getContent();
        $this->assertStringContainsString('favicon.svg?v=1', $adminHtml);
        $this->assertStringContainsString('favicon.ico?v=1', $adminHtml);
        $this->assertStringContainsString('apple-touch-icon.png?v=1', $adminHtml);
    }
}
