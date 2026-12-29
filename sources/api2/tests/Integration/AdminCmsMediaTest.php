<?php

namespace App\Tests\Integration;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * CMS-04 : médiathèque (contrôle du type réel, suppression des métadonnées, variantes WebP, remplacement à URL constante) ;
 * ADM-CMS-22 à 25 : métadonnées à l'envoi, réduction des grandes photos, édition et suppression groupées ;
 * ADM-CMS-27, 28, 30 : mots clés, recherche, types de documents (PAGE_CMS.md § 4).
 */
final class AdminCmsMediaTest extends ApiTestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/kpi-cms-media-' . bin2hex(random_bytes(4));
        $_SERVER['CMS_MEDIA_ROOT'] = $_ENV['CMS_MEDIA_ROOT'] = $this->root;
        parent::setUp();
        $this->beginWrites();
    }

    protected function tearDown(): void
    {
        unset($_SERVER['CMS_MEDIA_ROOT'], $_ENV['CMS_MEDIA_ROOT']);
        if (is_dir($this->root)) {
            exec('rm -rf ' . escapeshellarg($this->root));
        }
        parent::tearDown();
    }

    public function testCms04ImageIsStrippedOfItsMetadataAndDeclinedInWebpVariants(): void
    {
        $media = $this->upload($this->jpegWithExif(1000, 600), 'Photo Été.JPG', ['alt_fr' => 'Une photo']);

        self::assertMatchesRegularExpression('~^/media/content/\d{4}/\d{2}/photo-ete\.jpg\?v=~', $media['url']);
        self::assertSame(['image/jpeg', 1000, 600, 'Une photo'], [$media['mime'], $media['width'], $media['height'], $media['alt_fr']]);
        $stored = $this->root . '/' . substr(parse_url($media['url'], PHP_URL_PATH), strlen('/media/content/'));
        self::assertFileExists($stored);
        self::assertStringNotContainsString('Exif', (string) file_get_contents($stored), 'EXIF supprimé (position GPS…)');
        self::assertStringNotContainsString('SECRET-GPS', (string) file_get_contents($stored));
        foreach ([320, 768] as $width) {
            self::assertFileExists(str_replace('.jpg', "-$width.webp", $stored));
        }
        self::assertFileDoesNotExist(str_replace('.jpg', '-1280.webp', $stored), 'pas de variante plus large que l\'original');
    }

    public function testCms04SvgAndDisguisedFilesAreRefused(): void
    {
        $svg = $this->temporaryFile('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        self::assertSame(['file' => 'type'], $this->upload($svg, 'logo.svg', expectedStatus: 400)['errors']);

        $html = $this->temporaryFile('<html><script>alert(1)</script></html>');
        self::assertSame(['file' => 'type'], $this->upload($html, 'image.jpg', expectedStatus: 400)['errors'], 'le type réel compte, pas l\'extension');
    }

    public function testCms04ReplacingAFileKeepsItsUrl(): void
    {
        $media = $this->upload($this->jpegWithExif(800, 400), 'affiche.jpg');
        $replaced = $this->upload($this->jpegWithExif(400, 200), 'autre.jpg', uri: '/admin/cms/media/' . $media['id'] . '/file', expectedStatus: 200);

        self::assertSame(strtok($media['url'], '?'), strtok($replaced['url'], '?'), 'même URL');
        self::assertSame(400, $replaced['width']);

        $png = $this->temporaryFile((string) $this->png());
        self::assertSame(['file' => 'type_mismatch'], $this->upload($png, 'x.png', uri: '/admin/cms/media/' . $media['id'] . '/file', expectedStatus: 400)['errors']);
    }

    public function testCms04MediaInUseCannotBeDeleted(): void
    {
        $this->requestAs('TADMIN', 'DELETE', '/admin/cms/media/9501', expectedStatus: 409);
        $this->requestAs('TEDIT', 'DELETE', '/admin/cms/media/9502', expectedStatus: 403);
        $this->requestAs('TADMIN', 'DELETE', '/admin/cms/media/9502');
    }

    public function testCms22UploadStoresAlbumAlternativeTextsAndCredit(): void
    {
        $album = $this->requestAs('TEDIT', 'POST', '/admin/cms/albums', ['title_fr' => 'Championnat de France', 'slug' => 'cdf-test-22'], 201)['id'];

        $media = $this->upload($this->jpegWithExif(200, 100), 'match.jpg', [
            'album_id' => (string) $album, 'alt_fr' => 'Championnat de France', 'alt_en' => 'French championship', 'credit' => 'J. Dupont',
        ]);

        self::assertSame(
            [$album, 'Championnat de France', 'French championship', 'J. Dupont'],
            [$media['album_id'], $media['alt_fr'], $media['alt_en'], $media['credit']],
        );
    }

    public function testCms23LargeImageIsReducedTo2560PixelsUnlessAskedOtherwise(): void
    {
        $reduced = $this->upload($this->jpegWithExif(3000, 1500), 'grande.jpg');
        self::assertSame([2560, 1280], [$reduced['width'], $reduced['height']], 'plus grand côté ramené à 2560 px, proportions gardées');

        $portrait = $this->upload($this->jpegWithExif(1000, 3200), 'portrait.jpg');
        self::assertSame([800, 2560], [$portrait['width'], $portrait['height']], 'le plus grand côté est la hauteur');

        $original = $this->upload($this->jpegWithExif(3000, 1500), 'originale.jpg', ['resize' => '0']);
        self::assertSame([3000, 1500], [$original['width'], $original['height']], 'resize=0 garde la taille d\'origine');

        $replaced = $this->upload($this->jpegWithExif(2800, 1400), 'autre.jpg', uri: '/admin/cms/media/' . $original['id'] . '/file', expectedStatus: 200);
        self::assertSame([2560, 1280], [$replaced['width'], $replaced['height']], 'le remplacement réduit aussi');
    }

    public function testCms24BulkUpdateChangesOnlyTheFieldsSent(): void
    {
        $album = $this->requestAs('TEDIT', 'POST', '/admin/cms/albums', ['title_fr' => 'Coupe', 'slug' => 'coupe-test-24'], 201)['id'];
        $first = $this->upload($this->jpegWithExif(100, 100), 'un.jpg', ['alt_fr' => 'Un', 'alt_en' => 'One', 'credit' => 'A']);
        $second = $this->upload($this->jpegWithExif(100, 100), 'deux.jpg', ['alt_fr' => 'Deux', 'alt_en' => 'Two', 'credit' => 'B']);

        $result = $this->requestAs('TEDIT', 'PUT', '/admin/cms/media/bulk', ['ids' => [$first['id'], $second['id']], 'credit' => 'C. Martin', 'album_id' => $album]);

        self::assertSame(['updated' => 2], $result);
        $connection = static::getContainer()->get(\Doctrine\DBAL\Connection::class);
        $rows = $connection->fetchAllAssociative('SELECT alt_fr, alt_en, credit, album_id FROM kp_cms_media WHERE id IN (?, ?) ORDER BY id', [$first['id'], $second['id']]);
        self::assertSame([
            ['alt_fr' => 'Un', 'alt_en' => 'One', 'credit' => 'C. Martin', 'album_id' => $album],
            ['alt_fr' => 'Deux', 'alt_en' => 'Two', 'credit' => 'C. Martin', 'album_id' => $album],
        ], array_map(static fn (array $row): array => array_merge($row, ['album_id' => (int) $row['album_id']]), $rows));

        $this->requestAs('TEDIT', 'PUT', '/admin/cms/media/bulk', ['ids' => [$first['id']], 'album_id' => null]);
        self::assertNull($connection->fetchOne('SELECT album_id FROM kp_cms_media WHERE id = ?', [$first['id']]), 'album_id null retire de l\'album');
    }

    public function testCms24BulkUpdateRejectsInvalidSelectionsWithoutChangingAnything(): void
    {
        $media = $this->upload($this->jpegWithExif(100, 100), 'un.jpg', ['credit' => 'A']);

        self::assertSame(['ids' => 'required'], $this->requestAs('TEDIT', 'PUT', '/admin/cms/media/bulk', ['ids' => [], 'credit' => 'X'], 400)['errors']);
        self::assertSame(['ids' => 'invalid'], $this->requestAs('TEDIT', 'PUT', '/admin/cms/media/bulk', ['ids' => [$media['id'], 999999], 'credit' => 'X'], 400)['errors']);
        self::assertSame(['ids' => 'invalid'], $this->requestAs('TEDIT', 'PUT', '/admin/cms/media/bulk', ['ids' => range(1, 201), 'credit' => 'X'], 400)['errors']);
        self::assertSame(['album_id' => 'invalid'], $this->requestAs('TEDIT', 'PUT', '/admin/cms/media/bulk', ['ids' => [$media['id']], 'credit' => 'X', 'album_id' => 999999], 400)['errors']);
        self::assertSame(['credit' => 'too_long'], $this->requestAs('TEDIT', 'PUT', '/admin/cms/media/bulk', ['ids' => [$media['id']], 'credit' => str_repeat('x', 256)], 400)['errors']);

        $connection = static::getContainer()->get(\Doctrine\DBAL\Connection::class);
        self::assertSame('A', $connection->fetchOne('SELECT credit FROM kp_cms_media WHERE id = ?', [$media['id']]));
    }

    public function testCms25BulkDeleteRemovesUnusedMediaAndKeepsThoseInUse(): void
    {
        $first = $this->upload($this->jpegWithExif(1000, 600), 'un.jpg');
        $second = $this->upload($this->jpegWithExif(100, 100), 'deux.jpg');
        $stored = $this->root . '/' . substr((string) parse_url($first['url'], PHP_URL_PATH), strlen('/media/content/'));

        $result = $this->requestAs('TADMIN', 'DELETE', '/admin/cms/media/bulk', ['ids' => [$first['id'], 9501, $second['id']]]);

        self::assertSame(['deleted' => 2, 'in_use' => [9501]], $result);
        $connection = static::getContainer()->get(\Doctrine\DBAL\Connection::class);
        self::assertSame([9501], array_map('intval', $connection->fetchFirstColumn('SELECT id FROM kp_cms_media WHERE id IN (?, ?, 9501)', [$first['id'], $second['id']])));
        self::assertFileDoesNotExist($stored, 'fichier supprimé');
        self::assertFileDoesNotExist(str_replace('.jpg', '-320.webp', $stored), 'variantes supprimées');
    }

    public function testCms25BulkDeleteIsReservedToContentAdministratorsAndRejectsInvalidSelections(): void
    {
        $media = $this->upload($this->jpegWithExif(100, 100), 'un.jpg');

        $this->requestAs('TEDIT', 'DELETE', '/admin/cms/media/bulk', ['ids' => [$media['id']]], 403);
        self::assertSame(['ids' => 'required'], $this->requestAs('TADMIN', 'DELETE', '/admin/cms/media/bulk', ['ids' => []], 400)['errors']);
        self::assertSame(['ids' => 'invalid'], $this->requestAs('TADMIN', 'DELETE', '/admin/cms/media/bulk', ['ids' => [$media['id'], 999999]], 400)['errors']);
        self::assertSame(['ids' => 'invalid'], $this->requestAs('TADMIN', 'DELETE', '/admin/cms/media/bulk', ['ids' => range(1, 201)], 400)['errors']);

        $connection = static::getContainer()->get(\Doctrine\DBAL\Connection::class);
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM kp_cms_media WHERE id = ?', [$media['id']]), 'rien supprimé en cas d\'erreur');
    }

    public function testCms36BulkUploadOfSeveralAlbumsIsNotThrottled(): void
    {
        $jpeg = $this->jpegWithExif(10, 10);
        for ($i = 1; $i <= 61; ++$i) {
            $this->upload($jpeg, sprintf('photo-%d.jpg', $i));
        }
        self::assertTrue(true, 'le 61e envoi de l\'heure est accepté');
    }

    public function testCms27KeywordsAreStoredAtUploadAndReplacedOnUpdate(): void
    {
        $media = $this->upload($this->jpegWithExif(100, 100), 'equipe.jpg', ['alt_fr' => 'Équipe', 'keywords' => ['Jeunes', ' Situation  de jeu ', 'jeunes']]);
        self::assertSame(['jeunes', 'situation de jeu'], $media['keywords']);

        $updated = $this->requestAs('TEDIT', 'PUT', '/admin/cms/media/' . $media['id'], ['alt_fr' => 'Équipe', 'keywords' => ['Arbitres']]);
        self::assertSame(['arbitres'], $updated['keywords'], 'la liste remplace la précédente');

        $listed = $this->requestAs('TEDIT', 'GET', '/admin/cms/media?q=equipe');
        self::assertSame([['arbitres']], array_column($listed['items'], 'keywords'), 'la liste renvoie aussi les mots clés');

        self::assertSame(['keywords' => 'too_long'], $this->requestAs('TEDIT', 'PUT', '/admin/cms/media/' . $media['id'], ['keywords' => [str_repeat('x', 51)]], 400)['errors']);
    }

    public function testCms27BulkAddsAndRemovesKeywords(): void
    {
        $first = $this->upload($this->jpegWithExif(100, 100), 'un.jpg', ['keywords' => ['national', 'jeunes']]);
        $second = $this->upload($this->jpegWithExif(100, 100), 'deux.jpg', ['keywords' => ['régional']]);

        $result = $this->requestAs('TEDIT', 'PUT', '/admin/cms/media/bulk', ['ids' => [$first['id'], $second['id']], 'keywords_add' => ['Arbitres'], 'keywords_remove' => ['jeunes', 'régional']]);

        self::assertSame(['updated' => 2], $result);
        $items = $this->requestAs('TEDIT', 'GET', '/admin/cms/media?keyword=arbitres')['items'];
        self::assertSame([['arbitres'], ['arbitres', 'national']], array_column($items, 'keywords'), 'les autres mots clés sont gardés');
    }

    public function testCms27KeywordListMergesUsedAndSuggestedKeywords(): void
    {
        $this->upload($this->jpegWithExif(100, 100), 'un.jpg', ['keywords' => ['jeunes', 'kayak-polo']]);
        $this->upload($this->jpegWithExif(100, 100), 'deux.jpg', ['keywords' => ['jeunes']]);

        $keywords = array_column($this->requestAs('TEDIT', 'GET', '/admin/cms/media/keywords'), 'count', 'keyword');

        self::assertSame(2, $keywords['jeunes']);
        self::assertSame(1, $keywords['kayak-polo']);
        self::assertSame(0, $keywords['table de marque'], 'liste de départ');
        self::assertSame('jeunes', array_key_first($keywords), 'du plus utilisé au moins utilisé');
    }

    public function testCms27DeletingAMediaDeletesItsKeywords(): void
    {
        $media = $this->upload($this->jpegWithExif(100, 100), 'un.jpg', ['keywords' => ['éphémère']]);

        $this->requestAs('TADMIN', 'DELETE', '/admin/cms/media/' . $media['id']);

        $connection = static::getContainer()->get(\Doctrine\DBAL\Connection::class);
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM kp_cms_media_keyword WHERE media_id = ?', [$media['id']]));
    }

    public function testCms28SearchMatchesEveryWordInNameAlternativeTextAlbumOrKeyword(): void
    {
        $album = $this->requestAs('TEDIT', 'POST', '/admin/cms/albums', ['title_fr' => 'Coupe d\'Europe', 'slug' => 'coupe-europe-test-28'], 201)['id'];
        $byName = $this->upload($this->jpegWithExif(100, 100), 'Finale-Été.jpg');
        $byAlt = $this->upload($this->jpegWithExif(100, 100), 'a.jpg', ['alt_fr' => 'Gardien plongeant']);
        $byAlbum = $this->upload($this->jpegWithExif(100, 100), 'b.jpg', ['album_id' => (string) $album]);
        $byKeyword = $this->upload($this->jpegWithExif(100, 100), 'c.jpg', ['keywords' => ['Table de marque']]);

        $ids = fn (string $query): array => array_column($this->requestAs('TEDIT', 'GET', '/admin/cms/media?' . $query)['items'], 'id');

        self::assertSame([$byName['id']], $ids('q=finale+ete'), 'nom du fichier, accents ignorés');
        self::assertSame([$byAlt['id']], $ids('q=GARDIEN'), 'texte alternatif, majuscules ignorées');
        self::assertSame([$byAlbum['id']], $ids('q=europe'), 'titre de l\'album');
        self::assertSame([$byKeyword['id']], $ids('q=marque'), 'mot clé');
        self::assertSame([], $ids('q=gardien+europe'), 'chaque mot doit être trouvé');
        self::assertSame([$byKeyword['id']], $ids('keyword=table+de+marque&type=image'), 'filtre exact sur un mot clé');
        self::assertSame([], $ids('q=marque&type=document'), 'combiné au type');
        self::assertSame([$byAlbum['id']], $ids('q=b&album=' . $album), 'combiné à l\'album');
    }

    public function testCms30OfficeDocumentsAreAcceptedWithTheirExtension(): void
    {
        $xlsx = $this->upload($this->zip(['[Content_Types].xml' => '<Types/>', '_rels/.rels' => '<x/>', 'xl/workbook.xml' => '<x/>']), 'Classement 2026.XLSX');
        self::assertMatchesRegularExpression('~/classement-2026\.xlsx\?v=~', $xlsx['url']);
        self::assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $xlsx['mime']);

        $ods = $this->upload($this->zip(['mimetype' => 'application/vnd.oasis.opendocument.spreadsheet', 'content.xml' => '<x/>']), 'tableau.ods');
        self::assertSame('application/vnd.oasis.opendocument.spreadsheet', $ods['mime']);

        $xls = $this->upload($this->temporaryFile("\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . str_repeat("\0", 504)), 'ancien.xls');
        self::assertMatchesRegularExpression('~/ancien\.xls\?v=~', $xls['url'], 'fichier Office ancien reconnu par son extension');
        self::assertSame('application/vnd.ms-excel', $xls['mime']);

        $csv = $this->upload($this->temporaryFile("nom;club\nDupont;Acigné\n"), 'inscrits.csv');
        self::assertSame('text/csv', $csv['mime']);

        $this->upload($this->zip(['a.txt' => 'archive']), 'archive.zip', expectedStatus: 400);
        self::assertSame(['file' => 'type'], $this->upload($this->temporaryFile('texte'), 'notes.txt', expectedStatus: 400)['errors'], 'texte brut hors CSV');
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<mixed>
     */
    private function upload(string $path, string $name, array $fields = [], string $uri = '/admin/cms/media', int $expectedStatus = 201): array
    {
        $this->client->request('POST', $uri, $fields, ['file' => new UploadedFile($path, $name, null, null, true)], [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenFor('TEDIT'),
        ]);
        $response = $this->client->getResponse();
        self::assertSame($expectedStatus, $response->getStatusCode(), (string) $response->getContent());

        return json_decode((string) $response->getContent(), true);
    }

    /** JPEG dont le segment APP1 contient de faux EXIF, comme une photo de téléphone. */
    private function jpegWithExif(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, (int) imagecolorallocate($image, 30, 120, 200));
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        $exif = "Exif\0\0SECRET-GPS-48.85N-2.35E";
        $segment = "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif;

        return $this->temporaryFile(substr($jpeg, 0, 2) . $segment . substr($jpeg, 2));
    }

    private function png(): string
    {
        $image = imagecreatetruecolor(10, 10);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /** @param array<string, string> $entries archive ZIP (les entrées `mimetype` ne sont pas compressées, comme OpenDocument) */
    private function zip(array $entries): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'kpi-upload-');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
            if ($name === 'mimetype') {
                $zip->setCompressionName($name, \ZipArchive::CM_STORE);
            }
        }
        $zip->close();

        return $path;
    }

    private function temporaryFile(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'kpi-upload-');
        file_put_contents($path, $content);

        return $path;
    }
}
