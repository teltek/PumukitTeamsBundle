<?php

declare(strict_types=1);

namespace Pumukit\TeamsBundle\Tests\Controller;

use Firebase\JWT\JWT;
use Pumukit\EncoderBundle\Document\Job;
use Pumukit\SchemaBundle\Document\MultimediaObject;
use Pumukit\SchemaBundle\Document\User;
use Pumukit\TeamsBundle\DependencyInjection\Configuration;
use Pumukit\TeamsBundle\Tests\TeamsTestCase;

/**
 * @internal
 *
 * @coversNothing
 */
class APIControllerTest extends TeamsTestCase
{
    public function testTheRequestsWithoutAValidTokenAreRejected(): void
    {
        $this->user();
        $now = time();
        $tokens = [
            'missing' => null,
            'garbage' => 'a.b.c',
            'expired' => $this->token(['iat' => $now - 7200, 'nbf' => $now - 7200, 'exp' => $now - 3600]),
            'without expiration' => $this->token(['exp' => null]),
            'other tenant' => $this->token(['tid' => 'ffffffff-ffff-ffff-ffff-ffffffffffff', 'iss' => 'https://sts.windows.net/ffffffff-ffff-ffff-ffff-ffffffffffff/']),
            'other issuer' => $this->token(['iss' => 'https://evil.example.com/']),
            'other audience' => $this->token(['aud' => 'https://graph.microsoft.com']),
            'other scope' => $this->token(['scp' => 'User.Read']),
            'unknown key' => $this->token([], 'other-key'),
            'hmac' => JWT::encode(['tid' => self::TENANT, 'exp' => $now + 3600], str_repeat('s', 64), 'HS256', self::KEY_ID),
        ];

        foreach ($tokens as $case => $token) {
            $this->post('/teams/check', $token, ['teamsId' => 'recording', 'email' => 'teacher@example.com']);
            $this->assertResponseStatusCodeSame(401, $case);
            $this->assertResponseHeaderSame('WWW-Authenticate', 'Bearer');

            $this->post('/teams/import', $token, ['teamsId' => 'recording', 'email' => 'teacher@example.com'], ['file' => $this->recording()]);
            $this->assertResponseStatusCodeSame(401, $case);
        }

        $this->assertSame(0, $this->importedRecordings());
    }

    public function testOnlyTheEnabledUsersWithThePermissionAreAllowed(): void
    {
        $this->user('nopermission@example.com', []);
        $this->user('disabled@example.com', enabled: false);

        foreach (['unknown@example.com', 'nopermission@example.com', 'disabled@example.com'] as $email) {
            $response = $this->post('/teams/check', $this->token(['upn' => $email]), ['teamsId' => 'recording']);
            $this->assertResponseStatusCodeSame(403, $email);
            $this->assertSame(['error' => 'User not allowed'], $response);
        }
    }

    public function testTheRecordingIsImportedForTheUserOfTheTokenAndNotForTheEmailField(): void
    {
        $teacher = $this->user();
        $other = $this->user('other@example.com');
        $token = $this->token(['upn' => 'TEACHER@example.com']);

        $this->assertSame(['imported' => false], $this->post('/teams/check', $token, ['teamsId' => 'recording-1']));

        $this->post('/teams/import', $token, ['teamsId' => 'recording-1', 'email' => 'other@example.com'], ['file' => $this->recording()]);
        $this->assertResponseIsSuccessful();

        $this->dm->clear();
        $multimediaObject = $this->dm->getRepository(MultimediaObject::class)->findOneBy(['properties.teamsId' => 'recording-1']);
        $this->assertInstanceOf(MultimediaObject::class, $multimediaObject);
        $this->assertSame($multimediaObject->getSeries()->getId(), $this->dm->getRepository(User::class)->find($teacher->getId())->getPersonalSeries());
        $this->assertNull($this->dm->getRepository(User::class)->find($other->getId())->getPersonalSeries());
        $job = $this->dm->getRepository(Job::class)->findOneBy(['mm_id' => $multimediaObject->getId()]);
        $this->assertInstanceOf(Job::class, $job);
        $this->assertSame(Configuration::PROFILE, $job->getProfile());

        $this->assertSame(['imported' => true], $this->post('/teams/check', $token, ['teamsId' => 'recording-1']));
    }

    public function testTheRequestsWithoutTeamsIdOrRecordingAreRejected(): void
    {
        $this->user();
        $token = $this->token();

        $this->assertSame(['error' => 'Missing teamsId'], $this->post('/teams/check', $token));
        $this->assertResponseStatusCodeSame(400);
        $this->post('/teams/import', $token, ['teamsId' => ' '], ['file' => $this->recording()]);
        $this->assertResponseStatusCodeSame(400);
        $this->assertSame(['error' => 'Missing recording'], $this->post('/teams/import', $token, ['teamsId' => 'recording']));
        $this->assertResponseStatusCodeSame(400);

        $this->assertSame(0, $this->importedRecordings());
    }

    public function testTheVersion2TokensAndTheEmailClaimAreAccepted(): void
    {
        $this->user();

        $this->post('/teams/check', $this->token([
            'aud' => self::CLIENT_ID,
            'iss' => 'https://login.microsoftonline.com/'.self::TENANT.'/v2.0',
            'upn' => null,
            'preferred_username' => 'u123@example.com',
            'email' => 'teacher@example.com',
        ]), ['teamsId' => 'recording']);

        $this->assertResponseIsSuccessful();
    }

    public function testTheKeysAreCachedAndRefreshedOnceForAnUnknownKey(): void
    {
        $this->user();

        $this->post('/teams/check', $this->token(), ['teamsId' => 'recording']);
        $this->post('/teams/check', $this->token(), ['teamsId' => 'recording']);
        $requests = [$this->keyRequests];

        $this->post('/teams/check', $this->token([], 'rotated-key'), ['teamsId' => 'recording']);
        $this->assertResponseStatusCodeSame(401);
        $requests[] = $this->keyRequests;

        $this->post('/teams/check', $this->token([], 'another-key'), ['teamsId' => 'recording']);
        $requests[] = $this->keyRequests;
        $this->assertSame([1, 2, 2], $requests);

        $this->post('/teams/check', $this->token(), ['teamsId' => 'recording']);
        $this->assertResponseIsSuccessful();
    }

    public function testTheSameUserCannotImportTheSameRecordingTwice(): void
    {
        $this->user();
        $token = $this->token();

        $this->post('/teams/import', $token, ['teamsId' => 'A'], ['file' => $this->recording()]);
        $this->assertResponseStatusCodeSame(200);

        $this->assertSame(['imported' => true], $this->post('/teams/import', $token, ['teamsId' => 'A'], ['file' => $this->recording()]));
        $this->assertResponseStatusCodeSame(409);

        $this->assertSame(['imported' => true], $this->post('/teams/check', $token, ['teamsId' => 'A']));
        $this->assertSame(1, $this->importedRecordings());
    }

    public function testAnotherUserCanImportTheSameRecording(): void
    {
        $this->user();
        $this->user('other@example.com');

        $this->post('/teams/import', $this->token(), ['teamsId' => 'A'], ['file' => $this->recording()]);
        $this->assertResponseStatusCodeSame(200);

        $otherToken = $this->token(['upn' => 'other@example.com']);
        $this->assertSame(['imported' => false], $this->post('/teams/check', $otherToken, ['teamsId' => 'A']));

        $this->post('/teams/import', $otherToken, ['teamsId' => 'A'], ['file' => $this->recording()]);
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame(2, $this->importedRecordings());
    }

    public function testTheContentHashDetectsTheSameRecordingUnderAnotherId(): void
    {
        $this->user();
        $token = $this->token();
        $hash = 'AAAAAAAAAAAAAAAAAAAAAAAAAAA=';

        $this->post('/teams/import', $token, ['teamsId' => 'A', 'contentHash' => $hash], ['file' => $this->recording()]);
        $this->assertResponseStatusCodeSame(200);

        $this->assertSame(['imported' => true], $this->post('/teams/check', $token, ['teamsId' => 'B', 'contentHash' => $hash]));
        $this->assertSame(['imported' => false], $this->post('/teams/check', $token, ['teamsId' => 'B']));

        $this->post('/teams/import', $token, ['teamsId' => 'B', 'contentHash' => $hash], ['file' => $this->recording()]);
        $this->assertResponseStatusCodeSame(409);
        $this->assertSame(1, $this->importedRecordings());
    }

    public function testTheTitleAndTheTeamsPropertiesAreSaved(): void
    {
        $teacher = $this->user();

        $this->post('/teams/import', $this->token(), [
            'teamsId' => 'A',
            'contentHash' => 'AAAAAAAAAAAAAAAAAAAAAAAAAAA=',
            'title' => 'Clase 3',
            'origin' => 'channel',
            'teamId' => 'team-1',
            'channelId' => 'channel-1',
        ], ['file' => $this->recording()]);
        $this->assertResponseStatusCodeSame(200);

        $this->dm->clear();
        $multimediaObject = $this->dm->getRepository(MultimediaObject::class)->findOneBy(['properties.teamsId' => 'A']);
        $this->assertInstanceOf(MultimediaObject::class, $multimediaObject);
        $locales = self::getContainer()->getParameter('pumukit.locales');
        $this->assertSame(array_fill_keys($locales, 'Clase 3'), $multimediaObject->getI18nTitle());
        $this->assertSame((string) $teacher->getId(), $multimediaObject->getProperty('teamsImportedBy'));
        $this->assertSame('AAAAAAAAAAAAAAAAAAAAAAAAAAA=', $multimediaObject->getProperty('teamsContentHash'));
        $this->assertSame('channel', $multimediaObject->getProperty('teamsOrigin'));
        $this->assertSame('team-1', $multimediaObject->getProperty('teamsTeamId'));
        $this->assertSame('channel-1', $multimediaObject->getProperty('teamsChannelId'));
    }

    public function testInvalidHashOrOriginIsRejected(): void
    {
        $this->user();
        $token = $this->token();
        $invalid = [
            ['contentHash' => 'not-a-hash'],
            ['contentHash' => 'AAAAAAAAAAAAAAAAAAAAAAAAAAAA'],
            ['origin' => 'other'],
            ['teamId' => str_repeat('a', 257)],
            ['channelId' => str_repeat('a', 257)],
        ];

        foreach ($invalid as $case => $extra) {
            $parameters = array_merge(['teamsId' => 'A'], $extra);
            $this->post('/teams/check', $token, $parameters);
            $this->assertResponseStatusCodeSame(400, 'check '.$case);
            $response = $this->post('/teams/import', $token, $parameters, ['file' => $this->recording()]);
            $this->assertResponseStatusCodeSame(400, 'import '.$case);
            $this->assertArrayHasKey('error', $response);
        }

        $this->assertSame(0, $this->importedRecordings());
    }
}
