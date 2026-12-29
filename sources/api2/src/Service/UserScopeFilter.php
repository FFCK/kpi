<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\Request;

/**
 * Profile/season/competition/club/gameday filters of the users page (PAGE_UTILISATEURS.md).
 *
 * A "scope" is the base profile of an account (kp_user) or one of its mandates (kp_user_mandat).
 * All active filters must hold on the same scope.
 */
final class UserScopeFilter
{
    private const USER_COLUMNS = [
        'profile' => 'u.Niveau',
        'season' => 'u.Filtre_saison',
        'competition' => 'u.Filtre_competition',
        'club' => 'u.Limitation_equipe_club',
        'gameday' => 'u.Filtre_journee',
    ];

    private const MANDATE_COLUMNS = [
        'profile' => 'm.niveau',
        'season' => 'm.filtre_saison',
        'competition' => 'm.filtre_competition',
        'club' => 'm.limitation_equipe_club',
        'gameday' => 'm.filtre_journee',
    ];

    /** @param string[] $competitions */
    private function __construct(
        private readonly ?int $profile,
        private readonly string $season,
        private readonly array $competitions,
        private readonly string $club,
        private readonly string $gameday,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $profile = (string) $request->query->get('profile', '');

        return new self(
            $profile === '' ? null : (int) $profile,
            trim((string) $request->query->get('season', '')),
            array_values(array_filter(array_map('trim', explode(',', (string) $request->query->get('competition', ''))))),
            trim((string) $request->query->get('club', '')),
            trim((string) $request->query->get('gameday', '')),
        );
    }

    /**
     * Condition on the base profile (alias `u`), '1' when no filter is active.
     *
     * @return array{string, list<int|string>}
     */
    public function userCondition(): array
    {
        return $this->condition(self::USER_COLUMNS);
    }

    /**
     * Condition on a mandate (alias `m`), '1' when no filter is active.
     *
     * @return array{string, list<int|string>}
     */
    public function mandateCondition(): array
    {
        return $this->condition(self::MANDATE_COLUMNS);
    }

    /**
     * Condition on an account (alias `u`): its base profile or one of its mandates matches.
     *
     * @return array{string, list<int|string>}
     */
    public function accountCondition(): array
    {
        [$user, $userParams] = $this->userCondition();
        [$mandate, $mandateParams] = $this->mandateCondition();

        return [
            "(($user) OR EXISTS (SELECT 1 FROM kp_user_mandat m WHERE m.user_code = u.Code AND $mandate))",
            array_merge($userParams, $mandateParams),
        ];
    }

    public function isActive(): bool
    {
        return $this->profile !== null || $this->season !== '' || $this->competitions !== []
            || $this->club !== '' || $this->gameday !== '';
    }

    /**
     * @param array<string, string> $columns
     * @return array{string, list<int|string>}
     */
    private function condition(array $columns): array
    {
        $parts = [];
        $params = [];

        if ($this->profile !== null) {
            $parts[] = "{$columns['profile']} = ?";
            $params[] = $this->profile;
        }
        // Season and competition: an empty filter on the scope means "all of them"
        if ($this->season !== '') {
            $parts[] = "({$columns['season']} = '' OR {$columns['season']} LIKE ?)";
            $params[] = "%|{$this->season}|%";
        }
        if ($this->competitions !== []) {
            $alternatives = [];
            foreach ($this->competitions as $code) {
                $alternatives[] = "{$columns['competition']} = '' OR {$columns['competition']} LIKE ?";
                $params[] = "%|$code|%";
            }
            $parts[] = '(' . implode(' OR ', $alternatives) . ')';
        }
        // Club and gameday: the scope must name the value (comma-separated list)
        foreach (['club' => $this->club, 'gameday' => $this->gameday] as $name => $value) {
            if ($value !== '') {
                $parts[] = "FIND_IN_SET(?, REPLACE({$columns[$name]}, ' ', ''))";
                $params[] = $value;
            }
        }

        return [$parts === [] ? '1' : implode(' AND ', $parts), $params];
    }
}
