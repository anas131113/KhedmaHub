<?php

namespace App\Controller\Api;

use App\Entity\CandidateProfile;
use App\Entity\User;
use App\Exception\ApiValidationException;
use App\Repository\ApplicationRepository;
use App\Service\FileUploader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Self-service candidate profile. The profile is always the logged-in user's own:
 * no id or owner is ever taken from the request.
 */
#[Route('/api/candidate-profile', name: 'api_candidate_profile_', requirements: ['id' => '\d+'])]
final class CandidateProfileController extends AbstractApiController
{
    private const READ = ['groups' => ['candidate_profile:read']];
    private const EDITABLE = ['firstName', 'lastName', 'bio', 'phone', 'location'];

    #[Route('/me', name: 'show_me', methods: ['GET'])]
    #[IsGranted('ROLE_CLIENT')]
    public function showMe(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json($this->ownProfile($user), context: self::READ);
    }

    #[Route('/me', name: 'edit_me', methods: ['PATCH'])]
    #[IsGranted('ROLE_CLIENT')]
    public function editMe(Request $request, #[CurrentUser] User $user, EntityManagerInterface $entityManager): JsonResponse
    {
        $profile = $this->ownProfile($user);
        $this->rejectUnknownFields($request, self::EDITABLE);

        // The name lives on the User, the rest on the profile: report both sets of errors at once.
        $errors = [];
        foreach ([[$user, ['user:name']], [$profile, ['candidate_profile:edit']]] as [$object, $groups]) {
            try {
                $this->hydrate($request, $object, $groups);
            } catch (ApiValidationException $exception) {
                $errors += $exception->errors;
            }
        }

        if ($errors) {
            // Nothing is flushed: discard the half-applied changes.
            $entityManager->refresh($user);
            $entityManager->refresh($profile);

            throw new ApiValidationException($errors);
        }

        $entityManager->flush();

        return $this->json($profile, context: self::READ);
    }

    #[Route('/me/photo', name: 'upload_photo', methods: ['POST'])]
    #[IsGranted('ROLE_CLIENT')]
    public function uploadPhoto(Request $request, #[CurrentUser] User $user, FileUploader $uploader, EntityManagerInterface $entityManager): JsonResponse
    {
        $profile = $this->ownProfile($user);

        $uploader->replace($request, FileUploader::PHOTO, $profile->getPhotoPath(), function (string $name) use ($profile, $entityManager) {
            $profile->setPhotoPath($name);
            $entityManager->flush();
        });

        return $this->json($profile, context: self::READ);
    }

    #[Route('/me/cv', name: 'upload_cv', methods: ['POST'])]
    #[IsGranted('ROLE_CLIENT')]
    public function uploadCv(Request $request, #[CurrentUser] User $user, FileUploader $uploader, EntityManagerInterface $entityManager): JsonResponse
    {
        $profile = $this->ownProfile($user);

        $uploader->replace($request, FileUploader::CV, $profile->getCvPath(), function (string $name) use ($profile, $entityManager) {
            $profile->setCvPath($name);
            $entityManager->flush();
        });

        return $this->json($profile, context: self::READ);
    }

    #[Route('/{id}/photo', name: 'photo', methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function photo(CandidateProfile $profile, FileUploader $uploader, ApplicationRepository $applicationRepository): BinaryFileResponse
    {
        $this->denyUnlessCanSeeFiles($profile, $applicationRepository);

        return $uploader->response(FileUploader::PHOTO, $profile->getPhotoPath(), 'photo');
    }

    #[Route('/{id}/cv', name: 'cv', methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function cv(CandidateProfile $profile, FileUploader $uploader, ApplicationRepository $applicationRepository): BinaryFileResponse
    {
        $this->denyUnlessCanSeeFiles($profile, $applicationRepository);

        return $uploader->response(FileUploader::CV, $profile->getCvPath(), 'cv');
    }

    private function ownProfile(User $user): CandidateProfile
    {
        return $user->getCandidateProfile()
            ?? throw $this->createAccessDeniedException('This account has no candidate profile.');
    }

    /**
     * A candidate's photo and CV are visible to the candidate, to admins, and to the
     * companies the candidate applied to: the same rule that lets a company contact them.
     */
    private function denyUnlessCanSeeFiles(CandidateProfile $profile, ApplicationRepository $applicationRepository): void
    {
        $user = $this->getUser();
        $company = $user instanceof User ? $user->getCompanyProfile() : null;

        $allowed = $this->isGranted('ROLE_ADMIN')
            || $profile->getUser() === $user
            || ($company && $applicationRepository->hasCandidateAppliedToCompany($profile, $company));

        if (!$allowed) {
            throw $this->createAccessDeniedException();
        }
    }
}
