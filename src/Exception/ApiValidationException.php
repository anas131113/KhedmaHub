<?php

namespace App\Exception;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class ApiValidationException extends BadRequestHttpException
{
    /**
     * @param array<string, list<string>> $errors messages indexed by payload field
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Validation failed.');
    }
}
