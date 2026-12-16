<?php

declare(strict_types=1);

namespace Pumukit\TeamsBundle\Tests\DependencyInjection;

use PHPUnit\Framework\TestCase;
use Pumukit\EncoderBundle\DependencyInjection\Configuration as EncoderConfiguration;
use Pumukit\EncoderBundle\DependencyInjection\PumukitEncoderExtension;
use Pumukit\TeamsBundle\DependencyInjection\Configuration;
use Pumukit\TeamsBundle\DependencyInjection\PumukitTeamsExtension;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * @internal
 *
 * @coversNothing
 */
class PumukitTeamsExtensionTest extends TestCase
{
    private const CONFIG = ['client_id' => 'app', 'tenants' => ['aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee']];

    public function testTheBundleAddsItsProfileToTheEncoder(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new PumukitEncoderExtension());
        (new PumukitTeamsExtension())->prepend($container);

        $profiles = $this->encoderProfiles($container, []);
        $profile = $profiles[Configuration::PROFILE];

        $this->assertTrue($profile['master']);
        $this->assertTrue($profile['display']);
        $this->assertFalse($profile['wizard']);
        $this->assertSame('mp4', $profile['extension']);
        $this->assertStringContainsString('-c copy -movflags +faststart', $profile['bat']);
        $this->assertStringContainsString('libx264', $profile['bat']);
        $this->assertSame('%pumukit.downloads_dir%', $profile['streamserver']['dir_out']);
    }

    public function testTheInstallationCanOverrideTheProfileOfTheBundle(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new PumukitEncoderExtension());
        (new PumukitTeamsExtension())->prepend($container);

        $profiles = $this->encoderProfiles($container, [
            'profiles' => [Configuration::PROFILE => ['bat' => 'cp "{{input}}" "{{output}}"']],
        ]);

        $this->assertSame('cp "{{input}}" "{{output}}"', $profiles[Configuration::PROFILE]['bat']);
        $this->assertTrue($profiles[Configuration::PROFILE]['display']);
    }

    public function testNothingIsAddedWithoutTheEncoder(): void
    {
        $container = new ContainerBuilder();
        (new PumukitTeamsExtension())->prepend($container);

        $this->assertSame([], $container->getExtensionConfig('pumukit_encoder'));
    }

    public function testTheConfiguredProfileIsUsed(): void
    {
        $container = $this->container(['master_copy' => [], Configuration::PROFILE => []]);
        (new PumukitTeamsExtension())->load([self::CONFIG], $container);
        $this->assertSame(Configuration::PROFILE, $container->getParameter('pumukit_teams.profile'));

        $container = $this->container(['master_copy' => []]);
        (new PumukitTeamsExtension())->load([self::CONFIG + ['profile' => 'master_copy']], $container);
        $this->assertSame('master_copy', $container->getParameter('pumukit_teams.profile'));
    }

    public function testAnUnknownProfileIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('pumukit_teams.profile');

        (new PumukitTeamsExtension())->load([self::CONFIG + ['profile' => 'unknown']], $this->container(['master_copy' => []]));
    }

    private function container(array $profiles): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('pumukitschema.external_permissions', []);
        $container->setParameter('pumukitencode.profilelist', $profiles);

        return $container;
    }

    private function encoderProfiles(ContainerBuilder $container, array $installationConfig): array
    {
        $configs = $container->getExtensionConfig('pumukit_encoder');
        $configs[] = $installationConfig;

        return (new Processor())->processConfiguration(new EncoderConfiguration(), $configs)['profiles'];
    }
}
