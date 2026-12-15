<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Profile editing and uploads: candidate phone and photo, company description, phone and location';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE candidate_profile ADD phone VARCHAR(30) DEFAULT NULL, ADD photo_path VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE company_profile ADD description LONGTEXT DEFAULT NULL, ADD phone VARCHAR(30) DEFAULT NULL, ADD location VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE candidate_profile DROP phone, DROP photo_path');
        $this->addSql('ALTER TABLE company_profile DROP description, DROP phone, DROP location');
    }
}
