<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class CandidateCvStorage
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/var/candidate-cvs/%kernel.environment%')]
        private readonly string $directory,
        private readonly Filesystem $filesystem,
    ) {
    }

    public function store(int $userId, UploadedFile $document): string
    {
        $directory = $this->directory.'/'.$userId;
        $this->filesystem->mkdir($directory, 0700);
        $filename = bin2hex(random_bytes(24)).'.pdf';
        $document->move($directory, $filename);

        return $filename;
    }

    /** @return resource|null */
    public function open(int $userId, ?string $filename)
    {
        $path = $this->path($userId, $filename);
        if ($path === null || !is_file($path) || is_link($path)) {
            return null;
        }

        $stream = @fopen($path, 'rb');

        return $stream === false ? null : $stream;
    }

    public function remove(int $userId, ?string $filename): void
    {
        $path = $this->path($userId, $filename);
        if ($path !== null) {
            $this->filesystem->remove($path);
        }
    }

    private function path(int $userId, ?string $filename): ?string
    {
        if ($filename === null || !preg_match('/\A[a-f0-9]{48}\.pdf\z/', $filename)) {
            return null;
        }

        return $this->directory.'/'.$userId.'/'.$filename;
    }
}
