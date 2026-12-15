<?php

namespace App\EventSubscriber;

use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationFailureEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;

/**
 * Lexik answers every failed API login with a 401. A throttled login gets a 429 instead,
 * so clients can tell "wrong password" apart from "too many attempts, wait".
 */
final class LoginThrottleSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [Events::AUTHENTICATION_FAILURE => 'onAuthenticationFailure'];
    }

    public function onAuthenticationFailure(AuthenticationFailureEvent $event): void
    {
        $exception = $event->getException();

        if (!$exception instanceof TooManyLoginAttemptsAuthenticationException) {
            return;
        }

        $minutes = (int) ($exception->getMessageData()['%minutes%'] ?? 1);

        $event->setResponse(new JsonResponse([
            'code' => Response::HTTP_TOO_MANY_REQUESTS,
            'message' => 'Too many failed login attempts, please try again later.',
        ], Response::HTTP_TOO_MANY_REQUESTS, ['Retry-After' => (string) ($minutes * 60)]));
    }
}
