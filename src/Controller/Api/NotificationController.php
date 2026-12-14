<?php

namespace App\Controller\Api;

use App\Entity\Notification;
use App\Entity\User;
use App\Exception\ApiValidationException;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/notifications', name: 'api_notification_', requirements: ['id' => '\d+'])]
final class NotificationController extends AbstractApiController
{
    private const READ = ['groups' => ['notification:read']];
    private const WRITE = ['notification:write'];
    private const MARK_READ = ['notification:mark_read'];

    #[Route('', name: 'index', methods: ['GET'])]
    #[IsGranted(new Expression('is_granted("ROLE_ADMIN") or is_granted("ROLE_CLIENT") or is_granted("ROLE_ENTERPRISE")'))]
    public function index(NotificationRepository $notificationRepository, #[CurrentUser] User $user): JsonResponse
    {
        // Admins see everything, other users only their own.
        if ($this->isGranted('ROLE_ADMIN')) {
            $notifications = $notificationRepository->findAll();
        } else {
            $notifications = $notificationRepository->findBy(['user' => $user]);
        }

        return $this->json($notifications, context: self::READ);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    #[IsGranted(new Expression('is_granted("ROLE_ADMIN") or is_granted("ROLE_CLIENT") or is_granted("ROLE_ENTERPRISE")'))]
    public function show(Notification $notification, #[CurrentUser] User $user): JsonResponse
    {
        if (!$this->isGranted('ROLE_ADMIN') && $notification->getUser() !== $user) {
            throw $this->createAccessDeniedException();
        }

        return $this->json($notification, context: self::READ);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function create(Request $request, EntityManagerInterface $entityManager): JsonResponse
    {
        $notification = new Notification();
        $notification->setIsRead(false);
        $notification->setCreatedAt(new \DateTimeImmutable());

        $this->hydrate($request, $notification, self::WRITE);
        $entityManager->persist($notification);
        $entityManager->flush();

        return $this->json($notification, Response::HTTP_CREATED, context: self::READ);
    }

    #[Route('/{id}', name: 'update', methods: ['PUT', 'PATCH'])]
    #[IsGranted(new Expression('is_granted("ROLE_ADMIN") or is_granted("ROLE_CLIENT") or is_granted("ROLE_ENTERPRISE")'))]
    public function update(Request $request, Notification $notification, #[CurrentUser] User $user, EntityManagerInterface $entityManager): JsonResponse
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            $this->hydrate($request, $notification, self::WRITE);
        } else {
            // Other users can only PATCH {"isRead": true} on their own notifications.
            if ($notification->getUser() !== $user || !$request->isMethod('PATCH')) {
                throw $this->createAccessDeniedException();
            }

            $this->hydrate($request, $notification, self::MARK_READ);

            if (!$notification->isRead()) {
                throw new ApiValidationException(['isRead' => ['This value should be true.']]);
            }
        }

        $entityManager->flush();

        return $this->json($notification, context: self::READ);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Notification $notification, EntityManagerInterface $entityManager): JsonResponse
    {
        $entityManager->remove($notification);
        $entityManager->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}
