<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ISM-191, decisions D-027 and D-028: every page of the map service, the 3D
 * editor and the public API documentation wear the indoor theme in its dark
 * ember colours, with a sidebar of sections for signed-in administrators. The
 * cyberpunk theme is gone.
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
        foreach (['/admin/maps', "/admin/maps/{$map->id}/end-points", "/admin/maps/{$map->id}/closures", "/admin/maps/{$map->id}/qr-codes", '/admin/api-keys', '/admin/scans/Atrium.glb'] as $page) {
            $this->get($page)->assertOk()->assertSee(self::STYLESHEET)->assertSee('<body class="indoor">', false)->assertDontSee('cyberpunk');
        }
    }

    public function test_the_sidebar_marks_the_section_of_the_page_as_current(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('scans/Atrium.glb', 'scan bytes');
        $map = $this->pilotMap();
        $this->actingAs(User::factory()->create(['email' => 'mapper@map.test']));
        // QR codes belong to their map (ISM-193): they are a page of Maps, not a section of their own.
        $expected = [
            '/admin/maps' => 'Maps',
            '/admin/scans/Atrium.glb' => 'Maps',
            "/admin/maps/{$map->id}/qr-codes" => 'Maps',
            '/admin/api-keys' => 'API keys',
            '/docs' => 'API docs',
        ];

        foreach ($expected as $page => $section) {
            $html = $this->get($page)->assertOk()->assertSee('mapper@map.test')->getContent();
            $xpath = $this->xpath($html);
            $this->assertSame(['Maps', 'API keys', 'API docs'], $this->texts($xpath->query('//nav[@aria-label="Main"]/a/span/text()[1]')), $page);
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
        $map = $this->pilotMap();
        $this->actingAs(User::factory()->create());

        foreach (["/admin/maps/{$map->id}/qr-codes" => ['QR checkpoints', 'QR'], '/docs' => ['API endpoints', 'Answer']] as $page => [$label, $column]) {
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

    public function test_the_ember_colours_are_dark_and_keep_text_and_the_map_readable(): void
    {
        $tokens = $this->themeColours();

        foreach (['--in-bg', '--in-surface', '--in-surface-2', '--map-scene'] as $surface) {
            $this->assertLessThan(0.02, $this->luminance($tokens[$surface]), "{$surface} is not dark.");
            $this->assertGreaterThanOrEqual(7, $this->contrast($tokens['--in-text'], $tokens[$surface]), "Text on {$surface}");
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($tokens['--in-muted'], $tokens[$surface]), "Muted text on {$surface}");
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($tokens['--in-primary-strong'], $tokens[$surface]), "Links on {$surface}");
        }
        // White bold text on the orange buttons, the current section and the selected floor.
        $this->assertGreaterThanOrEqual(3, $this->contrast('#ffffff', $tokens['--in-primary']));

        // On the editor's scene every kind of line and node stands out, the selection most of all,
        // and junctions (in the walkway colour) never look like another kind of node.
        foreach (['--map-walk', '--map-point', '--map-shop', '--map-facility', '--map-qr', '--map-lift', '--map-stairs', '--map-closed'] as $colour) {
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($tokens[$colour], $tokens['--map-scene']), $colour);
            if ($colour !== '--map-walk') {
                $this->assertNotSame($tokens['--map-walk'], $tokens[$colour], $colour);
            }
        }
        $this->assertGreaterThanOrEqual(15, $this->contrast($tokens['--map-selected'], $tokens['--map-scene']));
    }

    public function test_pages_ask_the_browser_for_dark_controls_and_qr_codes_stay_black_on_white(): void
    {
        $css = (string) file_get_contents(public_path(self::STYLESHEET));

        $this->get('/login')->assertOk()->assertSee('<meta name="color-scheme" content="dark">', false);
        $this->get('/docs')->assertOk()->assertSee('<meta name="color-scheme" content="dark">', false);
        $this->assertMatchesRegularExpression('/:root\s*\{[^}]*color-scheme:\s*dark;/s', $css);
        // A phone must still read the codes on the QR codes page.
        $this->assertMatchesRegularExpression('/body\.indoor \.qr\s*\{[^}]*background:\s*#fff\b/', $css);
    }

    /**
     * The theme's #rrggbb colour tokens from its :root block.
     *
     * @return array<string, string>
     */
    private function themeColours(): array
    {
        $css = (string) file_get_contents(public_path(self::STYLESHEET));
        preg_match('/:root\s*\{(.*?)\n\}/s', $css, $root);
        preg_match_all('/(--[a-z0-9-]+):\s*(#[0-9a-f]{6})\s*;/i', $root[1] ?? '', $pairs, PREG_SET_ORDER);

        $tokens = [];
        foreach ($pairs as [, $token, $colour]) {
            $tokens[$token] = strtolower($colour);
        }

        return $tokens;
    }

    /**
     * WCAG relative luminance of a #rrggbb colour, from 0 (black) to 1 (white).
     */
    private function luminance(string $colour): float
    {
        $channels = array_map(function (string $pair): float {
            $value = hexdec($pair) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($colour, '#'), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    /**
     * WCAG contrast ratio of two #rrggbb colours, from 1 to 21.
     */
    private function contrast(string $first, string $second): float
    {
        [$light, $dark] = [max($this->luminance($first), $this->luminance($second)), min($this->luminance($first), $this->luminance($second))];

        return ($light + 0.05) / ($dark + 0.05);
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
