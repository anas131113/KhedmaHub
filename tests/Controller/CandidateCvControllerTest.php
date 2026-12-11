<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Repository\CandidateProfileRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class CandidateCvControllerTest extends WebTestCase
{
    private const PROFILE = '/candidate/profile';
    private const CV = self::PROFILE.'/cv';
    private const UPLOAD = self::CV.'/upload';
    private const DOWNLOAD = self::CV.'/download';
    private const DELETE = self::CV.'/delete';

    private array $userIds = [];
    private array $temporaryFiles = [];

    public function testCandidateCanManageOnlyTheirOwnCv(): void
    {
        $client = self::createClient();
        $first = $this->createUser('ROLE_CLIENT');
        $second = $this->createUser('ROLE_CLIENT');
        $enterprise = $this->createUser('ROLE_ENTERPRISE');
        $client->request('GET', self::DOWNLOAD);
        self::assertResponseRedirects();
        self::assertSame('/login', parse_url($client->getResponse()->headers->get('Location'), PHP_URL_PATH));

        $client->loginUser($enterprise);
        $client->request('GET', self::CV);
        self::assertResponseStatusCodeSame(403);
        $client->restart();
        $client->loginUser($first);
        $firstId = $first->getId();

        $client->request('GET', self::PROFILE);
        self::assertSelectorTextContains('main', 'Aucun CV ajouté.');
        $pdf = $this->pdf('CV initial', 3_000_000);
        $this->upload($client, $pdf, '../nom personnel.pdf');
        self::assertResponseRedirects(self::PROFILE, 303);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Votre CV a été ajouté.');
        self::assertSelectorTextContains('main', 'Votre CV est disponible.');

        $filename = $this->reference($firstId);
        self::assertNotNull($filename);
        self::assertMatchesRegularExpression('/\A[a-f0-9]{48}\.pdf\z/', $filename);
        $originalPath = $this->directory($firstId).'/'.$filename;
        self::assertFileExists($originalPath);
        self::assertSame($pdf, file_get_contents($originalPath));
        self::assertStringNotContainsString($filename, $client->getInternalResponse()->getContent());

        $client->request('GET', self::CV);
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertResponseHeaderSame('Content-Disposition', 'inline; filename=CV.pdf');
        $client->request('GET', self::DOWNLOAD);
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=CV.pdf');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertStringContainsString('no-store', $client->getResponse()->headers->get('Cache-Control'));
        self::assertSame($pdf, $client->getInternalResponse()->getContent());

        $this->upload($client, 'Renamed text file', 'renamed.pdf');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Sélectionnez un fichier PDF valide.');
        $this->upload($client, $pdf, 'renamed.exe');
        self::assertResponseStatusCodeSame(422);
        $this->upload($client, $this->pdf('CV trop volumineux', 5_000_000), 'too-large.pdf');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Le fichier ne doit pas dépasser 5 Mo.');
        $this->upload($client, $pdf, 'token.pdf', 'invalid');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Le formulaire a expiré.');
        self::assertSame($filename, $this->reference($firstId));
        self::assertSame($pdf, file_get_contents($originalPath));

        $client->request('GET', self::DELETE);
        self::assertResponseStatusCodeSame(405);
        $client->request('POST', self::DELETE, ['_token' => 'invalid']);
        self::assertResponseRedirects(self::PROFILE, 303);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Le formulaire a expiré.');
        self::assertSame($filename, $this->reference($firstId));

        $replacement = $this->pdf('CV de remplacement');
        $this->upload($client, $replacement, 'remplacement.pdf');
        self::assertResponseRedirects(self::PROFILE, 303);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Votre CV a été remplacé.');
        $newName = $this->reference($firstId);
        self::assertNotNull($newName);
        self::assertNotSame($filename, $newName);
        $replacementPath = $this->directory($firstId).'/'.$newName;
        self::assertFileDoesNotExist($originalPath);
        self::assertSame($replacement, file_get_contents($replacementPath));

        $client->restart();
        $client->loginUser($second);
        $client->request('GET', self::DOWNLOAD.'?id='.$firstId.'&filename='.$newName);
        self::assertResponseStatusCodeSame(404);
        $this->upload($client, $pdf, 'second.pdf', url: self::UPLOAD.'?id='.$firstId);
        self::assertResponseRedirects(self::PROFILE, 303);
        $client->request('GET', self::DOWNLOAD.'?id='.$firstId);
        self::assertSame($pdf, $client->getInternalResponse()->getContent());
        $client->request('GET', self::PROFILE);
        $token = $client->getCrawler()->filter('input[name="_token"]')->attr('value');
        $client->request('POST', self::DELETE.'?id='.$firstId, ['_token' => $token]);
        self::assertResponseRedirects(self::PROFILE, 303);
        self::assertSame($newName, $this->reference($firstId));
        self::assertFileExists($replacementPath);
        self::assertNull($this->reference($second->getId()));

        $client->restart();
        $client->loginUser($first);
        $client->request('GET', self::PROFILE);
        $client->submitForm('Supprimer');
        self::assertResponseRedirects(self::PROFILE, 303);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Votre CV a été supprimé.');
        self::assertNull($this->reference($firstId));
        self::assertFileDoesNotExist($replacementPath);
        $client->request('GET', self::DOWNLOAD);
        self::assertResponseStatusCodeSame(404);
    }

    private function createUser(string $role): User
    {
        $user = (new User())
            ->setFirstName('CV')
            ->setLastName('Test')
            ->setEmail('cv-'.bin2hex(random_bytes(8)).'@example.test')
            ->setPassword('unused-test-password')
            ->setRoles([$role]);

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($user);
        $entityManager->flush();
        $this->userIds[] = $user->getId();

        return $user;
    }

    private function upload(KernelBrowser $client, string $contents, string $name, ?string $token = null, string $url = self::UPLOAD): void
    {
        $client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $token ??= $client->getCrawler()->filter('input[name="candidate_cv[_token]"]')->attr('value');
        $path = tempnam(sys_get_temp_dir(), 'khedmahub-cv-');
        $this->temporaryFiles[] = $path;
        file_put_contents($path, $contents);
        $client->request('POST', $url, ['candidate_cv' => ['_token' => $token]], [
            'candidate_cv' => ['document' => new UploadedFile($path, $name, 'application/pdf', null, true)],
        ]);
    }

    private function reference(int $userId): ?string
    {
        return self::getContainer()->get(CandidateProfileRepository::class)->findOneBy(['user' => $userId])?->getCvPath();
    }

    private function directory(int $userId): string
    {
        return self::getContainer()->getParameter('kernel.project_dir').'/var/candidate-cvs/test/'.$userId;
    }

    private function pdf(string $message, int $padding = 0): string
    {
        // A small one-page PDF with a valid cross-reference table.
        $page = "BT /F1 12 Tf 20 70 Td ($message) Tj ET".str_repeat(' ', $padding);
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 100] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($page)." >>\nstream\n".$page."\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $xref = "xref\n0 6\n0000000000 65535 f \n";
        foreach ($objects as $index => $object) {
            $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }

        return $pdf.$xref."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }

    protected function tearDown(): void
    {
        try {
            $filesystem = new Filesystem();
            $filesystem->remove($this->temporaryFiles);
            if ($this->userIds !== []) {
                $entityManager = self::getContainer()->get(EntityManagerInterface::class);
                foreach ($this->userIds as $userId) {
                    $filesystem->remove($this->directory($userId));
                    $entityManager->remove($entityManager->find(User::class, $userId));
                }
                $entityManager->flush();
            }
        } finally {
            parent::tearDown();
        }
    }
}
