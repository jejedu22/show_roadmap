<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261206100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Devis rédigés (menu Devis)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE quote_doc (id INT AUTO_INCREMENT NOT NULL, number VARCHAR(40) NOT NULL, status VARCHAR(10) NOT NULL, issued_on DATE NOT NULL, valid_until DATE DEFAULT NULL, sent_on DATE DEFAULT NULL, organizer LONGTEXT NOT NULL, venue VARCHAR(255) NOT NULL, city VARCHAR(120) NOT NULL, first_date DATE DEFAULT NULL, last_date DATE DEFAULT NULL, period VARCHAR(120) NOT NULL, performances JSON NOT NULL, days JSON NOT NULL, travel JSON NOT NULL, meal_rate NUMERIC(10, 2) NOT NULL, night_rate NUMERIC(10, 2) NOT NULL, vat_rate NUMERIC(5, 2) NOT NULL, notes LONGTEXT NOT NULL, created_at DATETIME NOT NULL, company_id INT NOT NULL, show_id INT DEFAULT NULL, event_id INT DEFAULT NULL, INDEX IDX_B390ECA8979B1AD6 (company_id), INDEX IDX_B390ECA8D0C1FC64 (show_id), INDEX IDX_B390ECA871F7E88B (event_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE quote_doc ADD CONSTRAINT FK_B390ECA8979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE quote_doc ADD CONSTRAINT FK_B390ECA8D0C1FC64 FOREIGN KEY (show_id) REFERENCES shows (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE quote_doc ADD CONSTRAINT FK_B390ECA871F7E88B FOREIGN KEY (event_id) REFERENCES event (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE quote_doc DROP FOREIGN KEY FK_B390ECA8979B1AD6');
        $this->addSql('ALTER TABLE quote_doc DROP FOREIGN KEY FK_B390ECA8D0C1FC64');
        $this->addSql('ALTER TABLE quote_doc DROP FOREIGN KEY FK_B390ECA871F7E88B');
        $this->addSql('DROP TABLE quote_doc');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
