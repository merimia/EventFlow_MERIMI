<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261205075845 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Bonus A : heure du premier contrôle d\'un billet';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket ADD scanned_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket DROP scanned_at');
    }
}
