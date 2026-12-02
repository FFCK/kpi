<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Publication d'une entrée du menu du site (PAGE_CMS.md, ADM-CMS-15) : `published` = 0 masque l'entrée et tout
 * son sous-menu sur le site public. Par défaut 1.
 *
 * Idempotente : une base qui a déjà la colonne (rechargement de fixtures, reprise d'un dump) passe sans erreur.
 */
final class Version20261202100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'CMS : kp_cms_menu_item.published (entrée de menu publiée ou masquée).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE kp_cms_menu_item ADD COLUMN IF NOT EXISTS published TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0 = entrée et sous-menu masqués' AFTER target_ref");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE kp_cms_menu_item DROP COLUMN IF EXISTS published');
    }
}
