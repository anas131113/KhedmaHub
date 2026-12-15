<?php

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Self-service profiles: candidates and companies read and edit only their own, only through
 * an explicit list of fields, with validation; nothing is saved when a request is refused.
 */
final class ProfileTest extends ApiTestCase
{
    private const CANDIDATE_EDIT = ['firstName' => 'Amira', 'lastName' => 'Ben Ali', 'bio' => 'Backend developer', 'phone' => '+216 22 333 444', 'location' => 'Sfax'];
    private const COMPANY_EDIT = ['companyName' => 'Acme SARL', 'description' => 'We build things', 'phone' => '71 000 000', 'location' => 'Tunis'];

    // ------------------------------------------------------------------ candidate

    public function testACandidateReadsTheirProfile(): void
    {
        $me = $this->candidate('me@test.local', 'Amira', 'Ben Ali');

        $this->assertStatus(200, $this->request('GET', '/api/candidate-profile/me', $me));

        self::assertSame([
            'id' => $me->candidateId, 'bio' => null, 'phone' => null, 'location' => null,
            'firstName' => 'Amira', 'lastName' => 'Ben Ali', 'hasPhoto' => false, 'hasCv' => false,
        ], $this->json());
    }

    public function testACandidateEditsTheirProfile(): void
    {
        $me = $this->candidate();

        $this->assertStatus(200, $this->request('PATCH', '/api/candidate-profile/me', $me, self::CANDIDATE_EDIT));
        $data = $this->json();

        foreach (self::CANDIDATE_EDIT as $field => $value) {
            self::assertSame($value, $data[$field], $field);
        }
        // The name is stored on the user, the rest on the profile.
        self::assertSame('Amira', $this->value('SELECT first_name FROM user WHERE id = ?', [$me->userId]));
        self::assertSame('Ben Ali', $this->value('SELECT last_name FROM user WHERE id = ?', [$me->userId]));
        self::assertSame('+216 22 333 444', $this->value('SELECT phone FROM candidate_profile WHERE id = ?', [$me->candidateId]));
    }

    public function testAPartialEditOnlyChangesTheGivenFields(): void
    {
        $me = $this->candidate();
        $this->request('PATCH', '/api/candidate-profile/me', $me, self::CANDIDATE_EDIT);

        $this->assertStatus(200, $this->request('PATCH', '/api/candidate-profile/me', $me, ['location' => 'Sousse']));

        self::assertSame('Sousse', $this->json()['location']);
        self::assertSame('Backend developer', $this->json()['bio']);
    }

    public static function forbiddenCandidateFields(): iterable
    {
        yield 'id' => ['id', 999];
        yield 'userId' => ['userId', 1];
        yield 'user' => ['user', 1];
        yield 'status' => ['status', 'approved'];
        yield 'cvPath' => ['cvPath', '../../config/jwt/private.pem'];
        yield 'photoPath' => ['photoPath', 'x.png'];
        yield 'roles' => ['roles', ['ROLE_ADMIN']];
        yield 'email' => ['email', 'evil@test.local'];
        yield 'password' => ['password', 'hacked'];
    }

    #[DataProvider('forbiddenCandidateFields')]
    public function testACandidateCannotSendFieldsOutsideTheWhitelist(string $field, mixed $value): void
    {
        $me = $this->candidate('me@test.local');
        $this->request('PATCH', '/api/candidate-profile/me', $me, ['bio' => 'Before']);

        $this->assertValidationError($field, $this->request('PATCH', '/api/candidate-profile/me', $me, [$field => $value, 'bio' => 'CHANGED']));

        // The whole request is refused: the allowed field is not changed either.
        self::assertSame('Before', $this->value('SELECT bio FROM candidate_profile WHERE id = ?', [$me->candidateId]));
        self::assertNull($this->value('SELECT cv_path FROM candidate_profile WHERE id = ?', [$me->candidateId]));
        self::assertNull($this->value('SELECT photo_path FROM candidate_profile WHERE id = ?', [$me->candidateId]));
        self::assertSame($me->userId, (int) $this->value('SELECT user_id FROM candidate_profile WHERE id = ?', [$me->candidateId]));
        self::assertSame('["ROLE_CLIENT"]', $this->value('SELECT roles FROM user WHERE id = ?', [$me->userId]));
        self::assertSame('me@test.local', $this->value('SELECT email FROM user WHERE id = ?', [$me->userId]));
    }

    public static function invalidCandidateEdits(): iterable
    {
        yield 'phone with letters' => [['phone' => 'call me <maybe>'], 'phone'];
        yield 'phone too short' => [['phone' => '12'], 'phone'];
        yield 'bio over 2000 characters' => [['bio' => str_repeat('a', 2001)], 'bio'];
        yield 'location over 255 characters' => [['location' => str_repeat('a', 256)], 'location'];
        yield 'blank first name' => [['firstName' => ''], 'firstName'];
        yield 'whitespace-only first name' => [['firstName' => '   '], 'firstName'];
        yield 'blank last name' => [['lastName' => ''], 'lastName'];
        yield 'first name of the wrong type' => [['firstName' => 42], 'firstName'];
        yield 'last name over 255 characters' => [['lastName' => str_repeat('a', 256)], 'lastName'];
    }

    #[DataProvider('invalidCandidateEdits')]
    public function testInvalidCandidateEditsAreRejectedAndNothingIsSaved(array $edit, string $field): void
    {
        $me = $this->candidate('me@test.local', 'Amira', 'Ben Ali');

        $this->assertValidationError($field, $this->request('PATCH', '/api/candidate-profile/me', $me, $edit + ['location' => 'Changed']));

        self::assertSame('Amira', $this->value('SELECT first_name FROM user WHERE id = ?', [$me->userId]));
        self::assertSame('Ben Ali', $this->value('SELECT last_name FROM user WHERE id = ?', [$me->userId]));
        self::assertNull($this->value('SELECT location FROM candidate_profile WHERE id = ?', [$me->candidateId]));
    }

    public function testErrorsOnTheUserAndTheProfileAreReportedTogether(): void
    {
        $me = $this->candidate();

        $this->assertStatus(400, $this->request('PATCH', '/api/candidate-profile/me', $me, ['firstName' => '', 'phone' => 'x']));
        $errors = $this->json()['errors'];

        self::assertArrayHasKey('firstName', $errors);
        self::assertArrayHasKey('phone', $errors);
    }

    public function testAnEmptyOrMalformedBodyIsRejected(): void
    {
        $me = $this->candidate();

        $this->assertValidationError('body', $this->request('PATCH', '/api/candidate-profile/me', $me, []));
        $this->assertStatus(400, $this->request('PATCH', '/api/candidate-profile/me', $me, '{"bio": '));
    }

    public function testOnlyCandidatesUseTheCandidateProfile(): void
    {
        $this->assertStatus(403, $this->request('GET', '/api/candidate-profile/me', $this->company()));
        $this->assertStatus(403, $this->request('PATCH', '/api/candidate-profile/me', $this->company(), ['bio' => 'x']));
        $this->assertStatus(403, $this->request('PATCH', '/api/candidate-profile/me', $this->admin(), ['bio' => 'x']));
        $this->assertStatus(401, $this->request('PATCH', '/api/candidate-profile/me', null, ['bio' => 'x']));
        $this->assertStatus(401, $this->request('GET', '/api/candidate-profile/me'));
    }

    public function testACandidateAccountWithoutProfileIsRefused(): void
    {
        $this->assertStatus(403, $this->request('PATCH', '/api/candidate-profile/me', $this->userWithoutProfile('np@test.local', 'ROLE_CLIENT'), ['bio' => 'x']));
    }

    public function testEachCandidateOnlyEditsTheirOwnProfile(): void
    {
        $me = $this->candidate('me@test.local');
        $other = $this->candidate('other@test.local');

        $this->request('PATCH', '/api/candidate-profile/me', $me, ['bio' => 'Mine']);

        self::assertSame('Mine', $this->value('SELECT bio FROM candidate_profile WHERE id = ?', [$me->candidateId]));
        self::assertNull($this->value('SELECT bio FROM candidate_profile WHERE id = ?', [$other->candidateId]));
    }

    // ------------------------------------------------------------------ company

    public function testACompanyReadsTheirProfile(): void
    {
        $me = $this->company('me@test.local', 'Acme');

        $this->assertStatus(200, $this->request('GET', '/api/company-profile/me', $me));

        self::assertSame([
            'id' => $me->companyId, 'companyName' => 'Acme', 'description' => null,
            'phone' => null, 'location' => null, 'hasLogo' => false,
        ], $this->json());
    }

    public function testACompanyEditsTheirProfile(): void
    {
        $me = $this->company();

        $this->assertStatus(200, $this->request('PATCH', '/api/company-profile/me', $me, self::COMPANY_EDIT));

        foreach (self::COMPANY_EDIT as $field => $value) {
            self::assertSame($value, $this->json()[$field], $field);
        }
        self::assertSame('Acme SARL', $this->value('SELECT company_name FROM company_profile WHERE id = ?', [$me->companyId]));
    }

    public static function forbiddenCompanyFields(): iterable
    {
        yield 'id' => ['id', 5];
        yield 'userId' => ['userId', 1];
        yield 'logoPath' => ['logoPath', '../x'];
        yield 'sector' => ['sector', 'x'];
        yield 'website' => ['website', 'https://evil.example'];
        yield 'status' => ['status', 'verified'];
    }

    #[DataProvider('forbiddenCompanyFields')]
    public function testACompanyCannotSendFieldsOutsideTheWhitelist(string $field, mixed $value): void
    {
        $me = $this->company('me@test.local', 'Acme');

        $this->assertValidationError($field, $this->request('PATCH', '/api/company-profile/me', $me, [$field => $value, 'companyName' => 'Hacked']));

        self::assertSame('Acme', $this->value('SELECT company_name FROM company_profile WHERE id = ?', [$me->companyId]));
        self::assertNull($this->value('SELECT logo_path FROM company_profile WHERE id = ?', [$me->companyId]));
        self::assertSame($me->userId, (int) $this->value('SELECT user_id FROM company_profile WHERE id = ?', [$me->companyId]));
    }

    public static function invalidCompanyEdits(): iterable
    {
        yield 'blank name' => [['companyName' => ''], 'companyName'];
        yield 'whitespace-only name' => [['companyName' => '  '], 'companyName'];
        yield 'null name' => [['companyName' => null], 'companyName'];
        yield 'name over 255 characters' => [['companyName' => str_repeat('a', 256)], 'companyName'];
        yield 'description over 5000 characters' => [['description' => str_repeat('a', 5001)], 'description'];
        yield 'invalid phone' => [['phone' => '12'], 'phone'];
        yield 'location over 255 characters' => [['location' => str_repeat('a', 256)], 'location'];
    }

    #[DataProvider('invalidCompanyEdits')]
    public function testInvalidCompanyEditsAreRejectedAndNothingIsSaved(array $edit, string $field): void
    {
        $me = $this->company('me@test.local', 'Acme');

        $this->assertValidationError($field, $this->request('PATCH', '/api/company-profile/me', $me, $edit + ['location' => 'Changed']));

        self::assertSame('Acme', $this->value('SELECT company_name FROM company_profile WHERE id = ?', [$me->companyId]));
        self::assertNull($this->value('SELECT location FROM company_profile WHERE id = ?', [$me->companyId]));
    }

    public function testOnlyCompaniesUseTheCompanyProfile(): void
    {
        $this->assertStatus(403, $this->request('GET', '/api/company-profile/me', $this->candidate()));
        $this->assertStatus(403, $this->request('PATCH', '/api/company-profile/me', $this->candidate(), ['companyName' => 'x']));
        $this->assertStatus(401, $this->request('PATCH', '/api/company-profile/me', null, ['companyName' => 'x']));
        $this->assertStatus(403, $this->request('PATCH', '/api/company-profile/me', $this->userWithoutProfile('np@test.local', 'ROLE_ENTERPRISE'), ['companyName' => 'x']));
    }

    public function testEachCompanyOnlyEditsItsOwnProfile(): void
    {
        $a = $this->company('a@test.local', 'A Corp');
        $b = $this->company('b@test.local', 'B Corp');

        $this->assertStatus(200, $this->request('PATCH', '/api/company-profile/me', $b, ['companyName' => 'B Renamed']));

        self::assertSame('A Corp', $this->value('SELECT company_name FROM company_profile WHERE id = ?', [$a->companyId]));
        self::assertSame('B Renamed', $this->value('SELECT company_name FROM company_profile WHERE id = ?', [$b->companyId]));
    }
}
