<?php

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Twig\Extension\EscaperExtension;

/**
 * Spot-checks for SQL injection and XSS, static guards on the code and templates, and the
 * Subresource Integrity of the CDN scripts.
 */
final class SecurityTest extends ApiTestCase
{
    private const SQL_PAYLOADS = [
        "' OR '1'='1",
        "admin@test.local' --",
        "x'); DELETE FROM job_offer; --",
        "'; DROP TABLE user; --",
        '1 OR 1=1',
        "\" OR \"\"=\"",
    ];

    private const XSS = '<script>alert("x")</script><img src=x onerror=alert(1)>';

    // ------------------------------------------------------------------ SQL injection

    public static function sqlPayloads(): iterable
    {
        foreach (self::SQL_PAYLOADS as $payload) {
            yield $payload => [$payload];
        }
    }

    #[DataProvider('sqlPayloads')]
    public function testSqlInLoginCredentialsDoesNotAuthenticate(string $payload): void
    {
        $this->candidate('admin@test.local');

        $this->assertStatus(401, $this->request('POST', '/api/login_check', body: ['email' => $payload, 'password' => $payload]));
        self::assertArrayNotHasKey('token', $this->json());
        $this->assertStatus(401, $this->request('POST', '/api/login_check', body: ['email' => 'admin@test.local', 'password' => $payload]));
    }

    #[DataProvider('sqlPayloads')]
    public function testSqlInTextFieldsIsStoredAsPlainText(string $payload): void
    {
        $company = $this->company();
        $kept = $this->offer($company, title: 'Kept');

        $this->assertStatus(201, $this->request('POST', '/api/job-offers', $company, ['title' => $payload, 'description' => $payload, 'location' => 'Tunis', 'contractType' => 'CDI']));
        $created = $this->json()['id'];
        $this->assertStatus(200, $this->request('PATCH', '/api/company-profile/me', $company, ['description' => $payload]));

        self::assertSame($payload, $this->value('SELECT title FROM job_offer WHERE id = ?', [$created]));
        self::assertSame($payload, $this->value('SELECT description FROM company_profile WHERE id = ?', [$company->companyId]));
        self::assertSame(2, $this->rowCount('job_offer'), 'No row was deleted');
        self::assertSame('Kept', $this->value('SELECT title FROM job_offer WHERE id = ?', [$kept]));
        self::assertSame(1, $this->rowCount('user'), 'The user table is intact');
    }

    public function testSqlInARegistrationEmailIsRejectedAsInvalid(): void
    {
        $this->assertValidationError('email', $this->request('POST', '/api/register', body: [
            'email' => "x' OR '1'='1", 'password' => 'secret123', 'firstName' => 'A', 'lastName' => 'B', 'accountType' => 'candidate',
        ]));
        self::assertSame(0, $this->rowCount('user'));
    }

    public function testRouteIdsOnlyAcceptDigits(): void
    {
        $id = $this->offer($this->company());
        $admin = $this->admin();

        $this->assertStatus(404, $this->request('GET', '/api/job-offers/'.rawurlencode("$id OR 1=1")));
        $this->assertStatus(404, $this->request('GET', '/api/job-offers/'.rawurlencode("$id; DROP TABLE job_offer")));
        $this->assertStatus(404, $this->request('DELETE', '/api/applications/'.rawurlencode('1 OR 1=1'), $admin));
        self::assertSame(1, $this->rowCount('job_offer'));
    }

    public function testIdsInJsonBodiesMustBeIntegers(): void
    {
        $company = $this->company();

        $this->assertValidationError('candidateId', $this->request('POST', '/api/conversations', $company, ['candidateId' => '1 OR 1=1']));
        $this->assertValidationError('jobOfferId', $this->request('POST', '/api/saved-offers', $this->candidate(), ['jobOfferId' => "1' OR '1'='1"]));
        // An object instead of an id must not become a new, unsaved entity either.
        $this->assertValidationError('candidateId', $this->request('POST', '/api/conversations', $company, ['candidateId' => ['id' => 1, 'bio' => 'x']]));
        $this->assertValidationError('skillIds[0]', $this->request('POST', '/api/job-offers', $company, ['title' => 'T', 'description' => 'D', 'location' => 'L', 'contractType' => 'C', 'skillIds' => ['1 OR 1=1']]));
        self::assertSame(0, $this->rowCount('conversation'));
        self::assertSame(0, $this->rowCount('job_offer'));
        self::assertSame(1, $this->rowCount('candidate_profile'), 'No profile was created from the payload');
    }

    /**
     * Regression guard: every query goes through the ORM / QueryBuilder with bound parameters.
     * Fails if raw SQL or DQL built from variables appears in src/.
     */
    public function testTheCodeHasNoRawOrConcatenatedQueries(): void
    {
        $src = \dirname(__DIR__, 2).'/src';
        $offenders = [];

        $patterns = [
            'raw SQL call' => '/->(createNativeQuery|executeQuery|executeStatement|fetchAllAssociative|fetchOne|exec|query)\s*\(/',
            'DQL with a variable or concatenation' => '/->(createQuery|where|andWhere|orWhere|having|andHaving|orderBy|addOrderBy|groupBy)\(\s*(\$|[^)]*[\'"]\s*\.\s*\$|"[^"]*\$)/',
        ];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ('php' !== $file->getExtension()) {
                continue;
            }
            foreach (file((string) $file) as $number => $line) {
                if (preg_match('#^\s*(//|\*|/\*)#', $line)) {
                    continue;
                }
                foreach ($patterns as $label => $pattern) {
                    if (preg_match($pattern, $line)) {
                        $offenders[] = sprintf('%s:%d (%s): %s', substr((string) $file, \strlen($src) + 1), $number + 1, $label, trim($line));
                    }
                }
            }
        }

        self::assertSame([], $offenders);
    }

    // ------------------------------------------------------------------ XSS: JSON

    public function testUserTextIsHtmlEscapedInJsonResponses(): void
    {
        $me = $this->candidate();

        $this->assertStatus(200, $this->request('PATCH', '/api/candidate-profile/me', $me, ['bio' => self::XSS]));
        $raw = (string) $this->client->getResponse()->getContent();

        self::assertStringStartsWith('application/json', (string) $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringNotContainsString('<script', $raw);
        self::assertStringNotContainsString('<img', $raw);
        self::assertStringContainsString(\chr(92).'u003Cscript'.\chr(92).'u003E', $raw, 'HTML-escaped as \\u003C...');
        self::assertSame(self::XSS, $this->json()['bio'], 'The original text round-trips exactly');
    }

    public function testMessagesAreEscapedToo(): void
    {
        $company = $this->company();
        $candidate = $this->candidate();
        $conversation = $this->conversation($candidate, $company);

        $this->assertStatus(201, $this->request('POST', '/api/messages', $candidate, ['conversationId' => $conversation, 'content' => self::XSS]));
        $this->request('GET', '/api/messages', $company);

        self::assertStringNotContainsString('<script', (string) $this->client->getResponse()->getContent());
        self::assertSame(self::XSS, $this->json()[0]['content']);
    }

    public function testApiErrorsAreJsonAndDoNotReflectTheUrl(): void
    {
        $this->client->request('GET', '/api/'.rawurlencode('<script>alert(1)</script>'), server: ['HTTP_ACCEPT' => 'application/json']);

        $this->assertStatus(404);
        self::assertStringStartsWith('application/json', (string) $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringNotContainsString('<script', (string) $this->client->getResponse()->getContent());
    }

    // ------------------------------------------------------------------ XSS: Twig

    public function testTwigAutoescapingIsOnForHtmlTemplates(): void
    {
        $escaper = static::getContainer()->get('twig')->getExtension(EscaperExtension::class);

        self::assertSame('html', $escaper->getDefaultStrategy('security/login.html.twig'));
    }

    public function testTemplatesNeverDisableEscaping(): void
    {
        $offenders = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2).'/templates', \FilesystemIterator::SKIP_DOTS)) as $file) {
            $content = (string) file_get_contents((string) $file);
            if (preg_match('/\|\s*raw\b|autoescape\s+false/', $content)) {
                $offenders[] = (string) $file;
            }
        }

        self::assertSame([], $offenders);
    }

    public function testTheLoginPageEscapesTheReflectedUsername(): void
    {
        $crawler = $this->client->request('GET', '/login');
        $this->client->submit($crawler->selectButton('Sign in')->form(['_username' => self::XSS, '_password' => 'x']));
        $this->client->followRedirect();
        $html = (string) $this->client->getResponse()->getContent();

        self::assertStringNotContainsString('<script>alert("x")', $html);
        self::assertStringNotContainsString('<img src=x', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testTheRegistrationFormEscapesReflectedInput(): void
    {
        $crawler = $this->client->request('GET', '/register');
        $form = $crawler->selectButton('Register')->form([
            'registration_form[firstName]' => self::XSS,
            'registration_form[lastName]' => self::XSS,
            'registration_form[email]' => 'not-an-email',
            'registration_form[plainPassword]' => 'secret123',
        ]);
        $this->client->submit($form);
        $html = (string) $this->client->getResponse()->getContent();

        self::assertStringNotContainsString('<script>alert("x")', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertSame(0, $this->rowCount('user'));
    }

    // ------------------------------------------------------------------ SRI

    /**
     * @return list<array{tag: string, src: string, integrity: string}>
     */
    private function cdnScripts(): array
    {
        // The two CDN scripts are only rendered when FrankenPHP's hot reload is on.
        $this->client->request('GET', '/login', server: ['FRANKENPHP_HOT_RELOAD' => 'https://localhost/.well-known/mercure']);
        $this->assertStatus(200);

        preg_match_all('/<script\s[^>]*src="(https:\/\/cdn\.jsdelivr\.net\/[^"]+)"[^>]*>/s', (string) $this->client->getResponse()->getContent(), $matches, \PREG_SET_ORDER);

        return array_map(fn (array $m) => [
            'tag' => $m[0],
            'src' => $m[1],
            'integrity' => preg_match('/integrity="([^"]+)"/', $m[0], $i) ? $i[1] : '',
        ], $matches);
    }

    public function testCdnScriptsArePinnedAndCarryIntegrityHashes(): void
    {
        $scripts = $this->cdnScripts();

        self::assertCount(2, $scripts);
        foreach ($scripts as $script) {
            self::assertMatchesRegularExpression('/@\d+\.\d+\.\d+/', $script['src'], 'Pinned to an exact version');
            self::assertMatchesRegularExpression('#^sha384-[A-Za-z0-9+/]{64}$#', $script['integrity']);
            self::assertStringContainsString('crossorigin="anonymous"', $script['tag']);
        }
    }

    public function testNoCdnScriptWithoutHotReload(): void
    {
        $this->client->request('GET', '/login');

        self::assertStringNotContainsString('cdn.jsdelivr.net', (string) $this->client->getResponse()->getContent());
    }

    /**
     * Needs internet access: run with `php bin/phpunit --group network`.
     */
    #[Group('network')]
    public function testIntegrityHashesMatchWhatTheCdnServes(): void
    {
        foreach ($this->cdnScripts() as $script) {
            $body = @file_get_contents($script['src']);
            self::assertNotFalse($body, 'Could not download '.$script['src']);

            self::assertSame($script['integrity'], 'sha384-'.base64_encode(hash('sha384', $body, true)), $script['src']);
        }
    }
}
