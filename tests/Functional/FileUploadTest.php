<?php

namespace App\Tests\Functional;

use App\Tests\Support\Actor;
use App\Tests\Support\ApiTestCase;
use App\Tests\Support\FileFixtures;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Photo, logo and CV uploads: real type from the content, size limits, random names outside
 * public/, GD re-encoding (hidden payloads stripped, EXIF orientation applied), one current
 * file per profile, and who may download what.
 */
final class FileUploadTest extends ApiTestCase
{
    private const GENERATED_NAME = '/^[a-f0-9]{32}\.(png|jpg|webp|pdf)$/';

    /** Body of the last response, including file downloads (BinaryFileResponse::getContent() is false). */
    private function body(): string
    {
        return (string) $this->client->getInternalResponse()->getContent();
    }

    private function photoPath(Actor $candidate): ?string
    {
        return $this->value('SELECT photo_path FROM candidate_profile WHERE id = ?', [$candidate->candidateId]) ?: null;
    }

    private function cvPath(Actor $candidate): ?string
    {
        return $this->value('SELECT cv_path FROM candidate_profile WHERE id = ?', [$candidate->candidateId]) ?: null;
    }

    private function logoPath(Actor $company): ?string
    {
        return $this->value('SELECT logo_path FROM company_profile WHERE id = ?', [$company->companyId]) ?: null;
    }

    /**
     * @return list<string> every file under public/
     */
    private function publicFiles(): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
            static::getContainer()->getParameter('kernel.project_dir').'/public',
            \FilesystemIterator::SKIP_DOTS,
        ));
        foreach ($iterator as $file) {
            $files[] = (string) $file;
        }
        sort($files);

        return $files;
    }

    // ------------------------------------------------------------------ photo: accepted files

    public function testACandidateUploadsAPhoto(): void
    {
        $me = $this->candidate();

        $this->assertStatus(200, $this->upload('/api/candidate-profile/me/photo', $me, FileFixtures::png(), 'me.png', 'image/png'));
        $data = $this->json();

        self::assertTrue($data['hasPhoto']);
        self::assertStringNotContainsStringIgnoringCase('path', (string) $this->client->getResponse()->getContent(), 'No stored path is exposed');

        $stored = $this->photoPath($me);
        self::assertMatchesRegularExpression(self::GENERATED_NAME, (string) $stored);
        self::assertStringEndsWith('.png', $stored);
        self::assertSame([$stored], $this->storedFiles('photos'));
    }

    public static function acceptedImages(): iterable
    {
        yield 'PNG' => ['png', 'image/png'];
        yield 'JPEG' => ['jpeg', 'image/jpeg'];
        yield 'WebP' => ['webp', 'image/webp'];
    }

    #[DataProvider('acceptedImages')]
    public function testEachWhitelistedImageTypeIsAccepted(string $fixture, string $mime): void
    {
        $me = $this->candidate();

        $this->assertStatus(200, $this->upload('/api/candidate-profile/me/photo', $me, FileFixtures::$fixture(), 'photo', $mime));

        $stored = $this->uploadDir('photos').'/'.$this->photoPath($me);
        self::assertSame($mime, getimagesize($stored)['mime']);
    }

    public function testTheTypeComesFromTheContentNotTheClient(): void
    {
        $me = $this->candidate();

        // A real JPEG, announced as a PHP script.
        $this->assertStatus(200, $this->upload('/api/candidate-profile/me/photo', $me, FileFixtures::jpeg(), 'evil.php', 'application/x-php'));

        self::assertMatchesRegularExpression('/^[a-f0-9]{32}\.jpg$/', (string) $this->photoPath($me));
    }

    public function testANewPhotoReplacesAndDeletesTheOldOne(): void
    {
        $me = $this->candidate();
        $this->upload('/api/candidate-profile/me/photo', $me, FileFixtures::png(), 'a.png', 'image/png');
        $first = $this->photoPath($me);

        $this->assertStatus(200, $this->upload('/api/candidate-profile/me/photo', $me, FileFixtures::webp(), 'b.webp', 'image/webp'));
        $second = $this->photoPath($me);

        self::assertNotSame($first, $second);
        self::assertSame([$second], $this->storedFiles('photos'));
    }

    public function testTheClientFileNameIsNeverUsed(): void
    {
        $me = $this->candidate();
        $publicBefore = $this->publicFiles();

        $this->assertStatus(200, $this->upload('/api/candidate-profile/me/photo', $me, FileFixtures::png(), '../../../public/shell.php', 'image/png'));

        self::assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', (string) $this->photoPath($me));
        self::assertSame($publicBefore, $this->publicFiles(), 'Nothing is written under public/');
        self::assertFileDoesNotExist(static::getContainer()->getParameter('kernel.project_dir').'/public/shell.php');
    }

    // ------------------------------------------------------------------ re-encoding

    public function testAPhpPayloadAppendedToAValidPngIsStripped(): void
    {
        $me = $this->candidate();

        $this->assertStatus(200, $this->upload('/api/candidate-profile/me/photo', $me, FileFixtures::pngPolyglot(), 'p.png', 'image/png'));

        $stored = (string) file_get_contents($this->uploadDir('photos').'/'.$this->photoPath($me));
        self::assertStringNotContainsString('<?php', $stored);
        self::assertStringNotContainsString('PWNED', $stored);
        self::assertSame('image/png', getimagesizefromstring($stored)['mime']);
    }

    public function testAPhpPayloadInAJpegCommentIsStripped(): void
    {
        $me = $this->candidate();
        self::assertStringContainsString('PWNED', (string) file_get_contents(FileFixtures::jpegWithCommentPayload()));

        $this->assertStatus(200, $this->upload('/api/candidate-profile/me/photo', $me, FileFixtures::jpegWithCommentPayload(), 'c.jpg', 'image/jpeg'));

        $stored = (string) file_get_contents($this->uploadDir('photos').'/'.$this->photoPath($me));
        self::assertStringNotContainsString('PWNED', $stored);
        self::assertSame('image/jpeg', getimagesizefromstring($stored)['mime']);
    }

    public function testTheUploadedBytesAreNeverStoredAsIs(): void
    {
        $me = $this->candidate();

        $this->upload('/api/candidate-profile/me/photo', $me, FileFixtures::png(), 'a.png', 'image/png');

        self::assertNotSame(
            file_get_contents(FileFixtures::png()),
            file_get_contents($this->uploadDir('photos').'/'.$this->photoPath($me)),
        );
    }

    // ------------------------------------------------------------------ EXIF orientation

    public static function exifSamples(): iterable
    {
        foreach (['Portrait', 'Landscape'] as $shape) {
            for ($orientation = 1; $orientation <= 8; ++$orientation) {
                yield "$shape, orientation $orientation" => [$shape, $orientation];
            }
        }
    }

    #[DataProvider('exifSamples')]
    public function testPhotosAreStoredUprightWhateverTheirExifOrientation(string $shape, int $orientation): void
    {
        $me = $this->candidate();
        $sample = FileFixtures::exifSample("{$shape}_$orientation.jpg");
        self::assertSame($orientation, (int) (@exif_read_data($sample)['Orientation'] ?? 0), 'Fixture carries the expected tag');

        $this->assertStatus(200, $this->upload('/api/candidate-profile/me/photo', $me, $sample, 'phone.jpg', 'image/jpeg'));
        $this->request('GET', "/api/candidate-profile/{$me->candidateId}/photo", $me);
        $this->assertStatus(200);
        $served = $this->body();

        // Each decoded photo takes ~9 MB, so it is reduced to a small fingerprint and freed at once.
        $upright = self::fingerprint(file_get_contents(FileFixtures::exifSample("{$shape}_1.jpg")));
        $result = self::fingerprint($served);

        self::assertSame($upright['size'], $result['size'], 'Same dimensions as the upright original');
        self::assertLessThan(8, self::difference($result, $upright), 'Same picture as the upright original');

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($served));
        self::assertLessThanOrEqual(1, (int) (\is_array($exif) ? ($exif['Orientation'] ?? 1) : 1), 'No orientation tag left for browsers to apply twice');

        if ($orientation > 1) {
            // Control: the same file decoded while ignoring its tag is NOT upright, so the check above can fail.
            self::assertGreaterThan(20, self::difference(self::fingerprint(file_get_contents($sample)), $upright));
        }
    }

    /**
     * Dimensions plus a 12x12 grid of average colours, which survives JPEG re-compression.
     * GD ignores the EXIF tag, so this is the image as its pixels are stored.
     *
     * @return array{size: array{int, int}, cells: list<array{int, int, int}>}
     */
    private static function fingerprint(string $bytes): array
    {
        $image = imagecreatefromstring($bytes);
        self::assertInstanceOf(\GdImage::class, $image);
        $size = [imagesx($image), imagesy($image)];

        $small = imagecreatetruecolor(12, 12);
        imagecopyresampled($small, $image, 0, 0, 0, 0, 12, 12, $size[0], $size[1]);
        unset($image);

        $cells = [];
        for ($y = 0; $y < 12; ++$y) {
            for ($x = 0; $x < 12; ++$x) {
                $c = imagecolorat($small, $x, $y);
                $cells[] = [($c >> 16) & 255, ($c >> 8) & 255, $c & 255];
            }
        }

        return ['size' => $size, 'cells' => $cells];
    }

    /**
     * Mean absolute colour difference (0-255) between two fingerprints; 255 when the shapes differ.
     */
    private static function difference(array $a, array $b): float
    {
        if ($a['size'] !== $b['size']) {
            return 255.0;
        }

        $sum = 0;
        foreach (array_map(null, $a['cells'], $b['cells']) as [$p, $q]) {
            $sum += abs($p[0] - $q[0]) + abs($p[1] - $q[1]) + abs($p[2] - $q[2]);
        }

        return $sum / (144 * 3);
    }

    // ------------------------------------------------------------------ photo: refused files

    public static function refusedPhotos(): iterable
    {
        yield 'PHP script named avatar.jpg' => ['phpScript', 'avatar.jpg', 'image/jpeg'];
        yield 'HTML page named a.png' => ['html', 'a.png', 'image/png'];
        yield 'GIF (not whitelisted)' => ['gif', 'a.gif', 'image/gif'];
        yield 'PDF named photo.png' => ['pdf', 'photo.png', 'image/png'];
    }

    #[DataProvider('refusedPhotos')]
    public function testFilesThatAreNotWhitelistedImagesAreRefused(string $fixture, string $clientName, string $clientType): void
    {
        $me = $this->candidate();
        $this->upload('/api/candidate-profile/me/photo', $me, FileFixtures::png(), 'current.png', 'image/png');
        $current = $this->photoPath($me);

        $this->assertStatus(415, $this->upload('/api/candidate-profile/me/photo', $me, FileFixtures::$fixture(), $clientName, $clientType));

        self::assertSame($current, $this->photoPath($me), 'The current photo is kept');
        self::assertSame([$current], $this->storedFiles('photos'), 'Nothing else is stored');
    }

    public function testAnImageJustOverTheLimitIsRefusedByItsRealSize(): void
    {
        $me = $this->candidate();

        // Declared length within the early cut-off: only the real-size check can refuse it.
        $this->assertStatus(413, $this->upload('/api/candidate-profile/me/photo', $me, FileFixtures::pngOfSize(2 * 1024 * 1024 + 10 * 1024), 'big.png', 'image/png'));
        self::assertStringContainsString('maximum 2 MB', $this->json()['message']);
        self::assertSame([], $this->storedFiles('photos'));
    }

    public static function oversizedDimensions(): iterable
    {
        yield 'PNG one pixel too wide' => ['png', 2001, 10];
        yield 'PNG one pixel too tall' => ['png', 10, 2001];
        yield 'JPEG one pixel too wide' => ['jpeg', 2001, 8];
        // A real, decodable 6000x6000 PNG of ~100 KB: under the old 6000 px limit GD decoded it
        // into ~144 MB, past PHP's default 128 MB memory_limit, and the request died.
        yield 'PNG decompression bomb 6000x6000' => ['png', 6000, 6000];
        yield 'PNG decompression bomb 20000x20000' => ['png', 20000, 20000];
    }

    #[DataProvider('oversizedDimensions')]
    public function testImagesAboveTheMaximumDimensionsAreRefusedCleanly(string $format, int $width, int $height): void
    {
        $me = $this->candidate();
        $this->upload('/api/candidate-profile/me/photo', $me, FileFixtures::png(), 'current.png', 'image/png');
        $current = $this->photoPath($me);
        $fixture = 'png' === $format ? FileFixtures::pngOfDimensions($width, $height) : FileFixtures::jpegOfDimensions($width, $height);
        self::assertLessThan(2 * 1024 * 1024, filesize($fixture), 'Within the byte limit: only the dimension check can refuse it');
        self::assertSame([$width, $height], \array_slice(getimagesize($fixture), 0, 2));

        $memoryBefore = memory_get_peak_usage();
        $this->upload('/api/candidate-profile/me/photo', $me, $fixture, 'big.'.$format, 'image/'.$format);

        $this->assertStatus(413);
        self::assertSame(
            sprintf('The image is too large (%dx%d pixels, maximum 2000x2000).', $width, $height),
            $this->json()['message'],
        );
        self::assertLessThan($memoryBefore + 32 * 1024 * 1024, memory_get_peak_usage(), 'Refused without decoding the pixels');
        self::assertSame($current, $this->photoPath($me), 'The current photo is kept');
        self::assertSame([$current], $this->storedFiles('photos'), 'Nothing else is stored');
    }

    public function testLogosHaveTheSameDimensionLimit(): void
    {
        $me = $this->company();

        $this->assertStatus(413, $this->upload('/api/company-profile/me/logo', $me, FileFixtures::pngOfDimensions(6000, 6000), 'logo.png', 'image/png'));
        self::assertNull($this->logoPath($me));
        self::assertSame([], $this->storedFiles('logos'));
    }

    public function testAnImageOfExactlyTheMaximumDimensionsIsAccepted(): void
    {
        $me = $this->candidate();

        $this->assertStatus(200, $this->upload('/api/candidate-profile/me/photo', $me, FileFixtures::pngOfDimensions(2000, 2000), 'max.png', 'image/png'));

        $stored = $this->uploadDir('photos').'/'.$this->photoPath($me);
        self::assertSame([2000, 2000, \IMAGETYPE_PNG], \array_slice(getimagesize($stored), 0, 3));
    }

    public function testAnOversizedRequestIsRefusedFromItsDeclaredLength(): void
    {
        $this->assertStatus(413, $this->upload('/api/candidate-profile/me/photo', $this->candidate(), FileFixtures::png(), 'x.png', 'image/png', contentLength: 7 * 1024 * 1024));
    }

    public function testAFileRefusedByPhpIniLimitsIsReportedAsTooLarge(): void
    {
        $this->assertStatus(413, $this->upload('/api/candidate-profile/me/photo', $this->candidate(), FileFixtures::png(), 'x.png', 'image/png', error: \UPLOAD_ERR_INI_SIZE));
    }

    public function testARequestWithoutAFileIsRefused(): void
    {
        $this->assertStatus(400, $this->upload('/api/candidate-profile/me/photo', $this->candidate(), FileFixtures::png(), 'a.png', 'image/png', field: 'photo'));
        self::assertStringContainsString('"file"', $this->json()['message']);
    }

    public function testAnEmptyFileIsRefused(): void
    {
        $this->assertStatus(400, $this->upload('/api/candidate-profile/me/photo', $this->candidate(), FileFixtures::empty(), 'a.png', 'image/png'));
    }

    public function testOnlyCandidatesUploadPhotos(): void
    {
        $this->assertStatus(403, $this->upload('/api/candidate-profile/me/photo', $this->company(), FileFixtures::png(), 'a.png', 'image/png'));
        $this->assertStatus(403, $this->upload('/api/candidate-profile/me/photo', $this->admin(), FileFixtures::png(), 'a.png', 'image/png'));
        $this->assertStatus(401, $this->upload('/api/candidate-profile/me/photo', null, FileFixtures::png(), 'a.png', 'image/png'));
        self::assertSame([], $this->storedFiles('photos'));
    }

    // ------------------------------------------------------------------ photo: serving

    public function testTheOwnerDownloadsTheirPhotoWithSafeHeaders(): void
    {
        $me = $this->candidate();
        $this->upload('/api/candidate-profile/me/photo', $me, FileFixtures::pngPolyglot(), 'p.png', 'image/png');
        $stored = (string) $this->photoPath($me);

        $this->request('GET', "/api/candidate-profile/{$me->candidateId}/photo", $me);
        $this->assertStatus(200);
        $headers = $this->client->getResponse()->headers;

        self::assertSame('image/png', $headers->get('Content-Type'));
        self::assertSame('nosniff', $headers->get('X-Content-Type-Options'));
        self::assertStringContainsString('sandbox', (string) $headers->get('Content-Security-Policy'));
        self::assertStringContainsString('inline', (string) $headers->get('Content-Disposition'));
        self::assertStringContainsString('photo.png', (string) $headers->get('Content-Disposition'));
        self::assertStringNotContainsString(substr($stored, 0, 32), json_encode($headers->all()), 'The stored name is not revealed');
        self::assertStringNotContainsString('<?php', $this->body(), 'The cleaned image is served');
        self::assertSame('image/png', getimagesizefromstring($this->body())['mime']);
    }

    public function testPhotosAreVisibleToTheCandidateAdminsAndCompaniesTheyAppliedTo(): void
    {
        $company = $this->company('applied-to@test.local');
        $me = $this->candidate('me@test.local');
        $this->application($me, $this->offer($company));
        $this->upload('/api/candidate-profile/me/photo', $me, FileFixtures::png(), 'a.png', 'image/png');
        $url = "/api/candidate-profile/{$me->candidateId}/photo";

        $this->assertStatus(200, $this->request('GET', $url, $me));
        $this->assertStatus(200, $this->request('GET', $url, $company));
        $this->assertStatus(200, $this->request('GET', $url, $this->admin()));
        $this->assertStatus(403, $this->request('GET', $url, $this->company('other@test.local')));
        $this->assertStatus(403, $this->request('GET', $url, $this->candidate('other@test.local')));
        $this->assertStatus(401, $this->request('GET', $url));
    }

    public function testMissingPhotosAndUnknownCandidatesAre404(): void
    {
        $admin = $this->admin();
        $noPhoto = $this->candidate();

        $this->assertStatus(404, $this->request('GET', "/api/candidate-profile/{$noPhoto->candidateId}/photo", $admin));
        $this->assertStatus(404, $this->request('GET', '/api/candidate-profile/999999/photo', $admin));
        $this->assertStatus(404, $this->request('GET', '/api/candidate-profile/..%2F..%2Fconfig/photo', $admin));
    }

    // ------------------------------------------------------------------ CV

    public function testACandidateUploadsACv(): void
    {
        $me = $this->candidate();

        $this->assertStatus(200, $this->upload('/api/candidate-profile/me/cv', $me, FileFixtures::pdf(), 'My CV.pdf', 'application/pdf'));

        self::assertTrue($this->json()['hasCv']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}\.pdf$/', (string) $this->cvPath($me));
        self::assertSame([$this->cvPath($me)], $this->storedFiles('cvs'));
    }

    public static function refusedCvs(): iterable
    {
        yield 'PNG named cv.pdf' => ['png'];
        yield 'PHP script named cv.pdf' => ['phpScript'];
        yield 'HTML page named cv.pdf' => ['html'];
    }

    #[DataProvider('refusedCvs')]
    public function testOnlyRealPdfsAreAcceptedAsCvs(string $fixture): void
    {
        $me = $this->candidate();

        $this->assertStatus(415, $this->upload('/api/candidate-profile/me/cv', $me, FileFixtures::$fixture(), 'cv.pdf', 'application/pdf'));
        self::assertNull($this->cvPath($me));
        self::assertSame([], $this->storedFiles('cvs'));
    }

    public function testCvSizeLimits(): void
    {
        $me = $this->candidate();

        $this->assertStatus(413, $this->upload('/api/candidate-profile/me/cv', $me, FileFixtures::pdfOfSize(5 * 1024 * 1024 + 10 * 1024), 'cv.pdf', 'application/pdf'));
        self::assertStringContainsString('maximum 5 MB', $this->json()['message']);
        $this->assertStatus(413, $this->upload('/api/candidate-profile/me/cv', $me, FileFixtures::pdf(), 'cv.pdf', 'application/pdf', contentLength: 7 * 1024 * 1024));

        // Just under the limit is fine.
        $this->assertStatus(200, $this->upload('/api/candidate-profile/me/cv', $me, FileFixtures::pdfOfSize(5 * 1024 * 1024 - 1024), 'cv.pdf', 'application/pdf'));
    }

    public function testANewCvReplacesAndDeletesTheOldOne(): void
    {
        $me = $this->candidate();
        $this->upload('/api/candidate-profile/me/cv', $me, FileFixtures::pdf(), 'a.pdf', 'application/pdf');
        $first = $this->cvPath($me);

        $this->assertStatus(200, $this->upload('/api/candidate-profile/me/cv', $me, FileFixtures::pdf(), 'b.pdf', 'application/pdf'));

        self::assertNotSame($first, $this->cvPath($me));
        self::assertSame([$this->cvPath($me)], $this->storedFiles('cvs'));
    }

    public function testOnlyCandidatesUploadCvs(): void
    {
        $this->assertStatus(403, $this->upload('/api/candidate-profile/me/cv', $this->company(), FileFixtures::pdf(), 'cv.pdf', 'application/pdf'));
        $this->assertStatus(401, $this->upload('/api/candidate-profile/me/cv', null, FileFixtures::pdf(), 'cv.pdf', 'application/pdf'));
    }

    public function testTheCvIsDownloadedAsAnAttachment(): void
    {
        $me = $this->candidate();
        $this->upload('/api/candidate-profile/me/cv', $me, FileFixtures::pdf(), 'My CV.pdf', 'application/pdf');

        $this->request('GET', "/api/candidate-profile/{$me->candidateId}/cv", $me);
        $this->assertStatus(200);
        $headers = $this->client->getResponse()->headers;

        self::assertSame('application/pdf', $headers->get('Content-Type'));
        self::assertSame('nosniff', $headers->get('X-Content-Type-Options'));
        self::assertSame('attachment; filename=cv.pdf', $headers->get('Content-Disposition'));
        self::assertSame(file_get_contents(FileFixtures::pdf()), $this->body());
    }

    public function testCvsAreVisibleToTheCandidateAdminsAndCompaniesTheyAppliedTo(): void
    {
        $company = $this->company('applied-to@test.local');
        $me = $this->candidate('me@test.local');
        $this->application($me, $this->offer($company));
        $this->upload('/api/candidate-profile/me/cv', $me, FileFixtures::pdf(), 'cv.pdf', 'application/pdf');
        $url = "/api/candidate-profile/{$me->candidateId}/cv";

        $this->assertStatus(200, $this->request('GET', $url, $me));
        $this->assertStatus(200, $this->request('GET', $url, $company));
        $this->assertStatus(200, $this->request('GET', $url, $this->admin()));
        $this->assertStatus(403, $this->request('GET', $url, $this->company('other@test.local')));
        $this->assertStatus(403, $this->request('GET', $url, $this->candidate('other@test.local')));
        $this->assertStatus(401, $this->request('GET', $url));
        $this->assertStatus(404, $this->request('GET', '/api/candidate-profile/999999/cv', $this->admin()));
    }

    // ------------------------------------------------------------------ logo

    public function testACompanyUploadsAndReplacesItsLogo(): void
    {
        $me = $this->company();

        $this->assertStatus(200, $this->upload('/api/company-profile/me/logo', $me, FileFixtures::png(), 'logo.png', 'image/png'));
        self::assertTrue($this->json()['hasLogo']);
        $first = $this->logoPath($me);

        $this->assertStatus(200, $this->upload('/api/company-profile/me/logo', $me, FileFixtures::jpeg(), 'logo.jpg', 'image/jpeg'));

        self::assertNotSame($first, $this->logoPath($me));
        self::assertSame([$this->logoPath($me)], $this->storedFiles('logos'));
    }

    public function testADisguisedScriptIsRefusedAsALogo(): void
    {
        $me = $this->company();

        $this->assertStatus(415, $this->upload('/api/company-profile/me/logo', $me, FileFixtures::phpScript(), 'logo.png', 'image/png'));
        self::assertNull($this->logoPath($me));
    }

    public function testOnlyCompaniesUploadLogos(): void
    {
        $this->assertStatus(403, $this->upload('/api/company-profile/me/logo', $this->candidate(), FileFixtures::png(), 'logo.png', 'image/png'));
        $this->assertStatus(401, $this->upload('/api/company-profile/me/logo', null, FileFixtures::png(), 'logo.png', 'image/png'));
        self::assertSame([], $this->storedFiles('logos'));
    }

    public function testLogosArePublic(): void
    {
        $me = $this->company();
        $this->upload('/api/company-profile/me/logo', $me, FileFixtures::jpeg(), 'logo.jpg', 'image/jpeg');

        $this->request('GET', "/api/company-profile/{$me->companyId}/logo");
        $this->assertStatus(200);

        self::assertSame('image/jpeg', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertSame('nosniff', $this->client->getResponse()->headers->get('X-Content-Type-Options'));
        self::assertSame('image/jpeg', getimagesizefromstring($this->body())['mime']);
    }

    public function testACompanyWithoutALogoIs404(): void
    {
        $this->assertStatus(404, $this->request('GET', '/api/company-profile/'.$this->company()->companyId.'/logo'));
    }

    // ------------------------------------------------------------------ storage

    public function testEveryUploadFolderBlocksDirectAccessAndScripts(): void
    {
        $this->upload('/api/candidate-profile/me/photo', $this->candidate(), FileFixtures::png(), 'a.png', 'image/png');
        $this->upload('/api/candidate-profile/me/cv', $this->candidate(), FileFixtures::pdf(), 'a.pdf', 'application/pdf');
        $this->upload('/api/company-profile/me/logo', $this->company(), FileFixtures::png(), 'a.png', 'image/png');

        foreach (['photos', 'logos', 'cvs'] as $kind) {
            $htaccess = (string) file_get_contents($this->uploadDir($kind).'/.htaccess');
            self::assertStringContainsString('Require all denied', $htaccess, $kind);
            self::assertStringContainsString('php_flag engine off', $htaccess, $kind);
        }
    }

    public function testUploadsLiveOutsideThePublicFolder(): void
    {
        $projectDir = str_replace('\\', '/', static::getContainer()->getParameter('kernel.project_dir'));

        self::assertStringStartsNotWith($projectDir.'/public', str_replace('\\', '/', $this->uploadDir()));
    }
}
