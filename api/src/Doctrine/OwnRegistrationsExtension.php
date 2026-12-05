<?php

namespace App\Doctrine;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Registration;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/** GET /api/registrations ne renvoie que les inscriptions du membre connecté. */
final class OwnRegistrationsExtension implements QueryCollectionExtensionInterface
{
    public function __construct(private readonly Security $security)
    {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        if (Registration::class !== $resourceClass) {
            return;
        }

        $parameter = $queryNameGenerator->generateParameterName('currentUser');
        $queryBuilder
            ->andWhere(\sprintf('%s.user = :%s', $queryBuilder->getRootAliases()[0], $parameter))
            ->setParameter($parameter, $this->security->getUser());
    }
}
