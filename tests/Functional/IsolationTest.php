<?php

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Platforms\SQLitePlatform;

/**
 * Guards the suite itself: it must run on its own SQLite file, with foreign keys enforced
 * like MySQL, and every test must start from empty tables and folders.
 */
final class IsolationTest extends ApiTestCase
{
    public function testRunsInTheTestEnvironment(): void
    {
        self::assertSame('test', static::getContainer()->getParameter('kernel.environment'));
    }

    public function testUsesTheSqliteTestDatabaseNotMysql(): void
    {
        $connection = $this->db();

        self::assertInstanceOf(SQLitePlatform::class, $connection->getDatabasePlatform());
        self::assertStringEndsWith('/var/test/test.db', str_replace('\\', '/', $connection->getParams()['path']));
    }

    public function testForeignKeysAreEnforcedLikeMysql(): void
    {
        self::assertSame(1, (int) $this->value('PRAGMA foreign_keys'));

        $this->expectException(ForeignKeyConstraintViolationException::class);
        $this->db()->executeStatement('INSERT INTO candidate_profile (user_id) VALUES (999999)');
    }

    public function testEachTestStartsWithEmptyTables(): void
    {
        $this->candidate();
        self::assertSame(1, $this->rowCount('user'));
    }

    /**
     * Runs after the previous test, which created a user: nothing may leak from one test to the next.
     */
    public function testNothingLeaksFromThePreviousTest(): void
    {
        foreach ($this->db()->fetchFirstColumn("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'") as $table) {
            self::assertSame(0, $this->rowCount($table), "Table $table is not empty");
        }
    }

    public function testUploadsGoToTheTestFolder(): void
    {
        self::assertStringEndsWith('/var/test/uploads', str_replace('\\', '/', static::getContainer()->getParameter('app.upload_dir')));
    }
}
