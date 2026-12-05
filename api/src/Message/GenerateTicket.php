<?php

namespace App\Message;

/** Demande de génération et d'envoi du billet. Ne transporte qu'un identifiant : le worker relit la base. */
final readonly class GenerateTicket
{
    public function __construct(public int $registrationId)
    {
    }
}
