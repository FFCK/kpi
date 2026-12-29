<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;

/**
 * Albums de la médiathèque : publication (ADM-CMS-36 à 39, PAGE_CMS.md § 4 bis) et galerie publique (PHO-01, PHO-02,
 * PHO-07, PHO-08, PAGE_PHOTOS.md).
 */
final class CmsAlbumsTest extends ApiTestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->beginWrites();
    }

    public function testAdmCms36AlbumsAreListedPrivateWithTheirElementsByType(): void
    {
        $id = $this->album('comptes-test', [9501, 9502]);

        $album = $this->adminAlbum($id);
        self::assertSame(
            [1, 1, 2, false, false],
            [$album['image_count'], $album['document_count'], $album['media_count'], $album['is_public'], $album['in_photo_of_day']],
        );
    }

    public function testAdmCms37RenamingKeepsTheAddressAndTheCover(): void
    {
        $id = $this->album('adresse-test', [9501]);
        $this->requestAs('TEDIT', 'PUT', "/admin/cms/albums/$id", ['title_fr' => 'Adresse', 'cover_media_id' => 9501]);

        $this->requestAs('TEDIT', 'PUT', "/admin/cms/albums/$id", ['title_fr' => 'Nouveau nom', 'title_en' => 'New name']);

        $album = $this->adminAlbum($id);
        self::assertSame(['adresse-test', 'Nouveau nom', 'New name', 9501], [$album['slug'], $album['title_fr'], $album['title_en'], $album['cover_media_id']]);
        self::assertSame(['title_fr' => 'required'], $this->requestAs('TEDIT', 'PUT', "/admin/cms/albums/$id", ['title_fr' => ' '], 400)['errors']);
    }

    public function testAdmCms38AnEditorPublishesButOnlyProfiles1And2ChooseThePhotoOfTheDay(): void
    {
        $id = $this->album('publication-test', [9501]);

        $this->requestAs('TEDIT', 'PUT', "/admin/cms/albums/$id/publication", ['is_public' => true]);
        self::assertTrue($this->adminAlbum($id)['is_public']);
        $this->requestAs('TEDIT', 'PUT', "/admin/cms/albums/$id/publication", ['in_photo_of_day' => true], 403);

        $this->requestAs('TADMIN', 'PUT', "/admin/cms/albums/$id/publication", ['in_photo_of_day' => true]);
        self::assertTrue($this->adminAlbum($id)['in_photo_of_day']);

        // Making it private removes it from the photo of the day.
        $this->requestAs('TEDIT', 'PUT', "/admin/cms/albums/$id/publication", ['is_public' => false]);
        $album = $this->adminAlbum($id);
        self::assertSame([false, false], [$album['is_public'], $album['in_photo_of_day']]);
    }

    public function testAdmCms38APrivateAlbumCannotBeInThePhotoOfTheDay(): void
    {
        $id = $this->album('prive-test', [9501]);

        $errors = $this->requestAs('TADMIN', 'PUT', "/admin/cms/albums/$id/publication", ['in_photo_of_day' => true], 400);

        self::assertSame(['in_photo_of_day' => 'not_public'], $errors['errors']);
        $this->requestAs('TADMIN', 'PUT', '/admin/cms/albums/999999/publication', ['is_public' => true], 404);
    }

    public function testPho01OnlyPublicAlbumsWithImagesAreListed(): void
    {
        $this->publish($this->album('galerie-test', [9501, 9502], 'Galerie', 'Gallery'));
        $this->publish($this->album('documents-test', [], 'Documents'));
        $this->album('cachee-test', [], 'Cachée');

        self::assertSame(['galerie-test'], array_column($this->getJson('/albums'), 'slug'));
        $album = $this->getJson('/albums?lang=en')[0];
        self::assertSame(['Gallery', 1], [$album['title'], $album['count']]);
        self::assertStringContainsString('2999/01/finale.jpg', $album['cover']['url']);
    }

    public function testPho02APublicAlbumExposesItsImagesOnlyAndAPrivateOneIsNotFound(): void
    {
        $id = $this->album('galerie-test', [9501, 9502]);
        $this->getJson('/albums/galerie-test', 404);

        $this->publish($id);

        $album = $this->getJson('/albums/galerie-test');
        self::assertSame([9501], array_column($album['media'], 'id'));
        self::assertSame('CNA', $album['media'][0]['credit']);
        $this->getJson('/albums/inconnu', 404);
    }

    public function testPho07ThePhotoOfTheDayNamesItsAlbumAndComesFromPublicAlbumsOnly(): void
    {
        $id = $this->album('jour-test', [9501]);
        $this->connection->executeStatement("UPDATE kp_cms_home_block SET enabled = 1 WHERE kind = 'photo_of_day'");
        $this->connection->update('kp_cms_album', ['in_photo_of_day' => 1], ['id' => $id]);
        self::assertNull($this->photoOfDay(), 'un album privé n\'est jamais tiré');

        $this->publish($id);

        $block = $this->photoOfDay();
        self::assertSame([9501, 'jour-test'], [$block['photo_id'] ?? null, $block['album_slug'] ?? null]);
    }

    public function testPho08AndAdmCms39TheGalleryMenuEntryIsShownOnlyWithAPublicAlbum(): void
    {
        $menu = $this->requestAs('TSUPER', 'PUT', '/admin/cms/menu', ['items' => [
            ['label_fr' => 'Photos', 'label_en' => 'Pictures', 'target_kind' => 'photos', 'target_ref' => 'ignoré'],
        ]]);
        self::assertSame(['photos', ''], [$menu[0]['target_kind'], $menu[0]['target_ref']]);
        self::assertSame([], $this->getJson('/menu'));

        $this->publish($this->album('menu-test', [9501]));

        self::assertSame([['label' => 'Photos', 'path' => '/photos', 'external' => false, 'children' => []]], $this->getJson('/menu'));
    }

    public function testAPageCannotTakeTheAddressOfTheGallery(): void
    {
        $errors = $this->requestAs('TEDIT', 'POST', '/admin/cms/pages', ['title_fr' => 'Photos', 'slug' => 'photos'], 400);

        self::assertArrayHasKey('slug', $errors['errors']);
    }

    /** @param list<int> $mediaIds */
    private function album(string $slug, array $mediaIds, string $titleFr = 'Album', string $titleEn = ''): int
    {
        $id = $this->requestAs('TEDIT', 'POST', '/admin/cms/albums', ['slug' => $slug, 'title_fr' => $titleFr, 'title_en' => $titleEn], 201)['id'];
        foreach ($mediaIds as $mediaId) {
            $this->connection->update('kp_cms_media', ['album_id' => $id], ['id' => $mediaId]);
        }

        return $id;
    }

    private function publish(int $id): void
    {
        $this->requestAs('TEDIT', 'PUT', "/admin/cms/albums/$id/publication", ['is_public' => true]);
    }

    /** @return array<string, mixed> album tel qu'app4 le liste */
    private function adminAlbum(int $id): array
    {
        return array_column($this->requestAs('TEDIT', 'GET', '/admin/cms/albums'), null, 'id')[$id];
    }

    /** @return array<string, mixed>|null */
    private function photoOfDay(): ?array
    {
        return array_column($this->getJson('/home'), null, 'kind')['photo_of_day'] ?? null;
    }
}
