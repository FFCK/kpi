<?php

namespace App\Cms\Dto;

/** Image d'un album public : le média, et son identifiant pour l'ouvrir directement (PHO-02, PHO-06). */
final class AlbumPhoto implements \JsonSerializable
{
    public function __construct(public readonly int $id, public readonly MediaView $media)
    {
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['id' => $this->id] + $this->media->jsonSerialize();
    }
}
