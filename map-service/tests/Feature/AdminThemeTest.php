<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ISM-191: the administrator screens wear the cyberpunk theme; the public API
 * documentation keeps its plain look.
 */
class AdminThemeTest extends TestCase
{
    use RefreshDatabase;

    private const STYLESHEET = 'theme/cyberpunk.css';

    public function test_every_admin_page_and_the_sign_in_page_use_the_cyberpunk_theme(): void
    {
        Storage::fake('local');
        $map = $this->pilotMap();

        $this->get('/login')->assertOk()->assertSee(self::STYLESHEET)->assertSee('<body class="cyber signin">', false);

        $this->actingAs(User::factory()->create());
        foreach (['/admin/maps', "/admin/maps/{$map->id}/end-points", "/admin/maps/{$map->id}/closures", '/admin/checkpoints', '/admin/api-keys'] as $page) {
            $this->get($page)->assertOk()->assertSee(self::STYLESHEET)->assertSee('<body class="cyber">', false);
        }
    }

    public function test_the_public_api_documentation_keeps_its_plain_look(): void
    {
        $this->get('/docs')->assertOk()->assertDontSee(self::STYLESHEET)->assertSee('<body class="">', false);
    }

    public function test_wide_checkpoint_and_documentation_tables_have_keyboard_accessible_scroll_regions(): void
    {
        Storage::fake('local');
        $this->pilotMap();
        $this->actingAs(User::factory()->create());

        foreach (['/admin/checkpoints' => ['QR checkpoints', 'QR'], '/docs' => ['API endpoints', 'Answer']] as $page => [$label, $column]) {
            $html = $this->get($page)->assertOk()->getContent();
            $document = new \DOMDocument;
            $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $heading = $xpath->query("//div[@role='region' and @aria-label='{$label}' and @tabindex='0']/table/thead/tr/th[3]");
            $this->assertSame($column, $heading->item(0)?->textContent);
        }
    }

    public function test_mobile_editor_shortcuts_lead_to_each_authoring_section(): void
    {
        Storage::fake('local');
        $map = $this->pilotMap();
        $html = $this->actingAs(User::factory()->create())->get(route('admin.maps.end-points', $map))->assertOk()->getContent();
        $document = new \DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $links = $xpath->query('//nav[@aria-label="Map editor sections"]/a');
        $headings = [];
        foreach ($links as $link) {
            $id = substr($link->getAttribute('href'), 1);
            $targets = $xpath->query("//*[@id='{$id}']");
            $this->assertSame(1, $targets->length);
            $headings[] = $xpath->query('self::h2 | h2', $targets->item(0))->item(0)?->textContent;
        }
        $this->assertSame(['Add a point', 'Add a path', 'Navigation graph', 'Node names'], $headings);
    }

    public function test_the_3d_editor_and_the_stylesheet_are_served(): void
    {
        $editor = (string) file_get_contents(public_path('viewer/index.html'));
        $this->assertStringContainsString('<body class="cyber">', $editor);
        $this->assertStringContainsString('../theme/cyberpunk.css', $editor);

        $css = (string) file_get_contents(public_path(self::STYLESHEET));
        $this->assertStringContainsString('body.cyber', $css);
        // Printed QR signs stay plain black on white.
        $this->assertMatchesRegularExpression('/@media print\s*\{[^@]*body\.cyber::before[^}]*\{\s*display:\s*none/s', $css);
        // No web fonts or other downloads: the theme works offline.
        $this->assertDoesNotMatchRegularExpression('/@import|url\(\s*["\']?https?:/i', $css);
    }
}
