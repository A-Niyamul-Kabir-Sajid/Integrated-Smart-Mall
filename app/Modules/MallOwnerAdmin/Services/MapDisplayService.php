<?php

namespace App\Modules\MallOwnerAdmin\Services;

use App\Core\Exceptions\BusinessRuleViolation;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\MallOwnerAdmin\Enums\MapDisplayKind;
use App\Modules\MallOwnerAdmin\Events\MapDisplayChanged;
use App\Modules\MallOwnerAdmin\Models\MapDisplay;
use App\Modules\MallShopDirectory\Contracts\DirectoryLookup;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Services\ShopSchedule;
use App\Modules\SharedPlatform\Enums\Ability;
use App\Modules\SharedPlatform\Services\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * The ads and signs a mall shows on its indoor maps (ISM-198, decision D-033).
 *
 * Mall administrators add, change and remove them here; the map service's 3D editor places
 * them. Every change is written in a transaction, raises content_version and dispatches
 * MapDisplayChanged after the commit, so the map service is told only of saved changes and
 * keeps the newest version. A removed display stays as a record that can no longer be edited.
 * The picture is kept on the public disk; its whole bytes are sent with every update.
 */
class MapDisplayService
{
    /** The largest picture the map service takes, in kilobytes (it refuses 1 MB and more). */
    public const MAX_PICTURE_KB = 950;

    private const PICTURE_TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'];

    public function __construct(private AuditLogger $audit, private DirectoryLookup $directory) {}

    /**
     * The mall's displays, those in use first, newest first.
     *
     * @return Collection<int, MapDisplay>
     */
    public function listForMall(User $administrator, Mall $mall): Collection
    {
        $this->authorize($administrator, $mall);

        return MapDisplay::query()->where('mall_id', $mall->getKey())
            ->with('shop')
            ->orderByRaw('case when removed_at is null then 0 else 1 end')
            ->latest('created_at')
            ->get();
    }

    /**
     * @param  array{kind: string, shop_id?: string|null, text: string, subtitle?: string|null, schedule?: array<string, mixed>|null, hidden?: bool}  $data
     */
    public function create(User $administrator, Mall $mall, array $data, ?UploadedFile $picture = null): MapDisplay
    {
        $this->authorize($administrator, $mall);
        $fields = $this->fields($mall, $data);
        $path = $picture?->store("map-displays/{$mall->getKey()}", 'public');

        try {
            return DB::transaction(function () use ($administrator, $mall, $fields, $path): MapDisplay {
                $display = MapDisplay::query()->create([
                    ...$fields,
                    'mall_id' => $mall->getKey(),
                    'picture_path' => $path ?: null,
                    'created_by_user_id' => $administrator->getKey(),
                ]);

                $this->audit->record('map_display.created', $display, ['kind' => $display->kind->value], $mall->getKey());
                $this->changed($display, $mall, raise: false);

                return $display;
            });
        } catch (\Throwable $error) {
            $this->deletePicture($path ?: null);

            throw $error;
        }
    }

    /**
     * Changes the content; a new picture replaces the old one, and $removePicture takes it away.
     * Saving nothing new changes nothing.
     *
     * @param  array{kind: string, shop_id?: string|null, text: string, subtitle?: string|null, schedule?: array<string, mixed>|null, hidden?: bool}  $data
     */
    public function update(User $administrator, Mall $mall, MapDisplay $display, array $data, ?UploadedFile $picture = null, bool $removePicture = false): MapDisplay
    {
        $this->authorize($administrator, $mall);
        $this->assertEditable($mall, $display);

        $old = $display->picture_path;
        $new = $picture?->store("map-displays/{$mall->getKey()}", 'public') ?: null;
        $display->fill($this->fields($mall, $data));
        if ($new !== null) {
            $display->picture_path = $new;
        } elseif ($removePicture) {
            $display->picture_path = null;
        }

        $changed = array_keys($display->getDirty());

        if ($changed === []) {
            return $display;
        }

        try {
            DB::transaction(function () use ($display, $mall, $changed): void {
                $display->save();
                $this->audit->record('map_display.updated', $display, ['fields' => $changed], $mall->getKey());
                $this->changed($display, $mall);
            });
        } catch (\Throwable $error) {
            $this->deletePicture($new);

            throw $error;
        }

        if ($old !== null && $old !== $display->picture_path) {
            $this->deletePicture($old);
        }

        return $display;
    }

    /**
     * Quickly toggles whether a display is hidden from visitors, preserving its schedule.
     */
    public function setHidden(User $administrator, Mall $mall, MapDisplay $display, bool $hidden): MapDisplay
    {
        $this->authorize($administrator, $mall);
        $this->assertEditable($mall, $display);

        if ((bool) $display->hidden === $hidden) {
            return $display;
        }

        DB::transaction(function () use ($display, $mall, $hidden): void {
            $display->forceFill(['hidden' => $hidden])->save();
            $this->audit->record('map_display.updated', $display, ['fields' => ['hidden']], $mall->getKey());
            $this->changed($display, $mall);
        });

        return $display;
    }

    /**
     * Takes the display off every map. The record stays and can no longer be edited; its
     * picture is deleted.
     */
    public function remove(User $administrator, Mall $mall, MapDisplay $display): MapDisplay
    {
        $this->authorize($administrator, $mall);
        $this->assertEditable($mall, $display);
        $picture = $display->picture_path;

        DB::transaction(function () use ($display, $mall): void {
            $display->forceFill(['removed_at' => now(), 'picture_path' => null])->save();
            $this->audit->record('map_display.removed', $display, [], $mall->getKey());
            $this->changed($display, $mall);
        });

        $this->deletePicture($picture);

        return $display;
    }

    /**
     * What the map service is sent of a display: its mall, whether it was removed, its version
     * and its content, the picture as a data URL. Null when unknown.
     *
     * @return array{mall_id: string, removed: bool, version: int, content: array{kind: string, text: string, subtitle: string, picture: string|null, schedule: array<string, mixed>|null, hidden: bool, version: int}}|null
     */
    public function mapDetails(string $displayId): ?array
    {
        $display = MapDisplay::query()->find($displayId);

        if ($display === null) {
            return null;
        }

        return [
            'mall_id' => $display->mall_id,
            'removed' => $display->isRemoved(),
            'version' => $display->content_version,
            'content' => [
                'kind' => $display->kind->value,
                'shop_id' => $display->shop_id,
                'text' => $display->text,
                'subtitle' => $display->subtitle,
                'picture' => $this->pictureDataUrl($display->picture_path),
                'schedule' => $display->schedule,
                'hidden' => $display->hidden,
                'version' => $display->content_version,
            ],
        ];
    }

    /**
     * Ids of the mall's displays in use (not removed), oldest first.
     *
     * @return list<string>
     */
    public function activeIds(string $mallId): array
    {
        return MapDisplay::query()->where('mall_id', $mallId)->whereNull('removed_at')->oldest('created_at')->pluck('display_id')->all();
    }

    /**
     * The picture's public URL, for the administration pages.
     */
    public function pictureUrl(MapDisplay $display): ?string
    {
        return $display->picture_path === null ? null : Storage::disk('public')->url($display->picture_path);
    }

    /**
     * @param  array{kind: string, shop_id?: string|null, text: string, subtitle?: string|null, schedule?: array<string, mixed>|null, hidden?: bool}  $data
     * @return array{kind: MapDisplayKind, shop_id: string|null, text: string, subtitle: string, schedule: array<string, mixed>|null, hidden: bool}
     */
    private function fields(Mall $mall, array $data): array
    {
        $schedule = $data['schedule'] ?? null;
        $rawShopId = trim((string) ($data['shop_id'] ?? ''));
        $shopId = null;
        if ($rawShopId !== '') {
            $shop = $this->directory->shop($rawShopId);
            if ($shop === null || $shop->mall_id !== $mall->getKey()) {
                throw new BusinessRuleViolation('map_display.invalid_shop', __('Choose a shop that belongs to this mall, or leave it empty for a mall advertisement.'));
            }
            $shopId = $shop->getKey();
        }

        return [
            'kind' => MapDisplayKind::from($data['kind']),
            'shop_id' => $shopId,
            'text' => trim($data['text']),
            'subtitle' => trim((string) ($data['subtitle'] ?? '')),
            // In the shared format; null means shown all the time (unlike a shop, which is then closed).
            'schedule' => $schedule === null || ($schedule['type'] ?? null) === 'always' ? null : ShopSchedule::normalise($schedule),
            'hidden' => (bool) ($data['hidden'] ?? false),
        ];
    }

    /**
     * Raises the version (not for a new display, which starts at 1) and tells the map service after the commit.
     */
    private function changed(MapDisplay $display, Mall $mall, bool $raise = true): void
    {
        if ($raise) {
            $display->increment('content_version');
        }
        $version = (int) MapDisplay::query()->whereKey($display->getKey())->value('content_version');
        $display->forceFill(['content_version' => $version])->syncOriginalAttribute('content_version');
        MapDisplayChanged::dispatch($display->getKey(), $mall->getKey(), $version);
    }

    private function assertEditable(Mall $mall, MapDisplay $display): void
    {
        abort_unless($display->mall_id === $mall->getKey(), 404);

        if ($display->isRemoved()) {
            throw new BusinessRuleViolation('map_display.removed', __('This ad or sign was removed and can no longer be changed. Add a new one.'));
        }
    }

    private function pictureDataUrl(?string $path): ?string
    {
        if ($path === null || ! Storage::disk('public')->exists($path)) {
            return null;
        }
        $type = self::PICTURE_TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'image/png';

        return 'data:'.$type.';base64,'.base64_encode((string) Storage::disk('public')->get($path));
    }

    private function deletePicture(?string $path): void
    {
        if ($path !== null) {
            Storage::disk('public')->delete($path);
        }
    }

    private function authorize(User $administrator, Mall $mall): void
    {
        Gate::forUser($administrator)->authorize(Ability::AdministerMall->value, $mall);
    }
}
