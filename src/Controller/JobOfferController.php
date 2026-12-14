<?php

namespace App\Controller;

use App\Entity\Application;
use App\Entity\JobOffer;
use App\Entity\Notification;
use App\Form\JobOfferType;
use App\Repository\ApplicationRepository;
use App\Repository\JobOfferRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/job/offer')]
final class JobOfferController extends AbstractController
{
    #[Route(name: 'app_job_offer_index', methods: ['GET'])]
    public function index(JobOfferRepository $jobOfferRepository): Response
    {
        return $this->render('job_offer/index.html.twig', [
            'job_offers' => $jobOfferRepository->findAll(),
        ]);
    }

    #[Route('/new', name: 'app_job_offer_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $jobOffer = new JobOffer();
        $form = $this->createForm(JobOfferType::class, $jobOffer);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($jobOffer);
            $entityManager->flush();

            return $this->redirectToRoute('app_job_offer_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('job_offer/new.html.twig', [
            'job_offer' => $jobOffer,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_job_offer_show', methods: ['GET'])]
    public function show(JobOffer $jobOffer): Response
    {
        return $this->render('job_offer/show.html.twig', [
            'job_offer' => $jobOffer,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_job_offer_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, JobOffer $jobOffer, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(JobOfferType::class, $jobOffer);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_job_offer_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('job_offer/edit.html.twig', [
            'job_offer' => $jobOffer,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_job_offer_delete', methods: ['POST'])]
    public function delete(Request $request, JobOffer $jobOffer, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$jobOffer->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($jobOffer);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_job_offer_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/apply', name: 'app_job_offer_apply', methods: ['POST'])]
    #[IsGranted('ROLE_CLIENT')]
    public function apply(
        Request $request,
        JobOffer $jobOffer,
        EntityManagerInterface $entityManager,
        ApplicationRepository $applicationRepository
    ): Response {
        if (!$this->isCsrfTokenValid('apply'.$jobOffer->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'Invalid request.');

            return $this->redirectToRoute('app_job_offer_show', ['id' => $jobOffer->getId()]);
        }

        $user = $this->getUser();
        $candidateProfile = $user->getCandidateProfile();

        if (!$candidateProfile) {
            $this->addFlash('error', 'You need a candidate profile to apply.');

            return $this->redirectToRoute('app_job_offer_show', ['id' => $jobOffer->getId()]);
        }

        $existing = $applicationRepository->findOneBy([
            'candidate' => $candidateProfile,
            'jobOffer' => $jobOffer,
        ]);

        if ($existing) {
            $this->addFlash('error', 'You already applied to this offer.');

            return $this->redirectToRoute('app_job_offer_show', ['id' => $jobOffer->getId()]);
        }

        $application = new Application();
        $application->setCandidate($candidateProfile);
        $application->setJobOffer($jobOffer);
        $application->setStatus('pending');
        $application->setAppliedAt(new \DateTimeImmutable());

        $entityManager->persist($application);

        $companyUser = $jobOffer->getCompany()->getUser();
        $notification = new Notification();
        $notification->setUser($companyUser);
        $notification->setMessage(sprintf(
            '%s %s applied to your offer "%s".',
            $user->getFirstName(),
            $user->getLastName(),
            $jobOffer->getTitle()
        ));
        $notification->setIsRead(false);
        $notification->setCreatedAt(new \DateTimeImmutable());
        $entityManager->persist($notification);

        $entityManager->flush();

        $this->addFlash('success', 'Application submitted!');

        return $this->redirectToRoute('app_job_offer_show', ['id' => $jobOffer->getId()]);
    }

    #[Route('/{id}/approve', name: 'app_job_offer_approve', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function approve(Request $request, JobOffer $jobOffer, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('approve'.$jobOffer->getId(), $request->getPayload()->getString('_token'))) {
            $jobOffer->setStatus('approved');

            $notification = new Notification();
            $notification->setUser($jobOffer->getCompany()->getUser());
            $notification->setMessage(sprintf('Your job offer "%s" was approved.', $jobOffer->getTitle()));
            $notification->setIsRead(false);
            $notification->setCreatedAt(new \DateTimeImmutable());
            $entityManager->persist($notification);

            $entityManager->flush();
            $this->addFlash('success', 'Job offer approved.');
        }

        return $this->redirectToRoute('app_job_offer_show', ['id' => $jobOffer->getId()]);
    }

    #[Route('/{id}/reject', name: 'app_job_offer_reject', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function reject(Request $request, JobOffer $jobOffer, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('reject'.$jobOffer->getId(), $request->getPayload()->getString('_token'))) {
            $jobOffer->setStatus('rejected');

            $notification = new Notification();
            $notification->setUser($jobOffer->getCompany()->getUser());
            $notification->setMessage(sprintf('Your job offer "%s" was rejected.', $jobOffer->getTitle()));
            $notification->setIsRead(false);
            $notification->setCreatedAt(new \DateTimeImmutable());
            $entityManager->persist($notification);

            $entityManager->flush();
            $this->addFlash('success', 'Job offer rejected.');
        }

        return $this->redirectToRoute('app_job_offer_show', ['id' => $jobOffer->getId()]);
    }
}