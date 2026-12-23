<?php

declare(strict_types=1);

namespace Stijnhau\ReferralBundle;

use Stijnhau\ReferralBundle\Model\ReferralUserInterface;
use Stijnhau\ReferralBundle\Service\InviteLinks;
use Stijnhau\ReferralBundle\Service\Referrals;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * stijnhau_referral:
 *     user_class: App\Entity\User            # implements ReferralUserInterface
 *     game: App\Referral\ReferralGame        # implements ReferralGameInterface
 *     register_route: app_register           # the page an invite link opens
 *     max_rewarded: ~                        # referrals a player earns from, ever; default no limit
 *     limiter: ~                             # a framework.rate_limiter name: referred sign-ups per IP address
 *     accept_ids: false                      # ?ref= also takes a user id, for links from before the codes
 */
final class StijnhauReferralBundle extends AbstractBundle
{
    protected string $extensionAlias = 'stijnhau_referral';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('user_class')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('game')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('register_route')->defaultValue('app_register')->cannotBeEmpty()->end()
                ->integerNode('max_rewarded')->defaultNull()->min(0)->end()
                ->scalarNode('limiter')->defaultNull()->end()
                ->booleanNode('accept_ids')->defaultFalse()->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $resolve = [];
        foreach ($builder->getExtensionConfig($this->extensionAlias) as $config) {
            if (isset($config['user_class'])) {
                $resolve[ReferralUserInterface::class] = $config['user_class'];
            }
        }

        $builder->prependExtensionConfig('doctrine', ['orm' => ['resolve_target_entities' => $resolve]]);
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (class_exists($config['user_class']) && !is_subclass_of($config['user_class'], ReferralUserInterface::class)) {
            throw new \InvalidArgumentException(\sprintf('stijnhau_referral.user_class (%s) must implement %s.', $config['user_class'], ReferralUserInterface::class));
        }

        $services = $container->services()->defaults()->private();

        $services->set(Referrals::class)
            ->args([
                service('doctrine.orm.entity_manager'),
                service($config['game']),
                service('clock'),
                $config['user_class'],
                $config['max_rewarded'],
                $config['accept_ids'],
                null === $config['limiter'] ? null : service('limiter.'.$config['limiter']),
            ]);

        $services->set(InviteLinks::class)
            ->args([service(Referrals::class), service('router'), $config['register_route']]);
    }
}
