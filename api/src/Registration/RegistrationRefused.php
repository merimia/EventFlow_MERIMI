<?php

namespace App\Registration;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** Refus métier : le message est destiné à l'utilisateur et renvoyé dans le champ « detail » de l'API. */
final class RegistrationRefused extends HttpException
{
    public static function eventNotFound(): self
    {
        return new self(404, "Cet événement n'existe pas.");
    }

    public static function eventPassed(): self
    {
        return new self(422, 'Cet événement est passé : les inscriptions ne sont plus modifiables.');
    }

    public static function alreadyRegistered(): self
    {
        return new self(409, 'Vous êtes déjà inscrit à cet événement.');
    }

    public static function full(): self
    {
        return new self(409, "L'événement est complet.");
    }

    public static function alreadyPaid(): self
    {
        return new self(409, "Une inscription payée ne peut pas être annulée en ligne : contactez l'association pour un remboursement.");
    }

    public static function ticketUsed(): self
    {
        return new self(409, "Le billet a déjà été présenté à l'entrée : l'inscription ne peut plus être annulée.");
    }

    public static function paymentUnavailable(?\Throwable $previous = null): self
    {
        return new self(503, 'Le service de paiement est momentanément indisponible. Réessayez dans quelques minutes.', $previous);
    }
}
