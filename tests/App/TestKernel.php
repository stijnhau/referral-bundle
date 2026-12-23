<?php

declare(strict_types=1);

namespace Stijnhau\ReferralBundle\Tests\App;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Stijnhau\ReferralBundle\Service\InviteLinks;
use Stijnhau\ReferralBundle\Service\Referrals;
use Stijnhau\ReferralBundle\StijnhauReferralBundle;
use Stijnhau\ReferralBundle\Tests\App\Entity\User;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/** "test": the defaults. "strict": 2 paid referrals, 2 sign-ups per IP address, and user ids work as codes. */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new StijnhauReferralBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_referral_bundle_tests/cache/'.$this->environment;
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_referral_bundle_tests/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $strict = 'strict' === $this->environment;
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'rate_limiter' => ['referral' => ['policy' => 'fixed_window', 'limit' => 2, 'interval' => '1 day', 'storage_service' => InMemoryStorage::class]],
        ]);
        $container->extension('doctrine', [
            'dbal' => ['url' => 'sqlite:///:memory:'],
            'orm' => ['naming_strategy' => 'doctrine.orm.naming_strategy.underscore_number_aware', 'mappings' => ['TestApp' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Entity',
                'prefix' => 'Stijnhau\ReferralBundle\Tests\App\Entity',
            ]]],
        ]);
        $container->extension('stijnhau_referral', [
            'user_class' => User::class,
            'game' => Game::class,
            'register_route' => 'join',
        ] + ($strict ? ['max_rewarded' => 2, 'limiter' => 'referral', 'accept_ids' => true] : []));
        $services = $container->services();
        $services->set(Game::class)->public();
        $services->set(InMemoryStorage::class);
        $services->alias('test.'.Referrals::class, Referrals::class)->public();
        $services->alias('test.'.InviteLinks::class, InviteLinks::class)->public();
        $services->set('clock', MockClock::class)->args(['2026-01-01 12:00:00'])->public();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('join', '/join');
    }
}
