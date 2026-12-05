<?php

namespace App\Controller;

use App\Payment\StripeWebhookProcessor;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Appelé par Stripe (pas de JWT) : la seule preuve d'authenticité est la signature,
 * calculée avec un secret que seuls Stripe et nous connaissons.
 */
#[AsController]
final class StripeWebhookController
{
    public function __construct(
        private readonly StripeWebhookProcessor $processor,
        #[Autowire(env: 'STRIPE_WEBHOOK_SECRET')]
        private readonly string $webhookSecret,
    ) {
    }

    #[Route('/api/webhooks/stripe', name: 'stripe_webhook', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        if ('' === $this->webhookSecret) {
            // 503 : Stripe réessaiera quand le secret sera configuré
            return new JsonResponse(['error' => 'STRIPE_WEBHOOK_SECRET non configuré.'], 503);
        }

        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->headers->get('Stripe-Signature'),
                $this->webhookSecret,
            );
        } catch (SignatureVerificationException|\UnexpectedValueException) {
            return new JsonResponse(['error' => 'Signature ou contenu invalide.'], 400);
        }

        $this->processor->process($event);

        return new JsonResponse(['received' => true]);
    }
}
