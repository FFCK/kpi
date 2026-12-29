<?php

namespace App\Cms;

use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Médiathèque éditoriale (FEATURE_CMS.md § 5.3, PAGE_CMS.md § 4, CMS-04) : envoi, remplacement à URL constante,
 * variantes WebP, albums, mots clés (ADM-CMS-27), recherche (ADM-CMS-28). Les images sont réencodées avec GD, ce qui supprime leurs métadonnées (EXIF : position GPS,
 * appareil) ; l'orientation EXIF est appliquée avant, et une photo plus grande que {@see MAX_DIMENSION} est réduite.
 * Fichiers sous `{racine}/AAAA/MM/`.
 */
final class MediaLibrary
{
    public const MAX_BYTES = 20 * 1024 * 1024;
    public const PAGE_SIZE = 48;
    /** Type MIME enregistré de chaque extension acceptée (ADM-CMS-30). */
    public const EXTENSION_TYPES = [
        'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'odt' => 'application/vnd.oasis.opendocument.text',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        'csv' => 'text/csv',
        'ppt' => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'odp' => 'application/vnd.oasis.opendocument.presentation',
    ];
    /**
     * Extensions admises pour chaque type MIME réel (contenu lu par finfo), la première par défaut. Un fichier Office
     * ancien (conteneur OLE) et un texte brut ne disent pas ce qu'ils sont : l'extension d'origine tranche.
     */
    private const DETECTED_TYPES = [
        'image/jpeg' => ['jpg'], 'image/png' => ['png'], 'image/webp' => ['webp'],
        'application/pdf' => ['pdf'],
        'application/msword' => ['doc'], 'application/vnd.ms-excel' => ['xls'], 'application/vnd.ms-powerpoint' => ['ppt'],
        'application/x-ole-storage' => ['doc', 'xls', 'ppt'], 'application/CDFV2' => ['doc', 'xls', 'ppt'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx'],
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => ['pptx'],
        'application/vnd.oasis.opendocument.text' => ['odt'],
        'application/vnd.oasis.opendocument.spreadsheet' => ['ods'],
        'application/vnd.oasis.opendocument.presentation' => ['odp'],
        'text/csv' => ['csv'], 'text/plain' => ['csv'],
    ];
    /** Types réels qui ne sont acceptés qu'avec une de leurs extensions (sinon tout texte deviendrait un CSV). */
    private const ONLY_WITH_EXTENSION = ['application/x-ole-storage', 'application/CDFV2', 'text/plain'];
    /** Plus grand côté d'une photo enregistrée (ADM-CMS-23) : plein écran haute densité ; variante max 1920. */
    public const MAX_DIMENSION = 2560;
    public const BULK_MAX = 200;
    private const MAX_PIXELS = 40_000_000;
    private const JPEG_QUALITY = 88;
    private const WEBP_QUALITY = 82;
    private const PROCESSING_MEMORY = '768M';

    public function __construct(
        private readonly MediaRepository $media,
        private readonly ClockInterface $clock,
        #[Autowire('%cms_media_root%')]
        private readonly string $root,
    ) {
    }

    /**
     * @param list<string> $keywords
     *
     * @return array<string, mixed> fiche d'un média pour app4
     */
    public static function summary(array $row, array $keywords = []): array
    {
        $path = (string) $row['path'];
        $version = substr(md5((string) $row['updated_at']), 0, 8);

        return [
            'id' => (int) $row['id'],
            'url' => MediaUrls::url($path) . '?v=' . $version,
            'thumbnail' => MediaUrls::isImage((string) $row['mime']) && MediaUrls::variantWidths($row['width'] === null ? null : (int) $row['width']) !== []
                ? MediaUrls::url(MediaUrls::variantPath($path, MediaUrls::VARIANT_WIDTHS[0])) . '?v=' . $version
                : MediaUrls::url($path) . '?v=' . $version,
            'name' => basename($path),
            'mime' => $row['mime'],
            'width' => $row['width'] === null ? null : (int) $row['width'],
            'height' => $row['height'] === null ? null : (int) $row['height'],
            'size' => (int) $row['size'],
            'alt_fr' => $row['alt_fr'],
            'alt_en' => $row['alt_en'],
            'credit' => $row['credit'],
            'album_id' => $row['album_id'] === null ? null : (int) $row['album_id'],
            'keywords' => $keywords,
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
    }

    /** @return array{items: list<array<string, mixed>>, page: int, pages: int, total: int} */
    public function list(MediaFilter $filter, int $page): array
    {
        $total = $this->media->count($filter);
        $rows = $this->media->list($filter, self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE);
        $keywords = $this->media->keywordsOf(array_map(static fn (array $row): int => (int) $row['id'], $rows));

        return [
            'items' => array_map(static fn (array $row): array => self::summary($row, $keywords[(int) $row['id']] ?? []), $rows),
            'page' => $page,
            'pages' => max(1, (int) ceil($total / self::PAGE_SIZE)),
            'total' => $total,
        ];
    }

    /**
     * @param array<string, mixed> $meta alt_fr, alt_en, credit, album_id, keywords ; resize = '0' garde la taille d'origine
     *
     * @return array<string, mixed> fiche du média créé
     */
    public function upload(UploadedFile $file, array $meta, string $userCode): array
    {
        [$mime, $extension] = $this->checkFile($file);
        $errors = new ValidationErrors();
        $values = $this->metadata($meta, $errors);
        $keywords = MediaKeywords::normalize($meta['keywords'] ?? null, 'keywords', $errors);
        $errors->throwIfAny();

        $path = $this->uniquePath($file->getClientOriginalName(), $extension);
        $reduce = (string) ($meta['resize'] ?? '1') !== '0';
        $dimensions = $this->store($file->getPathname(), $mime, $path, $reduce);
        $now = $this->now();
        $id = $this->media->insert($values + $dimensions + [
            'path' => $path,
            'mime' => $mime,
            'size' => (int) filesize($this->absolute($path)),
            'uploaded_by' => $userCode,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->media->setKeywords($id, $keywords);

        return $this->card($id);
    }

    /**
     * Ajoute un fichier local (reprise WordPress) ; réutilise le média déjà importé depuis la même URL.
     *
     * @param array<string, mixed> $meta
     *
     * @return array<string, mixed> fiche du média
     */
    public function importFile(string $localPath, string $originalName, string $legacyUrl, array $meta, string $userCode): array
    {
        $existing = $this->media->findByLegacyUrl($legacyUrl);
        if ($existing !== null) {
            return $this->card((int) $existing['id']);
        }
        $media = $this->upload(new UploadedFile($localPath, $originalName, null, null, true), $meta, $userCode);
        $this->media->update((int) $media['id'], ['legacy_url' => $legacyUrl]);

        return $media;
    }

    /** Remplace le fichier en gardant l'URL (même chemin, même type). */
    public function replace(int $id, UploadedFile $file): ?array
    {
        $row = $this->media->find($id);
        if ($row === null) {
            return null;
        }
        [$mime] = $this->checkFile($file);
        if ($mime !== $row['mime']) {
            throw (new ValidationErrors())->add('file', 'type_mismatch');
        }
        $this->removeVariants((string) $row['path'], $row['width'] === null ? null : (int) $row['width']);
        $dimensions = $this->store($file->getPathname(), $mime, (string) $row['path'], true);
        $this->media->update($id, $dimensions + ['size' => (int) filesize($this->absolute((string) $row['path'])), 'updated_at' => $this->now()]);

        return $this->card($id);
    }

    /** @param array<string, mixed> $meta `keywords`, s'il est présent, remplace les mots clés du média */
    public function updateMetadata(int $id, array $meta): ?array
    {
        if ($this->media->find($id) === null) {
            return null;
        }
        $errors = new ValidationErrors();
        $values = $this->metadata($meta, $errors);
        $keywords = array_key_exists('keywords', $meta) ? MediaKeywords::normalize($meta['keywords'], 'keywords', $errors) : null;
        $errors->throwIfAny();
        $this->media->update($id, $values + ['updated_at' => $this->now()]);
        if ($keywords !== null) {
            $this->media->setKeywords($id, $keywords);
        }

        return $this->card($id);
    }

    /**
     * Édition groupée (ADM-CMS-24, ADM-CMS-27) : seuls les champs présents dans `$input` changent, sur tous les médias
     * de `ids` ; `keywords_add` et `keywords_remove` ajoutent et retirent des mots clés sans toucher aux autres.
     *
     * @param array<string, mixed> $input ids + alt_fr, alt_en, credit, album_id, keywords_add, keywords_remove
     *
     * @return int nombre de médias modifiés
     */
    public function bulkUpdate(array $input): int
    {
        $errors = new ValidationErrors();
        $ids = $this->bulkIds($input['ids'] ?? null, $errors);
        $values = array_intersect_key($this->metadata($input, $errors), array_flip(array_keys($input)));
        $added = MediaKeywords::normalize($input['keywords_add'] ?? null, 'keywords_add', $errors);
        $removed = MediaKeywords::normalize($input['keywords_remove'] ?? null, 'keywords_remove', $errors);
        $errors->throwIfAny();
        if ($values === [] && $added === [] && $removed === []) {
            return 0;
        }
        $this->media->updateMany($ids, $values + ['updated_at' => $this->now()]);
        $this->media->removeKeywords($ids, $removed);
        $this->media->addKeywords($ids, $added);

        return count($ids);
    }

    /**
     * Mots clés proposés à la saisie : ceux des médias et la liste de départ, du plus utilisé au moins utilisé.
     *
     * @return list<array{keyword: string, count: int}>
     */
    public function keywords(): array
    {
        $counts = $this->media->keywordCounts() + array_fill_keys(MediaKeywords::SUGGESTED, 0);
        $keywords = array_map(static fn (string|int $keyword, int $count): array => ['keyword' => (string) $keyword, 'count' => $count], array_keys($counts), $counts);
        $collator = new \Collator('fr_FR');
        usort($keywords, static fn (array $a, array $b): int => $b['count'] <=> $a['count'] ?: (int) $collator->compare($a['keyword'], $b['keyword']));

        return $keywords;
    }

    /**
     * @return array{int, int} dimensions après réduction : le plus grand côté ne dépasse pas {@see MAX_DIMENSION},
     *                         proportions gardées ; une image plus petite garde sa taille
     */
    public static function reducedSize(int $width, int $height): array
    {
        $ratio = self::MAX_DIMENSION / max($width, $height);
        if ($ratio >= 1) {
            return [$width, $height];
        }

        return [max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio))];
    }

    /** Supprime un média inutilisé ; false s'il n'existe pas. */
    public function delete(int $id): bool
    {
        $row = $this->media->find($id);
        if ($row === null) {
            return false;
        }
        if ($this->media->isUsed($id, (string) $row['path'])) {
            throw (new ValidationErrors())->add('media', 'in_use');
        }
        $this->remove($row);

        return true;
    }

    /**
     * Suppression groupée (ADM-CMS-25) : supprime les médias inutilisés de `ids`, garde ceux qui sont utilisés.
     *
     * @param array<string, mixed> $input ids
     *
     * @return array{deleted: int, in_use: list<int>}
     */
    public function bulkDelete(array $input): array
    {
        $errors = new ValidationErrors();
        $ids = $this->bulkIds($input['ids'] ?? null, $errors);
        $errors->throwIfAny();

        $inUse = [];
        foreach ($this->media->findByIds($ids) as $id => $row) {
            if ($this->media->isUsed($id, (string) $row['path'])) {
                $inUse[] = $id;
            } else {
                $this->remove($row);
            }
        }
        sort($inUse);

        return ['deleted' => count($ids) - count($inUse), 'in_use' => $inUse];
    }

    /** @return list<array<string, mixed>> */
    public function albums(): array
    {
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'slug' => $row['slug'],
            'title_fr' => $row['title_fr'],
            'title_en' => $row['title_en'],
            'cover_media_id' => $row['cover_media_id'] === null ? null : (int) $row['cover_media_id'],
            'media_count' => (int) $row['media_count'],
            'image_count' => (int) $row['image_count'],
            'document_count' => (int) $row['media_count'] - (int) $row['image_count'],
            'is_public' => (int) $row['is_public'] === 1,
            'in_photo_of_day' => (int) $row['in_photo_of_day'] === 1,
        ], $this->media->albums());
    }

    /**
     * À la modification, une adresse ou une couverture absente de `$input` est gardée (ADM-CMS-37 : renommer ne
     * change pas l'adresse publique de l'album).
     *
     * @param array<string, mixed> $input
     */
    public function saveAlbum(?int $id, array $input): int
    {
        $existing = $id === null ? null : $this->media->findAlbum($id);
        $errors = new ValidationErrors();
        $title = $errors->maxLength('title_fr', (string) ($input['title_fr'] ?? ''), 255);
        if ($title === '') {
            $errors->add('title_fr', 'required');
        }
        $slug = trim((string) ($input['slug'] ?? '')) ?: (string) ($existing['slug'] ?? CmsRules::slugify($title));
        if (!CmsRules::isValidSlug($slug)) {
            $errors->add('slug', 'invalid');
        } elseif ($this->media->albumSlugExists($slug, $id)) {
            $errors->add('slug', 'taken');
        }
        $cover = array_key_exists('cover_media_id', $input) ? $input['cover_media_id'] : ($existing['cover_media_id'] ?? null);
        $cover = $cover === null ? null : (int) $cover;
        if ($cover !== null && $this->media->find($cover) === null) {
            $errors->add('cover_media_id', 'invalid');
        }
        $errors->throwIfAny();

        $values = ['slug' => $slug, 'title_fr' => $title, 'title_en' => trim((string) ($input['title_en'] ?? '')), 'cover_media_id' => $cover];
        if ($id === null) {
            return $this->media->insertAlbum($values + ['created_at' => $this->now()]);
        }
        $this->media->updateAlbum($id, $values);

        return $id;
    }

    /**
     * Publication d'un album (ADM-CMS-38) : seuls les champs présents changent ; seul un album public peut être dans
     * la photo du jour, et le rendre privé l'en retire.
     *
     * @param array<string, mixed> $input is_public, in_photo_of_day
     *
     * @return array<string, mixed>|null fiche de l'album modifié, null s'il n'existe pas
     */
    public function setAlbumPublication(int $id, array $input): ?array
    {
        $album = $this->media->findAlbum($id);
        if ($album === null) {
            return null;
        }
        $public = (bool) ($input['is_public'] ?? $album['is_public']);
        if (!$public && ($input['in_photo_of_day'] ?? false)) {
            throw (new ValidationErrors())->add('in_photo_of_day', 'not_public');
        }
        $this->media->updateAlbum($id, [
            'is_public' => (int) $public,
            'in_photo_of_day' => (int) ($public && ($input['in_photo_of_day'] ?? $album['in_photo_of_day'])),
        ]);

        return array_column($this->albums(), null, 'id')[$id];
    }

    public function deleteAlbum(int $id): bool
    {
        if ($this->media->findAlbum($id) === null) {
            return false;
        }
        $this->media->deleteAlbum($id);

        return true;
    }

    // ---------------------------------------------------------------- privé

    /** @return array<string, mixed> fiche à jour d'un média existant, avec ses mots clés */
    private function card(int $id): array
    {
        return self::summary((array) $this->media->find($id), $this->media->keywordsOf([$id])[$id] ?? []);
    }

    /**
     * Type d'après le contenu, pas d'après l'extension (ADM-CMS-30).
     *
     * @return array{string, string} type MIME enregistré et extension du fichier
     */
    private function checkFile(UploadedFile $file): array
    {
        $errors = new ValidationErrors();
        if (!$file->isValid() || $file->getSize() === false || $file->getSize() > self::MAX_BYTES) {
            throw $errors->add('file', 'too_large');
        }
        $extension = self::acceptedExtension($file->getPathname(), $file->getClientOriginalName());
        if ($extension === null) {
            throw $errors->add('file', 'type'); // SVG, HTML, ZIP, executables…
        }

        return [self::EXTENSION_TYPES[$extension], $extension];
    }

    /**
     * Extension sous laquelle la médiathèque accepterait ce fichier, d'après son contenu ; null s'il est refusé.
     * Sert aussi à la simulation de la reprise WordPress, qui doit annoncer les mêmes refus que l'import.
     */
    public static function acceptedExtension(string $path, string $originalName): ?string
    {
        return self::extension((string) (new \finfo(FILEINFO_MIME_TYPE))->file($path), $originalName);
    }

    /** Extension du fichier : celle d'origine si elle correspond au contenu, sinon celle du contenu ; null si refusé. */
    private static function extension(string $detected, string $originalName): ?string
    {
        $allowed = self::DETECTED_TYPES[$detected] ?? [];
        $original = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (in_array($original, $allowed, true)) {
            return $original;
        }

        return $allowed === [] || in_array($detected, self::ONLY_WITH_EXTENSION, true) ? null : $allowed[0];
    }

    /** @return list<int> identifiants existants, sans doublon */
    private function bulkIds(mixed $raw, ValidationErrors $errors): array
    {
        $ids = is_array($raw) ? array_values(array_unique(array_map('intval', $raw))) : [];
        if ($ids === []) {
            $errors->add('ids', 'required');
        } elseif (count($ids) > self::BULK_MAX || count($this->media->findByIds($ids)) !== count($ids)) {
            $errors->add('ids', 'invalid');
        }

        return $ids;
    }

    /**
     * @param array<string, mixed> $meta
     *
     * @return array{alt_fr: string, alt_en: string, credit: string, album_id: ?int} valeurs nettoyées
     */
    private function metadata(array $meta, ValidationErrors $errors): array
    {
        $album = $meta['album_id'] ?? null;
        $albumId = $album === null || $album === '' ? null : (int) $album;
        if ($albumId !== null && $this->media->findAlbum($albumId) === null) {
            $errors->add('album_id', 'invalid');
        }

        return [
            'alt_fr' => $errors->maxLength('alt_fr', (string) ($meta['alt_fr'] ?? ''), 255),
            'alt_en' => $errors->maxLength('alt_en', (string) ($meta['alt_en'] ?? ''), 255),
            'credit' => $errors->maxLength('credit', (string) ($meta['credit'] ?? ''), 255),
            'album_id' => $albumId,
        ];
    }

    private function uniquePath(string $originalName, string $extension): string
    {
        $directory = $this->clock->now()->format('Y/m');
        $base = CmsRules::slugify(pathinfo($originalName, PATHINFO_FILENAME)) ?: 'media';
        $base = substr($base, 0, 80);
        $candidate = sprintf('%s/%s.%s', $directory, $base, $extension);
        for ($suffix = 2; $this->media->pathExists($candidate) || is_file($this->absolute($candidate)); ++$suffix) {
            $candidate = sprintf('%s/%s-%d.%s', $directory, $base, $suffix, $extension);
        }

        return $candidate;
    }

    /** @return array{width: ?int, height: ?int} */
    private function store(string $source, string $mime, string $path, bool $reduce): array
    {
        $target = $this->absolute($path);
        if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) {
            throw new \RuntimeException('Répertoire des médias non accessible en écriture : ' . dirname($target));
        }
        if (!MediaUrls::isImage($mime)) {
            if (!copy($source, $target)) {
                throw new \RuntimeException('Écriture du média impossible : ' . $target);
            }

            return ['width' => null, 'height' => null];
        }

        $size = getimagesize($source);
        if ($size === false || $size[0] * $size[1] > self::MAX_PIXELS) {
            throw (new ValidationErrors())->add('file', $size === false ? 'type' : 'too_large');
        }
        $previousLimit = ini_set('memory_limit', self::PROCESSING_MEMORY);
        try {
            $image = $this->load($source, $mime);
            if ($reduce) {
                $image = $this->reduce($image);
            }
            $this->save($image, $mime, $target);
            $width = imagesx($image);
            foreach (MediaUrls::variantWidths($width) as $variant) {
                $scaled = imagescale($image, $variant);
                if ($scaled !== false) {
                    imagewebp($scaled, $this->absolute(MediaUrls::variantPath($path, $variant)), self::WEBP_QUALITY);
                }
            }

            return ['width' => $width, 'height' => imagesy($image)];
        } finally {
            if (self::canRestoreMemoryLimit($previousLimit)) {
                ini_set('memory_limit', (string) $previousLimit);
            }
        }
    }

    private function load(string $source, string $mime): \GdImage
    {
        $image = match ($mime) {
            'image/jpeg' => imagecreatefromjpeg($source),
            'image/png' => imagecreatefrompng($source),
            default => imagecreatefromwebp($source),
        };
        if ($image === false) {
            throw (new ValidationErrors())->add('file', 'type');
        }
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $orientation = (int) (@exif_read_data($source)['Orientation'] ?? 1);
            $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
            if ($angle !== 0) {
                $image = imagerotate($image, $angle, 0) ?: $image;
            }
        }

        return $image;
    }

    private function reduce(\GdImage $image): \GdImage
    {
        [$width, $height] = self::reducedSize(imagesx($image), imagesy($image));
        if ([$width, $height] === [imagesx($image), imagesy($image)]) {
            return $image;
        }
        imagepalettetotruecolor($image);
        imagealphablending($image, false);

        return imagescale($image, $width, $height, IMG_BICUBIC) ?: $image;
    }

    /** Réencode l'image : le fichier écrit ne contient plus aucune métadonnée. */
    private function save(\GdImage $image, string $mime, string $target): void
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $saved = match ($mime) {
            'image/jpeg' => imagejpeg($image, $target, self::JPEG_QUALITY),
            'image/png' => imagepng($image, $target),
            default => imagewebp($image, $target, self::WEBP_QUALITY),
        };
        if (!$saved) {
            throw new \RuntimeException('Écriture du média impossible : ' . $target);
        }
    }

    /** @param array<string, mixed> $row fichier, variantes et fiche */
    private function remove(array $row): void
    {
        $this->removeVariants((string) $row['path'], $row['width'] === null ? null : (int) $row['width']);
        @unlink($this->absolute((string) $row['path']));
        $this->media->delete((int) $row['id']);
    }

    private function removeVariants(string $path, ?int $width): void
    {
        foreach (MediaUrls::variantWidths($width) as $variant) {
            @unlink($this->absolute(MediaUrls::variantPath($path, $variant)));
        }
    }

    /**
     * PHP refuse (avertissement, changé en exception) une limite inférieure à la mémoire déjà utilisée : un long
     * import (WordPress, des centaines de photos) ou un worker qui a grossi garde alors la limite du traitement.
     */
    private static function canRestoreMemoryLimit(string|false $limit): bool
    {
        return $limit !== false && ($limit === '-1' || memory_get_usage(true) < ini_parse_quantity($limit));
    }

    private function absolute(string $path): string
    {
        return rtrim($this->root, '/') . '/' . $path;
    }

    private function now(): string
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Y-m-d H:i:s');
    }
}
