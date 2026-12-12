<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261212144645 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE saved_offer (id INT AUTO_INCREMENT NOT NULL, saved_at DATETIME NOT NULL, candidate_id INT NOT NULL, job_offer_id INT NOT NULL, INDEX IDX_44055C2791BD8781 (candidate_id), INDEX IDX_44055C273481D195 (job_offer_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE saved_offer ADD CONSTRAINT FK_44055C2791BD8781 FOREIGN KEY (candidate_id) REFERENCES candidate_profile (id)');
        $this->addSql('ALTER TABLE saved_offer ADD CONSTRAINT FK_44055C273481D195 FOREIGN KEY (job_offer_id) REFERENCES job_offer (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE saved_offer DROP FOREIGN KEY FK_44055C2791BD8781');
        $this->addSql('ALTER TABLE saved_offer DROP FOREIGN KEY FK_44055C273481D195');
        $this->addSql('DROP TABLE saved_offer');
    }
}
