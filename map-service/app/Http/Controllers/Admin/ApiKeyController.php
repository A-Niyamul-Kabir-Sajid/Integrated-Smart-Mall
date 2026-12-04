<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\MallMap;
use App\Services\ApiKeyIssuer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function __construct(private ApiKeyIssuer $issuer) {}

    public function index(): View
    {
        return view('admin.api-keys.index', [
            'keys' => ApiKey::query()->with(['maps', 'reissuedFrom'])->latest()->latest('id')->get(),
            'maps' => MallMap::query()->orderBy('name')->get(['id', 'name', 'status', 'mall_ref']),
            'abilities' => ApiKey::ABILITIES,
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
     * A new key with the settings of a revoked or expired one. The old key
     * is not brought back: its secret is unknown here and stays refused.
     */
    public function reissue(ApiKey $apiKey): RedirectResponse
    {
        try {
            [$key, $plain] = $this->issuer->reissue($apiKey);
        } catch (InvalidArgumentException $error) {
            return back()->withErrors(['key' => $error->getMessage()]);
        }

        return redirect()->route('admin.api-keys.index')
            ->with('new_key', $plain)
            ->with('status', "New key for “{$key->name}” with the same maps, abilities and sites. Copy it now: it is shown only once. Put it in the app in place of the old one.");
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
}
