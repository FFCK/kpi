<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Albums publics du site (PAGE_PHOTOS.md § 1, ADM-CMS-36) : `kp_cms_album.is_public` et `in_photo_of_day`. Les albums
 * que le bloc « Photo du jour » utilisait (`config.albums`) sont rendus publics et restent dans la photo du jour ; le
 * bloc n'a plus de réglage.
 *
 * Idempotente : colonnes ajoutées si absentes, et la configuration vidée ne désigne plus aucun album au rejeu.
 */
final class Version20261229100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Albums : publication et photo du jour (reprise des albums du bloc d\'accueil).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE kp_cms_album
                ADD COLUMN IF NOT EXISTS is_public TINYINT(1) NOT NULL DEFAULT 0,
                ADD COLUMN IF NOT EXISTS in_photo_of_day TINYINT(1) NOT NULL DEFAULT 0
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE kp_cms_album a
            JOIN kp_cms_home_block b ON b.kind = 'photo_of_day' AND JSON_CONTAINS(b.config, CAST(a.id AS CHAR), '$.albums')
            SET a.is_public = 1, a.in_photo_of_day = 1
            SQL);
        $this->addSql("UPDATE kp_cms_home_block SET config = '{}' WHERE kind = 'photo_of_day'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE kp_cms_album DROP COLUMN IF EXISTS is_public, DROP COLUMN IF EXISTS in_photo_of_day');
    }
}
