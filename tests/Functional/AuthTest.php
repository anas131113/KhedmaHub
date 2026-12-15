<?php

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Registration (API and form), login, JWT, login throttling and registration rate limiting.
 */
final class AuthTest extends ApiTestCase
{
    private function register(array $override = []): \Symfony\Component\HttpFoundation\Response
    {
        return $this->request('POST', '/api/register', body: $override + [
            'email' => 'new@test.local',
            'password' => 'secret123',
            'firstName' => 'Amira',
            'lastName' => 'Ben Ali',
            'accountType' => 'candidate',
        ]);
    }

    private function login(string $email, string $password = self::PASSWORD): \Symfony\Component\HttpFoundation\Response
    {
        return $this->request('POST', '/api/login_check', body: ['email' => $email, 'password' => $password]);
    }

    // ------------------------------------------------------------------ registration

    public function testRegisterCandidateCreatesUserAndCandidateProfile(): void
    {
        $this->assertStatus(201, $this->register());
        $userId = $this->json()['id'];

        self::assertSame('["ROLE_CLIENT"]', $this->value('SELECT roles FROM user WHERE id = ?', [$userId]));
        self::assertSame(1, $this->rowCount('candidate_profile', 'user_id = ?', [$userId]));
        self::assertSame(0, $this->rowCount('company_profile'));
    }

    public function testRegisterEnterpriseCreatesCompanyProfileNamedAfterTheUser(): void
    {
        $this->assertStatus(201, $this->register(['accountType' => 'enterprise']));
        $userId = $this->json()['id'];

        self::assertSame('["ROLE_ENTERPRISE"]', $this->value('SELECT roles FROM user WHERE id = ?', [$userId]));
        self::assertSame('Amira Ben Ali', $this->value('SELECT company_name FROM company_profile WHERE user_id = ?', [$userId]));
        self::assertSame(0, $this->rowCount('candidate_profile'));
    }

    public function testPasswordIsStoredHashed(): void
    {
        $this->register();

        $hash = $this->value('SELECT password FROM user');
        self::assertNotSame('secret123', $hash);
        self::assertTrue(password_verify('secret123', $hash));
    }

    public function testRegisterCannotChooseItsOwnRoles(): void
    {
        $this->assertStatus(201, $this->register(['roles' => ['ROLE_ADMIN']]));

        self::assertSame('["ROLE_CLIENT"]', $this->value('SELECT roles FROM user'));
    }

    public function testRegisterWithAnExistingEmailIsRejected(): void
    {
        $this->candidate('taken@test.local');

        $this->assertValidationError('email', $this->register(['email' => 'taken@test.local']));
        self::assertSame(1, $this->rowCount('user'));
    }

    public static function invalidRegistrations(): iterable
    {
        yield 'invalid email' => [['email' => 'not-an-email'], 'email'];
        yield 'blank email' => [['email' => ''], 'email'];
        yield 'short password' => [['password' => '123'], 'password'];
        yield 'blank first name' => [['firstName' => ''], 'firstName'];
        yield 'blank last name' => [['lastName' => ''], 'lastName'];
        yield 'unknown account type' => [['accountType' => 'admin'], 'accountType'];
    }

    #[DataProvider('invalidRegistrations')]
    public function testInvalidRegistrationIsRejected(array $override, string $field): void
    {
        $this->assertValidationError($field, $this->register($override));
        self::assertSame(0, $this->rowCount('user'));
    }

    public function testRegisterWithMalformedJsonIsRejected(): void
    {
        $this->assertStatus(400, $this->request('POST', '/api/register', body: '{"email": '));
        self::assertSame(0, $this->rowCount('user'));
    }

    public function testRegisterThroughTheFormCreatesTheAccount(): void
    {
        $crawler = $this->client->request('GET', '/register');
        $form = $crawler->selectButton('Register')->form([
            'registration_form[accountType]' => 'enterprise',
            'registration_form[firstName]' => 'Form',
            'registration_form[lastName]' => 'User',
            'registration_form[email]' => 'form@test.local',
            'registration_form[plainPassword]' => 'secret123',
        ]);
        $form['registration_form[agreeTerms]']->tick();
        $this->client->submit($form);

        self::assertTrue($this->client->getResponse()->isRedirect(), 'Expected a redirect after registering');
        self::assertSame('["ROLE_ENTERPRISE"]', $this->value("SELECT roles FROM user WHERE email = 'form@test.local'"));
    }

    // ------------------------------------------------------------------ login & JWT

    public function testLoginReturnsAWorkingJwt(): void
    {
        $this->candidate('amira@test.local');

        $this->assertStatus(200, $this->login('amira@test.local'));
        $token = $this->json()['token'];

        $payload = json_decode(base64_decode(strtr(explode('.', $token)[1], '-_', '+/')), true);
        self::assertSame('amira@test.local', $payload['username']);
        self::assertContains('ROLE_CLIENT', $payload['roles']);

        $this->client->request('GET', '/api/candidate-profile/me', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
        $this->assertStatus(200);
    }

    public function testLoginWithAWrongPasswordFails(): void
    {
        $this->candidate('amira@test.local');

        $this->assertStatus(401, $this->login('amira@test.local', 'wrong-password'));
        self::assertArrayNotHasKey('token', $this->json());
    }

    public function testLoginWithAnUnknownEmailFails(): void
    {
        $this->assertStatus(401, $this->login('nobody@test.local'));
    }

    public function testProtectedEndpointsNeedAToken(): void
    {
        $this->assertStatus(401, $this->request('GET', '/api/applications'));
    }

    public function testAGarbageTokenIsRejected(): void
    {
        $this->assertStatus(401, $this->request('GET', '/api/applications', server: ['HTTP_AUTHORIZATION' => 'Bearer not.a.jwt']));
    }

    public function testATamperedTokenIsRejected(): void
    {
        $candidate = $this->candidate();
        [$header, $payload, $signature] = explode('.', $candidate->token);

        // Promote the user to admin in the payload, keeping the original signature.
        $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
        $claims['roles'] = ['ROLE_ADMIN'];
        $forged = $header.'.'.rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=').'.'.$signature;

        $this->assertStatus(401, $this->request('GET', '/api/interviews', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$forged]));
    }

    // ------------------------------------------------------------------ login throttling

    public function testApiLoginIsThrottledAfterFiveFailures(): void
    {
        $this->candidate('victim@test.local');

        for ($i = 1; $i <= 5; ++$i) {
            $this->assertStatus(401, $this->login('victim@test.local', 'wrong-password'));
        }

        $this->assertStatus(429, $this->login('victim@test.local', 'wrong-password'));
        self::assertSame('60', $this->client->getResponse()->headers->get('Retry-After'));
        self::assertStringContainsString('Too many failed login attempts', $this->json()['message']);

        // Locked even with the right password...
        $this->assertStatus(429, $this->login('victim@test.local'));
    }

    public function testThrottlingIsPerAccountAndDoesNotLockOtherUsers(): void
    {
        $this->candidate('victim@test.local');
        $this->candidate('other@test.local');

        for ($i = 1; $i <= 6; ++$i) {
            $this->login('victim@test.local', 'wrong-password');
        }

        $this->assertStatus(200, $this->login('other@test.local'));
    }

    public function testFormLoginIsThrottledAfterFiveFailures(): void
    {
        $this->candidate('victim@test.local');

        for ($i = 1; $i <= 6; ++$i) {
            $crawler = $this->client->request('GET', '/login');
            $this->client->submit($crawler->selectButton('Sign in')->form([
                '_username' => 'victim@test.local',
                '_password' => 'wrong-password',
            ]));
            $error = trim($this->client->followRedirect()->filter('.alert-danger')->text(''));

            if ($i <= 5) {
                self::assertSame('Invalid credentials.', $error, "Attempt $i");
            }
        }

        self::assertStringContainsString('Too many failed login attempts', $error);
    }

    public function testFormLoginSucceedsWithTheRightPassword(): void
    {
        $this->candidate('amira@test.local');

        $crawler = $this->client->request('GET', '/login');
        $this->client->submit($crawler->selectButton('Sign in')->form([
            '_username' => 'amira@test.local',
            '_password' => self::PASSWORD,
        ]));

        self::assertTrue($this->client->getResponse()->isRedirect());
        self::assertStringNotContainsString('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    // ------------------------------------------------------------------ registration rate limit

    public function testRegistrationIsLimitedToTenAttemptsPerIpPerHour(): void
    {
        for ($i = 1; $i <= 8; ++$i) {
            $this->assertStatus(201, $this->register(['email' => "user$i@test.local"]));
        }
        // Failed attempts count too.
        $this->assertStatus(400, $this->register(['email' => 'user1@test.local']));
        $this->assertStatus(400, $this->register(['email' => 'bad', 'password' => '1']));

        $this->assertStatus(429, $this->register(['email' => 'user11@test.local']));
        self::assertGreaterThan(0, (int) $this->client->getResponse()->headers->get('Retry-After'));
        self::assertStringContainsString('Too many registration attempts', $this->json()['message']);
        self::assertSame(8, $this->rowCount('user'));
    }

    public function testTheRegistrationFormSharesTheApiBudget(): void
    {
        for ($i = 1; $i <= 10; ++$i) {
            $this->register(['email' => "user$i@test.local"]);
        }

        $crawler = $this->client->request('GET', '/register');
        $form = $crawler->selectButton('Register')->form([
            'registration_form[accountType]' => 'candidate',
            'registration_form[firstName]' => 'Form',
            'registration_form[lastName]' => 'User',
            'registration_form[email]' => 'form@test.local',
            'registration_form[plainPassword]' => 'secret123',
        ]);
        $form['registration_form[agreeTerms]']->tick();
        $this->client->submit($form);

        $this->assertStatus(429);
        self::assertStringContainsString('Too many registration attempts', (string) $this->client->getResponse()->getContent());
        self::assertSame(0, $this->rowCount('user', "email = 'form@test.local'"));
    }

    public function testRegistrationLimitDoesNotAffectLogin(): void
    {
        $this->candidate('amira@test.local');
        for ($i = 1; $i <= 11; ++$i) {
            $this->register(['email' => "user$i@test.local"]);
        }

        $this->assertStatus(200, $this->login('amira@test.local'));
    }
}
