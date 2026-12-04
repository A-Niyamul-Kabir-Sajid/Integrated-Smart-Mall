<?php

namespace App\Services;

use App\Exceptions\CheckpointUnavailable;
use App\Models\Checkpoint;
use App\Models\MallMap;
use App\Models\MallSetting;
use App\Models\MapCheckpointAnchor;
use App\Models\MapEndPoint;
use App\Models\MapNodeName;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The life of QR checkpoints (ISM-61): created with a random public slug when
 * a map of their mall is published, retired and reactivated by
 * administrators, given a new slug when a printed code must stop working,
 * and resolved from a scan to the anchor in the mall's published map. Since
 * ISM-196 it also knows each code's name in a map, its background colour and
 * whether the printed code was checked where the map places it.
 */
class CheckpointRegistry
{
    /** Background of a printed code when neither the code nor its mall has a colour. */
    public const DEFAULT_BACKGROUND = '#ffffff';

    /** A code placed at most this far (metres) from where it was checked still counts as checked. */
    public const MOVED_M = 0.05;

    /** A code turned at most this much (degrees) from how it was checked still counts as checked. */
    public const TURNED_DEG = 2.0;

    /**
     * Make sure every QR checkpoint placed in $map exists for its mall. Existing
     * checkpoints keep their slug (so printed codes keep working) and get the
     * name the code has in this map (see labels()).
     */
    public function syncFromMap(MallMap $map): void
    {
        if ($map->mall_ref === null) {
            return;
        }

        foreach ($this->labels($map) as $code => $label) {
            $checkpoint = Checkpoint::query()->firstOrNew(['mall_ref' => $map->mall_ref, 'checkpoint_code' => $code]);
            if (! $checkpoint->exists) {
                $checkpoint->public_slug = $this->newSlug();
                $checkpoint->status = 'active';
            }
            $checkpoint->label = $label;
            $checkpoint->save();
        }
    }

    /**
     * The name of each QR code placed in $map, by code: the name its node was
     * given in the 3D editor or on the QR codes page, else the label its
     * package or point gave it. Names are kept by node code, so they stay
     * when the graph is rebuilt and go into new versions of the map.
     *
     * @return array<string, string|null>
     */
    public function labels(MallMap $map): array
    {
        $names = MapNodeName::query()->where('mall_map_id', $map->id)->pluck('name', 'node_code');
        // A point's own node is named by renaming the point, which names its anchor.
        $pointNodes = MapEndPoint::query()->where('mall_map_id', $map->id)->whereNotNull('map_node_id')->pluck('map_node_id')->flip();

        return $map->checkpointAnchors()->with('node')->orderBy('checkpoint_code')->get()
            ->mapWithKeys(fn (MapCheckpointAnchor $anchor): array => [$anchor->checkpoint_code => mb_substr((string) (
                $pointNodes->has($anchor->map_node_id) ? $anchor->label : ($names[$anchor->node->node_code] ?? $anchor->label)
            ), 0, 160) ?: null])
            ->all();
    }

    /**
     * Give every QR code placed in $map an address in its mall, so it can be
     * printed before the map is published. Codes that have one keep it and
     * their label. A map without a mall gives none.
     */
    public function ensureFor(MallMap $map): void
    {
        if ($map->mall_ref === null) {
            return;
        }
        $known = Checkpoint::query()->where('mall_ref', $map->mall_ref)->pluck('checkpoint_code')->all();
        $labels = null;
        foreach ($map->checkpointAnchors()->whereNotIn('checkpoint_code', $known)->get() as $anchor) {
            $labels ??= $this->labels($map);
            Checkpoint::query()->create([
                'mall_ref' => $map->mall_ref,
                'checkpoint_code' => $anchor->checkpoint_code,
                'public_slug' => $this->newSlug(),
                'label' => $labels[$anchor->checkpoint_code] ?? null,
                'status' => 'active',
            ]);
        }
    }

    /**
     * Where a scanned code puts the visitor on the mall's published map.
     *
     * @return array{checkpoint: Checkpoint, map: MallMap, anchor: MapCheckpointAnchor}
     *
     * @throws CheckpointUnavailable
     */
    public function resolve(string $slug): array
    {
        $checkpoint = Checkpoint::query()->where('public_slug', $slug)->first();
        if ($checkpoint === null) {
            throw new CheckpointUnavailable('unknown', 'This QR code is not known.', 404);
        }
        if (! $checkpoint->isActive()) {
            throw new CheckpointUnavailable('retired', 'This QR code is no longer in use. Scan another code or choose your start on the map.', 410);
        }

        $map = MallMap::publishedFor($checkpoint->mall_ref);
        if ($map === null) {
            throw new CheckpointUnavailable('no_map', 'This mall has no published map.', 404);
        }

        $anchor = $map->checkpointAnchors()->with('node')->where('checkpoint_code', $checkpoint->checkpoint_code)->first();
        if ($anchor === null) {
            throw new CheckpointUnavailable('not_on_map', 'This QR code is not on the current map. Scan another code or choose your start on the map.', 409);
        }

        return ['checkpoint' => $checkpoint, 'map' => $map, 'anchor' => $anchor];
    }

    public function retire(Checkpoint $checkpoint): void
    {
        $checkpoint->forceFill(['status' => 'retired', 'retired_at' => now()])->save();
    }

    public function reactivate(Checkpoint $checkpoint): void
    {
        $checkpoint->forceFill(['status' => 'active', 'retired_at' => null])->save();
    }

    /**
     * Give the checkpoint a new slug; codes printed with the old one stop
     * working. The code must be printed and hung again, so it is new until
     * an administrator checks it.
     */
    public function replaceSlug(Checkpoint $checkpoint): void
    {
        $checkpoint->forceFill(['public_slug' => $this->newSlug(), 'checked_at' => null, 'checked_pose' => null])->save();
    }

    /**
     * Where $anchor places its printed code: the floor, the code's centre in
     * metres and the way it faces. A code without its own position in the
     * package hangs at its node.
     *
     * @return array{floor: string, x: float, y: float, z: float, yaw: float}
     */
    public function pose(MapCheckpointAnchor $anchor): array
    {
        $qr = $anchor->qr ?? [];

        return [
            'floor' => (string) $anchor->node->floor_code,
            'x' => round((float) ($qr['x_m'] ?? $anchor->node->x_m), 3),
            'y' => round((float) ($qr['y_m'] ?? $anchor->node->y_m), 3),
            'z' => round((float) ($qr['z_m'] ?? $anchor->node->z_m), 3),
            'yaw' => round((float) ($qr['yaw_deg'] ?? 0), 1),
        ];
    }

    /**
     * Whether the printed code hangs where $anchor places it, as far as an
     * administrator checked: **new** (never checked, or given a new address
     * since), **moved** (checked on another floor, more than MOVED_M away or
     * turned more than TURNED_DEG) or **checked**. Null for a code without
     * an address (its map has no mall).
     *
     * @return array{state: 'new'|'moved'|'checked', moved_m: float|null, turned_deg: float|null, checked_floor: string|null, checked_at: Carbon|null}|null
     */
    public function placement(?Checkpoint $checkpoint, MapCheckpointAnchor $anchor): ?array
    {
        if ($checkpoint === null) {
            return null;
        }
        $checked = $checkpoint->checked_pose;
        if ($checked === null) {
            return ['state' => 'new', 'moved_m' => null, 'turned_deg' => null, 'checked_floor' => null, 'checked_at' => null];
        }

        $now = $this->pose($anchor);
        $moved = round(sqrt(($now['x'] - $checked['x']) ** 2 + ($now['y'] - $checked['y']) ** 2 + ($now['z'] - $checked['z']) ** 2), 2);
        $turned = round(abs(fmod($now['yaw'] - $checked['yaw'] + 540.0, 360.0) - 180.0), 1);
        $same = $now['floor'] === (string) $checked['floor'] && $moved <= self::MOVED_M && $turned <= self::TURNED_DEG;

        return [
            'state' => $same ? 'checked' : 'moved',
            'moved_m' => $moved,
            'turned_deg' => $turned,
            'checked_floor' => (string) $checked['floor'],
            'checked_at' => $checkpoint->checked_at,
        ];
    }

    /**
     * Record that an administrator saw the printed code hang where $anchor
     * places it.
     */
    public function markChecked(Checkpoint $checkpoint, MapCheckpointAnchor $anchor): void
    {
        $checkpoint->forceFill(['checked_at' => now(), 'checked_pose' => $this->pose($anchor)])->save();
    }

    /**
     * The background colour a mall gave its printed codes, if any.
     */
    public function mallBackground(?string $mallRef): ?string
    {
        return $mallRef === null ? null : MallSetting::query()->where('mall_ref', $mallRef)->value('qr_background');
    }

    /**
     * Give every printed code of a mall a background colour, or white again
     * with null. Codes with their own colour keep it. Only the print
     * changes: addresses and scans stay the same.
     */
    public function setMallBackground(string $mallRef, ?string $colour): void
    {
        MallSetting::query()->updateOrCreate(['mall_ref' => $mallRef], ['qr_background' => $colour === null ? null : strtolower($colour)]);
    }

    /**
     * Give one printed code its own background colour, or the mall's again
     * with null. Its address and scans stay the same.
     */
    public function setBackground(Checkpoint $checkpoint, ?string $colour): void
    {
        $checkpoint->forceFill(['qr_background' => $colour === null ? null : strtolower($colour)])->save();
    }

    /**
     * The colour a code prints on: its own, else its mall's, else white.
     */
    public function background(?Checkpoint $checkpoint, ?string $mallBackground): string
    {
        return $checkpoint?->qr_background ?? $mallBackground ?? self::DEFAULT_BACKGROUND;
    }

    /**
     * The address printed in the QR code: a page of the Smart Mall app.
     */
    public function qrUrl(Checkpoint $checkpoint): string
    {
        return strtr((string) config('mapservice.qr_url'), ['{mall}' => rawurlencode($checkpoint->mall_ref), '{slug}' => rawurlencode($checkpoint->public_slug)]);
    }

    private function newSlug(): string
    {
        do {
            $slug = Str::lower(Str::random(12));
        } while (Checkpoint::query()->where('public_slug', $slug)->exists());

        return $slug;
    }
}
