<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Trajets : numéro du train (PDF Arrivées et départs) ; les notes « Train 8612 » écrites par la recherche SNCF y sont déplacées';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE leg ADD train_number VARCHAR(32) DEFAULT '' NOT NULL");
        $this->addSql("UPDATE leg SET train_number = LEFT(TRIM(SUBSTRING(note, 7)), 32), note = '' WHERE note REGEXP '^Train [0-9]+( \\\\+ [0-9]+)*$'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE leg SET note = CONCAT('Train ', train_number) WHERE train_number <> '' AND note = ''");
        $this->addSql('ALTER TABLE leg DROP train_number');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
