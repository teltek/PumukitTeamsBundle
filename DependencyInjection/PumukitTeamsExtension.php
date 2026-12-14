<?php

declare(strict_types=1);

namespace Pumukit\TeamsBundle\DependencyInjection;

use Pumukit\TeamsBundle\PumukitTeamsBundle;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader;
use Symfony\Component\HttpKernel\DependencyInjection\Extension;
use Symfony\Component\Yaml\Yaml;

class PumukitTeamsExtension extends Extension implements PrependExtensionInterface
{
    private const ENCODER_PROFILES = __DIR__.'/../Resources/config/encoder_profiles.yaml';

    /**
     * Adds the encoder profiles of the bundle before the configuration of the installation, which can redefine them.
     */
    public function prepend(ContainerBuilder $container): void
    {
        if (!$container->hasExtension('pumukit_encoder')) {
            return;
        }

        $container->addResource(new FileResource(self::ENCODER_PROFILES));
        $container->prependExtensionConfig('pumukit_encoder', ['profiles' => Yaml::parseFile(self::ENCODER_PROFILES)]);
    }

    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);

        $this->ensureProfileExists($container, $config['profile']);

        $container->setParameter('pumukit_teams.client_id', trim((string) $config['client_id']));
        $container->setParameter('pumukit_teams.tenants', array_values($config['tenants']));
        $container->setParameter('pumukit_teams.jwks_uri', $config['jwks_uri']);
        $container->setParameter('pumukit_teams.profile', $config['profile']);

        $loader = new Loader\YamlFileLoader($container, new FileLocator(__DIR__.'/../Resources/config'));
        $loader->load('pumukit_teams.yaml');

        $permissions = [['role' => PumukitTeamsBundle::PERMISSION, 'description' => 'Access the Teams API']];
        $newPermissions = array_merge($container->getParameter('pumukitschema.external_permissions'), $permissions);
        $container->setParameter('pumukitschema.external_permissions', $newPermissions);
    }

    /**
     * Fails on start instead of on every import. The profiles are known only if the encoder is loaded first.
     */
    private function ensureProfileExists(ContainerBuilder $container, string $profile): void
    {
        if (!$container->hasParameter('pumukitencode.profilelist')) {
            return;
        }

        if (!array_key_exists($profile, $container->getParameter('pumukitencode.profilelist'))) {
            throw new InvalidConfigurationException(sprintf('The encoder profile "%s" of pumukit_teams.profile does not exist in pumukit_encoder.profiles.', $profile));
        }
    }
}
