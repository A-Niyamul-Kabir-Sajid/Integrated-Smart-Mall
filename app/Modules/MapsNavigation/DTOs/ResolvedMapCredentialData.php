<?php

namespace App\Modules\MapsNavigation\DTOs;

use App\Modules\MapsNavigation\Enums\MapCredentialSource;

final readonly class ResolvedMapCredentialData
{
    public function __construct(
        public MapCredentialSource $source,
        public ?string $key,
        public bool $canSync,
        public bool $disconnected,
    ) {}

    public function hasKey(): bool
    {
        return $this->key !== null && $this->key !== '';
    }
}
