<?php

namespace Tests\Feature;

use App\Models\MallMap;
use App\Services\ApiKeyIssuer;
use App\Services\MapPublisher;
use App\Services\PackageImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MapRenameApiTest extends TestCase
{
    use RefreshDatabase;

    private MallMap $map;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->map = app(PackageImporter::class)->import($this->packageFolder(), 'Lsh45');
        app(MapPublisher::class)->assignMall($this->map, 'niagara-city-mall');
        app(MapPublisher::class)->publish($this->map);
    }

    public function test_mall_bound_key_with_configure_ability_can_rename_granted_published_and_draft_maps(): void
    {
        $draft = app(PackageImporter::class)->import($this->packageFolder(), 'West Wing Draft');
        app(MapPublisher::class)->assignMall($draft, 'niagara-city-mall');

        [, $plain] = app(ApiKeyIssuer::class)->issue(
            'Niagara Admin',
            ['maps:read', 'shops:sync'],
            null,
            ['http://127.0.0.1:8000'],
            mallId: 'mall-1',
            mapIds: [$this->map->id, $draft->id],
        );

        $this->withToken($plain)
            ->patchJson("/api/v1/maps/{$this->map->id}", ['name' => '  Niagara Grand Atrium  '])
            ->assertOk()
            ->assertJsonPath('data.id', $this->map->id)
            ->assertJsonPath('data.name', 'Niagara Grand Atrium');

        $this->assertSame('Niagara Grand Atrium', $this->map->fresh()->name);

        // New name flows to /api/v1/key, /api/v1/maps, and the embed HTML title/heading.
        $this->withToken($plain)
            ->getJson('/api/v1/key?mall_ref=niagara-city-mall')
            ->assertOk()
            ->assertJsonPath('data.mall_map.published_map.name', 'Niagara Grand Atrium')
            ->assertJsonPath('data.accessible_maps.0.name', 'Niagara Grand Atrium');

        $this->withToken($plain)
            ->getJson('/api/v1/maps')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Niagara Grand Atrium');

        $embedUrl = $this->withToken($plain)
            ->postJson('/api/v1/embed-links', ['mall_ref' => 'niagara-city-mall'])
            ->assertCreated()
            ->json('data.url');
        $this->get($embedUrl)->assertOk()->assertSee('<h1>Niagara Grand Atrium</h1>', false);

        // Draft maps granted to the same key can also be renamed.
        $this->withToken($plain)
            ->patchJson("/api/v1/maps/{$draft->id}", ['name' => 'West Wing 2026'])
            ->assertOk()
            ->assertJsonPath('data.name', 'West Wing 2026');
    }

    public function test_rename_refuses_read_only_unbound_ungranted_other_editor_and_invalid_names(): void
    {
        $otherMap = app(PackageImporter::class)->import($this->packageFolder(), 'Existing Name');

        [, $readOnly] = app(ApiKeyIssuer::class)->issue('Read only', ['maps:read'], null, [], mallId: 'mall-1', mapIds: [$this->map->id]);
        [, $unbound] = app(ApiKeyIssuer::class)->issue('Unbound', ['maps:read', 'annotations:write'], null, [], mallId: null, mapIds: [$this->map->id]);
        [, $notGranted] = app(ApiKeyIssuer::class)->issue('Other scope', ['shops:sync'], null, [], mallId: 'mall-1', mapIds: [$otherMap->id]);
        [, $valid] = app(ApiKeyIssuer::class)->issue('Valid editor', ['maps:read', 'displays:sync'], null, [], mallId: 'mall-1', mapIds: [$this->map->id]);

        $this->withToken($readOnly)
            ->patchJson("/api/v1/maps/{$this->map->id}", ['name' => 'Blocked'])
            ->assertForbidden()
            ->assertJsonPath('reason', 'missing_ability');

        $this->withToken($unbound)
            ->patchJson("/api/v1/maps/{$this->map->id}", ['name' => 'Blocked'])
            ->assertForbidden()
            ->assertJsonPath('reason', 'no_mall');

        $this->withToken($notGranted)
            ->patchJson("/api/v1/maps/{$this->map->id}", ['name' => 'Blocked'])
            ->assertNotFound()
            ->assertJsonPath('message', 'Map not found.');

        // Owned by another mall via shop_editor_mall_id -> refused.
        $this->map->forceFill(['shop_editor_mall_id' => 'mall-other'])->save();
        $this->withToken($valid)
            ->patchJson("/api/v1/maps/{$this->map->id}", ['name' => 'Blocked'])
            ->assertForbidden()
            ->assertJsonPath('reason', 'not_editor');

        // Restore ownership -> check validation errors.
        $this->map->forceFill(['shop_editor_mall_id' => 'mall-1'])->save();

        $this->withToken($valid)
            ->patchJson("/api/v1/maps/{$this->map->id}", ['name' => '   '])
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'invalid_name');

        $this->withToken($valid)
            ->patchJson("/api/v1/maps/{$this->map->id}", ['name' => str_repeat('a', 121)])
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'invalid_name');

        $this->withToken($valid)
            ->patchJson("/api/v1/maps/{$this->map->id}", ['name' => 'Existing Name'])
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'invalid_name')
            ->assertJsonPath('message', 'Another map already has this name.');
    }
}
