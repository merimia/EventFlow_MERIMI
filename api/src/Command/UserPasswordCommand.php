<?php

namespace App\Command;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * À lancer avant d'exposer l'application sur internet : le mot de passe des comptes de démo est public.
 * La saisie est masquée et n'apparaît ni dans l'historique du terminal ni dans les logs.
 */
#[AsCommand(name: 'app:user:password', description: "Change le mot de passe d'un compte")]
final class UserPasswordCommand
{
    private const MIN_LENGTH = 10;

    public function __construct(
        private readonly UserRepository $users,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument] string $email): int
    {
        $user = $this->users->findOneBy(['email' => $email]);
        if (null === $user) {
            $io->error("Aucun compte « $email ».");

            return Command::FAILURE;
        }

        $password = (string) $io->askHidden('Nouveau mot de passe (saisie masquée)');
        if (mb_strlen($password) < self::MIN_LENGTH) {
            $io->error('Au moins '.self::MIN_LENGTH.' caractères.');

            return Command::FAILURE;
        }

        $user->setPassword($this->hasher->hashPassword($user, $password));
        $this->em->flush();
        $io->success("Mot de passe de $email modifié.");

        return Command::SUCCESS;
    }
}
