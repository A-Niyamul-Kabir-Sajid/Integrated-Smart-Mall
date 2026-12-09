<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\MallMap;
use App\Services\ApiKeyIssuer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Administrators create the keys other apps use for /api/v1 and manage them
 * (ISM-194, D-030): the mall a key was given to, the maps it may use (several
 * keys may share a map, and every key granted a map uses the same map), its
 * abilities, expiry, the sites that may frame its embedded map, revoking and
 * re-issuing. The key itself is shown once; changes keep the same key.
 */
class ApiKeyController extends Controller
{
    /** Ways the expiry can be extended, in days. */
    public const EXTEND_DAYS = [30, 90, 180, 365];

    /** Plain-language labels and concise explanations for each API ability shown in Create a key. */
    private const ABILITY_PRESENTATION = [
        'maps:read' => [
            'label' => 'Read maps',
            'summary' => 'View published maps, routes, places, QR checkpoints, and their signs and advertisements.',
        ],
        'annotations:write' => [
            'label' => 'Manage signs and advertisements',
            'summary' => 'Directly create, edit, and delete signs and advertisements on a map through the annotations API.',
        ],
        'graph:write' => [
            'label' => 'Manage walkway closures',
            'summary' => 'Close and reopen walkways on published maps (for example from a maintenance desk).',
        ],
        'shops:sync' => [
            'label' => 'Sync mall shops',
            'summary' => 'Attach this mall\'s shops to its maps, assign entrances, and keep names and opening hours in sync. Does not move entrances or change walkways or signs.',
        ],
        'facilities:sync' => [
            'label' => 'Sync mall facilities',
            'summary' => 'List this mall\'s facilities on the maps it edits and keep names, types, floors, and statuses in sync. Node placement stays in the 3D editor.',
        ],
        'displays:sync' => [
            'label' => 'Sync mall displays',
            'summary' => 'Sync this mall\'s directory ads and signs (text, image, schedule, and hidden state) onto the maps it edits, or remove them. Placement stays in the 3D editor.',
        ],
    ];

    public function __construct(private ApiKeyIssuer $issuer) {}

    public function index(): View
    {
        return view('admin.api-keys.index', [
            'keys' => ApiKey::query()->with(['maps', 'reissuedFrom'])->latest()->latest('id')->get(),
            'maps' => MallMap::query()->orderBy('name')->get(['id', 'name', 'status', 'mall_ref']),
            'abilities' => ApiKey::ABILITIES,
            'abilityDetails' => $this->abilityDetails(),
            'mallAbilities' => ApiKey::MALL_ABILITIES,
            'extendDays' => self::EXTEND_DAYS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'maps' => ['required', 'array', 'min:1'],
            'maps.*' => ['string', Rule::exists('mall_maps', 'id')],
            'name' => ['required', 'string', 'max:'.ApiKeyIssuer::NAME_MAX],
            'mall_id' => ['nullable', 'string', 'max:64'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => [Rule::in(array_keys(ApiKey::ABILITIES))],
            'expires_in_days' => ['nullable', 'integer', 'between:1,3650'],
            'allowed_origins' => ['nullable', 'string', 'max:2000'],
        ], [
            'maps.required' => 'Choose at least one map.',
            'name.required' => 'Give the name of the mall the key is for.',
        ]);

        try {
            [$key, $plain] = $this->issuer->issue(
                $data['name'],
                $data['abilities'],
                isset($data['expires_in_days']) ? now()->addDays((int) $data['expires_in_days']) : null,
                $this->lines($data['allowed_origins'] ?? ''),
                array_values($data['maps']),
                $data['mall_id'] ?? null,
            );
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages([str_contains($error->getMessage(), 'mall id') ? 'mall_id' : 'allowed_origins' => $error->getMessage()]);
        }

        return redirect()->route('admin.api-keys.index')
            ->with('new_key', $plain)
            ->with('status', "Key for “{$key->name}” created. Copy it now: it is shown only once.");
    }

    /**
     * Atomically save all editable settings of an existing API key from its
     * inline row editor. Validates every field before changing anything; never
     * rotates, revokes, or reactivates the key.
     */
    public function update(Request $request, ApiKey $apiKey): RedirectResponse
    {
        if ($apiKey->isRevoked()) {
            $data = $request->validate([
                'name' => ['required', 'string', 'max:'.ApiKeyIssuer::NAME_MAX],
            ], [
                'name.required' => 'Give the name of the mall the key is for.',
            ]);

            if (
                ($request->filled('expiry_action') && $request->input('expiry_action') !== 'keep')
                || $request->has('abilities')
                || $request->has('maps')
                || $request->has('allowed_origins')
                || $request->has('mall_id')
            ) {
                throw ValidationException::withMessages([
                    'name' => "“{$apiKey->name}” is revoked; only its name can change until it is re-issued.",
                ]);
            }

            $old = $apiKey->name;
            $this->issuer->update($apiKey, $data['name'], $apiKey->mall_id, $apiKey->abilities, $apiKey->origins(), null, 'keep');

            return redirect()->route('admin.api-keys.index')
                ->with('status', "The key of “{$old}” is now named “{$apiKey->name}”. It remains revoked until re-issued.");
        }

        $allowedExpiry = ['keep', 'never', ...array_map('strval', self::EXTEND_DAYS)];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:'.ApiKeyIssuer::NAME_MAX],
            'mall_id' => ['nullable', 'string', 'max:64'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => [Rule::in(array_keys(ApiKey::ABILITIES))],
            'map_scope' => ['nullable', Rule::in(['all', 'selected'])],
            'maps' => ['nullable', 'array'],
            'maps.*' => ['string', Rule::exists('mall_maps', 'id')],
            'expiry_action' => ['required', Rule::in($allowedExpiry)],
            'allowed_origins' => ['nullable', 'string', 'max:2000'],
        ], [
            'name.required' => 'Give the name of the mall the key is for.',
            'abilities.required' => 'A key needs at least one ability.',
        ]);

        $selectedMaps = array_values(array_unique(array_map('strval', $data['maps'] ?? [])));
        $keepAllMaps = $apiKey->reachesEveryMap() && ($data['map_scope'] ?? 'selected') === 'all' && $selectedMaps === [];
        $mapIds = $keepAllMaps ? null : $selectedMaps;

        $fieldErrors = [];
        if ($mapIds !== null && $mapIds === []) {
            $fieldErrors['maps'] = 'Choose at least one map.';
        }

        $abilities = array_values(array_unique(array_map('strval', $data['abilities'])));
        $mallId = trim((string) ($data['mall_id'] ?? ''));
        if ($mallId !== '' && ! preg_match('/^'.ApiKey::ID_PATTERN.'$/', $mallId)) {
            $fieldErrors['mall_id'] = 'A mall id is 1 to 64 letters, digits, dots, colons, dashes or underscores, as the Smart Mall app gives it.';
        } else {
            $needsMall = array_values(array_intersect(ApiKey::MALL_ABILITIES, $abilities));
            if ($mallId === '' && $needsMall !== []) {
                $fieldErrors['mall_id'] = 'A key with '.implode(' or ', $needsMall).' needs the Smart Mall app mall id it serves.';
            }
        }

        $origins = $this->lines($data['allowed_origins'] ?? '');
        try {
            $this->issuer->normaliseOrigins($origins);
        } catch (InvalidArgumentException $error) {
            $fieldErrors['allowed_origins'] = $error->getMessage();
        }

        if ($fieldErrors !== []) {
            throw ValidationException::withMessages($fieldErrors);
        }

        $expiryChange = match ($data['expiry_action']) {
            'keep' => 'keep',
            'never' => 'never',
            default => (int) $data['expiry_action'],
        };

        try {
            $this->issuer->update(
                $apiKey,
                $data['name'],
                $mallId === '' ? null : $mallId,
                $abilities,
                $origins,
                $mapIds,
                $expiryChange,
            );
        } catch (InvalidArgumentException $error) {
            $field = match (true) {
                str_contains($error->getMessage(), 'mall id') => 'mall_id',
                str_contains($error->getMessage(), 'map') => 'maps',
                str_contains($error->getMessage(), 'abilit') => 'abilities',
                str_contains($error->getMessage(), 'origin') => 'allowed_origins',
                default => 'name',
            };
            throw ValidationException::withMessages([$field => $error->getMessage()]);
        }

        return redirect()->route('admin.api-keys.index')
            ->with('status', "Settings for “{$apiKey->name}” saved. The API key did not change.");
    }

    /**
     * Change the mall name of a key. The maps it reaches stay the same.
     */
    public function rename(Request $request, ApiKey $apiKey): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:'.ApiKeyIssuer::NAME_MAX]]);
        $old = $apiKey->name;
        $this->issuer->rename($apiKey, $data['name']);

        return back()->with('status', "The key of “{$old}” is now named “{$apiKey->name}”. Its maps and its key did not change.");
    }

    /**
     * Change which maps a key may use.
     */
    public function maps(Request $request, ApiKey $apiKey): RedirectResponse
    {
        $this->refuseRevoked($apiKey, 'maps');
        $data = $request->validate([
            'maps' => ['required', 'array', 'min:1'],
            'maps.*' => ['string', Rule::exists('mall_maps', 'id')],
        ], ['maps.required' => 'Choose at least one map.']);
        $this->issuer->setMaps($apiKey, array_values($data['maps']));

        return back()->with('status', "Maps of “{$apiKey->name}” saved.");
    }

    public function abilities(Request $request, ApiKey $apiKey): RedirectResponse
    {
        $this->refuseRevoked($apiKey, 'abilities');
        $data = $request->validate([
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => [Rule::in(array_keys(ApiKey::ABILITIES))],
        ], ['abilities.required' => 'A key needs at least one ability.']);
        try {
            $this->issuer->setAbilities($apiKey, $data['abilities']);
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['abilities' => $error->getMessage()]);
        }

        return back()->with('status', "Abilities of “{$apiKey->name}” saved.");
    }

    /**
     * Set the stable id of the Smart Mall app mall the key serves (ISM-197).
     * Its mall name, maps and secret stay the same.
     */
    public function mallId(Request $request, ApiKey $apiKey): RedirectResponse
    {
        $this->refuseRevoked($apiKey, 'mall_id');
        $data = $request->validate(['mall_id' => ['nullable', 'string', 'max:64']]);
        try {
            $this->issuer->setMallId($apiKey, $data['mall_id'] ?? null);
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['mall_id' => $error->getMessage()]);
        }

        return back()->with('status', $apiKey->mall_id === null
            ? "“{$apiKey->name}” serves no Smart Mall app mall now. The key did not change."
            : "“{$apiKey->name}” serves mall {$apiKey->mall_id}. The key did not change.");
    }

    /**
     * Move the expiry later (or remove it). The key stays the same, so the
     * app using it needs no change.
     */
    public function extend(Request $request, ApiKey $apiKey): RedirectResponse
    {
        $data = $request->validate(['days' => ['required', Rule::in([...array_map('strval', self::EXTEND_DAYS), 'never'])]]);
        try {
            $this->issuer->extend($apiKey, $data['days'] === 'never' ? null : (int) $data['days']);
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['days' => $error->getMessage()]);
        }

        return back()->with('status', $apiKey->expires_at === null
            ? "“{$apiKey->name}” no longer expires. The key did not change."
            : "“{$apiKey->name}” now expires on {$apiKey->expires_at->format('Y-m-d')}. The key did not change.");
    }

    /**
     * Change which web origins may show this key's embedded map.
     */
    public function origins(Request $request, ApiKey $apiKey): RedirectResponse
    {
        $this->refuseRevoked($apiKey, 'allowed_origins');
        $data = $request->validate(['allowed_origins' => ['nullable', 'string', 'max:2000']]);

        try {
            $this->issuer->setOrigins($apiKey, $this->lines($data['allowed_origins'] ?? ''));
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['allowed_origins' => $error->getMessage()]);
        }

        return back()->with('status', "Embedded map origins of “{$apiKey->name}” saved.");
    }

    public function revoke(ApiKey $apiKey): RedirectResponse
    {
        $this->issuer->revoke($apiKey);

        return back()->with('status', "Key “{$apiKey->name}” revoked. Apps using it are refused from now on.");
    }

    /**
     * Delete a revoked or expired key for good (an active one is refused).
     */
    public function destroy(ApiKey $apiKey): RedirectResponse
    {
        try {
            $this->issuer->delete($apiKey);
        } catch (InvalidArgumentException $error) {
            return back()->withErrors(['key' => $error->getMessage()]);
        }

        return redirect()->route('admin.api-keys.index')
            ->with('status', "Key “{$apiKey->name}” ({$apiKey->prefix}…) deleted. Its maps are kept.");
    }

    /**
     * Re-issue a revoked or expired key so the previous API key works again
     * with the same settings. Does not create a new key; the confirmation
     * appears directly below the key's row.
     */
    public function reissue(ApiKey $apiKey): RedirectResponse
    {
        try {
            $key = $this->issuer->reissue($apiKey);
        } catch (InvalidArgumentException $error) {
            return back()->withErrors(['key' => $error->getMessage()]);
        }

        return redirect()->route('admin.api-keys.index')
            ->with('reissued_key_id', $key->id)
            ->with('reissued_status', "Key “{$key->name}” re-issued. The previous API key ({$key->prefix}…) is active again with the same maps, abilities and sites.");
    }

    /**
     * Generate a fresh 44-character secret for an existing key (keeping its
     * name, mall id, maps, abilities, expiry and allowed origins).
     */
    public function regenerate(ApiKey $apiKey): RedirectResponse
    {
        $this->refuseRevoked($apiKey, 'key');
        $plain = $this->issuer->regenerateSecret($apiKey);

        return redirect()->route('admin.api-keys.index')
            ->with('new_key', $plain)
            ->with('status', "Generated a new full API key for “{$apiKey->name}”. Apps using the previous key must update to the new key.");
    }

    /**
     * Return the decrypted full API key for a signed-in administrator so they
     * can copy it on demand without embedding raw secrets in HTML pages.
     */
    public function copySecret(ApiKey $apiKey): JsonResponse
    {
        $plain = $apiKey->plainKey();
        if ($plain === null) {
            return response()->json([
                'message' => 'Full key is unavailable for this legacy key. Open Edit and choose Generate new full key.',
            ], 404)->header('Cache-Control', 'no-store');
        }

        return response()->json([
            'key' => $plain,
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * A revoked key keeps its settings for the record; only its name may change.
     */
    private function refuseRevoked(ApiKey $apiKey, string $field): void
    {
        if ($apiKey->isRevoked()) {
            throw ValidationException::withMessages([$field => "“{$apiKey->name}” is revoked; re-issue it to use it again."]);
        }
    }

    /**
     * @return list<string>
     */
    private function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $text) ?: []), fn (string $line): bool => $line !== ''));
    }

    /**
     * @return array<string, array{label: string, summary: string, requires_mall_id: bool}>
     */
    private function abilityDetails(): array
    {
        $details = [];
        foreach (ApiKey::ABILITIES as $ability => $fallbackDescription) {
            $meta = self::ABILITY_PRESENTATION[$ability] ?? null;
            $details[$ability] = [
                'label' => $meta['label'] ?? Str::headline(str_replace(':', ' ', $ability)),
                'summary' => $meta['summary'] ?? $fallbackDescription,
                'requires_mall_id' => in_array($ability, ApiKey::MALL_ABILITIES, true),
            ];
        }

        return $details;
    }
}
