<?php

namespace App\Services;

use App\Exceptions\ShopSyncRefused;
use App\Models\Annotation;
use App\Models\MallMap;
use App\Models\MapDisplay;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * The Smart Mall app's ads and signs on the maps (ISM-198, D-033).
 *
 * The app owns a display's content: kind, text, second line, picture,
 * schedule and hidden, sent with displays:sync. The map service keeps one
 * copy per display of a mall (its picture stored once), lists it on the
 * maps its mall edits (the editor mall of the map's directory, as for shops
 * and facilities), and owns where it stands on each map: one annotation,
 * placed only in the 3D editor.
 *
 * A display that is not placed has no annotation, so no visitor sees it. A
 * placed one takes its content from the display: an update from the app
 * changes what visitors see but never moves the placement or advances the
 * editor's annotation revision, and an editor save never changes the
 * content. A removed display leaves every map and is never registered
 * again. Versions only grow, as for shops.
 */
class DisplayDirectory
{
    public const PLACED = 'placed';

    public const NOT_PLACED = 'not_placed';

    public function __construct(private ShopDirectory $shops, private ContentDetachments $detachments) {}

    /**
     * Register a mall's display: take its content (versioned) and list it
     * on every map the mall edits among $mapIds, except the maps it was
     * detached from on purpose. Safe to repeat; a stale update lists it nowhere.
     *
     * @param  array{kind: string, text: string, subtitle: string, picture: array{bytes: string, extension: string}|null, schedule: array<string, mixed>|null, hidden: bool}  $content
     * @param  list<string>|null  $mapIds  the maps the key reaches; null for every map
     * @return array{display: MapDisplay, details: 'created'|'updated'|'unchanged'|'stale', maps: list<string>, attached: list<string>, skipped: list<array{map_id: string, reason: string}>}
     *
     * @throws ShopSyncRefused removed when the app removed the display
     */
    public function register(string $mallId, string $displayId, array $content, int $version, ?array $mapIds): array
    {
        return DB::transaction(function () use ($mallId, $displayId, $content, $version, $mapIds): array {
            [$display, $status] = $this->take($mallId, $displayId, $content, $version);
            $attached = [];
            $skipped = [];
            if ($status !== 'stale') {
                $detached = $this->detachments->mapIds($mallId, ContentDetachments::DISPLAY, $displayId);
                foreach ($this->shops->designatedMapIds($mallId, $mapIds) as $mapId) {
                    if (in_array($mapId, $detached, true)) {
                        $skipped[] = ['map_id' => $mapId, 'reason' => 'detached'];

                        continue;
                    }
                    if ($this->insertAttachment($mapId, $display)) {
                        $attached[] = $mapId;
                    }
                }
            }

            return ['display' => $display, 'details' => $status, 'maps' => $this->attachedMapIds($display, $mapIds), 'attached' => $attached, 'skipped' => $skipped];
        });
    }

    /**
     * List a mall's display on one map explicitly (safe to repeat). It also
     * undoes an earlier detach from that map.
     *
     * @param  array{kind: string, text: string, subtitle: string, picture: array{bytes: string, extension: string}|null, schedule: array<string, mixed>|null, hidden: bool}  $content
     * @return array{display: MapDisplay, attached: bool, details: 'created'|'updated'|'unchanged'|'stale'}
     *
     * @throws ShopSyncRefused not_editor when another mall edits the map's directory; removed
     */
    public function attach(MallMap $map, string $mallId, string $displayId, array $content, int $version): array
    {
        return DB::transaction(function () use ($map, $mallId, $displayId, $content, $version): array {
            $this->shops->takeEditor($map, $mallId);
            [$display, $status] = $this->take($mallId, $displayId, $content, $version);
            $this->detachments->clear($map, $mallId, ContentDetachments::DISPLAY, $displayId);

            return ['display' => $display, 'attached' => $this->insertAttachment($map->id, $display), 'details' => $status];
        });
    }

    /**
     * Take a display off a map; refused while it is placed there. It stays
     * off: registering it skips the map until it is attached again.
     *
     * @throws ShopSyncRefused still_placed
     */
    public function detach(MallMap $map, MapDisplay $display): bool
    {
        return DB::transaction(function () use ($map, $display): bool {
            $placement = $this->placement($map, $display);
            if ($placement !== null) {
                throw new ShopSyncRefused('still_placed', "“{$display->text}” is placed on this map as {$placement->code}. Unplace it in the 3D editor first.");
            }
            $this->keepOff($map, $display->mall_id, $display->display_id);

            return DB::table('map_display_attachments')->where('mall_map_id', $map->id)->where('map_display_id', $display->id)->delete() > 0;
        });
    }

    /**
     * Keep a display off the map, also one not listed there yet.
     */
    public function keepOff(MallMap $map, string $mallId, string $displayId): void
    {
        $this->detachments->record($map, $mallId, ContentDetachments::DISPLAY, $displayId);
    }

    /**
     * The app removed the display: its placements and listings leave every
     * map and its picture is deleted. The row stays, marked removed, so a
     * late update cannot bring it back. Safe to repeat.
     *
     * @return bool whether it was on a map or placed
     */
    public function remove(string $mallId, string $displayId): bool
    {
        return DB::transaction(function () use ($mallId, $displayId): bool {
            $display = $this->find($mallId, $displayId, lock: true);
            if ($display === null) {
                try {
                    MapDisplay::query()->create(['mall_id' => $mallId, 'display_id' => $displayId, 'kind' => 'advertisement', 'text' => '', 'removed_at' => now()]);
                } catch (UniqueConstraintViolationException) {
                    return $this->remove($mallId, $displayId);
                }

                return false;
            }
            $placed = Annotation::query()->where('map_display_id', $display->id)->delete();
            $listed = DB::table('map_display_attachments')->where('map_display_id', $display->id)->delete();
            $this->forgetPicture($display);
            $display->forceFill(['removed_at' => $display->removed_at ?? now(), 'picture_path' => null, 'picture_sha256' => null])->save();

            return $placed + $listed > 0;
        });
    }

    /**
     * A mall's display by the app's ids, removed or not.
     */
    public function find(string $mallId, string $displayId, bool $lock = false): ?MapDisplay
    {
        return MapDisplay::query()->where('mall_id', $mallId)->where('display_id', $displayId)->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    /**
     * A display listed on the map, by the app's display id.
     */
    public function attachedDisplay(MallMap $map, string $displayId): ?MapDisplay
    {
        return MapDisplay::query()->where('display_id', $displayId)->whereNull('removed_at')
            ->whereIn('id', DB::table('map_display_attachments')->where('mall_map_id', $map->id)->select('map_display_id'))
            ->orderBy('id')->first();
    }

    /**
     * The displays listed on the map, keyed by the app's display id.
     *
     * @return Collection<string, MapDisplay>
     */
    public function listedById(MallMap $map): Collection
    {
        return $this->listed($map)->keyBy('display_id');
    }

    /**
     * The displays listed on the map, placed or not, by text.
     *
     * @return list<array<string, mixed>>
     */
    public function list(MallMap $map): array
    {
        $placements = Annotation::query()->where('mall_map_id', $map->id)->whereNotNull('map_display_id')->get()->keyBy('map_display_id');

        return $this->listed($map)->map(fn (MapDisplay $display): array => $this->present($display, $placements->get($display->id)))->values()->all();
    }

    /**
     * A display as the API and the editor show it, with its placement on one map.
     *
     * @return array<string, mixed>
     */
    public function present(MapDisplay $display, ?Annotation $placement = null): array
    {
        return [
            'display_id' => $display->display_id,
            'kind' => $display->kind,
            'shop_id' => $display->shop_id,
            'text' => $display->text,
            'subtitle' => $display->subtitle,
            'picture' => $this->pictureUrl($display),
            'schedule' => $display->schedule,
            'hidden' => $display->hidden,
            'version' => $display->synced_version,
            'synced_at' => $display->synced_at?->toIso8601String(),
            'removed' => $display->removed_at !== null,
            'placement' => $placement === null ? self::NOT_PLACED : self::PLACED,
            'annotation_id' => $placement?->code,
            'floor_code' => $placement?->floor_code,
        ];
    }

    /**
     * The display's placement on the map, if it is placed there.
     */
    public function placement(MallMap $map, MapDisplay $display): ?Annotation
    {
        return Annotation::query()->where('mall_map_id', $map->id)->where('map_display_id', $display->id)->first();
    }

    /**
     * A temporary signed link to the display's picture, or null without one.
     * The link names the picture's hash, so a new picture gets a new link.
     */
    public function pictureUrl(MapDisplay $display): ?string
    {
        if ($display->picture_path === null || $display->picture_sha256 === null) {
            return null;
        }

        return URL::temporarySignedRoute('files.display-picture', now()->addMinutes((int) config('mapservice.signed_url_minutes', 120)), ['mapDisplay' => $display->id, 'v' => substr($display->picture_sha256, 0, 16)]);
    }

    /**
     * Copy the display's content onto an annotation that places it. The
     * placement fields (floor, position, facing, mount, width, lift, node
     * tie, colours and unit code) stay as the editor set them.
     */
    public function applyContent(Annotation $annotation, MapDisplay $display): void
    {
        $annotation->forceFill([
            'kind' => $display->kind,
            'text' => $display->text,
            'subtitle' => $display->subtitle,
            'hidden' => $display->hidden,
            'when_closed' => 'hide',
            'schedule' => $display->schedule,
            'image_path' => null,
        ]);
        $annotation->display()->associate($display);
        if ($display->shop_id !== null && $annotation->mallMap !== null) {
            $shop = $this->shops->directoryShop($annotation->mallMap, $display->shop_id);
            if ($shop !== null) {
                $annotation->shop()->associate($shop);
                $codes = array_values(array_filter(array_map('trim', $shop->codes ?? []), fn (string $code): bool => $code !== ''));
                if ($annotation->unit_code === null && $codes !== []) {
                    $annotation->unit_code = $codes[0];
                }
            }
        }
    }

    /**
     * The map ids among $mapIds (null: every map) the display is listed on.
     *
     * @param  list<string>|null  $mapIds
     * @return list<string>
     */
    public function attachedMapIds(MapDisplay $display, ?array $mapIds): array
    {
        return DB::table('map_display_attachments')->where('map_display_id', $display->id)
            ->when($mapIds !== null, fn ($query) => $query->whereIn('mall_map_id', $mapIds))
            ->orderBy('created_at')->orderBy('id')->pluck('mall_map_id')->all();
    }

    /**
     * A new version of a map keeps the displays listed on the version it is
     * made from. Their placements are not copied, as no annotation is: they
     * are listed as not placed until placed on the new version.
     */
    public function copyInto(MallMap $from, MallMap $to): void
    {
        $now = now();
        foreach (DB::table('map_display_attachments')->where('mall_map_id', $from->id)->pluck('map_display_id') as $displayId) {
            DB::table('map_display_attachments')->insertOrIgnore(['mall_map_id' => $to->id, 'map_display_id' => $displayId, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    /**
     * @return Collection<int, MapDisplay>
     */
    private function listed(MallMap $map): Collection
    {
        return MapDisplay::query()->whereNull('removed_at')
            ->whereIn('id', DB::table('map_display_attachments')->where('mall_map_id', $map->id)->select('map_display_id'))
            ->orderBy('text')->orderBy('id')->get();
    }

    private function insertAttachment(string $mapId, MapDisplay $display): bool
    {
        $now = now();

        return DB::table('map_display_attachments')->insertOrIgnore(['mall_map_id' => $mapId, 'map_display_id' => $display->id, 'created_at' => $now, 'updated_at' => $now]) > 0;
    }

    /**
     * Create the local copy, or take the content when $version is newer.
     * The placements of an updated display show the new content at once.
     *
     * @param  array{kind: string, text: string, subtitle: string, picture: array{bytes: string, extension: string}|null, schedule: array<string, mixed>|null, hidden: bool}  $content
     * @return array{0: MapDisplay, 1: 'created'|'updated'|'unchanged'|'stale'}
     *
     * @throws ShopSyncRefused removed
     */
    private function take(string $mallId, string $displayId, array $content, int $version): array
    {
        $display = $this->find($mallId, $displayId, lock: true);
        $status = 'updated';
        if ($display === null) {
            try {
                $display = MapDisplay::query()->create(['mall_id' => $mallId, 'display_id' => $displayId, 'kind' => $content['kind'], 'text' => $content['text'], 'synced_version' => 0]);
                $status = 'created';
            } catch (UniqueConstraintViolationException) {
                $display = $this->find($mallId, $displayId, lock: true);
            }
        }
        if ($display->removed_at !== null) {
            throw new ShopSyncRefused('removed', 'This ad or sign was removed in the Smart Mall app; it cannot be registered again. Create a new one.');
        }
        if ($status !== 'created' && $version < $display->synced_version) {
            return [$display, 'stale'];
        }
        if ($status !== 'created' && $version === $display->synced_version) {
            return [$display, 'unchanged'];
        }

        $picture = $content['picture'];
        unset($content['picture']);
        $display->forceFill($content + ['synced_version' => $version, 'synced_at' => now()]);
        $this->takePicture($display, $picture);
        $display->save();
        $this->showOnPlacements($display);

        return [$display, $status];
    }

    /**
     * Keep the stored picture when the same bytes come again; otherwise
     * store the new one once for every map and delete the old file after the commit.
     *
     * @param  array{bytes: string, extension: string}|null  $picture
     */
    private function takePicture(MapDisplay $display, ?array $picture): void
    {
        $sha = $picture === null ? null : hash('sha256', $picture['bytes']);
        if ($sha !== null && $sha === $display->picture_sha256 && $display->picture_path !== null && Storage::disk('local')->exists($display->picture_path)) {
            return;
        }
        $path = $picture === null ? null : 'displays/'.$display->id.'/'.$sha.'.'.$picture['extension'];
        $this->forgetPicture($display, keep: $path);
        if ($picture !== null) {
            Storage::disk('local')->put($path, $picture['bytes']);
        }
        $display->forceFill(['picture_path' => $path, 'picture_sha256' => $sha]);
    }

    /**
     * Delete the stored picture after the commit, unless it is the file $keep.
     */
    private function forgetPicture(MapDisplay $display, ?string $keep = null): void
    {
        $old = $display->getOriginal('picture_path');
        if ($old !== null && $old !== $keep) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($old));
        }
    }

    /**
     * The new content reaches the display's placements on every map. Their
     * placement fields and the editors' annotation revisions do not change.
     */
    private function showOnPlacements(MapDisplay $display): void
    {
        foreach (Annotation::query()->where('map_display_id', $display->id)->get() as $annotation) {
            $this->applyContent($annotation, $display);
            $annotation->save();
        }
    }
}
