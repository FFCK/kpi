<?php

namespace App\Cms\Dto;

/** Album public dans la liste de la galerie (`GET /albums`, PHO-01). */
final class AlbumSummary implements \JsonSerializable
{
    public function __construct(
        public readonly string $slug,
        public readonly string $title,
        public readonly int $count,
        public readonly MediaView $cover,
    ) {
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['slug' => $this->slug, 'title' => $this->title, 'count' => $this->count, 'cover' => $this->cover];
    }
}
