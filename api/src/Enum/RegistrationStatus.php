<?php

namespace App\Enum;

enum RegistrationStatus: string
{
    /** Événement payant : la place est réservée en attendant le webhook Stripe. */
    case PendingPayment = 'pending_payment';

    /** Événement gratuit : confirmée immédiatement. */
    case Confirmed = 'confirmed';

    /** Événement payant : paiement confirmé par le webhook. */
    case Paid = 'paid';

    /** Annulée par le membre, ou paiement abandonné : la place est libérée. */
    case Cancelled = 'cancelled';

    /**
     * Statuts qui occupent une place dans la jauge.
     *
     * @return list<self>
     */
    public static function active(): array
    {
        return [self::PendingPayment, self::Confirmed, self::Paid];
    }

    public function isActive(): bool
    {
        return self::Cancelled !== $this;
    }

    /** Une inscription confirmée (gratuite ou payée) donne droit à un billet. */
    public function givesTicket(): bool
    {
        return self::Confirmed === $this || self::Paid === $this;
    }
}
