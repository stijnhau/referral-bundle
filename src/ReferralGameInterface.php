<?php

declare(strict_types=1);

namespace Stijnhau\ReferralBundle;

use Stijnhau\ReferralBundle\Model\ReferralUserInterface;

/** What the bundle asks the game. Name the service in `stijnhau_referral.game`. */
interface ReferralGameInterface
{
    /** Whether this player's invite link works: not deleted, for one. */
    public function canInvite(ReferralUserInterface $referrer): bool;

    /** False for a sign-up that must not count, such as one from the referrer's own IP address. */
    public function mayRefer(ReferralUserInterface $referrer, ReferralUserInterface $newPlayer): bool;

    /**
     * Whether the new player has done what the referral pays for. While false
     * it stays unpaid, and can still be paid later.
     */
    public function isDue(ReferralUserInterface $referred): bool;

    /** False when the referrer gets nothing for this one; the new player is still paid. */
    public function canEarn(ReferralUserInterface $referrer, ReferralUserInterface $referred): bool;

    /**
     * Pays both, and tells them. Runs inside the transaction that records the
     * payment, so it happens exactly once. Both players' rows are locked and
     * were just re-read, so a balance can be added to as it is.
     *
     * @param bool $referrerEarns false when canEarn() said so or max_rewarded is reached
     * @param int  $total         how many of the referrer's referrals have been paid now, this one included
     */
    public function rewarded(ReferralUserInterface $referred, ReferralUserInterface $referrer, bool $referrerEarns, int $total): void;
}
