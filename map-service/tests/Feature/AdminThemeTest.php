<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ISM-191, decision D-027: every page of the map service, the 3D editor and
 * the public API documentation wear the light indoor theme, with a sidebar of
 * sections for signed-in administrators. The cyberpunk theme is gone.
 */
class AdminThemeTest extends TestCase
{
    use RefreshDatabase;

    private const STYLESHEET = 'theme/indoor.css';

    public function test_every_admin_page_the_sign_in_page_and_the_api_docs_use_the_indoor_theme(): void
    {
        Storage::fake('local');
        $map = $this->pilotMap();
        Storage::disk('local')->put('scans/Atrium.glb', 'scan bytes');

        $this->get('/login')->assertOk()->assertSee(self::STYLESHEET)->assertSee('<body class="indoor signin">', false)->assertDontSee('cyberpunk');
        $this->get('/docs')->assertOk()->assertSee(self::STYLESHEET)->assertSee('<body class="indoor">', false)->assertDontSee('cyberpunk');

        $this->actingAs(User::factory()->create());
        foreach (['/admin/maps', "/admin/maps/{$map->id}/end-points", "/admin/maps/{$map->id}/closures", '/admin/checkpoints', '/admin/api-keys', '/admin/scans/Atrium.glb'] as $page) {
            $this->get($page)->assertOk()->assertSee(self::STYLESHEET)->assertSee('<body class="indoor">', false)->assertDontSee('cyberpunk');
        }
    }

    public function test_the_sidebar_marks_the_section_of_the_page_as_current(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('scans/Atrium.glb', 'scan bytes');
        $this->actingAs(User::factory()->create(['email' => 'mapper@map.test']));
        $expected = [
            '/admin/maps' => 'Maps',
            '/admin/scans/Atrium.glb' => 'Maps',
            '/admin/checkpoints' => 'QR codes',
            '/admin/api-keys' => 'API keys',
            '/docs' => 'API docs',
        ];

        foreach ($expected as $page => $section) {
            $html = $this->get($page)->assertOk()->assertSee('mapper@map.test')->getContent();
            $xpath = $this->xpath($html);
            $this->assertSame(['Maps', 'QR codes', 'API keys', 'API docs'], $this->texts($xpath->query('//nav[@aria-label="Main"]/a/span/text()[1]')), $page);
            $this->assertSame([$section], $this->texts($xpath->query('//nav[@aria-label="Main"]/a[@aria-current="page"]/span/text()[1]')), $page);
        }
    }

    public function test_guests_see_no_admin_sidebar(): void
    {
        foreach (['/login', '/docs'] as $page) {
            $xpath = $this->xpath($this->get($page)->assertOk()->getContent());

            $this->assertSame(0, $xpath->query('//nav[@aria-label="Main"]')->length, $page);
            $this->assertSame(0, $xpath->query('//form[contains(@action, "/logout")]')->length, $page);
        }
    }

    public function test_every_icon_the_pages_use_is_drawn_in_the_icon_sprite(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('scans/Atrium.glb', 'scan bytes');
        $sprite = (string) file_get_contents(public_path('theme/icons.svg'));
        $editor = (string) file_get_contents(public_path('viewer/index.html'));
        $this->actingAs(User::factory()->create());

        $html = $this->get('/admin/maps')->assertOk()->getContent().$this->get('/login')->getContent().$editor;
        preg_match_all('/icons\.svg(?:\?v=\d+)?#([a-z-]+)/', $html, $used);

        $this->assertContains('pin', $used[1]);
        $this->assertContains('cube', $used[1]);
        foreach (array_unique($used[1]) as $icon) {
            $this->assertStringContainsString('<symbol id="'.$icon.'"', $sprite, "The icon sprite has no {$icon}.");
        }
    }

    public function test_wide_checkpoint_and_documentation_tables_have_keyboard_accessible_scroll_regions(): void
    {
        Storage::fake('local');
        $this->pilotMap();
        $this->actingAs(User::factory()->create());

        foreach (['/admin/checkpoints' => ['QR checkpoints', 'QR'], '/docs' => ['API endpoints', 'Answer']] as $page => [$label, $column]) {
            $xpath = $this->xpath($this->get($page)->assertOk()->getContent());
            $heading = $xpath->query("//div[@role='region' and @aria-label='{$label}' and @tabindex='0']/table/thead/tr/th[3]");
            $this->assertSame($column, $heading->item(0)?->textContent);
        }
    }

    public function test_mobile_editor_shortcuts_lead_to_each_authoring_section(): void
    {
        Storage::fake('local');
        $map = $this->pilotMap();
        $html = $this->actingAs(User::factory()->create())->get(route('admin.maps.end-points', $map))->assertOk()->getContent();
        $xpath = $this->xpath($html);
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

    public function test_the_3d_editor_uses_the_theme_and_the_cyberpunk_files_are_gone(): void
    {
        $editor = (string) file_get_contents(public_path('viewer/index.html'));
        $css = (string) file_get_contents(public_path(self::STYLESHEET));

        $this->assertStringContainsString('<body class="indoor">', $editor);
        $this->assertStringContainsString('../theme/indoor.css', $editor);
        $this->assertStringNotContainsString('cyber', $editor);
        $this->assertFileDoesNotExist(public_path('theme/cyberpunk.css'));
        $this->assertStringNotContainsString('NEON', (string) file_get_contents(public_path('viewer/viewer.js')));
        // Printed QR signs stay plain: no sidebar, top bar or card shadows on paper.
        $this->assertMatchesRegularExpression('/@media print\s*\{[^@]*body\.indoor \.side,\s*body\.indoor \.topbar\s*\{\s*display:\s*none/s', $css);
        // No web fonts or other downloads: the theme works offline.
        $this->assertDoesNotMatchRegularExpression('/@import|url\(\s*["\']?https?:/i', $css);
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($document);
    }

    /**
     * @param  \DOMNodeList<\DOMNode>  $nodes
     * @return list<string>
     */
    private function texts(\DOMNodeList $nodes): array
    {
        $texts = [];
        foreach ($nodes as $node) {
            $texts[] = trim($node->textContent);
        }

        return $texts;
    }
}
