<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Accueil du site public : bloc « Photo du jour » (PAGE_CONTENT.md § 4, CNT-10 ; PAGE_CMS.md ADM-CMS-21), créé
 * désactivé, sans album, en dernière position.
 *
 * Idempotente : le bloc n'est inséré que s'il n'existe pas encore.
 */
final class Version20261204100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Accueil : bloc « Photo du jour » (désactivé, sans album).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            INSERT INTO kp_cms_home_block (kind, position, enabled, config)
            SELECT 'photo_of_day', next_position.value, 0, '{"albums":[]}'
            FROM (SELECT COALESCE(MAX(position), 0) + 1 AS value FROM kp_cms_home_block) next_position
            WHERE NOT EXISTS (SELECT 1 FROM kp_cms_home_block WHERE kind = 'photo_of_day')
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM kp_cms_home_block WHERE kind = 'photo_of_day'");
    }
}
