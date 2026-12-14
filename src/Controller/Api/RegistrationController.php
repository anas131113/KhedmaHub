<?php

namespace App\Controller\Api;

use App\Dto\RegistrationRequest;
use App\Entity\CandidateProfile;
use App\Entity\CompanyProfile;
use App\Entity\User;
use App\Exception\ApiValidationException;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationController extends AbstractApiController
{
    #[Route('/api/register', name: 'api_register', methods: ['POST'])]
    public function register(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        UserRepository $userRepository,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        $data = new RegistrationRequest();
        $this->hydrate($request, $data);

        if ($userRepository->findOneBy(['email' => $data->email])) {
            throw new ApiValidationException(['email' => ['There is already an account with this email']]);
        }

        $user = new User();
        $user->setEmail($data->email);
        $user->setFirstName($data->firstName);
        $user->setLastName($data->lastName);
        $user->setPassword($passwordHasher->hashPassword($user, $data->password));
        $entityManager->persist($user);

        if ('enterprise' === $data->accountType) {
            $user->setRoles(['ROLE_ENTERPRISE']);

            $companyProfile = new CompanyProfile();
            $companyProfile->setUser($user);
            $companyProfile->setCompanyName($user->getFirstName().' '.$user->getLastName());
            $entityManager->persist($companyProfile);
        } else {
            $user->setRoles(['ROLE_CLIENT']);

            $candidateProfile = new CandidateProfile();
            $candidateProfile->setUser($user);
            $entityManager->persist($candidateProfile);
        }

        $entityManager->flush();

        return $this->json([
            'message' => 'Account created.',
            'id' => $user->getId(),
        ], Response::HTTP_CREATED);
    }
}
