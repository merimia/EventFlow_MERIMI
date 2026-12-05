<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Registration;
use App\Registration\RegistrationService;

/**
 * @implements ProcessorInterface<Registration, null>
 */
final class CancelRegistrationProcessor implements ProcessorInterface
{
    public function __construct(private readonly RegistrationService $registrations)
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        $this->registrations->cancel($data);

        return null;
    }
}
