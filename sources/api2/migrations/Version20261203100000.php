<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Désignations (FEATURE_DESIGNATIONS.md, D8, MAN-05) : le mandat généré pour un responsable de compétition (RC) est
 * de profil 3 (Responsable de compétition), plus 4 (Responsable de poule). Les mandats RC déjà générés sont alignés.
 *
 * Idempotente : une fois passée, plus aucune ligne ne correspond. Les mandats saisis à la main (sans
 * `designation_role`) ne sont pas touchés (MAN-08).
 */
final class Version20261203100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Désignations : mandats générés des RC au profil 3 (Responsable de compétition).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE kp_user_mandat SET niveau = 3 WHERE designation_role = 'RC' AND niveau = 4");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE kp_user_mandat SET niveau = 4 WHERE designation_role = 'RC' AND niveau = 3");
    }
}
