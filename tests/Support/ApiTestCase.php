<?php

namespace App\Tests\Support;

use App\Entity\Application;
use App\Entity\CandidateProfile;
use App\Entity\CompanyProfile;
use App\Entity\Conversation;
use App\Entity\JobOffer;
use App\Entity\Message;
use App\Entity\Notification;
use App\Entity\SavedOffer;
use App\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Base class of the functional suite. Every test starts from:
 * - empty tables in the SQLite test database (var/test/test.db, see tests/bootstrap.php),
 * - an empty upload folder (var/test/uploads),
 * - fresh login-throttling and registration rate-limit counters.
 */
abstract class ApiTestCase extends WebTestCase
{
    public const PASSWORD = 'secret123';

    protected KernelBrowser $client;

    /** @var array<string, Actor> users created in the current test, by email */
    private array $actors = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();

        $this->resetDatabase();
        static::getContainer()->get('cache.rate_limiter')->clear();
        (new Filesystem())->remove($this->uploadDir());
    }

    // ------------------------------------------------------------------ requests

    /**
     * Sends a JSON request. $body may be an array (encoded) or a raw string (sent as-is).
     */
    protected function request(string $method, string $uri, ?Actor $as = null, array|string|null $body = null, array $server = []): Response
    {
        $server += ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($as) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$as->token;
        }

        $content = \is_array($body) ? json_encode($body, \JSON_THROW_ON_ERROR) : $body;
        $this->forgetLoadedEntities();
        $this->client->request($method, $uri, [], [], $server, $content);

        return $this->client->getResponse();
    }

    /**
     * Uploads a copy of $fixture as the multipart field $field, with the client-side name and
     * type a browser (or an attacker) would send.
     */
    protected function upload(
        string $uri,
        ?Actor $as,
        string $fixture,
        string $clientName,
        string $clientType,
        string $field = 'file',
        ?int $contentLength = null,
        int $error = \UPLOAD_ERR_OK,
    ): Response {
        // UploadedFile::move() takes the file away: always upload a copy.
        $copy = tempnam(sys_get_temp_dir(), 'upl');
        copy($fixture, $copy);

        $server = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) ($contentLength ?? filesize($fixture) + 300)];
        if ($as) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$as->token;
        }

        $file = new UploadedFile($copy, $clientName, $clientType, $error, true);
        $this->forgetLoadedEntities();
        $this->client->request('POST', $uri, [], [$field => $file], $server);

        return $this->client->getResponse();
    }

    /**
     * @return array<mixed>
     */
    protected function json(?Response $response = null): array
    {
        $response ??= $this->client->getResponse();
        $data = json_decode((string) $response->getContent(), true);
        self::assertIsArray($data, 'Response is not a JSON object/array: '.$response->getContent());

        return $data;
    }

    protected function assertStatus(int $expected, ?Response $response = null): void
    {
        $response ??= $this->client->getResponse();
        $content = (string) $response->getContent();
        $shown = preg_match('//u', $content) ? substr($content, 0, 600) : '<'.\strlen($content).' bytes of binary content>';

        self::assertSame($expected, $response->getStatusCode(), "Unexpected status. Body: $shown");
    }

    protected function assertValidationError(string $field, ?Response $response = null): void
    {
        $this->assertStatus(400, $response);
        self::assertArrayHasKey($field, $this->json($response)['errors'] ?? [], 'Expected a validation error on "'.$field.'"');
    }

    // ------------------------------------------------------------------ fixtures

    protected function admin(string $email = 'admin@test.local'): Actor
    {
        return $this->createActor($email, 'ROLE_ADMIN');
    }

    protected function candidate(string $email = 'candidate@test.local', string $firstName = 'Cand', string $lastName = 'Idate'): Actor
    {
        return $this->createActor($email, 'ROLE_CLIENT', $firstName, $lastName);
    }

    protected function company(string $email = 'company@test.local', string $companyName = 'Acme'): Actor
    {
        return $this->createActor($email, 'ROLE_ENTERPRISE', companyName: $companyName);
    }

    /**
     * A user with a role but without the matching profile (an inconsistent account).
     */
    protected function userWithoutProfile(string $email, string $role): Actor
    {
        return $this->createActor($email, $role, withProfile: false);
    }

    protected function createActor(
        string $email,
        string $role,
        string $firstName = 'First',
        string $lastName = 'Last',
        string $companyName = 'Acme',
        bool $withProfile = true,
    ): Actor {
        // Asking twice for the same email (e.g. $this->admin()) returns the same user.
        if (isset($this->actors[$email])) {
            return $this->actors[$email];
        }

        $em = $this->em();

        $user = (new User())
            ->setEmail($email)
            ->setFirstName($firstName)
            ->setLastName($lastName)
            ->setRoles([$role]);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD));
        $em->persist($user);

        $candidate = $company = null;
        if ($withProfile && 'ROLE_CLIENT' === $role) {
            $candidate = (new CandidateProfile())->setUser($user);
            $em->persist($candidate);
        } elseif ($withProfile && 'ROLE_ENTERPRISE' === $role) {
            $company = (new CompanyProfile())->setUser($user)->setCompanyName($companyName);
            $em->persist($company);
        }
        $em->flush();

        return $this->actors[$email] = new Actor(
            $user->getId(),
            $email,
            static::getContainer()->get(JWTTokenManagerInterface::class)->create($user),
            $candidate?->getId(),
            $company?->getId(),
        );
    }

    protected function offer(Actor $company, string $status = JobOffer::STATUS_APPROVED, string $title = 'Backend developer'): int
    {
        $em = $this->em();
        $offer = (new JobOffer())
            ->setCompany($em->getReference(CompanyProfile::class, $company->companyId))
            ->setTitle($title)
            ->setDescription('Build APIs')
            ->setLocation('Tunis')
            ->setContractType('CDI')
            ->setStatus($status)
            ->setCreatedAt(new \DateTimeImmutable());
        $em->persist($offer);
        $em->flush();

        return $offer->getId();
    }

    protected function application(Actor $candidate, int $offerId, string $status = 'pending'): int
    {
        $em = $this->em();
        $application = (new Application())
            ->setCandidate($em->getReference(CandidateProfile::class, $candidate->candidateId))
            ->setJobOffer($em->getReference(JobOffer::class, $offerId))
            ->setStatus($status)
            ->setAppliedAt(new \DateTimeImmutable());
        $em->persist($application);
        $em->flush();

        return $application->getId();
    }

    protected function savedOffer(Actor $candidate, int $offerId): int
    {
        $em = $this->em();
        $saved = (new SavedOffer())
            ->setCandidate($em->getReference(CandidateProfile::class, $candidate->candidateId))
            ->setJobOffer($em->getReference(JobOffer::class, $offerId))
            ->setSavedAt(new \DateTimeImmutable());
        $em->persist($saved);
        $em->flush();

        return $saved->getId();
    }

    protected function notification(Actor $user, string $message = 'Hello', bool $isRead = false): int
    {
        $em = $this->em();
        $notification = (new Notification())
            ->setUser($em->getReference(User::class, $user->userId))
            ->setMessage($message)
            ->setIsRead($isRead)
            ->setCreatedAt(new \DateTimeImmutable());
        $em->persist($notification);
        $em->flush();

        return $notification->getId();
    }

    protected function conversation(Actor $candidate, Actor $company): int
    {
        $em = $this->em();
        $conversation = (new Conversation())
            ->setCandidate($em->getReference(CandidateProfile::class, $candidate->candidateId))
            ->setCompany($em->getReference(CompanyProfile::class, $company->companyId))
            ->setCreatedAt(new \DateTimeImmutable());
        $em->persist($conversation);
        $em->flush();

        return $conversation->getId();
    }

    protected function message(int $conversationId, Actor $sender, string $content = 'Hi'): int
    {
        $em = $this->em();
        $message = (new Message())
            ->setConversation($em->getReference(Conversation::class, $conversationId))
            ->setSender($em->getReference(User::class, $sender->userId))
            ->setContent($content)
            ->setSentAt(new \DateTimeImmutable());
        $em->persist($message);
        $em->flush();

        return $message->getId();
    }

    // ------------------------------------------------------------------ database & files

    protected function db(): Connection
    {
        return static::getContainer()->get('doctrine.dbal.default_connection');
    }

    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get('doctrine.orm.entity_manager');
    }

    protected function rowCount(string $table, string $where = '1 = 1', array $params = []): int
    {
        return (int) $this->db()->fetchOne("SELECT COUNT(*) FROM \"$table\" WHERE $where", $params);
    }

    protected function value(string $sql, array $params = []): mixed
    {
        return $this->db()->fetchOne($sql, $params);
    }

    protected function uploadDir(string $kind = ''): string
    {
        return static::getContainer()->getParameter('kernel.project_dir').'/var/test/uploads'.('' !== $kind ? '/'.$kind : '');
    }

    /**
     * Stored files of one kind (photos, logos, cvs), without the folder's .htaccess.
     *
     * @return list<string>
     */
    protected function storedFiles(string $kind): array
    {
        $files = glob($this->uploadDir($kind).'/{,.}*', \GLOB_BRACE) ?: [];

        return array_values(array_filter(
            array_map('basename', $files),
            fn (string $f) => !\in_array($f, ['.', '..', '.htaccess'], true),
        ));
    }

    /**
     * The first request of a test runs in the kernel that built the fixtures. Clearing the entity
     * manager makes it load everything from the database, like a real request would, instead of
     * reusing fixture objects whose inverse collections (offer->applications...) were never filled.
     */
    private function forgetLoadedEntities(): void
    {
        $this->em()->clear();
    }

    private function resetDatabase(): void
    {
        $connection = $this->db();
        $tables = $connection->fetchFirstColumn("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'");

        $connection->executeStatement('PRAGMA foreign_keys = OFF');
        foreach ($tables as $table) {
            $connection->executeStatement("DELETE FROM \"$table\"");
        }
        if ($connection->fetchOne("SELECT COUNT(*) FROM sqlite_master WHERE name = 'sqlite_sequence'")) {
            $connection->executeStatement('DELETE FROM sqlite_sequence');
        }
        $connection->executeStatement('PRAGMA foreign_keys = ON');

        $this->em()->clear();
    }
}
