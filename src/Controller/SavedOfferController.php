<?php

namespace App\Controller;

use App\Entity\SavedOffer;
use App\Form\SavedOfferType;
use App\Repository\SavedOfferRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/saved/offer')]
final class SavedOfferController extends AbstractController
{
    #[Route(name: 'app_saved_offer_index', methods: ['GET'])]
    public function index(SavedOfferRepository $savedOfferRepository): Response
    {
        return $this->render('saved_offer/index.html.twig', [
            'saved_offers' => $savedOfferRepository->findAll(),
        ]);
    }

    #[Route('/new', name: 'app_saved_offer_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $savedOffer = new SavedOffer();
        $form = $this->createForm(SavedOfferType::class, $savedOffer);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($savedOffer);
            $entityManager->flush();

            return $this->redirectToRoute('app_saved_offer_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('saved_offer/new.html.twig', [
            'saved_offer' => $savedOffer,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_saved_offer_show', methods: ['GET'])]
    public function show(SavedOffer $savedOffer): Response
    {
        return $this->render('saved_offer/show.html.twig', [
            'saved_offer' => $savedOffer,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_saved_offer_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, SavedOffer $savedOffer, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(SavedOfferType::class, $savedOffer);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_saved_offer_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('saved_offer/edit.html.twig', [
            'saved_offer' => $savedOffer,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_saved_offer_delete', methods: ['POST'])]
    public function delete(Request $request, SavedOffer $savedOffer, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$savedOffer->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($savedOffer);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_saved_offer_index', [], Response::HTTP_SEE_OTHER);
    }
}
