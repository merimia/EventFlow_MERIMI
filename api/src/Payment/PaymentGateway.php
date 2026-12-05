<?php

namespace App\Payment;

use App\Entity\Registration;

/** Notre vision du prestataire de paiement : le reste de l'application ne connaît pas Stripe. */
interface PaymentGateway
{
    /** @throws PaymentUnavailable */
    public function createCheckoutSession(Registration $registration, \DateTimeImmutable $expiresAt): CheckoutSession;

    /**
     * Ferme une page de paiement. Sans effet si elle est déjà expirée.
     *
     * @throws PaymentAlreadyCompleted si le membre a déjà payé
     * @throws PaymentUnavailable
     */
    public function expireCheckoutSession(string $sessionId): void;
}
