<?php

declare(strict_types=1);

namespace Pumukit\TeamsBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

class Configuration implements ConfigurationInterface
{
    public const JWKS_URI = 'https://login.microsoftonline.com/common/discovery/v2.0/keys';

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('pumukit_teams');
        $rootNode = $treeBuilder->getRootNode();

        $rootNode
            ->children()
            ->scalarNode('client_id')
            ->isRequired()
            ->validate()
            ->ifTrue(static fn ($clientId): bool => '' === trim((string) $clientId))
            ->thenInvalid('The client_id cannot be empty')
            ->end()
            ->info('Application (client) ID of the Azure AD app registration of the PuMuKIT Teams app')
            ->end()
            ->arrayNode('tenants')
            ->isRequired()
            ->requiresAtLeastOneElement()
            ->info('Azure AD tenant IDs whose users can import recordings')
            ->scalarPrototype()->cannotBeEmpty()->end()
            ->end()
            ->scalarNode('jwks_uri')
            ->defaultValue(self::JWKS_URI)
            ->cannotBeEmpty()
            ->info('URL of the public keys that sign the Teams tokens')
            ->end()
            ->end()
        ;

        return $treeBuilder;
    }
}
