<?php

namespace App\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Entity\Event;
use App\Entity\User;
use App\Repository\RegistrationRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Charge les événements avec les providers Doctrine habituels, puis ajoute les places restantes
 * et l'inscription du membre connecté.
 *
 * Les places sont CALCULÉES (COUNT) et non stockées : pas de compteur qui pourrait dériver.
 *
 * @implements ProviderInterface<Event>
 */
final class EventProvider implements ProviderInterface
{
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.collection_provider')]
        private readonly ProviderInterface $collectionProvider,
        #[Autowire(service: 'api_platform.doctrine.orm.state.item_provider')]
        private readonly ProviderInterface $itemProvider,
        private readonly RegistrationRepository $registrations,
        private readonly Security $security,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        if ($operation instanceof CollectionOperationInterface) {
            $result = $this->collectionProvider->provide($operation, $uriVariables, $context);
            $this->enrich(array_values(\is_array($result) ? $result : iterator_to_array($result)));

            return $result;
        }

        $event = $this->itemProvider->provide($operation, $uriVariables, $context);
        if ($event instanceof Event) {
            $this->enrich([$event]);
        }

        return $event;
    }

    /** @param list<Event> $events */
    private function enrich(array $events): void
    {
        $counts = $this->registrations->countActiveByEvent($events);
        $user = $this->security->getUser();
        $mine = $user instanceof User ? $this->registrations->findActiveForUserByEvent($user, $events) : [];

        foreach ($events as $event) {
            $id = (int) $event->getId();
            $event->attachRegistrationInfo($counts[$id] ?? 0, $mine[$id] ?? null);
        }
    }
}
