<?php

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Categories and skills (public reads, admin-only writes) and interviews (admin only).
 */
final class CatalogTest extends ApiTestCase
{
    public static function catalogs(): iterable
    {
        yield 'categories' => ['/api/categories', 'category'];
        yield 'skills' => ['/api/skills', 'skill'];
    }

    #[DataProvider('catalogs')]
    public function testAnAdminManagesTheCatalog(string $uri, string $table): void
    {
        $admin = $this->admin();

        $this->assertStatus(201, $this->request('POST', $uri, $admin, ['name' => 'Backend']));
        $id = $this->json()['id'];

        $this->assertStatus(200, $this->request('PATCH', "$uri/$id", $admin, ['name' => 'Back-end']));
        self::assertSame('Back-end', $this->value("SELECT name FROM $table WHERE id = ?", [$id]));

        $this->assertStatus(204, $this->request('DELETE', "$uri/$id", $admin));
        self::assertSame(0, $this->rowCount($table));
    }

    #[DataProvider('catalogs')]
    public function testTheCatalogIsPublicToRead(string $uri, string $table): void
    {
        $this->request('POST', $uri, $this->admin(), ['name' => 'Backend']);
        $id = $this->json()['id'];

        $this->assertStatus(200, $this->request('GET', $uri));
        self::assertSame(['Backend'], array_column($this->json(), 'name'));
        $this->assertStatus(200, $this->request('GET', "$uri/$id"));
        $this->assertStatus(404, $this->request('GET', "$uri/999999"));
        self::assertSame(1, $this->rowCount($table));
    }

    #[DataProvider('catalogs')]
    public function testOnlyAdminsWriteTheCatalog(string $uri, string $table): void
    {
        $this->request('POST', $uri, $this->admin(), ['name' => 'Backend']);
        $id = $this->json()['id'];

        foreach ([$this->candidate(), $this->company()] as $actor) {
            $this->assertStatus(403, $this->request('POST', $uri, $actor, ['name' => 'Spam']));
            $this->assertStatus(403, $this->request('PATCH', "$uri/$id", $actor, ['name' => 'Renamed']));
            $this->assertStatus(403, $this->request('DELETE', "$uri/$id", $actor));
        }
        $this->assertStatus(401, $this->request('POST', $uri, null, ['name' => 'Spam']));

        self::assertSame(['Backend'], $this->db()->fetchFirstColumn("SELECT name FROM $table"));
    }

    #[DataProvider('catalogs')]
    public function testCatalogNamesAreValidated(string $uri, string $table): void
    {
        $admin = $this->admin();

        $this->assertValidationError('name', $this->request('POST', $uri, $admin, ['name' => '']));
        $this->assertValidationError('name', $this->request('POST', $uri, $admin, ['name' => str_repeat('a', 256)]));
        self::assertSame(0, $this->rowCount($table));
    }

    // ------------------------------------------------------------------ interviews

    public function testAnAdminManagesInterviews(): void
    {
        $admin = $this->admin();
        $application = $this->application($this->candidate('amira@test.local', 'Amira', 'Ben Ali'), $this->offer($this->company(), title: 'Backend developer'));

        $this->assertStatus(201, $this->request('POST', '/api/interviews', $admin, [
            'applicationId' => $application,
            'scheduledAt' => '2027-01-10T09:30:00+01:00',
            'location' => 'Tunis office',
            'status' => 'scheduled',
        ]));
        $interview = $this->json();
        self::assertSame($application, $interview['applicationId']);
        self::assertSame('Amira Ben Ali', $interview['candidateName']);
        self::assertSame('Backend developer', $interview['jobOfferTitle']);

        $this->assertStatus(200, $this->request('PATCH', "/api/interviews/{$interview['id']}", $admin, ['status' => 'done']));
        self::assertSame('done', $this->value('SELECT status FROM interview'));

        $this->assertStatus(204, $this->request('DELETE', "/api/interviews/{$interview['id']}", $admin));
        self::assertSame(0, $this->rowCount('interview'));
    }

    public function testInterviewsAreValidated(): void
    {
        $admin = $this->admin();
        $application = $this->application($this->candidate(), $this->offer($this->company()));

        $this->assertValidationError('status', $this->request('POST', '/api/interviews', $admin, ['applicationId' => $application, 'scheduledAt' => '2027-01-10T09:30:00+01:00', 'status' => '']));
        $this->assertValidationError('applicationId', $this->request('POST', '/api/interviews', $admin, ['applicationId' => 999999, 'scheduledAt' => '2027-01-10T09:30:00+01:00', 'status' => 'scheduled']));
        $this->assertValidationError('scheduledAt', $this->request('POST', '/api/interviews', $admin, ['applicationId' => $application, 'scheduledAt' => 'not a date', 'status' => 'scheduled']));
        self::assertSame(0, $this->rowCount('interview'));
    }

    public function testInterviewsAreAdminOnly(): void
    {
        foreach ([$this->candidate(), $this->company()] as $actor) {
            $this->assertStatus(403, $this->request('GET', '/api/interviews', $actor));
            $this->assertStatus(403, $this->request('POST', '/api/interviews', $actor, ['status' => 'scheduled']));
        }
        $this->assertStatus(401, $this->request('GET', '/api/interviews'));
    }
}
