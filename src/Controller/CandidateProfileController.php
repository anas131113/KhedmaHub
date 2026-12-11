<?php

namespace App\Controller;

use App\Entity\CandidateProfile;
use App\Entity\User;
use App\Form\CandidateProfileType;
use App\Repository\CandidateProfileRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class CandidateProfileController extends AbstractController
{
    #[Route('/candidate/profile', name: 'app_candidate_profile', methods: ['GET'])]
    public function show(#[CurrentUser] User $user): Response
    {
        return $this->render('candidate/profile/show.html.twig', [
            'candidate' => $user,
            'profile' => $user->getCandidateProfile(),
        ]);
    }

    #[Route('/candidate/profile/edit', name: 'app_candidate_profile_edit', methods: ['GET', 'POST'])]
    public function edit(
        #[CurrentUser] User $user,
        Request $request,
        EntityManagerInterface $entityManager,
        CandidateProfileRepository $profiles,
    ): Response {
        $profile = $user->getCandidateProfile() ?? new CandidateProfile();
        $form = $this->createForm(CandidateProfileType::class, $profile);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($profile->getId() === null) {
                // Older accounts may have no profile. Serialize their first saves.
                $entityManager->wrapInTransaction(function () use ($entityManager, $profiles, $user, $profile): void {
                    $entityManager->lock($user, LockMode::PESSIMISTIC_WRITE);
                    $savedProfile = $profiles->findOneBy(['user' => $user]) ?? $profile;
                    $savedProfile->setBio($profile->getBio());
                    $savedProfile->setLocation($profile->getLocation());
                    $user->setCandidateProfile($savedProfile);
                    $entityManager->persist($savedProfile);
                });
            } else {
                $entityManager->flush();
            }

            $this->addFlash('candidate_profile_success', 'Votre profil a bien été mis à jour.');

            return $this->redirectToRoute('app_candidate_profile', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('candidate/profile/edit.html.twig', [
            'form' => $form,
        ]);
    }
}
