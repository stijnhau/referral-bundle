<?php

declare(strict_types=1);

namespace Stijnhau\ReferralBundle\Tests\App;

use Stijnhau\ReferralBundle\Model\ReferralUserInterface;
use Stijnhau\ReferralBundle\ReferralGameInterface;
use Stijnhau\ReferralBundle\Tests\App\Entity\User;

/** Pays 10 to the new player and 50 to who invited them, at level 5. */
final class Game implements ReferralGameInterface
{
    public bool $mayRefer = true;
    public bool $canEarn = true;
    /** @var list<int> */
    public array $totals = [];

    public function canInvite(ReferralUserInterface $referrer): bool
    {
        \assert($referrer instanceof User);

        return !$referrer->deleted;
    }

    public function mayRefer(ReferralUserInterface $referrer, ReferralUserInterface $newPlayer): bool
    {
        return $this->mayRefer;
    }

    public function isDue(ReferralUserInterface $referred): bool
    {
        \assert($referred instanceof User);

        return $referred->level >= 5;
    }

    public function canEarn(ReferralUserInterface $referrer, ReferralUserInterface $referred): bool
    {
        return $this->canEarn;
    }

    public function rewarded(ReferralUserInterface $referred, ReferralUserInterface $referrer, bool $referrerEarns, int $total): void
    {
        \assert($referred instanceof User && $referrer instanceof User);
        $referred->money += 10;
        $referrer->money += $referrerEarns ? 50 : 0;
        $this->totals[] = $total;
    }
}
