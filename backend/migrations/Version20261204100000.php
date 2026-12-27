<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tarifs par défaut des nouvelles dates dans les paramètres de la compagnie (repas 21,40 €)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE company ADD meal_rate NUMERIC(10, 2) DEFAULT '21.40' NOT NULL, ADD breakfast_rate NUMERIC(10, 2) DEFAULT '7.00' NOT NULL, ADD night_rate NUMERIC(10, 2) DEFAULT '0.00' NOT NULL, ADD truck_rate NUMERIC(10, 2) DEFAULT '1.10' NOT NULL, ADD vat_rate NUMERIC(5, 2) DEFAULT '5.50' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE company DROP meal_rate, DROP breakfast_rate, DROP night_rate, DROP truck_rate, DROP vat_rate');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
