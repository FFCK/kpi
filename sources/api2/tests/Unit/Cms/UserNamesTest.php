<?php

namespace App\Tests\Unit\Cms;

use App\Cms\UserNames;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

/** ADM-CMS-13 : l'auteur de la dernière modification s'affiche par son nom, jamais par un code muet. */
final class UserNamesTest extends TestCase
{
    /** @param array{Nom: string, Prenom: string}|false $licence */
    private function names(array|false $licence): UserNames
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturn($licence);

        return new UserNames($connection);
    }

    public function testAdmCms13NameComesFromTheLicence(): void
    {
        self::assertSame('Marie DUPONT', $this->names(['Nom' => 'DUPONT', 'Prenom' => 'Marie'])->label('123456'));
    }

    public function testAdmCms13UnknownCodeIsShownAsIs(): void
    {
        self::assertSame('99', $this->names(false)->label('99'));
    }

    public function testAdmCms13EmptyCodeHasNoAuthor(): void
    {
        self::assertNull($this->names(false)->label(''));
        self::assertNull($this->names(false)->label(null));
    }
}
