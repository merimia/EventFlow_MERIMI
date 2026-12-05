<?php

namespace App\Payment;

use App\Entity\Registration;
use Stripe\Checkout\Session;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\InvalidRequestException;
use Stripe\HttpClient\CurlClient;
use Stripe\StripeClient;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsAlias(PaymentGateway::class)]
final class StripePaymentGateway implements PaymentGateway
{
    public function __construct(
        #[Autowire(env: 'STRIPE_SECRET_KEY')]
        private readonly string $secretKey,
        #[Autowire(env: 'FRONT_URL')]
        private readonly string $frontUrl,
    ) {
    }

    public function createCheckoutSession(Registration $registration, \DateTimeImmutable $expiresAt): CheckoutSession
    {
        $event = $registration->getEvent();
        $returnUrl = rtrim($this->frontUrl, '/').'/events?registration='.$registration->getId().'&payment=';

        try {
            $session = $this->client()->checkout->sessions->create([
                'mode' => 'payment',
                // Carte uniquement : le résultat du paiement est connu dès « checkout.session.completed »
                'allowed_payment_method_types' => ['card'],
                'customer_email' => $registration->getUser()->getEmail(),
                'client_reference_id' => (string) $registration->getId(),
                'expires_at' => $expiresAt->getTimestamp(),
                'success_url' => $returnUrl.'success',
                'cancel_url' => $returnUrl.'cancel',
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => 'eur',
                        'unit_amount' => $event->getPriceCents(),
                        'product_data' => ['name' => $event->getTitle()],
                    ],
                ]],
            ]);
        } catch (ApiErrorException $e) {
            throw new PaymentUnavailable($e->getMessage(), previous: $e);
        }

        return new CheckoutSession($session->id, (string) $session->url);
    }

    public function expireCheckoutSession(string $sessionId): void
    {
        try {
            $sessions = $this->client()->checkout->sessions;
            try {
                $sessions->expire($sessionId);
            } catch (InvalidRequestException $e) {
                // Stripe refuse d'expirer une session qui n'est plus ouverte : on regarde pourquoi
                $status = $sessions->retrieve($sessionId)->status;
                if (Session::STATUS_COMPLETE === $status) {
                    throw new PaymentAlreadyCompleted(previous: $e);
                }
                if (Session::STATUS_EXPIRED !== $status) {
                    throw $e;
                }
            }
        } catch (ApiErrorException $e) {
            throw new PaymentUnavailable($e->getMessage(), previous: $e);
        }
    }

    private function client(): StripeClient
    {
        // Mode test uniquement : une clé « live » est refusée
        if (!str_starts_with($this->secretKey, 'sk_test_')) {
            throw new PaymentUnavailable('STRIPE_SECRET_KEY doit contenir une clé de test (sk_test_...), voir api/.env.local.');
        }

        $http = CurlClient::instance();
        $http->setConnectTimeout(5);
        $http->setTimeout(15);

        return new StripeClient($this->secretKey);
    }
}
