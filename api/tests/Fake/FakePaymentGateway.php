<?php

namespace App\Tests\Fake;

use App\Entity\Registration;
use App\Payment\CheckoutSession;
use App\Payment\PaymentGateway;
use App\Payment\PaymentUnavailable;

/** Remplace Stripe pendant les tests. Les propriétés statiques survivent au redémarrage du kernel. */
final class FakePaymentGateway implements PaymentGateway
{
    public static bool $down = false;

    /** @var list<string> */
    public static array $expired = [];

    public static function reset(): void
    {
        self::$down = false;
        self::$expired = [];
    }

    public function createCheckoutSession(Registration $registration, \DateTimeImmutable $expiresAt): CheckoutSession
    {
        $this->failIfDown();
        $id = 'cs_test_'.$registration->getId();

        return new CheckoutSession($id, 'https://checkout.stripe.test/'.$id);
    }

    public function expireCheckoutSession(string $sessionId): void
    {
        $this->failIfDown();
        self::$expired[] = $sessionId;
    }

    private function failIfDown(): void
    {
        if (self::$down) {
            throw new PaymentUnavailable('Stripe injoignable (simulation).');
        }
    }
}
