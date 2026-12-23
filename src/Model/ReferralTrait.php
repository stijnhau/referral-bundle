<?php

declare(strict_types=1);

namespace Stijnhau\ReferralBundle\Model;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** All of ReferralUserInterface but getId(), for the user entity. */
trait ReferralTrait
{
    #[ORM\Column(length: 16, unique: true, nullable: true)]
    private ?string $referralCode = null;

    #[ORM\ManyToOne(targetEntity: ReferralUserInterface::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?ReferralUserInterface $referredBy = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $referralRewardedAt = null;

    public function getReferralCode(): ?string
    {
        return $this->referralCode;
    }

    public function getReferredBy(): ?ReferralUserInterface
    {
        return $this->referredBy;
    }

    public function setReferredBy(ReferralUserInterface $referrer): void
    {
        $this->referredBy = $referrer;
    }

    public function getReferralRewardedAt(): ?\DateTimeImmutable
    {
        return $this->referralRewardedAt;
    }

    public function markReferralRewarded(\DateTimeImmutable $at): void
    {
        $this->referralRewardedAt = $at;
    }
}
