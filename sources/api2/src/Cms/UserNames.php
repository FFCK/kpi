<?php

namespace App\Cms;

use Doctrine\DBAL\Connection;

/** Nom affichable d'un auteur de contenu éditorial, à partir du code stocké dans `updated_by`. */
final class UserNames
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** « Prénom NOM », ou le code lui-même quand aucune licence ne correspond ; null si le code est vide. */
    public function label(?string $code): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }
        $licence = $this->connection->fetchAssociative('SELECT Nom, Prenom FROM kp_licence WHERE Matric = ?', [$code]);
        $name = $licence === false ? '' : trim(($licence['Prenom'] ?? '') . ' ' . ($licence['Nom'] ?? ''));

        return $name === '' ? $code : $name;
    }
}
