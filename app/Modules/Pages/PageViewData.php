<?php

namespace App\Modules\Pages;

/**
 * Normalized public page view data (Phase 06).
 *
 * Built ONLY by PageReader: tenant filtering, publication gating, block
 * shape validation and image resolution live in the reader, never in Blade.
 * Corrupt blocks are skipped, missing images are omitted from image_urls
 * so themes never render a broken image.
 */
final class PageViewData
{
    /**
     * @param  array<int, array{id: int, type: string, data: array<string, mixed>, sort_order: int, image_urls: array<int, string>}>  $blocks
     */
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly string $slug,
        public readonly array $blocks,
    ) {}

    /**
     * @return array{id: int, title: string, slug: string, blocks: array<int, array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'blocks' => $this->blocks,
        ];
    }
}
