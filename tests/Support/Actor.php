<?php

namespace App\Tests\Support;

/**
 * A user created for a test, with what requests need: ids and a valid JWT.
 * Plain values on purpose: entities would be detached once the kernel reboots between requests.
 */
final class Actor
{
    public function __construct(
        public readonly int $userId,
        public readonly string $email,
        public readonly string $token,
        public readonly ?int $candidateId = null,
        public readonly ?int $companyId = null,
    ) {
    }
}
