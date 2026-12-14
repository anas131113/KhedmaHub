<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * JSON body of POST /api/register. Same rules as RegistrationFormType.
 */
final class RegistrationRequest
{
    #[Assert\NotBlank(message: 'Please enter an email')]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    #[Assert\NotBlank(message: 'Please enter a password')]
    #[Assert\Length(min: 6, max: 4096, minMessage: 'Your password should be at least {{ limit }} characters')]
    public ?string $password = null;

    #[Assert\NotBlank(message: 'Please enter your first name')]
    #[Assert\Length(max: 255)]
    public ?string $firstName = null;

    #[Assert\NotBlank(message: 'Please enter your last name')]
    #[Assert\Length(max: 255)]
    public ?string $lastName = null;

    #[Assert\NotBlank(message: 'Please choose an account type')]
    #[Assert\Choice(choices: ['candidate', 'enterprise'], message: 'The account type must be "candidate" or "enterprise"')]
    public ?string $accountType = null;
}
