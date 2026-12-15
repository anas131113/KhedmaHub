<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop application.cv_path: an application\'s CV is now the candidate profile\'s uploaded CV';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE application DROP cv_path');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE application ADD cv_path VARCHAR(255) DEFAULT NULL');
    }
}
