<?php

declare(strict_types=1);

namespace Stijnhau\ReferralBundle\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Stijnhau\ReferralBundle\Service\InviteLinks;
use Stijnhau\ReferralBundle\Service\Referrals;
use Stijnhau\ReferralBundle\StijnhauReferralBundle;
use Stijnhau\ReferralBundle\Tests\App\Entity\User;
use Stijnhau\ReferralBundle\Tests\App\Game;
use Stijnhau\ReferralBundle\Tests\App\TestKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class ReferralTest extends KernelTestCase
{
    private Referrals $referrals;
    private InviteLinks $links;
    private EntityManagerInterface $em;
    private Game $game;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        $this->boot('test');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        restore_exception_handler();
    }

    public function testACodeIsMadeOnceAndFoundInAnyCase(): void
    {
        $vera = $this->user('Vera');
        self::assertNull($vera->getReferralCode());

        $code = $this->referrals->codeFor($vera);
        self::assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $code);
        self::assertSame($code, $this->referrals->codeFor($vera));
        self::assertSame($vera, $this->referrals->referrerFor(' '.strtolower($code).' '));

        foreach ([null, '', '  ', 'NOSUCHCODE', (string) $vera->getId()] as $unknown) {
            self::assertNull($this->referrals->referrerFor($unknown));
        }

        $vera->deleted = true;
        self::assertNull($this->referrals->referrerFor($code));
    }

    public function testACodeMadeByAnotherRequestMeanwhileIsKept(): void
    {
        $vera = $this->user('Vera');
        $this->em->getConnection()->executeStatement("UPDATE app_user SET referral_code = 'FIRST234'");

        self::assertSame('FIRST234', $this->referrals->codeFor($vera));
    }

    public function testAnUnsavedUserHasNoCode(): void
    {
        $this->expectException(\Throwable::class);
        $this->referrals->codeFor(new User('Nobody'));
    }

    public function testFromLinkToReward(): void
    {
        $vera = $this->user('Vera');
        $url = $this->links->urlFor($vera);
        self::assertSame('http://localhost/join?ref='.$vera->getReferralCode(), $url);

        // The link is opened, and the sign-up comes in a later request of the same session.
        $visit = $this->request($url);
        $this->links->remember($visit);
        $signUp = $this->request('/join', $visit->getSession());
        $this->links->remember($signUp);
        self::assertSame($vera, $this->links->referrer($signUp));

        $nick = $this->user('Nick');
        self::assertSame($vera, $this->links->claim($nick, $signUp));
        self::assertSame($vera, $nick->getReferredBy());
        self::assertNull($this->links->referrer($signUp), 'Used up.');
        self::assertNull($this->links->claim($this->user('Olga'), $signUp));
        self::assertSame([$nick], $this->referrals->of($vera));
        self::assertSame([$nick], $this->referrals->pending());

        self::assertFalse($this->referrals->reward($nick), 'Not at level 5 yet.');
        $nick->level = 5;
        $this->em->flush();
        self::assertTrue($this->referrals->reward($nick));
        self::assertFalse($this->referrals->reward($nick), 'Paid once.');

        $this->em->clear();
        self::assertSame([10, 50], [$this->money($nick), $this->money($vera)]);
        self::assertEquals(new \DateTimeImmutable('2026-01-01 12:00:00'), $this->em->find(User::class, $nick->getId())?->getReferralRewardedAt());
        self::assertSame([], $this->referrals->pending());
    }

    public function testARewardPaidByAnotherProcessIsNotPaidAgain(): void
    {
        $vera = $this->user('Vera');
        $nick = $this->referred('Nick', $vera, 5);
        $this->em->getConnection()->executeStatement("UPDATE app_user SET referral_rewarded_at = '2026-01-01 11:00:00' WHERE name = 'Nick'");

        self::assertFalse($this->referrals->reward($nick));
        self::assertSame([], $this->game->totals);
    }

    public function testSignUpsThatDoNotCount(): void
    {
        $vera = $this->user('Vera');
        $code = $this->referrals->codeFor($vera);
        self::assertNull($this->referrals->attach($vera, $code), 'Themselves.');

        $this->game->mayRefer = false;
        $nick = $this->user('Nick');
        self::assertNull($this->referrals->attach($nick, $code));
        self::assertNull($nick->getReferredBy());
        self::assertFalse($this->referrals->reward($nick));

        $this->game->mayRefer = true;
        $this->referrals->attach($nick, $code);
        self::assertNull($this->referrals->attach($nick, $this->referrals->codeFor($this->user('Olga'))), 'Already invited.');
        self::assertSame($vera, $nick->getReferredBy());
    }

    public function testAReferrerWhoCannotEarnIsNotPaidButTheNewPlayerIs(): void
    {
        $vera = $this->user('Vera');
        $nick = $this->referred('Nick', $vera, 5);
        $this->game->canEarn = false;

        self::assertTrue($this->referrals->reward($nick));
        self::assertSame([10, 0], [$nick->money, $vera->money]);
    }

    public function testJunkInTheLinkIsIgnored(): void
    {
        foreach (['/join?ref[]=x', '/join?ref=', '/join'] as $url) {
            $request = $this->request($url);
            $this->links->remember($request);
            self::assertFalse($request->getSession()->has(InviteLinks::SESSION_KEY));
        }

        $request = $this->request('/join?ref='.str_repeat('é', 5000));
        $this->links->remember($request);
        self::assertSame(32, mb_strlen($request->getSession()->get(InviteLinks::SESSION_KEY)));
        self::assertNull($this->links->referrer($request));

        self::assertNull($this->links->claim($this->user('Nick'), new Request()), 'No session.');
    }

    public function testOnlySoManyReferralsPayTheReferrer(): void
    {
        $this->boot('strict');
        $vera = $this->user('Vera');
        foreach (['A', 'B', 'C'] as $name) {
            self::assertTrue($this->referrals->reward($this->referred($name, $vera, 5)));
        }

        self::assertSame(100, $vera->money);
        self::assertSame([1, 2, 3], $this->game->totals);
        self::assertSame(3, $this->referrals->countRewarded($vera));
        self::assertSame(['C', 'B', 'A'], array_map(static fn (User $user): string => $user->name, $this->referrals->of($vera)));
    }

    public function testOnlySoManySignUpsPerIpAddressCount(): void
    {
        $this->boot('strict');
        $code = $this->referrals->codeFor($this->user('Vera'));

        self::assertNotNull($this->referrals->attach($this->user('A'), $code, '203.0.113.7'));
        self::assertNull($this->referrals->attach($this->user('X'), 'NOSUCHCODE', '203.0.113.7'), 'Does not use up the limit.');
        self::assertNotNull($this->referrals->attach($this->user('B'), $code, '203.0.113.7'));
        self::assertNull($this->referrals->attach($this->user('C'), $code, '203.0.113.7'));
        self::assertNotNull($this->referrals->attach($this->user('D'), $code, '203.0.113.8'));
    }

    public function testOldLinksWithAUserIdCanStillWork(): void
    {
        $this->boot('strict');
        $vera = $this->user('Vera');

        self::assertSame($vera, $this->referrals->referrerFor((string) $vera->getId()));
        foreach (['999', '99999999999999999999', '-1', '1.0'] as $unknown) {
            self::assertNull($this->referrals->referrerFor($unknown));
        }
    }

    public function testTheUserClassMustImplementTheInterface(): void
    {
        $bundle = new StijnhauReferralBundle();
        $container = new ContainerBuilder(new ParameterBag(['kernel.environment' => 'test', 'kernel.build_dir' => sys_get_temp_dir()]));

        $this->expectExceptionMessage('must implement');
        $bundle->getContainerExtension()?->load([['user_class' => \stdClass::class, 'game' => Game::class]], $container);
    }

    private function boot(string $environment): void
    {
        self::ensureKernelShutdown();
        $container = self::bootKernel(['environment' => $environment])->getContainer();
        $this->em = $container->get('doctrine')->getManager();
        $this->referrals = $container->get('test.'.Referrals::class);
        $this->links = $container->get('test.'.InviteLinks::class);
        $this->game = $container->get(Game::class);
        (new SchemaTool($this->em))->createSchema($this->em->getMetadataFactory()->getAllMetadata());
    }

    private function user(string $name): User
    {
        $user = new User($name);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function referred(string $name, User $referrer, int $level): User
    {
        $user = $this->user($name);
        $user->level = $level;
        self::assertSame($referrer, $this->referrals->attach($user, $this->referrals->codeFor($referrer)));

        return $user;
    }

    private function money(User $user): int
    {
        return $this->em->find(User::class, $user->getId())->money ?? throw new \LogicException('Gone.');
    }

    private function request(string $url, ?object $session = null): Request
    {
        $request = Request::create($url);
        $request->setSession($session ?? new Session(new MockArraySessionStorage()));

        return $request;
    }
}
