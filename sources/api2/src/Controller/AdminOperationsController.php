<?php

namespace App\Controller;

use App\Exception\FileExistsException;
use App\Service\CompetitionCodeRenameService;
use App\Service\CompetitionLockService;
use App\Service\EventExportImportService;
use App\Service\ImageOperationsService;
use App\Service\NotificationService;
use App\Service\PceImportService;
use App\Service\PlayerMergeService;
use App\Service\SeasonOperationsService;
use App\Service\TeamDuplicateGrouper;
use App\Service\TeamOperationsService;
use App\Trait\AdminLoggableTrait;
use Doctrine\DBAL\Connection;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Admin Operations Controller
 *
 * Mostly system administration operations (Super Admin only), but also hosts a few
 * generic search/autocomplete endpoints reused by non-super-admin pages (team presence
 * sheets, RC assignment). Each method declares its own #[IsGranted(...)] explicitly —
 * there is intentionally NO class-level #[IsGranted] here.
 *
 * ⚠️ #[IsGranted] does NOT override between class and method: Symfony merges class-level
 * and method-level attributes (ControllerEvent::getAttributes()) and requires ALL of them
 * to pass. A class-level ROLE_SUPER_ADMIN guard plus a method-level ROLE_ADMIN override
 * would therefore still require ROLE_SUPER_ADMIN — the "override" would silently do
 * nothing. See DOC/developer/reference/PROFILE_ROLES.md.
 *
 * Migrated from GestionOperations.php
 */
#[Route('/admin/operations')]
#[OA\Tag(name: '24. App4 - Operations')]
class AdminOperationsController extends AbstractController
{
    use AdminLoggableTrait;

    public function __construct(
        private readonly Connection $connection,
        private readonly SeasonOperationsService $seasonService,
        private readonly ImageOperationsService $imageService,
        private readonly PlayerMergeService $playerService,
        private readonly TeamOperationsService $teamService,
        private readonly EventExportImportService $eventService,
        private readonly PceImportService $pceImportService,
        private readonly CompetitionLockService $competitionLockService,
        private readonly NotificationService $notificationService,
        private readonly CompetitionCodeRenameService $competitionCodeRenameService
    ) {
    }

    // ==================== SEASONS ====================

    /**
     * List all seasons
     */
    #[Route('/seasons', name: 'admin_operations_seasons_list', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function listSeasons(): JsonResponse
    {
        return $this->json($this->seasonService->listSeasons());
    }

    /**
     * Add a new season
     */
    #[Route('/seasons', name: 'admin_operations_seasons_add', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function addSeason(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $code = $data['code'] ?? '';
        $natDebut = $data['natDebut'] ?? null;
        $natFin = $data['natFin'] ?? null;
        $interDebut = $data['interDebut'] ?? null;
        $interFin = $data['interFin'] ?? null;

        if (empty($code)) {
            return $this->json(['message' => 'Season code is required'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $this->seasonService->addSeason($code, $natDebut, $natFin, $interDebut, $interFin);
            $this->logActionForEvent('Ajout Saison', null, $code);
            return $this->json(['message' => 'Season added successfully', 'code' => $code], Response::HTTP_CREATED);
        } catch (\Exception $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Update a season
     */
    #[Route('/seasons/{code}', name: 'admin_operations_seasons_update', methods: ['PUT'])]
    #[IsGranted('ROLE_ADMIN')]
    public function updateSeason(string $code, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $natDebut = $data['natDebut'] ?? null;
        $natFin = $data['natFin'] ?? null;
        $interDebut = $data['interDebut'] ?? null;
        $interFin = $data['interFin'] ?? null;

        try {
            $this->seasonService->updateSeason($code, $natDebut, $natFin, $interDebut, $interFin);
            $this->logActionForEvent('Modification Saison', null, $code);
            return $this->json(['message' => 'Season updated successfully', 'code' => $code]);
        } catch (\Exception $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Delete a season
     */
    #[Route('/seasons/{code}', name: 'admin_operations_seasons_delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_ADMIN')]
    public function deleteSeason(string $code): JsonResponse
    {
        try {
            $this->seasonService->deleteSeason($code);
            $this->logActionForEvent('Suppression Saison', null, $code);
            return $this->json(['message' => 'Season deleted successfully', 'code' => $code]);
        } catch (\Exception $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Preview season activation: returns the current active season and how many
     * of its competitions would be ended (Statut != 'END') if the caller chooses
     * to close the previous season when activating a new one.
     */
    #[Route('/seasons/{code}/activate-preview', name: 'admin_operations_seasons_activate_preview', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function activateSeasonPreview(string $code): JsonResponse
    {
        $previous = $this->seasonService->getActiveSeason();
        $sections = ($previous !== null && $previous !== $code)
            ? $this->seasonService->getNonEndedCompetitionsBySection($previous)
            : [];

        $count = array_sum(array_map(fn ($s) => count($s['competitions']), $sections));

        return $this->json([
            'previousSeason' => $previous,
            'nonEndedCount' => $count,
            'sections' => $sections,
        ]);
    }

    /**
     * Activate a season.
     *
     * Body (optional): { "endPreviousSeason": true } to move all competitions of
     * the previously active season to END + locked (read-only). Confirmed on the
     * client side before sending the flag.
     */
    #[Route('/seasons/{code}/activate', name: 'admin_operations_seasons_activate', methods: ['PATCH'])]
    #[IsGranted('ROLE_ADMIN')]
    public function activateSeason(string $code, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $endPrevious = (bool) ($data['endPreviousSeason'] ?? false);

        try {
            $ended = $this->seasonService->activateSeason($code, $endPrevious);
            $this->logActionForEvent('Change Saison Active', null, $code);
            if ($ended > 0) {
                $this->logActionForEvent('Cloture compétitions saison précédente', null, "$ended compétition(s)");
            }
            return $this->json([
                'message' => 'Season activated',
                'code' => $code,
                'endedCompetitions' => $ended,
            ]);
        } catch (\Exception $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Copy RC from one season to another
     */
    #[Route('/seasons/copy-rc', name: 'admin_operations_seasons_copy_rc', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function copyRc(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $sourceCode = $data['sourceCode'] ?? '';
        $targetCode = $data['targetCode'] ?? '';

        if (empty($sourceCode) || empty($targetCode)) {
            return $this->json(['message' => 'Source and target season codes are required'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $result = $this->seasonService->copyRc($sourceCode, $targetCode);
            $this->logActionForEvent('Copie RC', null, "De $sourceCode vers $targetCode: {$result['copied']} copiés, {$result['skipped']} ignorés");
            return $this->json($result);
        } catch (\Exception $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Copy competitions from one season to another
     */
    #[Route('/seasons/copy-competitions', name: 'admin_operations_seasons_copy_competitions', methods: ['POST'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function copyCompetitions(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $sourceCode = $data['sourceCode'] ?? '';
        $targetCode = $data['targetCode'] ?? '';
        $competitionCodes = $data['competitionCodes'] ?? [];
        $copyMatches = $data['copyMatches'] ?? false;

        if (empty($sourceCode) || empty($targetCode) || empty($competitionCodes)) {
            return $this->json(['message' => 'Source, target season codes and competition codes are required'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $result = $this->seasonService->copyCompetitions($sourceCode, $targetCode, $competitionCodes, $copyMatches);
            $this->logActionForEvent('Copie Compétitions', null, "Vers saison $targetCode: {$result['copied']} copiées");
            return $this->json($result);
        } catch (\Exception $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Get competitions for a season
     */
    #[Route('/seasons/{code}/competitions', name: 'admin_operations_seasons_competitions', methods: ['GET'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function getSeasonCompetitions(string $code): JsonResponse
    {
        return $this->json($this->seasonService->getCompetitions($code));
    }

    // ==================== IMAGES ====================

    /**
     * Get image types configuration
     */
    #[Route('/images/types', name: 'admin_operations_images_types', methods: ['GET'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function getImageTypes(): JsonResponse
    {
        return $this->json($this->imageService->getImageTypesConfig());
    }

    /**
     * Upload an image (profiles <= 2)
     */
    #[Route('/images/upload', name: 'admin_operations_images_upload', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function uploadImage(Request $request): JsonResponse
    {
        $imageType = $request->request->get('imageType', '');
        $file = $request->files->get('imageFile');

        if (!$file) {
            return $this->json(['message' => 'No file uploaded'], Response::HTTP_BAD_REQUEST);
        }

        $overwrite = filter_var($request->request->get('overwrite', 'false'), FILTER_VALIDATE_BOOLEAN);

        $params = [];
        if ($imageType === 'logo_competition' || $imageType === 'bandeau_competition' || $imageType === 'sponsor_competition') {
            $params['codeCompetition'] = $request->request->get('codeCompetition', '');
            $params['saison'] = $request->request->get('saison', '');
        } elseif ($imageType === 'logo_club') {
            $params['numeroClub'] = $request->request->get('numeroClub', '');
        } elseif ($imageType === 'logo_nation') {
            $params['codeNation'] = $request->request->get('codeNation', '');
        } elseif ($imageType === 'photo_equipe') {
            $params['numeroEquipe'] = $request->request->get('numeroEquipe', '');
            $params['saison'] = $request->request->get('saison', '');
        }

        try {
            $result = $this->imageService->uploadImage($imageType, $file, $params, $overwrite);
            $this->logActionForEvent('Upload Image', null, $result['filename']);
            return $this->json($result);
        } catch (FileExistsException $e) {
            return $this->json([
                'code' => 'FILE_EXISTS',
                'filename' => $e->getFilename(),
                'archiveName' => $e->getArchiveName(),
            ], Response::HTTP_CONFLICT);
        } catch (\Exception $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * List images for a given type.
     *
     * Profiles <= 2 may list every type. Profiles 3-4 only reach this through the competition
     * form's image picker, where they can pick an existing image but not add one: they are
     * limited to the competition image types.
     */
    #[Route('/images/list', name: 'admin_operations_images_list', methods: ['GET'])]
    #[IsGranted('ROLE_COMPETITION')]
    public function listImages(Request $request): JsonResponse
    {
        $imageType = $request->query->get('imageType', '');
        $search = $request->query->get('q', '');
        $page = max(1, (int) $request->query->get('page', 1));
        $limit = max(1, min(200, (int) $request->query->get('limit', 50)));

        if (empty($imageType)) {
            return $this->json(['message' => 'imageType is required'], Response::HTTP_BAD_REQUEST);
        }

        if (!$this->isGranted('ROLE_ADMIN')
            && !in_array($imageType, ['logo_competition', 'bandeau_competition', 'sponsor_competition'], true)) {
            return $this->json(['message' => 'Insufficient permissions'], Response::HTTP_FORBIDDEN);
        }

        try {
            $images = $this->imageService->listImagesForType($imageType, $search, $page, $limit);
            return $this->json($images);
        } catch (\Exception $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Import image from external URL (profiles <= 2)
     */
    #[Route('/images/import-url', name: 'admin_operations_images_import_url', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function importImageFromUrl(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $imageType = $data['imageType'] ?? '';
        $url = trim($data['url'] ?? '');

        if (empty($imageType) || empty($url)) {
            return $this->json(['message' => 'imageType and url are required'], Response::HTTP_BAD_REQUEST);
        }

        // Basic URL validation
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return $this->json(['message' => 'Invalid URL'], Response::HTTP_BAD_REQUEST);
        }

        $params = [];
        if (in_array($imageType, ['logo_competition', 'bandeau_competition', 'sponsor_competition'])) {
            $params['codeCompetition'] = $data['codeCompetition'] ?? '';
            $params['saison'] = $data['saison'] ?? '';
        } elseif ($imageType === 'logo_club') {
            $params['numeroClub'] = $data['numeroClub'] ?? '';
        } elseif ($imageType === 'logo_nation') {
            $params['codeNation'] = $data['codeNation'] ?? '';
        } elseif ($imageType === 'photo_equipe') {
            $params['numeroEquipe'] = $data['numeroEquipe'] ?? '';
            $params['saison'] = $data['saison'] ?? '';
        }

        try {
            $result = $this->imageService->importImageFromUrl($imageType, $url, $params);
            $this->logActionForEvent('Import URL Image', null, $result['filename'] . ' from ' . $url);
            return $this->json($result);
        } catch (\Exception $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Delete an image (refused if still referenced in a competition)
     */
    #[Route('/images/delete', name: 'admin_operations_images_delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function deleteImage(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $imageType = $data['imageType'] ?? '';
        $filename  = $data['filename']  ?? '';

        if (empty($imageType) || empty($filename)) {
            return $this->json(['message' => 'Image type and filename are required'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $result = $this->imageService->deleteImage($imageType, $filename, $this->connection);
            if (!$result['deleted']) {
                return $this->json([
                    'code'   => 'FILE_IN_USE',
                    'usedBy' => $result['usedBy'],
                ], Response::HTTP_CONFLICT);
            }
            $this->logActionForEvent('Delete Image', null, $filename);
            return $this->json(['message' => 'Image deleted successfully']);
        } catch (\Exception $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Rename an image
     */
    #[Route('/images/rename', name: 'admin_operations_images_rename', methods: ['POST'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function renameImage(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $imageType = $data['imageType'] ?? '';
        $currentName = $data['currentName'] ?? '';
        $newName = $data['newName'] ?? '';

        if (empty($imageType) || empty($currentName) || empty($newName)) {
            return $this->json(['message' => 'Image type, current name and new name are required'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $this->imageService->renameImage($imageType, $currentName, $newName);
            $this->logActionForEvent('Rename Image', null, "$currentName -> $newName");
            return $this->json(['message' => 'Image renamed successfully']);
        } catch (\Exception $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    // ==================== PLAYERS ====================

    /**
     * Merge two players
     */
    #[Route('/players/merge', name: 'admin_operations_players_merge', methods: ['POST'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function mergePlayers(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $sourceMatric = (int) ($data['sourceMatric'] ?? 0);
        $targetMatric = (int) ($data['targetMatric'] ?? 0);

        if ($sourceMatric <= 0 || $targetMatric <= 0) {
            return $this->json(['message' => 'Source and target matric are required'], Response::HTTP_BAD_REQUEST);
        }

        if ($sourceMatric === $targetMatric) {
            return $this->json(['message' => 'Source and target cannot be the same'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $this->playerService->mergePlayers($sourceMatric, $targetMatric);
            $this->logActionForEvent('Fusion Joueurs', null, "$sourceMatric => $targetMatric");
            return $this->json(['message' => 'Players merged successfully']);
        } catch (\Exception $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Auto-merge non-federal players
     */
    #[Route('/players/auto-merge', name: 'admin_operations_players_auto_merge', methods: ['POST'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function autoMergePlayers(): JsonResponse
    {
        try {
            $result = $this->playerService->autoMergeNonFederalPlayers();
            $this->logActionForEvent('Fusion Auto Licenciés Non Fédéraux', null, "{$result['count']} fusions effectuées");
            return $this->json($result);
        } catch (\Exception $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Search players for autocomplete
     *
     * Used by team presence sheets, RC (competition delegate) assignment, and the
     * super-admin player merge tool. Overrides the controller-wide ROLE_SUPER_ADMIN
     * guard down to ROLE_VIEWER (niveau <= 8) to match the legacy behaviour, where
     * this search ("Find") was open to profiles up to 8, and to the scrutineer (profile 10) through
     * ROLE_PRESENCE_VIEWER. See DOC/developer/reference/PROFILE_ROLES.md.
     */
    #[Route('/autocomplete/players', name: 'admin_operations_autocomplete_players', methods: ['GET'])]
    #[IsGranted('ROLE_PRESENCE_VIEWER')]
    public function searchPlayers(Request $request): JsonResponse
    {
        $query = $request->query->get('q', '');
        $limit = min(20, max(1, (int) $request->query->get('limit', 10)));
        $filterClub = trim($request->query->get('club', ''));
        $filterSexe = trim($request->query->get('sexe', ''));
        $filterArbitre = trim($request->query->get('arbitre', ''));

        if (strlen($query) < 2) {
            return $this->json([]);
        }

        // Normalize query: replace hyphens and apostrophes with spaces, then split
        // This handles compound names stored with spaces when user types with hyphens or apostrophes
        // e.g. "Sainte-Martine" → also tries "Sainte Martine"; "D'Artagnan" → also "D Artagnan"
        $normalizeCompound = static function (string $word): array {
            $variants = [$word];
            // Replace hyphens and apostrophes with space to match DB variants
            $spaced = preg_replace('/[-\'\x{2019}]/u', ' ', $word);
            if ($spaced !== $word) {
                $variants[] = $spaced;
            }
            // Also replace spaces with hyphen (in case DB stores with hyphen but user typed with space)
            $hyphenated = preg_replace('/\s+/', '-', $word);
            if ($hyphenated !== $word && !in_array($hyphenated, $variants, true)) {
                $variants[] = $hyphenated;
            }
            return $variants;
        };

        // Split query on spaces and also on hyphens/apostrophes to extract all atoms
        $rawWords = preg_split('/[\s\-\'\x{2019}]+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY);

        if (count($rawWords) >= 2) {
            // Each raw word must appear somewhere in (Nom + Prenom), regardless of order
            // For words that contain hyphens/apostrophes originally, also try spaced variant
            $originalWords = preg_split('/\s+/', trim($query), -1, PREG_SPLIT_NO_EMPTY);

            $conditions = [];
            $params = [];
            foreach ($originalWords as $word) {
                $variants = $normalizeCompound($word);
                // Build OR conditions for all variants of this word
                $wordClauses = [];
                foreach ($variants as $variant) {
                    // A variant with a space means a sub-sequence: use LIKE '%part1%part2%'
                    if (str_contains($variant, ' ')) {
                        $parts = preg_split('/\s+/', $variant, -1, PREG_SPLIT_NO_EMPTY);
                        $likePat = '%' . implode('%', $parts) . '%';
                        $wordClauses[] = "l.Nom LIKE ?";
                        $params[] = $likePat;
                        $wordClauses[] = "l.Prenom LIKE ?";
                        $params[] = $likePat;
                    } else {
                        $term = "%$variant%";
                        $wordClauses[] = "l.Nom LIKE ?";
                        $params[] = $term;
                        $wordClauses[] = "l.Prenom LIKE ?";
                        $params[] = $term;
                    }
                }
                $conditions[] = '(' . implode(' OR ', $wordClauses) . ')';
            }
            if ($filterClub !== '') {
                $conditions[] = 'l.Numero_club = ?';
                $params[] = $filterClub;
            }
            if ($filterSexe !== '') {
                $conditions[] = 'l.Sexe = ?';
                $params[] = $filterSexe;
            }
            if ($filterArbitre !== '') {
                $conditions[] = 'a.arbitre = ?';
                $params[] = $filterArbitre;
            }
            $sql = "SELECT l.Matric, l.Nom, l.Prenom, l.Naissance, l.Numero_club, l.Reserve, c.Libelle as Club, a.arbitre as ArbitreQual
                    FROM kp_licence l
                    LEFT JOIN kp_club c ON l.Numero_club = c.Code
                    LEFT JOIN kp_arbitre a ON l.Matric = a.Matric
                    WHERE " . implode(' AND ', $conditions) . "
                    ORDER BY l.Nom, l.Prenom
                    LIMIT $limit";
        } else {
            // Single word: search across nom, prenom, matric, ICF (Reserve)
            // Also try normalized variant (hyphen↔space)
            $variants = $normalizeCompound($query);
            $wordClauses = [];
            $params = [];
            foreach ($variants as $variant) {
                if (str_contains($variant, ' ')) {
                    $parts = preg_split('/\s+/', $variant, -1, PREG_SPLIT_NO_EMPTY);
                    $likePat = '%' . implode('%', $parts) . '%';
                    $wordClauses[] = "l.Nom LIKE ?";
                    $params[] = $likePat;
                    $wordClauses[] = "l.Prenom LIKE ?";
                    $params[] = $likePat;
                } else {
                    $term = "%$variant%";
                    $wordClauses[] = "l.Nom LIKE ?";
                    $params[] = $term;
                    $wordClauses[] = "l.Prenom LIKE ?";
                    $params[] = $term;
                    $wordClauses[] = "l.Matric LIKE ?";
                    $params[] = $term;
                    $wordClauses[] = "l.Reserve LIKE ?";
                    $params[] = $term;
                }
            }
            $extraConditions = [];
            if ($filterClub !== '') {
                $extraConditions[] = 'l.Numero_club = ?';
                $params[] = $filterClub;
            }
            if ($filterSexe !== '') {
                $extraConditions[] = 'l.Sexe = ?';
                $params[] = $filterSexe;
            }
            if ($filterArbitre !== '') {
                $extraConditions[] = 'a.arbitre = ?';
                $params[] = $filterArbitre;
            }
            $mainWhere = '(' . implode(' OR ', $wordClauses) . ')';
            $allWhere = $extraConditions
                ? $mainWhere . ' AND ' . implode(' AND ', $extraConditions)
                : $mainWhere;
            $sql = "SELECT l.Matric, l.Nom, l.Prenom, l.Naissance, l.Numero_club, l.Reserve, c.Libelle as Club, a.arbitre as ArbitreQual
                    FROM kp_licence l
                    LEFT JOIN kp_club c ON l.Numero_club = c.Code
                    LEFT JOIN kp_arbitre a ON l.Matric = a.Matric
                    WHERE $allWhere
                    ORDER BY l.Nom, l.Prenom
                    LIMIT $limit";
        }

        $stmt = $this->connection->prepare($sql);
        $result = $stmt->executeQuery($params);

        $players = array_map(function ($row) {
            return [
                'matric' => (int) $row['Matric'],
                'nom' => $row['Nom'],
                'prenom' => $row['Prenom'],
                'naissance' => $row['Naissance'],
                'numeroClub' => $row['Numero_club'],
                'club' => $row['Club'],
                'icf' => $row['Reserve'] ? (int) $row['Reserve'] : null,
                'arbitre' => $row['ArbitreQual'] ?: null,
                'label' => "{$row['Nom']} {$row['Prenom']} ({$row['Matric']}) - {$row['Club']}"
            ];
        }, $result->fetchAllAssociative());

        return $this->json($players);
    }

    // ==================== TEAMS ====================

    /**
     * Rename a team
     */
    #[Route('/teams/rename', name: 'admin_operations_teams_rename', methods: ['POST'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function renameTeam(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $teamId = (int) ($data['teamId'] ?? 0);
        $newName = trim($data['newName'] ?? '');

        if ($teamId <= 0 || empty($newName)) {
            return $this->json(['message' => 'Team ID and new name are required'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $this->teamService->renameTeam($teamId, $newName);
            $this->logActionForEvent('Rename Equipe', null, "ID $teamId => $newName");
            return $this->json(['message' => 'Team renamed successfully']);
        } catch (\Exception $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * List groups of probable duplicate teams (same name), to ease merging.
     * `kind` = same_club | other_club (omitted: both).
     */
    #[Route('/teams/duplicates', name: 'admin_operations_teams_duplicates', methods: ['GET'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function teamDuplicates(Request $request): JsonResponse
    {
        $kind = $request->query->get('kind');
        if ($kind !== null && !in_array($kind, [TeamDuplicateGrouper::SAME_CLUB, TeamDuplicateGrouper::OTHER_CLUB], true)) {
            return $this->json(['message' => 'Invalid kind'], Response::HTTP_BAD_REQUEST);
        }

        return $this->json($this->teamService->findDuplicates($kind));
    }

    /**
     * Teams without any competition entry (cleanup candidates).
     */
    #[Route('/teams/unengaged', name: 'admin_operations_teams_unengaged', methods: ['GET'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function unengagedTeams(): JsonResponse
    {
        return $this->json($this->teamService->findUnengaged());
    }

    /**
     * Delete teams without any competition entry (refused if one is entered somewhere).
     */
    #[Route('/teams/bulk-delete', name: 'admin_operations_teams_bulk_delete', methods: ['POST'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function bulkDeleteTeams(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $ids = is_array($data['teamIds'] ?? null) ? $data['teamIds'] : [];

        try {
            $deleted = $this->teamService->deleteUnengaged($ids);
            $this->logActionForEvent('Suppression Equipes', null, implode(',', array_map('intval', $ids)));
            return $this->json(['deleted' => $deleted]);
        } catch (\Exception $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Merge two teams
     */
    #[Route('/teams/merge', name: 'admin_operations_teams_merge', methods: ['POST'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function mergeTeams(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $sourceId = (int) ($data['sourceId'] ?? 0);
        $targetId = (int) ($data['targetId'] ?? 0);

        if ($sourceId <= 0 || $targetId <= 0) {
            return $this->json(['message' => 'Source and target team IDs are required'], Response::HTTP_BAD_REQUEST);
        }

        if ($sourceId === $targetId) {
            return $this->json(['message' => 'Source and target cannot be the same'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $this->teamService->mergeTeams($sourceId, $targetId);
            $this->logActionForEvent('Fusion Equipes', null, "$sourceId => $targetId");
            return $this->json(['message' => 'Teams merged successfully']);
        } catch (\Exception $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Move team to another club
     */
    #[Route('/teams/move', name: 'admin_operations_teams_move', methods: ['POST'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function moveTeam(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $teamId = (int) ($data['teamId'] ?? 0);
        $clubCode = trim($data['clubCode'] ?? '');

        if ($teamId <= 0 || empty($clubCode)) {
            return $this->json(['message' => 'Team ID and club code are required'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $this->teamService->moveTeamToClub($teamId, $clubCode);
            $this->logActionForEvent('Déplacement Equipe', null, "ID $teamId => Club $clubCode");
            return $this->json(['message' => 'Team moved successfully']);
        } catch (\Exception $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Search teams for autocomplete
     *
     * See searchPlayers() above: overrides the controller-wide ROLE_SUPER_ADMIN guard,
     * this autocomplete is used from non-super-admin contexts (e.g. presence sheets).
     */
    #[Route('/autocomplete/teams', name: 'admin_operations_autocomplete_teams', methods: ['GET'])]
    #[IsGranted('ROLE_VIEWER')]
    public function searchTeams(Request $request): JsonResponse
    {
        $query = $request->query->get('q', '');
        $limit = min(20, max(1, (int) $request->query->get('limit', 10)));

        if (strlen($query) < 2) {
            return $this->json([]);
        }

        $sql = "SELECT e.Numero, e.Libelle, e.Code_club, c.Libelle as Club
                FROM kp_equipe e
                LEFT JOIN kp_club c ON e.Code_club = c.Code
                WHERE e.Libelle LIKE ? OR e.Numero LIKE ?
                ORDER BY e.Libelle
                LIMIT $limit";

        $searchTerm = "%$query%";
        $stmt = $this->connection->prepare($sql);
        $result = $stmt->executeQuery([$searchTerm, $searchTerm]);

        $teams = array_map(function ($row) {
            return [
                'numero' => (int) $row['Numero'],
                'libelle' => $row['Libelle'],
                'codeClub' => $row['Code_club'],
                'club' => $row['Club'],
                'label' => "{$row['Libelle']} ({$row['Numero']}) - {$row['Club']}"
            ];
        }, $result->fetchAllAssociative());

        return $this->json($teams);
    }

    /**
     * Search clubs for autocomplete
     *
     * See searchPlayers() above: overrides the controller-wide ROLE_SUPER_ADMIN guard,
     * this autocomplete is used from non-super-admin contexts (e.g. presence sheets'
     * club filter in ClubAutocomplete.vue).
     */
    #[Route('/autocomplete/clubs', name: 'admin_operations_autocomplete_clubs', methods: ['GET'])]
    #[IsGranted('ROLE_VIEWER')]
    public function searchClubs(Request $request): JsonResponse
    {
        $query = $request->query->get('q', '');
        $limit = min(20, max(1, (int) $request->query->get('limit', 10)));

        if (strlen($query) < 2) {
            return $this->json([]);
        }

        $sql = "SELECT Code, Libelle, Code_comite_dep
                FROM kp_club
                WHERE Libelle LIKE ? OR Code LIKE ?
                ORDER BY Libelle
                LIMIT $limit";

        $searchTerm = "%$query%";
        $stmt = $this->connection->prepare($sql);
        $result = $stmt->executeQuery([$searchTerm, $searchTerm]);

        $clubs = array_map(function ($row) {
            return [
                'numero' => $row['Code'],
                'nom' => $row['Libelle'],
                'departement' => $row['Code_comite_dep'],
                'label' => "{$row['Libelle']} ({$row['Code']})"
            ];
        }, $result->fetchAllAssociative());

        return $this->json($clubs);
    }

    // ==================== CODES ====================

    /**
     * Change competition/club code
     */
    #[Route('/codes/change', name: 'admin_operations_codes_change', methods: ['POST'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function changeCode(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $sourceCode = trim($data['sourceCode'] ?? '');
        $targetCode = trim(strtoupper($data['targetCode'] ?? ''));
        $allSeasons = $data['allSeasons'] ?? false;
        $targetExists = $data['targetExists'] ?? false;

        if (strlen($sourceCode) < 2 || strlen($targetCode) < 2) {
            return $this->json(['message' => 'Source and target codes must be at least 2 characters'], Response::HTTP_BAD_REQUEST);
        }

        if ($sourceCode === $targetCode) {
            return $this->json(['message' => 'Source and target codes must be different'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $this->competitionCodeRenameService->rename($sourceCode, $targetCode, $allSeasons, $targetExists);
            $mode = $allSeasons ? 'All seasons' : 'Current season';
            $this->logActionForEvent('Change code', null, "$mode: $sourceCode => $targetCode");
            return $this->json(['message' => 'Code changed successfully']);
        } catch (\Exception $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    // ==================== IMPORT/EXPORT ====================

    /**
     * Export event data as JSON
     */
    #[Route('/events/{id}/export', name: 'admin_operations_events_export', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function exportEvent(int $id): StreamedResponse
    {
        $exportData = $this->eventService->exportEvent($id);

        $response = new StreamedResponse(function () use ($exportData) {
            echo json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        });

        $filename = "kp_evenement_{$id}.json";
        $response->headers->set('Content-Type', 'application/json');
        $response->headers->set('Content-Disposition', "attachment; filename=\"$filename\"");

        return $response;
    }

    /**
     * Import event data from JSON
     */
    #[Route('/events/{id}/import', name: 'admin_operations_events_import', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function importEvent(int $id, Request $request): JsonResponse
    {
        $file = $request->files->get('jsonFile');

        if (!$file) {
            return $this->json(['message' => 'No file uploaded'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $content = file_get_contents($file->getPathname());
            $data = json_decode($content, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                return $this->json(['message' => 'Invalid JSON file'], Response::HTTP_BAD_REQUEST);
            }

            $this->eventService->importEvent($id, $data);
            $this->logActionForEvent('Import Evenement', $id);
            return $this->json(['message' => 'Event imported successfully']);
        } catch (\Exception $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Import PCE license file from FFCK extranet
     */
    #[Route('/licenses/import-pce', name: 'admin_operations_licenses_import_pce', methods: ['POST'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function importPce(): JsonResponse
    {
        try {
            $result = $this->pceImportService->importPce();

            $msg = sprintf(
                "%s - PCE Import: %d licenciés (%d req.), %d arbitres (%d req.), %d surclassements (%d req.) - %ds",
                date('Y-m-d H:i'),
                $result['nbLicencies'], $result['nbReqLicencies'],
                $result['nbArbitres'], $result['nbReqArbitres'],
                $result['nbSurclassements'], $result['nbReqSurclassements'],
                $result['totalTime']
            );
            $this->notificationService->sendAdminNotification('[KPI-CRON] Import PCE', $msg);

            $this->logActionForSeason('Import PCE', $result['season'], sprintf(
                '%d lic, %d arb, %d surc',
                $result['nbLicencies'], $result['nbArbitres'], $result['nbSurclassements']
            ));

            return $this->json($result);
        } catch (\Throwable $e) {
            $this->notificationService->sendAdminNotification(
                '[KPI-CRON] Import PCE - ERREUR',
                date('Y-m-d H:i') . ' - Erreur import PCE: ' . $e->getMessage()
            );

            return $this->json([
                'message' => 'Erreur import PCE: ' . $e->getMessage(),
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Update competition locks (lock upcoming, unlock recent)
     */
    #[Route('/competitions/update-locks', name: 'admin_operations_competitions_update_locks', methods: ['POST'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function updateCompetitionLocks(): JsonResponse
    {
        try {
            $result = $this->competitionLockService->updateCompetitionLocks();

            if (!empty($result['locked']) || !empty($result['unlocked'])) {
                $msg = sprintf(
                    "%s - Verrou compétitions : %s - Déverrou compétitions : %s",
                    date('Y-m-d H:i'),
                    implode(', ', $result['locked']) ?: 'aucune',
                    implode(', ', $result['unlocked']) ?: 'aucune'
                );
                $this->notificationService->sendAdminNotification('[KPI-CRON] Verrou présences', $msg);
            }

            $this->logActionForSeason('Update Locks', null, sprintf(
                'Verrouillées: %d, Déverrouillées: %d',
                count($result['locked']), count($result['unlocked'])
            ));

            return $this->json($result);
        } catch (\Throwable $e) {
            $this->notificationService->sendAdminNotification(
                '[KPI-CRON] Verrou présences - ERREUR',
                date('Y-m-d H:i') . ' - Erreur verrou: ' . $e->getMessage()
            );

            return $this->json([
                'message' => 'Erreur verrouillage: ' . $e->getMessage(),
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    // ==================== CACHE ====================

    /**
     * Purge cache files
     */
    #[Route('/cache/purge', name: 'admin_operations_cache_purge', methods: ['POST'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function purgeCache(): JsonResponse
    {
        $cacheDir = $this->getParameter('live_document_root') . '/live/cache/';

        if (!is_dir($cacheDir)) {
            return $this->json(['message' => 'Cache directory does not exist'], Response::HTTP_NOT_FOUND);
        }

        $now = time();
        $oneYearAgo = $now - (365 * 24 * 60 * 60);
        $twoYearsAgo = $now - (2 * 365 * 24 * 60 * 60);

        $deletedMatchFiles = 0;
        $deletedEventFiles = 0;
        $readFiles = 0;

        $files = scandir($cacheDir);

        foreach ($files as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }

            $readFiles++;
            $filePath = $cacheDir . $file;

            if (!is_file($filePath)) {
                continue;
            }

            $fileTime = filemtime($filePath);

            // Match files (older than 1 year)
            if (preg_match('/^\d+_match_(chrono|score|global)\.json$/', $file)) {
                if ($fileTime < $oneYearAgo) {
                    if (unlink($filePath)) {
                        $deletedMatchFiles++;
                    }
                }
            }

            // Event files (older than 2 years)
            if (preg_match('/^event\d+_pitch\d+\.json$/', $file)) {
                if ($fileTime < $twoYearsAgo) {
                    if (unlink($filePath)) {
                        $deletedEventFiles++;
                    }
                }
            }
        }

        $this->logActionForEvent('Purge Cache', null, "Match: $deletedMatchFiles, Event: $deletedEventFiles");

        return $this->json([
            'message' => 'Cache purged successfully',
            'filesRead' => $readFiles,
            'matchFilesDeleted' => $deletedMatchFiles,
            'eventFilesDeleted' => $deletedEventFiles
        ]);
    }
}
