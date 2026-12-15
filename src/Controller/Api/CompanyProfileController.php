<?php

namespace App\Controller\Api;

use App\Entity\CompanyProfile;
use App\Entity\User;
use App\Service\FileUploader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Self-service company profile. The profile is always the logged-in user's own:
 * no id or owner is ever taken from the request.
 */
#[Route('/api/company-profile', name: 'api_company_profile_', requirements: ['id' => '\d+'])]
final class CompanyProfileController extends AbstractApiController
{
    private const READ = ['groups' => ['company_profile:read']];
    private const EDITABLE = ['companyName', 'description', 'phone', 'location'];

    #[Route('/me', name: 'show_me', methods: ['GET'])]
    #[IsGranted('ROLE_ENTERPRISE')]
    public function showMe(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json($this->ownProfile($user), context: self::READ);
    }

    #[Route('/me', name: 'edit_me', methods: ['PATCH'])]
    #[IsGranted('ROLE_ENTERPRISE')]
    public function editMe(Request $request, #[CurrentUser] User $user, EntityManagerInterface $entityManager): JsonResponse
    {
        $profile = $this->ownProfile($user);
        $this->rejectUnknownFields($request, self::EDITABLE);

        try {
            $this->hydrate($request, $profile, ['company_profile:edit']);
        } catch (\Throwable $exception) {
            // Nothing is flushed: discard the half-applied changes.
            $entityManager->refresh($profile);

            throw $exception;
        }

        $entityManager->flush();

        return $this->json($profile, context: self::READ);
    }

    #[Route('/me/logo', name: 'upload_logo', methods: ['POST'])]
    #[IsGranted('ROLE_ENTERPRISE')]
    public function uploadLogo(Request $request, #[CurrentUser] User $user, FileUploader $uploader, EntityManagerInterface $entityManager): JsonResponse
    {
        $profile = $this->ownProfile($user);

        $uploader->replace($request, FileUploader::LOGO, $profile->getLogoPath(), function (string $name) use ($profile, $entityManager) {
            $profile->setLogoPath($name);
            $entityManager->flush();
        });

        return $this->json($profile, context: self::READ);
    }

    /**
     * Public, like the job offers it is shown next to (see access_control in security.yaml).
     */
    #[Route('/{id}/logo', name: 'logo', methods: ['GET'])]
    public function logo(CompanyProfile $profile, FileUploader $uploader): BinaryFileResponse
    {
        return $uploader->response(FileUploader::LOGO, $profile->getLogoPath(), 'logo');
    }

    private function ownProfile(User $user): CompanyProfile
    {
        return $user->getCompanyProfile()
            ?? throw $this->createAccessDeniedException('This account has no company profile.');
    }
}
