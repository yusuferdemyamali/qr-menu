<?php

namespace App\Modules\Business;

/**
 * Minimal readonly profile view data.
 *
 * Read point shared by the owner settings screen and (in Phase 04) the
 * public Blade renderer. Media URLs are relative tenant routes with a
 * path-hash cache buster, or null when absent/missing/invalid so callers
 * never render a broken image.
 */
final class BusinessProfileData
{
    public function __construct(
        public readonly string $name,
        public readonly ?string $description,
        public readonly string $slug,
        public readonly ?string $logoUrl,
        public readonly ?string $coverUrl,
    ) {}

    /**
     * @return array{name: string, description: string|null, slug: string, logo_url: string|null, cover_url: string|null}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
            'slug' => $this->slug,
            'logo_url' => $this->logoUrl,
            'cover_url' => $this->coverUrl,
        ];
    }
}
