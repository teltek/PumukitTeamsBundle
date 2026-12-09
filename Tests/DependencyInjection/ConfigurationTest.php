<?php

declare(strict_types=1);

namespace Pumukit\TeamsBundle\Tests\DependencyInjection;

use PHPUnit\Framework\TestCase;
use Pumukit\TeamsBundle\DependencyInjection\Configuration;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

/**
 * @internal
 *
 * @coversNothing
 */
class ConfigurationTest extends TestCase
{
    public function testTheAppAndTheTenantsAreRequired(): void
    {
        foreach ([[], ['client_id' => 'app'], ['tenants' => ['tenant']], ['client_id' => ' ', 'tenants' => ['tenant']], ['client_id' => 'app', 'tenants' => []]] as $config) {
            try {
                $this->process($config);
                $this->fail('Invalid configuration accepted: '.json_encode($config));
            } catch (InvalidConfigurationException $exception) {
                $this->assertStringContainsString('pumukit_teams', $exception->getMessage());
            }
        }

        $config = $this->process(['client_id' => 'app', 'tenants' => ['tenant']]);

        $this->assertSame('app', $config['client_id']);
        $this->assertSame(['tenant'], $config['tenants']);
        $this->assertSame(Configuration::JWKS_URI, $config['jwks_uri']);
    }

    private function process(array $config): array
    {
        return (new Processor())->processConfiguration(new Configuration(), [$config]);
    }
}
