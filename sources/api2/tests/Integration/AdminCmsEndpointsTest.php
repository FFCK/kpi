<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;

/**
 * Administration du contenu éditorial (FEATURE_CMS.md § 4–5.2, PAGE_CMS.md) : droits, validation, filtrage du HTML,
 * journal. Comptes des fixtures : TADMIN (profil 2), TEDIT (profil 8 + Rédacteur), TVIEW (profil 8).
 */
final class AdminCmsEndpointsTest extends ApiTestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->beginWrites();
    }

    public function testCms03WritesNeedTheEditorCapabilityOrProfile2(): void
    {
        $this->requestAs('TVIEW', 'GET', '/admin/cms/articles', expectedStatus: 403);
        $this->requestAs('TVIEW', 'POST', '/admin/cms/articles', ['title_fr' => 'X'], 403);
        self::assertSame(5, $this->requestAs('TEDIT', 'GET', '/admin/cms/articles')['total']);
        self::assertSame(5, $this->requestAs('TADMIN', 'GET', '/admin/cms/articles')['total']);
    }

    /** Lien d'un article (PAGE_CMS.md § 2.2) : la cible se cherche par son nom, pas seulement par son code. */
    public function testCms06LinkTargetsAreSearchedByNameOrCodeForEachKind(): void
    {
        $search = fn (string $kind, string $q): array => $this->requestAs('TEDIT', 'GET', '/admin/cms/link-targets?kind=' . $kind . '&q=' . rawurlencode($q));

        self::assertSame([['ref' => 'C001', 'label' => 'Club Alpha Lacville', 'detail' => 'C001']], $search('club', 'alpha'));
        self::assertSame('C002', $search('club', 'C002')[0]['ref']);
        self::assertSame(['2999/RCH'], array_column($search('competition', 'Championnat Résultats'), 'ref'));
        self::assertContains('2999/RCH', array_column($search('competition', 'RCH'), 'ref'));
        self::assertContains('2999/RCH', array_column($search('competition', '2999/RCH'), 'ref'));
        self::assertSame('77', $search('event', 'Tournoi Résultats')[0]['ref']);
        self::assertSame('77', $search('event', '77')[0]['ref']);
        self::assertSame([], $search('club', 'a'), 'moins de 2 caractères : rien');
        $this->requestAs('TEDIT', 'GET', '/admin/cms/link-targets?kind=page&q=alpha', expectedStatus: 400);
        $this->requestAs('TVIEW', 'GET', '/admin/cms/link-targets?kind=club&q=alpha', expectedStatus: 403);
    }

    public function testAdmCms01MenuHomeAndRedirectsAreForProfile1Only(): void
    {
        foreach (['/admin/cms/menu', '/admin/cms/home-blocks', '/admin/cms/redirects'] as $uri) {
            $this->requestAs('TEDIT', 'GET', $uri, expectedStatus: 403);
            $this->requestAs('TADMIN', 'GET', $uri, expectedStatus: 403);
            $this->requestAs('TSUPER', 'GET', $uri);
        }
        $this->requestAs('TADMIN', 'PUT', '/admin/cms/menu', ['items' => []], 403);
        $this->requestAs('TADMIN', 'POST', '/admin/cms/redirects', ['from_path' => '/a', 'to_path' => '/news'], 403);
    }

    public function testAdmCms01EditorsAndDeletionAreForProfiles1And2(): void
    {
        $this->requestAs('TEDIT', 'GET', '/admin/cms/editors', expectedStatus: 403);
        $this->requestAs('TADMIN', 'GET', '/admin/cms/editors');
        $this->requestAs('TEDIT', 'DELETE', '/admin/cms/articles/9603', expectedStatus: 403);
        $this->requestAs('TADMIN', 'DELETE', '/admin/cms/articles/9603');
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM kp_cms_article WHERE id = 9603'));
    }

    public function testCms03ArticleCreationIsSanitisedAndJournalised(): void
    {
        $article = $this->requestAs('TEDIT', 'POST', '/admin/cms/articles', [
            'title_fr' => 'Sélection des Équipes de France',
            'body_fr' => '<p onclick="x()">Texte</p><script>alert(1)</script>',
            'categories' => [1],
            'links' => [['kind' => 'competition', 'ref' => '2999/RCH']],
            'status' => 'published',
        ], 201);

        self::assertSame('selection-des-equipes-de-france', $article['slug'], 'slug généré depuis le titre');
        self::assertSame('<p>Texte</p>', $article['body_fr'], 'HTML filtré à l\'écriture (CMS-02)');
        self::assertSame('La CNA Kayak-Polo', $article['signature'], 'signature par défaut');
        self::assertNotNull($article['published_at'], 'publication immédiate');
        self::assertSame([['kind' => 'competition', 'ref' => '2999/RCH']], $article['links']);
        self::assertSame('Création article', $this->connection->fetchOne("SELECT Actions FROM kp_journal WHERE Users = 'TEDIT' ORDER BY Id DESC"));
        self::assertSame('Sélection des Équipes de France', $this->getJson('/news/selection-des-equipes-de-france')['title']);
    }

    public function testAdmCms02PublishingNeedsATitleAValidSlugAndACategory(): void
    {
        $errors = $this->requestAs('TEDIT', 'POST', '/admin/cms/articles', ['title_fr' => '', 'slug' => 'Pas Valide', 'status' => 'published'], 400);
        self::assertSame('validation_failed', $errors['error']);
        self::assertSame(['title_fr' => 'required', 'slug' => 'invalid', 'categories' => 'required'], $errors['errors']);

        $taken = $this->requestAs('TEDIT', 'POST', '/admin/cms/articles', ['title_fr' => 'X', 'slug' => 'finale-resultats'], 400);
        self::assertSame(['slug' => 'taken'], $taken['errors']);

        $draft = $this->requestAs('TEDIT', 'POST', '/admin/cms/articles', ['title_fr' => 'Brouillon sans catégorie'], 201);
        self::assertSame('draft', $draft['status'], 'un brouillon peut n\'avoir aucune catégorie');
    }

    public function testCms01ScheduledArticleIsListedAsScheduled(): void
    {
        $statuses = array_column($this->requestAs('TEDIT', 'GET', '/admin/cms/articles')['items'], 'status', 'slug');

        self::assertSame('scheduled', $statuses['programme']);
        self::assertSame('published', $statuses['finale-resultats']);
        self::assertSame(['programme'], array_column($this->requestAs('TEDIT', 'GET', '/admin/cms/articles?status=scheduled')['items'], 'slug'));
    }

    public function testCms06ReservedOrTakenPageSlugsAreRefused(): void
    {
        self::assertSame(['slug' => 'reserved'], $this->requestAs('TEDIT', 'POST', '/admin/cms/pages', ['title_fr' => 'Calendrier', 'slug' => 'calendar'], 400)['errors']);
        self::assertSame(['slug' => 'taken'], $this->requestAs('TEDIT', 'POST', '/admin/cms/pages', ['title_fr' => 'Arbitrage'], 400)['errors']);
        self::assertSame(['parent_id' => 'invalid'], $this->requestAs('TEDIT', 'PUT', '/admin/cms/pages/9701', ['title_fr' => 'Le kayak-polo', 'slug' => 'le-kayak-polo', 'parent_id' => 9702], 400)['errors'], 'cycle refusé');

        $page = $this->requestAs('TEDIT', 'POST', '/admin/cms/pages', ['title_fr' => 'Règlements', 'parent_id' => 9701, 'status' => 'published'], 201);
        self::assertSame('/le-kayak-polo/reglements', $page['path']);
    }

    public function testCms12PreviewTokenIsIssuedToEditors(): void
    {
        $token = $this->requestAs('TEDIT', 'GET', '/admin/cms/articles/9603/preview-token')['token'];

        self::assertTrue($this->getJson('/news/brouillon?preview=' . $token)['preview']);
    }

    public function testCnt04MenuIsReplacedAndValidated(): void
    {
        $errors = $this->requestAs('TSUPER', 'PUT', '/admin/cms/menu', ['items' => [['label_fr' => '', 'target_kind' => 'page', 'target_ref' => '999999']]], 400);
        self::assertSame(['items.0.label_fr' => 'required', 'items.0.target_ref' => 'invalid'], $errors['errors']);

        $menu = $this->requestAs('TSUPER', 'PUT', '/admin/cms/menu', ['items' => [
            ['label_fr' => 'Découvrir', 'label_en' => 'Discover', 'target_kind' => 'page', 'target_ref' => '9701', 'children' => [
                ['label_fr' => 'Arbitrage', 'target_kind' => 'page', 'target_ref' => '9702'],
            ]],
        ]]);
        self::assertSame('Arbitrage', $menu[0]['children'][0]['label_fr']);
        self::assertSame([['label' => 'Découvrir', 'path' => '/le-kayak-polo', 'external' => false, 'children' => [
            ['label' => 'Arbitrage', 'path' => '/le-kayak-polo/arbitrage', 'external' => false, 'children' => []],
        ]]], $this->getJson('/menu'));
    }

    public function testCnt04GroupEntryIsALabelWithoutDestinationThatNeedsSubEntries(): void
    {
        $this->requestAs('TSUPER', 'PUT', '/admin/cms/menu', ['items' => [
            ['label_fr' => 'Ressources', 'target_kind' => 'group', 'target_ref' => 'ignoré', 'children' => [
                ['label_fr' => 'Arbitrage', 'target_kind' => 'page', 'target_ref' => '9702'],
            ]],
            ['label_fr' => 'Vide', 'target_kind' => 'group'],
        ]]);
        self::assertSame([['label' => 'Ressources', 'path' => '', 'external' => false, 'children' => [
            ['label' => 'Arbitrage', 'path' => '/le-kayak-polo/arbitrage', 'external' => false, 'children' => []],
        ]]], $this->getJson('/menu'), 'un groupe sans sous-entrée publique n\'est pas publié');
    }

    public function testAdmCms15UnpublishedEntryHidesItsWholeSubMenu(): void
    {
        $items = ['items' => [
            ['label_fr' => 'Caché', 'target_kind' => 'group', 'published' => false, 'children' => [
                ['label_fr' => 'Arbitrage', 'target_kind' => 'page', 'target_ref' => '9702'],
            ]],
            ['label_fr' => 'Visible', 'target_kind' => 'url', 'target_ref' => 'https://www.ffck.org', 'children' => [
                ['label_fr' => 'Arbitrage', 'target_kind' => 'page', 'target_ref' => '9702', 'published' => false],
            ]],
        ]];
        $saved = $this->requestAs('TSUPER', 'PUT', '/admin/cms/menu', $items);
        self::assertFalse($saved[0]['published']);
        self::assertTrue($saved[1]['published'], 'publiée par défaut');
        self::assertSame([['label' => 'Visible', 'path' => 'https://www.ffck.org', 'external' => true, 'children' => []]], $this->getJson('/menu'));
    }

    public function testCms14MediaOfArticlesAndPagesJoinTheirAlbum(): void
    {
        $connection = $this->beginWrites();
        $this->requestAs('TEDIT', 'POST', '/admin/cms/articles', [
            'title_fr' => 'Avec photo', 'cover_media_id' => 9501, 'body_fr' => '<p>Voir</p>',
        ], 201);
        $this->requestAs('TEDIT', 'POST', '/admin/cms/pages', [
            'title_fr' => 'Documents', 'body_fr' => '<p><a href="/media/content/2999/01/reglement.pdf?v=1">Règlement</a></p>',
        ], 201);

        $albums = $connection->fetchAllKeyValue('SELECT m.id, a.slug FROM kp_cms_media m LEFT JOIN kp_cms_album a ON (a.id = m.album_id) WHERE m.id IN (9501, 9502)');
        self::assertSame([9501 => 'articles', 9502 => 'pages'], $albums, 'image de une → Articles, document du corps → Pages');

        // A media already in an album stays there.
        $this->requestAs('TEDIT', 'POST', '/admin/cms/pages', ['title_fr' => 'Autre', 'body_fr' => '<p><img src="/media/content/2999/01/finale.jpg" alt="x"></p>'], 201);
        self::assertSame('articles', $connection->fetchOne('SELECT a.slug FROM kp_cms_media m JOIN kp_cms_album a ON (a.id = m.album_id) WHERE m.id = 9501'));
    }

    public function testCnt04MenuHasAtMostThreeLevels(): void
    {
        $level3 = ['label_fr' => 'FFCK', 'target_kind' => 'url', 'target_ref' => 'https://www.ffck.org'];
        $tree = ['items' => [
            ['label_fr' => 'Découvrir', 'target_kind' => 'page', 'target_ref' => '9701', 'children' => [
                ['label_fr' => 'Arbitrage', 'target_kind' => 'page', 'target_ref' => '9702', 'children' => [$level3]],
            ]],
        ]];
        $menu = $this->requestAs('TSUPER', 'PUT', '/admin/cms/menu', $tree);
        self::assertSame('FFCK', $menu[0]['children'][0]['children'][0]['label_fr']);
        self::assertSame(
            [['label' => 'FFCK', 'path' => 'https://www.ffck.org', 'external' => true, 'children' => []]],
            $this->getJson('/menu')[0]['children'][0]['children'],
        );

        $tree['items'][0]['children'][0]['children'][0]['children'] = [$level3];
        $errors = $this->requestAs('TSUPER', 'PUT', '/admin/cms/menu', $tree, 400);
        self::assertSame(['items.0.children.0.children.0.children' => 'too_deep'], $errors['errors']);
    }

    public function testCnt06AlertIsShownBetweenItsDates(): void
    {
        $blocks = $this->requestAs('TSUPER', 'GET', '/admin/cms/home-blocks');
        $alert = array_values(array_filter($blocks, static fn (array $block): bool => $block['kind'] === 'alert'))[0];
        $this->requestAs('TSUPER', 'PUT', '/admin/cms/home-blocks', ['blocks' => [
            ['id' => $alert['id'], 'enabled' => true, 'config' => ['level' => 'important', 'text_fr' => 'Bassin fermé', 'from' => '2000-01-01', 'to' => '9999-12-31']],
        ]]);
        self::assertSame(['kind' => 'alert', 'level' => 'important', 'text' => 'Bassin fermé'], $this->getJson('/home')[0]);

        $this->requestAs('TSUPER', 'PUT', '/admin/cms/home-blocks', ['blocks' => [
            ['id' => $alert['id'], 'enabled' => true, 'config' => ['level' => 'info', 'text_fr' => 'Passée', 'from' => '2000-01-01', 'to' => '2000-01-02']],
        ]]);
        self::assertNotContains('alert', array_column($this->getJson('/home'), 'kind'));
    }

    public function testAdmCms05EditorCapabilityIsGrantedByProfiles1And2(): void
    {
        $this->requestAs('TADMIN', 'PUT', '/admin/cms/editors/TVIEW', ['editor' => true]);
        self::assertSame(['TVIEW', 'TEDIT'], array_column($this->requestAs('TADMIN', 'GET', '/admin/cms/editors'), 'code'), 'par nom');
        $this->requestAs('TVIEW', 'GET', '/admin/cms/articles');
        self::assertSame(['editor'], $this->requestAs('TVIEW', 'GET', '/auth/me')['user']['capabilities']);

        $this->requestAs('TADMIN', 'PUT', '/admin/cms/editors/TVIEW', ['editor' => false]);
        $this->requestAs('TVIEW', 'GET', '/admin/cms/articles', expectedStatus: 403);
        $this->requestAs('TEDIT', 'PUT', '/admin/cms/editors/TVIEW', ['editor' => true], 403);
    }

    public function testRedirectsAreManaged(): void
    {
        self::assertSame(['from_path' => 'invalid', 'to_path' => 'invalid'], $this->requestAs('TSUPER', 'POST', '/admin/cms/redirects', ['from_path' => 'x', 'to_path' => ''], 400)['errors']);
        $id = $this->requestAs('TSUPER', 'POST', '/admin/cms/redirects', ['from_path' => '/?p=123', 'to_path' => '/news'], 201)['id'];
        self::assertSame(['to' => '/news', 'code' => 301], $this->getJson('/redirect?path=' . urlencode('/?p=123')));
        $this->requestAs('TSUPER', 'DELETE', '/admin/cms/redirects/' . $id);
    }

    public function testAdmCms33CategoriesAreManagedByProfile1Only(): void
    {
        foreach (['TADMIN', 'TEDIT'] as $user) {
            $this->requestAs($user, 'GET', '/admin/cms/categories/manage', expectedStatus: 403);
            $this->requestAs($user, 'POST', '/admin/cms/categories', ['label_fr' => 'X'], 403);
        }
        $categories = $this->requestAs('TSUPER', 'GET', '/admin/cms/categories/manage');
        self::assertSame([1 => 1, 2 => 2, 3 => 0, 4 => 1], array_column($categories, 'articles', 'id'), 'nombre d\'articles par catégorie');
    }

    public function testAdmCms33CategoryIsCreatedWithASlugFromItsFrenchLabelAndAppendedLast(): void
    {
        self::assertSame(['label_fr' => 'required'], $this->requestAs('TSUPER', 'POST', '/admin/cms/categories', ['label_fr' => ' '], 400)['errors']);
        self::assertSame(['slug' => 'taken'], $this->requestAs('TSUPER', 'POST', '/admin/cms/categories', ['label_fr' => 'Équipes de France'], 400)['errors']);
        self::assertSame(['slug' => 'invalid'], $this->requestAs('TSUPER', 'POST', '/admin/cms/categories', ['label_fr' => 'X', 'slug' => 'Pas Valide'], 400)['errors']);

        $id = $this->requestAs('TSUPER', 'POST', '/admin/cms/categories', ['label_fr' => 'Jeunes & Espoirs', 'label_en' => 'Youth'], 201)['id'];

        self::assertSame(5, $id);
        $last = $this->getJson('/news/categories');
        self::assertSame(['slug' => 'jeunes-espoirs', 'label' => 'Jeunes & Espoirs'], end($last));
        self::assertSame('Ajout catégorie', $this->connection->fetchOne("SELECT Actions FROM kp_journal WHERE Users = 'TSUPER' ORDER BY Id DESC"));
    }

    public function testAdmCms33CategoryLabelsChangeButNotItsSlug(): void
    {
        $this->requestAs('TSUPER', 'PUT', '/admin/cms/categories/4', ['label_fr' => 'Vie fédérale', 'label_en' => '', 'slug' => 'autre']);

        $category = $this->requestAs('TSUPER', 'GET', '/admin/cms/categories/manage')[3];
        self::assertSame(['id' => 4, 'slug' => 'reglements-vie-federale', 'label_fr' => 'Vie fédérale', 'label_en' => '', 'articles' => 1], $category);
        $this->requestAs('TSUPER', 'PUT', '/admin/cms/categories/99', ['label_fr' => 'X'], 404);
    }

    public function testAdmCms33CategoriesAreReorderedAsAWhole(): void
    {
        self::assertSame(['ids' => 'invalid'], $this->requestAs('TSUPER', 'PUT', '/admin/cms/categories/order', ['ids' => [4, 3, 2]], 400)['errors']);

        $this->requestAs('TSUPER', 'PUT', '/admin/cms/categories/order', ['ids' => [4, 3, 2, 1]]);

        self::assertSame(['reglements-vie-federale', 'competitions-regionales-open-internationales', 'competitions-nationales', 'equipes-de-france'], array_column($this->getJson('/news/categories'), 'slug'));
    }

    public function testAdmCms33OnlyAnUnusedCategoryIsDeleted(): void
    {
        self::assertSame('in_use', $this->requestAs('TSUPER', 'DELETE', '/admin/cms/categories/1', expectedStatus: 409)['error']);

        $this->requestAs('TSUPER', 'DELETE', '/admin/cms/categories/3');

        self::assertSame([1, 2, 4], array_column($this->requestAs('TSUPER', 'GET', '/admin/cms/categories/manage'), 'id'));
        $this->requestAs('TSUPER', 'DELETE', '/admin/cms/categories/3', expectedStatus: 404);
    }

    public function testAdmCms20PartnersExposeTheThumbnailOfTheirLogo(): void
    {
        $partners = $this->block('partners');
        $this->requestAs('TSUPER', 'PUT', '/admin/cms/home-blocks', ['blocks' => [
            ['id' => $partners['id'], 'enabled' => true, 'config' => ['partners' => [
                ['name' => 'Avec logo', 'url' => 'https://a.example', 'media_id' => 9501, 'logo' => 'ignoré'],
                ['name' => 'Sans logo', 'url' => '', 'media_id' => null],
            ]]],
        ]]);

        $saved = $this->block('partners')['config']['partners'];
        self::assertStringContainsString('2999/01/finale', (string) $saved[0]['logo']);
        self::assertSame(9501, $saved[0]['media_id']);
        self::assertNull($saved[1]['logo']);
        $stored = json_decode((string) $this->connection->fetchOne("SELECT config FROM kp_cms_home_block WHERE kind = 'partners'"), true);
        self::assertSame(['name', 'url', 'media_id'], array_keys($stored['partners'][0]), 'la vignette n\'est pas stockée');
    }

    public function testAdmCms21PhotoOfDayIsCreatedDisabledWithoutSettings(): void
    {
        $photo = $this->block('photo_of_day');
        self::assertFalse($photo['enabled']);
        self::assertSame([], (array) $photo['config']);

        $this->requestAs('TSUPER', 'PUT', '/admin/cms/home-blocks', ['blocks' => [
            ['id' => $photo['id'], 'enabled' => true, 'config' => ['albums' => [999999]]],
        ]]);
        self::assertSame([], (array) $this->block('photo_of_day')['config'], 'les albums se choisissent dans Éditorial › Albums');
    }

    public function testCnt10PhotoOfDayComesFromAnIncludedAlbumWithCaptionAndCredit(): void
    {
        $photos = $this->album('photos-test');
        $this->connection->update('kp_cms_media', ['album_id' => $photos], ['id' => 9501]);
        $this->includeInPhotoOfDay($photos);

        $home = $this->getJson('/home');
        $blocks = array_column($home, null, 'kind');
        self::assertArrayHasKey('photo_of_day', $blocks);
        self::assertStringContainsString('2999/01/finale.jpg', $blocks['photo_of_day']['photo']['url']);
        self::assertSame('La finale', $blocks['photo_of_day']['photo']['alt'], 'légende');
        self::assertSame('CNA', $blocks['photo_of_day']['photo']['credit']);
        self::assertSame('Photos test', $blocks['photo_of_day']['album']);
        self::assertSame($blocks['photo_of_day'], array_column($this->getJson('/home'), null, 'kind')['photo_of_day'], 'même photo toute la journée');
    }

    public function testCnt10NoPhotoOfDayWithoutAlbumOrWithoutImage(): void
    {
        $this->setPhotoOfDayEnabled(true);
        self::assertNotContains('photo_of_day', array_column($this->getJson('/home'), 'kind'), 'aucun album inclus');

        $documents = $this->album('documents-test');
        $this->connection->update('kp_cms_media', ['album_id' => $documents], ['id' => 9502]);
        $this->includeInPhotoOfDay($documents);
        self::assertNotContains('photo_of_day', array_column($this->getJson('/home'), 'kind'), 'un PDF n\'est jamais tiré');

        $this->connection->update('kp_cms_media', ['album_id' => $documents], ['id' => 9501]);
        $this->setPhotoOfDayEnabled(false);
        self::assertNotContains('photo_of_day', array_column($this->getJson('/home'), 'kind'), 'bloc désactivé');
    }

    /** @return array<string, mixed> bloc d'accueil tel que l'édite app4 */
    private function block(string $kind): array
    {
        $blocks = array_column($this->requestAs('TSUPER', 'GET', '/admin/cms/home-blocks'), null, 'kind');
        self::assertArrayHasKey($kind, $blocks);

        return $blocks[$kind];
    }

    private function album(string $slug): int
    {
        return $this->requestAs('TADMIN', 'POST', '/admin/cms/albums', ['slug' => $slug, 'title_fr' => ucfirst(str_replace('-', ' ', $slug)), 'title_en' => ''], 201)['id'];
    }

    private function includeInPhotoOfDay(int $album): void
    {
        $this->setPhotoOfDayEnabled(true);
        $this->requestAs('TADMIN', 'PUT', "/admin/cms/albums/$album/publication", ['is_public' => true, 'in_photo_of_day' => true]);
    }

    private function setPhotoOfDayEnabled(bool $enabled): void
    {
        $this->requestAs('TSUPER', 'PUT', '/admin/cms/home-blocks', ['blocks' => [
            ['id' => $this->block('photo_of_day')['id'], 'enabled' => $enabled, 'config' => []],
        ]]);
    }
}
