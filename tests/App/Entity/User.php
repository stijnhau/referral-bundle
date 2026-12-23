<?php

declare(strict_types=1);

namespace Stijnhau\ReferralBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\ReferralBundle\Model\ReferralTrait;
use Stijnhau\ReferralBundle\Model\ReferralUserInterface;

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class User implements ReferralUserInterface
{
    use ReferralTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    public int $money = 0;

    #[ORM\Column]
    public int $level = 1;

    #[ORM\Column]
    public bool $deleted = false;

    public function __construct(#[ORM\Column] public string $name)
    {
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
