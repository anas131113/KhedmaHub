<?php

namespace App\EventSubscriber;

use App\Exception\ApiValidationException;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Renders every error under /api as JSON ({code, message}, the same shape as the JWT bundle).
 */
final class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public function __construct(#[Autowire('%kernel.debug%')] private readonly bool $debug)
    {
    }

    public static function getSubscribedEvents(): array
    {
        // After the firewall (which turns "not logged in" into a 401) and after error logging,
        // but before Symfony renders its HTML error page.
        return [KernelEvents::EXCEPTION => ['onException', -10]];
    }

    public function onException(ExceptionEvent $event): void
    {
        if (!preg_match('#^/api(/|$)#', $event->getRequest()->getPathInfo())) {
            return;
        }

        $exception = $event->getThrowable();
        $headers = [];

        if ($exception instanceof HttpExceptionInterface) {
            $code = $exception->getStatusCode();
            $headers = $exception->getHeaders();
            $message = match ($code) {
                403 => 'Access denied.',
                404 => 'Resource not found.',
                default => $exception->getMessage(),
            };
        } elseif ($exception instanceof ForeignKeyConstraintViolationException) {
            $code = 409;
            $message = 'This resource is still used by other records.';
        } elseif ($exception instanceof UniqueConstraintViolationException) {
            $code = 409;
            $message = 'This resource already exists.';
        } else {
            $code = 500;
            $message = $this->debug ? $exception->getMessage() : 'Internal server error.';
        }

        $data = ['code' => $code, 'message' => $message];
        if ($exception instanceof ApiValidationException) {
            $data['errors'] = $exception->errors;
        }

        $event->setResponse(new JsonResponse($data, $code, $headers));
    }
}
