<?php

namespace App\Controller;

use App\Cms\App3CachePurger;
use App\Cms\MediaFilter;
use App\Cms\MediaLibrary;
use App\Cms\ValidationErrors;
use App\Http\UnicodeJsonResponse;
use App\PublicSite\FixedWindowThrottle;
use App\Security\EditorialVoter;
use Doctrine\DBAL\Connection;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Médiathèque et albums (PAGE_CMS.md § 4, CMS-04) ; envoi limité à 60 fichiers par heure et par compte. */
#[Route('/admin/cms')]
#[IsGranted(EditorialVoter::EDIT)]
#[OA\Tag(name: '40. App4 - Editorial')]
class AdminCmsMediaController extends AdminCmsBaseController
{
    /** Un album de reportage compte des centaines de photos : le plafond ne vise que les abus (ADM-CMS-36). */
    private const UPLOADS_PER_HOUR = 1000;
    private const HOUR = 3600;

    public function __construct(
        Connection $connection,
        App3CachePurger $purger,
        private readonly MediaLibrary $library,
        private readonly FixedWindowThrottle $throttle,
    ) {
        parent::__construct($connection, $purger);
    }

    /** Filtres : `type` (image, document), `album`, `keyword` (exact), `q` (chaque mot cherché, ADM-CMS-28). */
    #[Route('/media', name: 'admin_cms_media', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $type = $request->query->getString('type');
        $album = filter_var($request->query->get('album'), FILTER_VALIDATE_INT);
        $keyword = mb_strtolower(trim($request->query->getString('keyword')));
        $filter = new MediaFilter(
            in_array($type, [MediaFilter::IMAGE, MediaFilter::DOCUMENT], true) ? $type : null,
            is_int($album) ? $album : null,
            $keyword === '' ? null : $keyword,
            $request->query->getString('q'),
        );

        return $this->ok($this->library->list($filter, self::pageNumber($request)));
    }

    /** Mots clés proposés à la saisie, avec leur nombre de médias (ADM-CMS-27). */
    #[Route('/media/keywords', name: 'admin_cms_media_keywords', methods: ['GET'])]
    public function keywords(): JsonResponse
    {
        return $this->ok($this->library->keywords());
    }

    #[Route('/media', name: 'admin_cms_media_upload', methods: ['POST'])]
    public function upload(Request $request): JsonResponse
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return $this->validationFailed((new ValidationErrors())->add('file', 'required'));
        }
        $retryAfter = $this->throttle->hit('cms_upload.' . $this->userCode(), self::UPLOADS_PER_HOUR, self::HOUR);
        if ($retryAfter !== null) {
            return new UnicodeJsonResponse(['error' => 'too_many_requests'], Response::HTTP_TOO_MANY_REQUESTS, ['Retry-After' => (string) $retryAfter]);
        }
        try {
            $media = $this->library->upload($file, $request->request->all(), $this->userCode());
        } catch (ValidationErrors $errors) {
            return $this->validationFailed($errors);
        }
        $this->journal('Ajout média', $media['name']);

        return $this->ok($media, 201);
    }

    #[Route('/media/{id}', name: 'admin_cms_media_update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    public function update(int $id, Request $request): JsonResponse
    {
        try {
            $media = $this->library->updateMetadata($id, self::body($request));
        } catch (ValidationErrors $errors) {
            return $this->validationFailed($errors);
        }

        return $media === null ? $this->notFound() : $this->ok($media);
    }

    /**
     * Édition groupée (ADM-CMS-24, ADM-CMS-27) : `ids` + les seuls champs à changer (alt_fr, alt_en, credit, album_id),
     * `keywords_add`, `keywords_remove`.
     */
    #[Route('/media/bulk', name: 'admin_cms_media_bulk_update', methods: ['PUT'])]
    public function bulkUpdate(Request $request): JsonResponse
    {
        try {
            $updated = $this->library->bulkUpdate(self::body($request));
        } catch (ValidationErrors $errors) {
            return $this->validationFailed($errors);
        }
        if ($updated > 0) {
            $this->journal('Modification médias', sprintf('%d médias', $updated));
        }

        return $this->ok(['updated' => $updated]);
    }

    /** POST (pas PUT) : PHP ne lit les fichiers multipart que sur POST. */
    #[Route('/media/{id}/file', name: 'admin_cms_media_replace', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function replace(int $id, Request $request): JsonResponse
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return $this->validationFailed((new ValidationErrors())->add('file', 'required'));
        }
        try {
            $media = $this->library->replace($id, $file);
        } catch (ValidationErrors $errors) {
            return $this->validationFailed($errors);
        }
        if ($media === null) {
            return $this->notFound();
        }
        $this->journal('Remplacement média', $media['name']);
        $this->purge(['/', '/news']);

        return $this->ok($media);
    }

    #[Route('/media/{id}', name: 'admin_cms_media_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted(EditorialVoter::ADMIN)]
    public function delete(int $id): JsonResponse
    {
        try {
            $deleted = $this->library->delete($id);
        } catch (ValidationErrors $errors) {
            return new UnicodeJsonResponse(['error' => 'in_use', 'errors' => $errors->all()], Response::HTTP_CONFLICT);
        }
        if (!$deleted) {
            return $this->notFound();
        }
        $this->journal('Suppression média', sprintf('Média %d', $id));

        return $this->ok(['deleted' => true]);
    }

    /** Suppression groupée (ADM-CMS-25) : `ids` ; les médias utilisés sont gardés et listés dans `in_use`. */
    #[Route('/media/bulk', name: 'admin_cms_media_bulk_delete', methods: ['DELETE'])]
    #[IsGranted(EditorialVoter::ADMIN)]
    public function bulkDelete(Request $request): JsonResponse
    {
        try {
            $result = $this->library->bulkDelete(self::body($request));
        } catch (ValidationErrors $errors) {
            return $this->validationFailed($errors);
        }
        if ($result['deleted'] > 0) {
            $this->journal('Suppression médias', sprintf('%d médias', $result['deleted']));
        }

        return $this->ok($result);
    }

    #[Route('/albums', name: 'admin_cms_albums', methods: ['GET'])]
    public function albums(): JsonResponse
    {
        return $this->ok($this->library->albums());
    }

    #[Route('/albums', name: 'admin_cms_album_create', methods: ['POST'])]
    public function createAlbum(Request $request): JsonResponse
    {
        return $this->saveAlbum(null, $request);
    }

    #[Route('/albums/{id}', name: 'admin_cms_album_update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    public function updateAlbum(int $id, Request $request): JsonResponse
    {
        return $this->saveAlbum($id, $request);
    }

    /** Publication (ADM-CMS-38) : la photo du jour, choix de la page d'accueil, reste aux profils 1–2. */
    #[Route('/albums/{id}/publication', name: 'admin_cms_album_publication', methods: ['PUT'], requirements: ['id' => '\d+'])]
    public function publishAlbum(int $id, Request $request): JsonResponse
    {
        $input = self::body($request);
        if (array_key_exists('in_photo_of_day', $input)) {
            $this->denyAccessUnlessGranted(EditorialVoter::ADMIN);
        }
        try {
            $album = $this->library->setAlbumPublication($id, $input);
        } catch (ValidationErrors $errors) {
            return $this->validationFailed($errors);
        }
        if ($album === null) {
            return $this->notFound();
        }
        $this->journal('Publication album', sprintf('%s : public %d, photo du jour %d', $album['slug'], $album['is_public'], $album['in_photo_of_day']));
        $this->purgeGalleries();

        return $this->ok($album);
    }

    #[Route('/albums/{id}', name: 'admin_cms_album_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted(EditorialVoter::ADMIN)]
    public function deleteAlbum(int $id): JsonResponse
    {
        if (!$this->library->deleteAlbum($id)) {
            return $this->notFound();
        }
        $this->purgeGalleries();

        return $this->ok(['deleted' => true]);
    }

    private function saveAlbum(?int $id, Request $request): JsonResponse
    {
        try {
            $albumId = $this->library->saveAlbum($id, self::body($request));
        } catch (ValidationErrors $errors) {
            return $this->validationFailed($errors);
        }

        if ($id !== null) {
            $this->purgeGalleries();
        }

        return $this->ok(['id' => $albumId], $id === null ? 201 : 200);
    }

    /** Un album touche la galerie, l'accueil (photo du jour) et le menu, présent sur toutes les pages. */
    private function purgeGalleries(): void
    {
        $this->purge(['/*']);
    }
}
