<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261212145133 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE conversation (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, candidate_id INT NOT NULL, company_id INT NOT NULL, INDEX IDX_8A8E26E991BD8781 (candidate_id), INDEX IDX_8A8E26E9979B1AD6 (company_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE conversation ADD CONSTRAINT FK_8A8E26E991BD8781 FOREIGN KEY (candidate_id) REFERENCES candidate_profile (id)');
        $this->addSql('ALTER TABLE conversation ADD CONSTRAINT FK_8A8E26E9979B1AD6 FOREIGN KEY (company_id) REFERENCES company_profile (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE conversation DROP FOREIGN KEY FK_8A8E26E991BD8781');
        $this->addSql('ALTER TABLE conversation DROP FOREIGN KEY FK_8A8E26E9979B1AD6');
        $this->addSql('DROP TABLE conversation');
    }
}
