<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Carnet d\'hébergements ; personnes autonomes pour l\'hébergement (avec précision)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE lodging_book (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(255) NOT NULL, city VARCHAR(120) NOT NULL, address VARCHAR(255) NOT NULL, phone VARCHAR(60) NOT NULL, website VARCHAR(1000) NOT NULL, details LONGTEXT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE participation ADD self_lodged TINYINT DEFAULT 0 NOT NULL, ADD lodging_note VARCHAR(120) DEFAULT \'\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE lodging_book');
        $this->addSql('ALTER TABLE participation DROP self_lodged, DROP lodging_note');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
