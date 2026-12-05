<?php

namespace App\Controller;

use App\Journal\JournalCategories;
use Doctrine\DBAL\Connection;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Admin Journal Controller
 *
 * Read-only access to the activity log (kp_journal table)
 */
#[Route('/admin/journal')]
#[IsGranted('ROLE_ADMIN')]
#[OA\Tag(name: '23. App4 - Journal')]
class AdminJournalController extends AbstractController
{
    /** Colonnes de la recherche globale (PAGE_GESTION_JOURNAL.md § 5.6) : celles du tableau, utilisateur compris. */
    private const SEARCHED_COLUMNS = [
        'j.Journal', 'j.Actions', 'j.Competitions', 'j.Saisons', 'CAST(j.Journees AS CHAR)',
        'CAST(j.Evenements AS CHAR)', 'j.Matchs', 'j.Users', 'u.Identite', 'u.Fonction',
    ];

    public function __construct(
        private readonly Connection $connection
    ) {
    }

    /**
     * List journal entries with pagination and filters
     */
    #[Route('', name: 'admin_journal_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->query->get('page', 1));
        $limit = min(200, max(1, (int) $request->query->get('limit', 50)));
        $offset = ($page - 1) * $limit;

        // Optional filters
        $user = $request->query->get('user', '');
        $action = $request->query->get('action', '');
        $actionMode = $request->query->get('actionMode', 'prefix');
        $season = $request->query->get('season', '');
        $competition = $request->query->get('competition', '');
        $search = $request->query->get('search', '');
        $dateFrom = $request->query->get('dateFrom', '');
        $dateTo = $request->query->get('dateTo', '');
        $categories = JournalCategories::parseFilter((string) $request->query->get('categories', ''));
        $categorySql = $this->categorySql();

        // Build WHERE clauses
        $conditions = [];
        $params = [];

        if (!empty($user)) {
            $conditions[] = 'j.Users = ?';
            $params[] = $user;
        }

        if (!empty($action)) {
            if ($actionMode === 'exact') {
                $conditions[] = 'j.Actions = ?';
                $params[] = $action;
            } else {
                $conditions[] = 'j.Actions LIKE ?';
                $params[] = $action . '%';
            }
        }

        if (!empty($season)) {
            $conditions[] = 'j.Saisons = ?';
            $params[] = $season;
        }

        if (!empty($competition)) {
            $conditions[] = 'j.Competitions LIKE ?';
            $params[] = $competition . '%';
        }

        if (!empty($search)) {
            // JRN-SRC-01 : toutes les colonnes affichées, utilisateur compris (d'où la jointure du comptage).
            $conditions[] = '(' . implode(' OR ', array_map(static fn (string $column): string => "$column LIKE ?", self::SEARCHED_COLUMNS)) . ')';
            array_push($params, ...array_fill(0, count(self::SEARCHED_COLUMNS), '%' . addcslashes($search, '%_\\') . '%'));
        }

        if (!empty($dateFrom)) {
            $conditions[] = 'j.Dates >= ?';
            $params[] = $dateFrom . ' 00:00:00';
        }

        if (!empty($dateTo)) {
            $conditions[] = 'j.Dates <= ?';
            $params[] = $dateTo . ' 23:59:59';
        }

        if ($categories !== []) {
            $conditions[] = $categorySql . ' IN (' . implode(', ', array_fill(0, count($categories), '?')) . ')';
            array_push($params, ...$categories);
        }

        $whereClause = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';

        // Count total
        $countSql = "SELECT COUNT(*) FROM kp_journal j LEFT JOIN kp_user u ON u.Code = j.Users $whereClause";
        $stmt = $this->connection->prepare($countSql);
        $total = (int) $stmt->executeQuery($params)->fetchOne();

        // Get journal entries (LIMIT interpolated for MariaDB compatibility).
        // LEFT JOIN : les anciennes activités d'un `kp_user` supprimé restent dans le journal
        // (AUTH_HARDENING.md : prérequis du nettoyage MD5). Le flag `isDeleted` signale au front
        // qu'il faut afficher le code brut suivi de « (compte supprimé) ».
        $sql = "SELECT j.Id, j.Dates, j.Users, j.Actions, j.Saisons, j.Competitions,
                       j.Evenements, j.Journees, j.Matchs, j.Journal,
                       u.Identite, u.Fonction, $categorySql AS Category
                FROM kp_journal j
                LEFT JOIN kp_user u ON u.Code = j.Users
                $whereClause
                ORDER BY j.Dates DESC
                LIMIT " . (int) $limit . " OFFSET " . (int) $offset;

        $stmt = $this->connection->prepare($sql);
        $result = $stmt->executeQuery($params);
        $entries = $result->fetchAllAssociative();

        $items = array_map(function ($entry) {
            return [
                'id' => (int) $entry['Id'],
                'date' => $entry['Dates'],
                'userCode' => $entry['Users'],
                'userIdentite' => $entry['Identite'],
                'userFonction' => $entry['Fonction'],
                'isDeleted' => $entry['Identite'] === null,
                'action' => $entry['Actions'],
                'category' => $entry['Category'],
                'journal' => $entry['Journal'],
                'saison' => $entry['Saisons'],
                'competition' => $entry['Competitions'],
                'evenement' => $entry['Evenements'] ? (int) $entry['Evenements'] : null,
                'journee' => $entry['Journees'] ? (int) $entry['Journees'] : null,
                'match' => $entry['Matchs'],
            ];
        }, $entries);

        return $this->json([
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'totalPages' => (int) ceil($total / $limit),
        ]);
    }

    /**
     * Get distinct users who have journal entries
     */
    #[Route('/users', name: 'admin_journal_users', methods: ['GET'])]
    public function users(): JsonResponse
    {
        // LEFT JOIN pour que les comptes supprimés restent proposés comme filtre : sans ça,
        // on ne peut plus retrouver leur historique via le select du front.
        $sql = "SELECT DISTINCT j.Users AS code, u.Identite AS identite, u.Fonction AS fonction
                FROM kp_journal j
                LEFT JOIN kp_user u ON u.Code = j.Users
                ORDER BY (u.Identite IS NULL), u.Identite, j.Users";

        $stmt = $this->connection->prepare($sql);
        $result = $stmt->executeQuery();
        $users = $result->fetchAllAssociative();

        $items = array_map(function ($user) {
            return [
                'code' => $user['code'],
                'identite' => $user['identite'],
                'fonction' => $user['fonction'],
                'isDeleted' => $user['identite'] === null,
            ];
        }, $users);

        return $this->json($items);
    }

    /**
     * Categories of the journal, in display order, each with its distinct actions (PAGE_GESTION_JOURNAL.md § 5.2).
     * `defaultSelected` tells the front which categories are checked when the page opens.
     */
    #[Route('/actions', name: 'admin_journal_actions', methods: ['GET'])]
    public function actions(): JsonResponse
    {
        $sql = "SELECT DISTINCT j.Actions
                FROM kp_journal j
                ORDER BY j.Actions";

        $actionsByCategory = array_fill_keys(JournalCategories::ALL, []);
        foreach ($this->connection->executeQuery($sql)->fetchFirstColumn() as $action) {
            $actionsByCategory[JournalCategories::categoryOf($action)][] = $action;
        }

        $categories = [];
        foreach ($actionsByCategory as $category => $actions) {
            $categories[] = [
                'key' => $category,
                'defaultSelected' => !in_array($category, JournalCategories::HIDDEN_BY_DEFAULT, true),
                'actions' => $actions,
            ];
        }

        return $this->json(['categories' => $categories]);
    }

    private function categorySql(): string
    {
        return JournalCategories::sqlCase('j.Actions', fn (string $value) => $this->connection->quote($value));
    }
}
