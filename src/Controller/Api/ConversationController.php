<?php

namespace App\Controller\Api;

use App\Entity\Conversation;
use App\Entity\User;
use App\Repository\ApplicationRepository;
use App\Repository\ConversationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/conversations', name: 'api_conversation_', requirements: ['id' => '\d+'])]
final class ConversationController extends AbstractApiController
{
    private const READ = ['groups' => ['conversation:read']];
    private const WRITE = ['conversation:write'];
    private const START = ['conversation:start'];

    #[Route('', name: 'index', methods: ['GET'])]
    #[IsGranted(new Expression('is_granted("ROLE_ADMIN") or is_granted("ROLE_CLIENT") or is_granted("ROLE_ENTERPRISE")'))]
    public function index(ConversationRepository $conversationRepository, #[CurrentUser] User $user): JsonResponse
    {
        // Admins see everything, other users only their own.
        if ($this->isGranted('ROLE_ADMIN')) {
            $conversations = $conversationRepository->findAll();
        } else {
            $conversations = $conversationRepository->findByParticipant($user);
        }

        return $this->json($conversations, context: self::READ);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    #[IsGranted(new Expression('is_granted("ROLE_ADMIN") or is_granted("ROLE_CLIENT") or is_granted("ROLE_ENTERPRISE")'))]
    public function show(Conversation $conversation, #[CurrentUser] User $user): JsonResponse
    {
        if (!$this->isGranted('ROLE_ADMIN') && !$conversation->hasParticipant($user)) {
            throw $this->createAccessDeniedException();
        }

        return $this->json($conversation, context: self::READ);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted(new Expression('is_granted("ROLE_ADMIN") or is_granted("ROLE_ENTERPRISE")'))]
    public function create(
        Request $request,
        #[CurrentUser] User $user,
        EntityManagerInterface $entityManager,
        ApplicationRepository $applicationRepository,
        ConversationRepository $conversationRepository,
    ): JsonResponse {
        $conversation = new Conversation();
        $conversation->setCreatedAt(new \DateTimeImmutable());

        if ($this->isGranted('ROLE_ADMIN')) {
            $this->hydrate($request, $conversation, self::WRITE);
        } else {
            // A company always starts the conversation as itself: only the candidate comes from the body.
            $company = $user->getCompanyProfile()
                ?? throw $this->createAccessDeniedException('This account has no company profile.');
            $conversation->setCompany($company);
            $this->hydrate($request, $conversation, self::START);

            // Companies may only contact candidates who applied to one of their offers.
            if (!$applicationRepository->hasCandidateAppliedToCompany($conversation->getCandidate(), $company)) {
                throw $this->createAccessDeniedException('This candidate has not applied to any of your job offers.');
            }

            // One conversation per company and candidate: hand back the existing one.
            $existing = $conversationRepository->findOneBy([
                'company' => $company,
                'candidate' => $conversation->getCandidate(),
            ]);

            if ($existing) {
                return $this->json($existing, Response::HTTP_OK, context: self::READ);
            }
        }

        $entityManager->persist($conversation);
        $entityManager->flush();

        return $this->json($conversation, Response::HTTP_CREATED, context: self::READ);
    }

    #[Route('/{id}', name: 'update', methods: ['PUT', 'PATCH'])]
    #[IsGranted('ROLE_ADMIN')]
    public function update(Request $request, Conversation $conversation, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->hydrate($request, $conversation, self::WRITE);
        $entityManager->flush();

        return $this->json($conversation, context: self::READ);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Conversation $conversation, EntityManagerInterface $entityManager): JsonResponse
    {
        $entityManager->remove($conversation);
        $entityManager->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}
