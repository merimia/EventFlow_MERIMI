<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Mémoire des événements Stripe déjà traités : la clé primaire garantit l'idempotence du webhook. */
#[ORM\Entity]
class ProcessedStripeEvent
{
    #[ORM\Id]
    #[ORM\Column(length: 255)]
    private string $id;

    #[ORM\Column(length: 100)]
    private string $type;

    #[ORM\Column]
    private \DateTimeImmutable $processedAt;

    public function __construct(string $id, string $type)
    {
        $this->id = $id;
        $this->type = $type;
        $this->processedAt = new \DateTimeImmutable();
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getProcessedAt(): \DateTimeImmutable
    {
        return $this->processedAt;
    }
}
