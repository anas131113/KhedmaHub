<?php

namespace App\Controller;

use App\Entity\CandidateProfile;
use App\Entity\User;
use App\Form\CandidateCvType;
use App\Repository\CandidateProfileRepository;
use App\Service\CandidateCvStorage;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/candidate/profile/cv', name: 'app_candidate_cv_')]
final class CandidateCvController extends AbstractController
{
    public function __construct(
        private readonly CandidateCvStorage $storage,
        private readonly EntityManagerInterface $entityManager,
        private readonly CandidateProfileRepository $profiles,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/upload', name: 'upload', methods: ['GET', 'POST'])]
    public function upload(#[CurrentUser] User $user, Request $request): Response
    {
        $form = $this->createForm(CandidateCvType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile $document */
            $document = $form->get('document')->getData();
            $filename = null;

            try {
                $filename = $this->storage->store($user->getId(), $document);
                $previous = $this->saveReference($user, $filename);
            } catch (\Exception $exception) {
                $this->logger->error('Could not save candidate CV.', ['exception' => $exception]);
                $this->removeFile($user, $filename);
                $this->addFlash('candidate_cv_error', 'Impossible d’enregistrer le CV. Veuillez réessayer.');

                return $this->redirectToRoute('app_candidate_profile', status: Response::HTTP_SEE_OTHER);
            }

            $this->removeFile($user, $previous);
            $this->addFlash('candidate_cv_success', $previous === null ? 'Votre CV a été ajouté.' : 'Votre CV a été remplacé.');

            return $this->redirectToRoute('app_candidate_profile', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('candidate/cv/upload.html.twig', [
            'form' => $form,
            'replacing' => $user->getCandidateProfile()?->getCvPath() !== null,
        ]);
    }

    #[Route('', name: 'view', methods: ['GET'])]
    #[Route('/download', name: 'download', methods: ['GET'], defaults: ['download' => true])]
    public function read(#[CurrentUser] User $user, bool $download = false): Response
    {
        $path = $user->getCandidateProfile()?->getCvPath();
        $stream = $this->storage->open($user->getId(), $path);
        if ($stream === null) {
            return new Response('CV indisponible.', Response::HTTP_NOT_FOUND, ['Cache-Control' => 'private, no-store']);
        }

        return new StreamedResponse(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition($download ? 'attachment' : 'inline', 'CV.pdf'),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    #[Route('/delete', name: 'delete', methods: ['POST'])]
    public function delete(#[CurrentUser] User $user, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('candidate_cv_delete', $request->request->getString('_token'))) {
            $this->addFlash('candidate_cv_error', 'Le formulaire a expiré. Veuillez réessayer.');

            return $this->redirectToRoute('app_candidate_profile', status: Response::HTTP_SEE_OTHER);
        }

        try {
            $previous = $this->saveReference($user, null);
        } catch (\Exception $exception) {
            $this->logger->error('Could not clear candidate CV.', ['exception' => $exception]);
            $this->addFlash('candidate_cv_error', 'Impossible de supprimer le CV. Veuillez réessayer.');

            return $this->redirectToRoute('app_candidate_profile', status: Response::HTTP_SEE_OTHER);
        }

        if ($previous !== null) {
            $this->removeFile($user, $previous);
            $this->addFlash('candidate_cv_success', 'Votre CV a été supprimé.');
        }

        return $this->redirectToRoute('app_candidate_profile', status: Response::HTTP_SEE_OTHER);
    }

    private function saveReference(User $user, ?string $filename): ?string
    {
        return $this->entityManager->wrapInTransaction(function () use ($user, $filename): ?string {
            // Share the account lock used by the profile form when creating a missing profile.
            $this->entityManager->lock($user, LockMode::PESSIMISTIC_WRITE);
            $profile = $this->profiles->findOneBy(['user' => $user]);
            if ($profile !== null) {
                $this->entityManager->refresh($profile);
            } elseif ($filename !== null) {
                $profile = new CandidateProfile();
                $user->setCandidateProfile($profile);
                $this->entityManager->persist($profile);
            } else {
                return null;
            }

            $previous = $profile->getCvPath();
            $profile->setCvPath($filename);

            return $previous;
        });
    }

    private function removeFile(User $user, ?string $filename): void
    {
        try {
            $this->storage->remove($user->getId(), $filename);
        } catch (\Exception $exception) {
            $this->logger->error('Could not clean up candidate CV.', ['exception' => $exception]);
        }
    }
}
