<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Dto\RegisterInput;
use App\Entity\Registration;
use App\Entity\User;
use App\Registration\RegistrationService;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @implements ProcessorInterface<RegisterInput, Registration>
 */
final class RegisterProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly RegistrationService $registrations,
        private readonly Security $security,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Registration
    {
        $user = $this->security->getUser();
        \assert($user instanceof User);

        return $this->registrations->register($user, (int) $data->eventId);
    }
}
