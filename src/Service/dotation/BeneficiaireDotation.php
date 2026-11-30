<?php

namespace App\Service\dotation;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Détermine pour qui on commande en dotation : un gestionnaire (ROLE_ADM_DOTA)
 * peut commander pour un autre utilisateur, stocké en session.
 */
class BeneficiaireDotation
{
    public const SESSION_KEY = 'target_user_id';

    public function __construct(
        private RequestStack $requestStack,
        private Security $security,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /** Utilisateur pour lequel le gestionnaire commande, null s'il commande pour lui-même. */
    public function getCible(): ?User
    {
        if (!$this->security->isGranted('ROLE_ADM_DOTA')) {
            return null;
        }

        $session = $this->requestStack->getSession();
        $targetId = $session->get(self::SESSION_KEY);
        if (!$targetId) {
            return null;
        }

        $cible = $this->entityManager->getRepository(User::class)->find($targetId);
        if (!$cible || $cible === $this->security->getUser()) {
            $session->remove(self::SESSION_KEY);
            return null;
        }

        return $cible;
    }

    /** Utilisateur dont les points sont utilisés : la cible, sinon l'utilisateur connecté. */
    public function getBeneficiaire(): ?User
    {
        $user = $this->getCible() ?? $this->security->getUser();

        return $user instanceof User ? $user : null;
    }

    public function setCible(?User $cible): void
    {
        $session = $this->requestStack->getSession();
        if ($cible && $cible !== $this->security->getUser()) {
            $session->set(self::SESSION_KEY, $cible->getId());
        } else {
            $session->remove(self::SESSION_KEY);
        }
    }

    public function getPointsDisponibles(): int
    {
        return (int) ($this->getBeneficiaire()?->getPointDotation() ?? 0);
    }

    public function getPointsPanier(): int
    {
        $points = 0;
        foreach ($this->requestStack->getSession()->get('cart', []) as $item) {
            $points += (int) ($item['point'] ?? 0) * (int) ($item['quantite'] ?? 1);
        }

        return $points;
    }

    public function getPointsRestants(): int
    {
        return max($this->getPointsDisponibles() - $this->getPointsPanier(), 0);
    }
}
