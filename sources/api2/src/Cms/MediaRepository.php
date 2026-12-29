<?php

namespace App\Cms;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/** Accès à kp_cms_media, kp_cms_media_keyword et kp_cms_album (FEATURE_CMS.md § 3, § 5.3). */
final class MediaRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM kp_cms_media WHERE id = ?', [$id]);

        return $row === false ? null : $row;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, array<string, mixed>> médias par id
     */
    public function findByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative('SELECT * FROM kp_cms_media WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER]);
        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row['id']] = $row;
        }

        return $byId;
    }

    /** @return list<array<string, mixed>> */
    public function list(MediaFilter $filter, int $limit, int $offset): array
    {
        [$where, $params] = self::filters($filter);

        return $this->connection->fetchAllAssociative(
            "SELECT m.* FROM kp_cms_media m LEFT JOIN kp_cms_album a ON a.id = m.album_id WHERE $where ORDER BY m.created_at DESC, m.id DESC LIMIT $limit OFFSET $offset",
            $params,
        );
    }

    public function count(MediaFilter $filter): int
    {
        [$where, $params] = self::filters($filter);

        return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM kp_cms_media m LEFT JOIN kp_cms_album a ON a.id = m.album_id WHERE $where", $params);
    }

    /** @return array<string, mixed>|null média déjà importé depuis cette URL WordPress */
    public function findByLegacyUrl(string $url): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM kp_cms_media WHERE legacy_url = ?', [$url]);

        return $row === false ? null : $row;
    }

    /**
     * Médias repris de WordPress dont l'adresse d'origine contient ce fragment (ex. `/wp-content/uploads/`).
     *
     * @return list<array{path: string, legacy_url: string}>
     */
    public function legacyMediaUnder(string $fragment): array
    {
        /** @var list<array{path: string, legacy_url: string}> */
        return $this->connection->fetchAllAssociative(
            "SELECT path, legacy_url FROM kp_cms_media WHERE legacy_url LIKE CONCAT('%', ?, '%') ORDER BY id",
            [addcslashes($fragment, '%_\\')],
        );
    }

    /** @return array<string, mixed>|null */
    public function findByPath(string $path): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM kp_cms_media WHERE path = ?', [$path]);

        return $row === false ? null : $row;
    }

    /**
     * @param list<string> $paths chemins relatifs à content/
     *
     * @return array<string, array<string, mixed>> médias par chemin
     */
    public function findByPaths(array $paths): array
    {
        if ($paths === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative('SELECT * FROM kp_cms_media WHERE path IN (?)', [$paths], [ArrayParameterType::STRING]);

        return array_column($rows, null, 'path');
    }

    public function pathExists(string $path): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM kp_cms_media WHERE path = ?', [$path]) !== false;
    }

    /** @param array<string, mixed> $values */
    public function insert(array $values): int
    {
        $this->connection->insert('kp_cms_media', $values);

        return (int) $this->connection->lastInsertId();
    }

    /** @param array<string, mixed> $values */
    public function update(int $id, array $values): void
    {
        $this->connection->update('kp_cms_media', $values, ['id' => $id]);
    }

    /**
     * @param list<int>            $ids
     * @param array<string, mixed> $values colonnes de kp_cms_media (noms fixés par l'appelant, jamais par l'utilisateur)
     */
    public function updateMany(array $ids, array $values): void
    {
        $assignments = implode(', ', array_map(static fn (string $column): string => "$column = ?", array_keys($values)));
        $this->connection->executeStatement(
            "UPDATE kp_cms_media SET $assignments WHERE id IN (?)",
            [...array_values($values), $ids],
            [...array_map(static fn (mixed $value): int => match (true) {
                $value === null => ParameterType::NULL,
                is_int($value) => ParameterType::INTEGER,
                default => ParameterType::STRING,
            }, array_values($values)), ArrayParameterType::INTEGER],
        );
    }

    public function delete(int $id): void
    {
        $this->connection->delete('kp_cms_media_keyword', ['media_id' => $id]);
        $this->connection->delete('kp_cms_media', ['id' => $id]);
    }

    // ---------------------------------------------------------------- mots clés

    /**
     * @param list<int> $ids
     *
     * @return array<int, list<string>> mots clés par média (ordre alphabétique de la base)
     */
    public function keywordsOf(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $byId = [];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT media_id, keyword FROM kp_cms_media_keyword WHERE media_id IN (?) ORDER BY keyword',
            [$ids],
            [ArrayParameterType::INTEGER],
        );
        foreach ($rows as $row) {
            $byId[(int) $row['media_id']][] = (string) $row['keyword'];
        }

        return $byId;
    }

    /** @param list<string> $keywords remplacent ceux du média */
    public function setKeywords(int $id, array $keywords): void
    {
        $this->connection->delete('kp_cms_media_keyword', ['media_id' => $id]);
        $this->addKeywords([$id], $keywords);
    }

    /**
     * Ajoute les mots clés à chaque média ; un mot clé déjà porté (à l'accent ou la casse près) est ignoré.
     *
     * @param list<int>    $ids
     * @param list<string> $keywords
     */
    public function addKeywords(array $ids, array $keywords): void
    {
        foreach ($ids as $id) {
            foreach ($keywords as $keyword) {
                $this->connection->executeStatement('INSERT IGNORE INTO kp_cms_media_keyword (media_id, keyword) VALUES (?, ?)', [$id, $keyword]);
            }
        }
    }

    /**
     * @param list<int>    $ids
     * @param list<string> $keywords
     */
    public function removeKeywords(array $ids, array $keywords): void
    {
        if ($ids === [] || $keywords === []) {
            return;
        }
        $this->connection->executeStatement(
            'DELETE FROM kp_cms_media_keyword WHERE media_id IN (?) AND keyword IN (?)',
            [$ids, $keywords],
            [ArrayParameterType::INTEGER, ArrayParameterType::STRING],
        );
    }

    /** @return array<string, int> nombre de médias par mot clé utilisé */
    public function keywordCounts(): array
    {
        $counts = [];
        foreach ($this->connection->fetchAllAssociative('SELECT keyword, COUNT(*) AS media_count FROM kp_cms_media_keyword GROUP BY keyword') as $row) {
            $counts[(string) $row['keyword']] = (int) $row['media_count'];
        }

        return $counts;
    }

    /** Le média est-il utilisé (image de une, couverture d'album, contenu, bloc d'accueil) ? */
    public function isUsed(int $id, string $path): bool
    {
        $pattern = '%' . addcslashes(MediaUrls::url($path), '%_\\') . '%';
        $idPattern = '%' . $id . '%';

        return $this->connection->fetchOne(
            "SELECT 1 FROM kp_cms_article WHERE cover_media_id = ? OR body_fr LIKE ? OR body_en LIKE ?
            UNION SELECT 1 FROM kp_cms_page WHERE body_fr LIKE ? OR body_en LIKE ?
            UNION SELECT 1 FROM kp_cms_album WHERE cover_media_id = ?
            UNION SELECT 1 FROM kp_cms_home_block WHERE kind = 'partners' AND config LIKE ?
            LIMIT 1",
            [$id, $pattern, $pattern, $pattern, $pattern, $id, $idPattern],
        ) !== false;
    }

    // ---------------------------------------------------------------- albums

    /** @return list<array<string, mixed>> */
    public function albums(): array
    {
        return $this->connection->fetchAllAssociative(
            "SELECT a.*, COUNT(m.id) AS media_count, COALESCE(SUM(m.mime LIKE 'image/%'), 0) AS image_count
            FROM kp_cms_album a LEFT JOIN kp_cms_media m ON m.album_id = a.id
            GROUP BY a.id ORDER BY a.title_fr",
        );
    }

    /** @return list<array<string, mixed>> albums publics ayant une image, par titre décroissant (les titres sont préfixés par la date) */
    public function publicAlbums(): array
    {
        return $this->connection->fetchAllAssociative(
            "SELECT a.*, COUNT(m.id) AS image_count
            FROM kp_cms_album a JOIN kp_cms_media m ON m.album_id = a.id AND m.mime LIKE 'image/%'
            WHERE a.is_public = 1 GROUP BY a.id ORDER BY a.title_fr DESC, a.id DESC",
        );
    }

    /**
     * Couverture de chaque album : celle qu'il désigne si c'est une de ses images, sinon sa première image.
     *
     * @param list<int> $albumIds
     *
     * @return array<int, array<string, mixed>> média de couverture par album
     */
    public function coversOf(array $albumIds): array
    {
        if ($albumIds === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            "SELECT m.* FROM kp_cms_media m JOIN kp_cms_album a ON a.id = m.album_id
            WHERE a.id IN (?) AND m.mime LIKE 'image/%'
            ORDER BY a.id, COALESCE(m.id = a.cover_media_id, 0) DESC, m.created_at, m.id",
            [$albumIds],
            [ArrayParameterType::INTEGER],
        );
        $covers = [];
        foreach ($rows as $row) {
            $covers[(int) $row['album_id']] ??= $row;
        }

        return $covers;
    }

    public function hasPublicImage(): bool
    {
        return $this->connection->fetchOne(
            "SELECT 1 FROM kp_cms_media m JOIN kp_cms_album a ON a.id = m.album_id WHERE a.is_public = 1 AND m.mime LIKE 'image/%' LIMIT 1",
        ) !== false;
    }

    /** @return list<int> albums publics inclus dans la photo du jour */
    public function photoOfDayAlbumIds(): array
    {
        return array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM kp_cms_album WHERE is_public = 1 AND in_photo_of_day = 1'));
    }

    /** @return array<string, mixed>|null */
    public function findAlbum(int $id): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM kp_cms_album WHERE id = ?', [$id]);

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public function findAlbumBySlug(string $slug): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM kp_cms_album WHERE slug = ?', [$slug]);

        return $row === false ? null : $row;
    }

    /** @return list<array<string, mixed>> images (pas de PDF) de l'album, dans l'ordre d'envoi */
    public function albumImages(int $albumId): array
    {
        return $this->connection->fetchAllAssociative(
            "SELECT * FROM kp_cms_media WHERE album_id = ? AND mime LIKE 'image/%' ORDER BY created_at, id",
            [$albumId],
        );
    }

    /** @param list<int> $albumIds nombre d'images (pas de PDF) rangées dans ces albums */
    public function countImagesOfAlbums(array $albumIds): int
    {
        return $albumIds === [] ? 0 : (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM kp_cms_media WHERE album_id IN (?) AND mime LIKE 'image/%'",
            [$albumIds],
            [ArrayParameterType::INTEGER],
        );
    }

    /**
     * @param list<int> $albumIds
     *
     * @return array<string, mixed>|null la n-ième image (0 = la première) de ces albums, dans un ordre stable
     */
    public function imageOfAlbumsAt(array $albumIds, int $position): ?array
    {
        if ($albumIds === []) {
            return null;
        }
        $row = $this->connection->fetchAssociative(
            "SELECT * FROM kp_cms_media WHERE album_id IN (?) AND mime LIKE 'image/%' ORDER BY id LIMIT 1 OFFSET " . max(0, $position),
            [$albumIds],
            [ArrayParameterType::INTEGER],
        );

        return $row === false ? null : $row;
    }

    public function albumSlugExists(string $slug, ?int $exceptId): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM kp_cms_album WHERE slug = ? AND id <> ?', [$slug, $exceptId ?? 0]) !== false;
    }

    /** @param array<string, mixed> $values */
    public function insertAlbum(array $values): int
    {
        $this->connection->insert('kp_cms_album', $values);

        return (int) $this->connection->lastInsertId();
    }

    /** @param array<string, mixed> $values */
    public function updateAlbum(int $id, array $values): void
    {
        $this->connection->update('kp_cms_album', $values, ['id' => $id]);
    }

    /** @param list<string> $paths chemins relatifs à content/ @return list<int> */
    public function idsOfPaths(array $paths): array
    {
        if ($paths === []) {
            return [];
        }

        return array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT id FROM kp_cms_media WHERE path IN (?)',
            [$paths],
            [\Doctrine\DBAL\ArrayParameterType::STRING],
        ));
    }

    /** Range dans l'album les médias qui n'en ont pas encore (un média déjà rangé ne bouge pas). @param list<int> $ids */
    public function assignAlbumWhereNone(array $ids, int $albumId): void
    {
        if ($ids === []) {
            return;
        }
        $this->connection->executeStatement(
            'UPDATE kp_cms_media SET album_id = ? WHERE album_id IS NULL AND id IN (?)',
            [$albumId, $ids],
            [\Doctrine\DBAL\ParameterType::INTEGER, \Doctrine\DBAL\ArrayParameterType::INTEGER],
        );
    }

    public function deleteAlbum(int $id): void
    {
        $this->connection->update('kp_cms_media', ['album_id' => null], ['album_id' => $id]);
        $this->connection->delete('kp_cms_album', ['id' => $id]);
    }

    /**
     * Conditions sur `m` (média) et `a` (album) : chaque mot de la recherche doit se trouver dans le nom du fichier, un
     * texte alternatif, le titre de l'album ou un mot clé (la collation ignore majuscules et accents).
     *
     * @return array{string, list<mixed>}
     */
    private static function filters(MediaFilter $filter): array
    {
        $conditions = ['1 = 1'];
        $params = [];
        if ($filter->type === MediaFilter::IMAGE) {
            $conditions[] = "m.mime LIKE 'image/%'";
        } elseif ($filter->type === MediaFilter::DOCUMENT) {
            $conditions[] = "m.mime NOT LIKE 'image/%'";
        }
        if ($filter->albumId !== null) {
            $conditions[] = 'm.album_id = ?';
            $params[] = $filter->albumId;
        }
        if ($filter->keyword !== null) {
            $conditions[] = 'EXISTS (SELECT 1 FROM kp_cms_media_keyword k WHERE k.media_id = m.id AND k.keyword = ?)';
            $params[] = $filter->keyword;
        }
        foreach ($filter->words() as $word) {
            $conditions[] = '(m.path LIKE ? OR m.alt_fr LIKE ? OR m.alt_en LIKE ? OR a.title_fr LIKE ? OR a.title_en LIKE ?'
                . ' OR EXISTS (SELECT 1 FROM kp_cms_media_keyword k WHERE k.media_id = m.id AND k.keyword LIKE ?))';
            $pattern = '%' . addcslashes($word, '%_\\') . '%';
            array_push($params, $pattern, $pattern, $pattern, $pattern, $pattern, $pattern);
        }

        return [implode(' AND ', $conditions), $params];
    }
}
