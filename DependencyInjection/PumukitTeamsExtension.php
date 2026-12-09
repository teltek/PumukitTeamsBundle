<?php

declare(strict_types=1);

namespace Pumukit\TeamsBundle\DependencyInjection;

use Pumukit\TeamsBundle\PumukitTeamsBundle;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader;
use Symfony\Component\HttpKernel\DependencyInjection\Extension;

class PumukitTeamsExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);

        $container->setParameter('pumukit_teams.client_id', trim((string) $config['client_id']));
        $container->setParameter('pumukit_teams.tenants', array_values($config['tenants']));
        $container->setParameter('pumukit_teams.jwks_uri', $config['jwks_uri']);

        $loader = new Loader\YamlFileLoader($container, new FileLocator(__DIR__.'/../Resources/config'));
        $loader->load('pumukit_teams.yaml');

        $permissions = [['role' => PumukitTeamsBundle::PERMISSION, 'description' => 'Access the Teams API']];
        $newPermissions = array_merge($container->getParameter('pumukitschema.external_permissions'), $permissions);
        $container->setParameter('pumukitschema.external_permissions', $newPermissions);
    }
}
