<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Stores profile uploads (photos, logos, CVs) safely.
 *
 * - The real type comes from the file's content (finfo, getimagesize), never from the
 *   client's file name, extension or Content-Type header, and must be on a whitelist.
 * - Size is checked against the bytes actually received before the content is inspected.
 * - Files get a random server-side name, so there is no path traversal and no way to
 *   overwrite someone else's file; the original name is discarded.
 * - Files live outside public/ (var/uploads by default) and are only served by a controller.
 */
final class FileUploader
{
    public const PHOTO = 'photo';
    public const LOGO = 'logo';
    public const CV = 'cv';

    private const IMAGE_TYPES = [
        'image/jpeg' => ['ext' => 'jpg', 'imagetype' => \IMAGETYPE_JPEG],
        'image/png' => ['ext' => 'png', 'imagetype' => \IMAGETYPE_PNG],
        'image/webp' => ['ext' => 'webp', 'imagetype' => \IMAGETYPE_WEBP],
    ];

    private const KINDS = [
        self::PHOTO => ['dir' => 'photos', 'max' => 2 * 1024 * 1024, 'types' => ['jpg', 'png', 'webp']],
        self::LOGO => ['dir' => 'logos', 'max' => 2 * 1024 * 1024, 'types' => ['jpg', 'png', 'webp']],
        self::CV => ['dir' => 'cvs', 'max' => 5 * 1024 * 1024, 'types' => ['pdf']],
    ];

    private const MIME_BY_EXTENSION = [
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'pdf' => 'application/pdf',
    ];

    /** Larger images are refused: protects against decompression bombs in whatever renders them. */
    private const MAX_IMAGE_DIMENSION = 6000;

    public function __construct(private readonly string $uploadDir)
    {
    }

    public function maxSize(string $kind): int
    {
        return self::kind($kind)['max'];
    }

    /**
     * Rejects an obviously oversized request from its declared length, before the upload is
     * looked at. The real size is checked again in store(): the header is only a shortcut.
     *
     * @throws HttpException 413
     */
    public function rejectOversizedRequest(Request $request, string $kind): void
    {
        $max = self::kind($kind)['max'];
        $declared = (int) $request->headers->get('Content-Length', '0');

        // Allowance for the multipart boundaries and part headers around the file.
        if ($declared > $max + 64 * 1024) {
            throw $this->tooLarge($max);
        }
    }

    /**
     * Serves a stored file: type from the verified extension, never sniffed by the browser,
     * no scripts even if opened directly, and a generic download name.
     *
     * @throws HttpException 404 when there is no such file
     */
    public function response(string $kind, ?string $fileName, string $downloadName): BinaryFileResponse
    {
        $path = $this->path($kind, $fileName)
            ?? throw new HttpException(Response::HTTP_NOT_FOUND, 'Resource not found.');

        $response = new BinaryFileResponse($path, Response::HTTP_OK, [
            'Content-Type' => $this->mimeType($fileName),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ], false, null, false, false);

        $response->setContentDisposition(
            self::CV === $kind ? ResponseHeaderBag::DISPOSITION_ATTACHMENT : ResponseHeaderBag::DISPOSITION_INLINE,
            $downloadName.'.'.pathinfo($fileName, \PATHINFO_EXTENSION),
        );

        return $response;
    }

    /**
     * Validates and stores the upload; returns the generated file name.
     *
     * @throws HttpException 400 (no file), 413 (too large) or 415 (type not allowed)
     */
    public function store(?UploadedFile $file, string $kind): string
    {
        $config = self::kind($kind);

        if (null === $file) {
            throw new HttpException(Response::HTTP_BAD_REQUEST, 'No file was uploaded (expected a multipart field named "file").');
        }

        if (!$file->isValid()) {
            // Too large for php.ini (upload_max_filesize) or the form limit: same answer as our own limit.
            if (\in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)) {
                throw $this->tooLarge($config['max']);
            }

            throw new HttpException(Response::HTTP_BAD_REQUEST, 'The file could not be uploaded.');
        }

        // The size of the bytes received, not a client-declared size.
        $size = filesize($file->getPathname());
        if (false === $size || $size > $config['max']) {
            throw $this->tooLarge($config['max']);
        }
        if (0 === $size) {
            throw new HttpException(Response::HTTP_BAD_REQUEST, 'The file is empty.');
        }

        $extension = 'pdf' === $config['types'][0]
            ? $this->verifyPdf($file->getPathname())
            : $this->verifyImage($file->getPathname());

        $directory = $this->directory($kind);
        $fileName = bin2hex(random_bytes(16)).'.'.$extension;
        $file->move($directory, $fileName);

        return $fileName;
    }

    /**
     * Stores the upload, lets $save point the record at it and persist it, then deletes the
     * previous file: a record only ever has one current file. If saving fails, the new file
     * is deleted instead and the previous one is kept.
     *
     * @param callable(string): void $save
     *
     * @return string the new file name
     */
    public function replace(Request $request, string $kind, ?string $previous, callable $save): string
    {
        $this->rejectOversizedRequest($request, $kind);
        $fileName = $this->store($request->files->get('file'), $kind);

        try {
            $save($fileName);
        } catch (\Throwable $exception) {
            $this->remove($kind, $fileName);

            throw $exception;
        }

        $this->remove($kind, $previous);

        return $fileName;
    }

    /**
     * Absolute path of a stored file, or null if the name is not one this service generated.
     */
    public function path(string $kind, ?string $fileName): ?string
    {
        if (null === $fileName || !$this->isGeneratedName($kind, $fileName)) {
            return null;
        }

        $path = $this->directory($kind).\DIRECTORY_SEPARATOR.$fileName;

        return is_file($path) ? $path : null;
    }

    public function mimeType(string $fileName): string
    {
        return self::MIME_BY_EXTENSION[pathinfo($fileName, \PATHINFO_EXTENSION)] ?? 'application/octet-stream';
    }

    /**
     * Deletes a previously stored file. Names this service did not generate are never touched.
     */
    public function remove(string $kind, ?string $fileName): void
    {
        $path = $this->path($kind, $fileName);

        if (null !== $path) {
            @unlink($path);
        }
    }

    private function verifyImage(string $path): string
    {
        $mime = (new \finfo(\FILEINFO_MIME_TYPE))->file($path);
        $type = self::IMAGE_TYPES[$mime] ?? null;
        $info = @getimagesize($path);

        if (null === $type
            || false === $info
            || $info[2] !== $type['imagetype']
            || $info[0] < 1 || $info[1] < 1
            || $info[0] > self::MAX_IMAGE_DIMENSION || $info[1] > self::MAX_IMAGE_DIMENSION
        ) {
            throw new HttpException(Response::HTTP_UNSUPPORTED_MEDIA_TYPE, 'Only JPEG, PNG or WebP images are allowed.');
        }

        return $type['ext'];
    }

    private function verifyPdf(string $path): string
    {
        $mime = (new \finfo(\FILEINFO_MIME_TYPE))->file($path);
        $header = (string) file_get_contents($path, false, null, 0, 5);

        if ('application/pdf' !== $mime || '%PDF-' !== $header) {
            throw new HttpException(Response::HTTP_UNSUPPORTED_MEDIA_TYPE, 'Only PDF files are allowed.');
        }

        return 'pdf';
    }

    private function isGeneratedName(string $kind, string $fileName): bool
    {
        return 1 === preg_match('/^[a-f0-9]{32}\.([a-z]+)$/D', $fileName, $match)
            && \in_array($match[1], self::kind($kind)['types'], true);
    }

    private function directory(string $kind): string
    {
        $directory = rtrim($this->uploadDir, '/\\').\DIRECTORY_SEPARATOR.self::kind($kind)['dir'];

        if (!is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        // Defense in depth, should the upload directory ever be moved under public/ on Apache:
        // no direct access and no script execution.
        $htaccess = $directory.\DIRECTORY_SEPARATOR.'.htaccess';
        if (!is_file($htaccess)) {
            file_put_contents($htaccess, "Require all denied\n<IfModule mod_php.c>\n    php_flag engine off\n</IfModule>\nOptions -ExecCGI\nRemoveHandler .php .phtml .phar\n");
        }

        return $directory;
    }

    private function tooLarge(int $max): HttpException
    {
        return new HttpException(
            Response::HTTP_REQUEST_ENTITY_TOO_LARGE,
            sprintf('The file is too large (maximum %d MB).', intdiv($max, 1024 * 1024)),
        );
    }

    /**
     * @return array{dir: string, max: int, types: list<string>}
     */
    private static function kind(string $kind): array
    {
        return self::KINDS[$kind] ?? throw new \InvalidArgumentException(sprintf('Unknown upload kind "%s".', $kind));
    }
}
