<?php

declare(strict_types=1);

namespace Pumukit\TeamsBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

class Configuration implements ConfigurationInterface
{
    public const JWKS_URI = 'https://login.microsoftonline.com/common/discovery/v2.0/keys';
    public const PROFILE = 'teams_master_broadcastable';
    private const GUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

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
            ->scalarPrototype()
            ->beforeNormalization()
            ->ifString()
            ->then(static fn (string $tenant): string => strtolower(trim($tenant)))
            ->end()
            ->validate()
            ->ifTrue(static fn ($tenant): bool => !is_string($tenant) || !preg_match(self::GUID, $tenant))
            ->thenInvalid('%s is not an Azure AD tenant ID (GUID), like 00000000-0000-0000-0000-000000000000')
            ->end()
            ->end()
            ->end()
            ->scalarNode('jwks_uri')
            ->defaultValue(self::JWKS_URI)
            ->cannotBeEmpty()
            ->info('URL of the public keys that sign the Teams tokens')
            ->end()
            ->scalarNode('profile')
            ->defaultValue(self::PROFILE)
            ->cannotBeEmpty()
            ->info('Encoder profile of the imported recordings. The bundle adds teams_master_broadcastable to the encoder')
            ->end()
            ->end()
        ;

        return $treeBuilder;
    }
}
