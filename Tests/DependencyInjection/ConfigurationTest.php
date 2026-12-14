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

        $config = $this->process(['client_id' => 'app', 'tenants' => ['aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee']]);

        $this->assertSame('app', $config['client_id']);
        $this->assertSame(['aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'], $config['tenants']);
        $this->assertSame(Configuration::JWKS_URI, $config['jwks_uri']);
        $this->assertSame(Configuration::PROFILE, $config['profile']);
    }

    public function testTheProfileOfTheImportsCanBeChanged(): void
    {
        $config = $this->process(['client_id' => 'app', 'tenants' => ['aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'], 'profile' => 'master_copy']);

        $this->assertSame('master_copy', $config['profile']);

        $this->expectException(InvalidConfigurationException::class);
        $this->process(['client_id' => 'app', 'tenants' => ['aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'], 'profile' => '']);
    }

    public function testTheTenantsAreNormalised(): void
    {
        $config = $this->process(['client_id' => 'app', 'tenants' => [' AAAAAAAA-BBBB-CCCC-DDDD-EEEEEEEEEEEE ', '00000000-0000-0000-0000-000000000001']]);

        $this->assertSame(['aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', '00000000-0000-0000-0000-000000000001'], $config['tenants']);
    }

    public function testTheTenantsMustBeGuids(): void
    {
        foreach (['tenant', 'contoso.onmicrosoft.com', 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeee', '', 12345] as $tenant) {
            try {
                $this->process(['client_id' => 'app', 'tenants' => [$tenant]]);
                $this->fail('Invalid tenant accepted: '.json_encode($tenant));
            } catch (InvalidConfigurationException $exception) {
                $this->assertStringContainsString('pumukit_teams.tenants', $exception->getMessage());
                $this->assertStringContainsString('tenant ID (GUID)', $exception->getMessage());
            }
        }
    }

    private function process(array $config): array
    {
        return (new Processor())->processConfiguration(new Configuration(), [$config]);
    }
}
