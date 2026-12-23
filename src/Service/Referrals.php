<?php

declare(strict_types=1);

namespace Stijnhau\ReferralBundle\Service;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Psr\Clock\ClockInterface;
use Stijnhau\ReferralBundle\Model\ReferralUserInterface;
use Stijnhau\ReferralBundle\ReferralGameInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Who invited whom, and paying for it once. On the web, InviteLinks carries
 * the code from the link to the sign-up.
 */
final readonly class Referrals
{
    /** No 0/O or 1/I, so a code read aloud or retyped from a screenshot survives. */
    private const string ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const int CODE_LENGTH = 8;

    /** @param class-string<ReferralUserInterface> $class */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ReferralGameInterface $game,
        private ClockInterface $clock,
        private string $class,
        private ?int $maxRewarded,
        private bool $acceptIds,
        private ?RateLimiterFactoryInterface $limiter = null,
    ) {
    }

    /** $user's invite code, made on first use. That first time $user is re-read: flush your changes to it before. */
    public function codeFor(ReferralUserInterface $user): string
    {
        if (null === $user->getReferralCode()) {
            do {
                $code = '';
                for ($i = 0; $i < self::CODE_LENGTH; ++$i) {
                    $code .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
                }
            } while (null !== $this->findByCode($code));

            // Only if there still is none: of two requests at once, both must show the code that stays.
            $this->entityManager->createQueryBuilder()
                ->update($this->class, 'u')
                ->set('u.referralCode', ':code')
                ->andWhere('u.id = :id')
                ->andWhere('u.referralCode IS NULL')
                ->setParameter('code', $code)
                ->setParameter('id', $user->getId())
                ->getQuery()
                ->execute();
            $this->entityManager->refresh($user);
        }

        return $user->getReferralCode() ?? throw new \LogicException('Only a saved user can have an invite code.');
    }

    /** Whose code this is, in upper or lower case; null when it's nobody's, or they can't invite. */
    public function referrerFor(?string $code): ?ReferralUserInterface
    {
        $code = strtoupper(trim((string) $code));
        if ('' === $code) {
            return null;
        }

        $referrer = $this->findByCode($code);
        // At most 9 digits: more doesn't fit an integer column, and the database would refuse to look.
        if (null === $referrer && $this->acceptIds && 1 === preg_match('/^\d{1,9}$/D', $code)) {
            $referrer = $this->entityManager->find($this->class, (int) $code);
        }

        return null !== $referrer && $this->game->canInvite($referrer) ? $referrer : null;
    }

    /**
     * Links a new, saved account to whoever owns $code.
     *
     * Returns null without a reason when it doesn't: don't tell the player,
     * as it would only teach someone farming their own invites what to change.
     *
     * @param string|null $ip where they signed up from, for the `limiter`
     */
    public function attach(ReferralUserInterface $newPlayer, ?string $code, ?string $ip = null): ?ReferralUserInterface
    {
        $referrer = $this->referrerFor($code);
        if (null === $referrer
            || $referrer === $newPlayer
            || null !== $newPlayer->getReferredBy()
            || !$this->game->mayRefer($referrer, $newPlayer)
            // Last, so only a sign-up that would count uses it up.
            || (null !== $ip && null !== $this->limiter && !$this->limiter->create($ip)->consume()->isAccepted())
        ) {
            return null;
        }

        $newPlayer->setReferredBy($referrer);
        $this->entityManager->flush();

        return $referrer;
    }

    /**
     * Pays for this new player if it's due and wasn't paid yet. Call it when
     * they may have got there, or for all of pending() now and then.
     *
     * Both players are re-read: flush your changes to them before.
     *
     * @return bool whether it was paid now
     */
    public function reward(ReferralUserInterface $referred): bool
    {
        $referrer = $referred->getReferredBy();
        if (null === $referrer || null !== $referred->getReferralRewardedAt()) {
            return false;
        }

        return $this->entityManager->wrapInTransaction(function () use ($referred, $referrer): bool {
            // Always in the same order, so two can't wait for each other. The referrer's lock also keeps two of
            // their referrals from passing max_rewarded, or counting the same $total, at once.
            $users = [$referred, $referrer];
            usort($users, static fn (ReferralUserInterface $a, ReferralUserInterface $b): int => $a->getId() <=> $b->getId());
            foreach ($users as $user) {
                $this->entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);
            }
            if (null !== $referred->getReferralRewardedAt() || !$this->game->isDue($referred)) {
                return false;
            }

            $before = $this->countRewarded($referrer);
            $earns = (null === $this->maxRewarded || $before < $this->maxRewarded) && $this->game->canEarn($referrer, $referred);

            $referred->markReferralRewarded($this->clock->now());
            // Saved first, so a game that re-reads the players to pay them doesn't undo it.
            $this->entityManager->flush();
            $this->game->rewarded($referred, $referrer, $earns, $before + 1);

            return true;
        });
    }

    /** @return list<ReferralUserInterface> everyone $referrer brought in, newest first */
    public function of(ReferralUserInterface $referrer): array
    {
        return $this->query()
            ->andWhere('u.referredBy = :referrer')
            ->setParameter('referrer', $referrer)
            ->orderBy('u.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** How many of $referrer's referrals have been paid, see max_rewarded. */
    public function countRewarded(ReferralUserInterface $referrer): int
    {
        return (int) $this->query()
            ->select('COUNT(u.id)')
            ->andWhere('u.referredBy = :referrer')
            ->andWhere('u.referralRewardedAt IS NOT NULL')
            ->setParameter('referrer', $referrer)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** @return list<ReferralUserInterface> every new player whose referral hasn't been paid, for a job that calls reward() on each */
    public function pending(): array
    {
        return $this->query()
            ->andWhere('u.referredBy IS NOT NULL')
            ->andWhere('u.referralRewardedAt IS NULL')
            ->orderBy('u.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    private function findByCode(string $code): ?ReferralUserInterface
    {
        return $this->entityManager->getRepository($this->class)->findOneBy(['referralCode' => $code]);
    }

    private function query(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('u')->from($this->class, 'u');
    }
}
