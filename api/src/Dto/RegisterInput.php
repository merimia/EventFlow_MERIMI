<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Corps de POST /api/registrations. Le membre inscrit est toujours celui du JWT. */
final class RegisterInput
{
    #[Assert\NotNull]
    #[Assert\Positive]
    public ?int $eventId = null;
}
