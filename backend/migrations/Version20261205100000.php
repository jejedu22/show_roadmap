<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261205100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Feuille de route : contenu mis en forme des blocs d\'infos pratiques';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE roadmap_section ADD html LONGTEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE roadmap_section DROP html');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
