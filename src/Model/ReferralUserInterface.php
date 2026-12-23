<?php

declare(strict_types=1);

namespace Stijnhau\ReferralBundle\Model;

/**
 * What the app's user entity implements. ReferralTrait does all but getId().
 * An entity with columns of its own must map them as `referralCode`,
 * `referredBy` and `referralRewardedAt`: the bundle queries those fields.
 */
interface ReferralUserInterface
{
    public function getId(): ?int;

    /** Their invite code; null until they first need one, see Service\Referrals::codeFor(). */
    public function getReferralCode(): ?string;

    /** Who invited them, if anyone. */
    public function getReferredBy(): ?self;

    /** Use Service\Referrals::attach(), which checks the rules. */
    public function setReferredBy(self $referrer): void;

    /** When their referral was paid; null while it hasn't been. */
    public function getReferralRewardedAt(): ?\DateTimeImmutable;

    /** Use Service\Referrals::reward(), which checks the rules. */
    public function markReferralRewarded(\DateTimeImmutable $at): void;
}
