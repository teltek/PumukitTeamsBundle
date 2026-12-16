<?php

declare(strict_types=1);

namespace Pumukit\TeamsBundle\Services;

use Doctrine\ODM\MongoDB\DocumentManager;
use MongoDB\BSON\ObjectId;
use Pumukit\EncoderBundle\Services\DTO\JobOptions;
use Pumukit\EncoderBundle\Services\JobCreator;
use Pumukit\SchemaBundle\Document\MultimediaObject;
use Pumukit\SchemaBundle\Document\Series;
use Pumukit\SchemaBundle\Document\User;
use Pumukit\SchemaBundle\Services\FactoryService;
use Pumukit\SchemaBundle\Services\PersonalSeriesService;
use Pumukit\TeamsBundle\PumukitTeamsBundle;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class APIService
{
    private $documentManager;
    private $multimediaObjectUpdaterService;
    private $jobCreator;
    private $factoryService;
    private string $profile;

    public function __construct(
        DocumentManager $documentManager,
        MultimediaObjectUpdaterService $multimediaObjectUpdaterService,
        JobCreator $jobCreator,
        FactoryService $factoryService,
        string $profile
    ) {
        $this->documentManager = $documentManager;
        $this->multimediaObjectUpdaterService = $multimediaObjectUpdaterService;
        $this->jobCreator = $jobCreator;
        $this->factoryService = $factoryService;
        $this->profile = $profile;
    }

    public function find(User $user, string $teamsId, ?string $contentHash): bool
    {
        $identifiers = [['properties.teamsId' => $teamsId]];
        if (null !== $contentHash) {
            $identifiers[] = ['properties.'.PumukitTeamsBundle::CONTENT_HASH_PROPERTY => $contentHash];
        }

        $multimediaObject = $this->documentManager->getRepository(MultimediaObject::class)->findOneBy([
            'properties.'.PumukitTeamsBundle::IMPORTED_BY_PROPERTY => (string) $user->getId(),
            '$or' => $identifiers,
        ]);

        return $multimediaObject instanceof MultimediaObject;
    }

    public function create(User $user, ImportData $data, UploadedFile $file): void
    {
        $series = $this->getOrCreatePersonalSeriesForApi($user);

        $multimediaObject = $this->factoryService->createMultimediaObject($series, true, $user);

        $jobOptions = new JobOptions($this->profile, 2, 'en', []);
        $this->jobCreator->fromUploadedFile($multimediaObject, $file, $jobOptions);

        $this->multimediaObjectUpdaterService->addTeamsData($multimediaObject, $user, $data);
    }

    private function getOrCreatePersonalSeriesForApi(User $user): Series
    {
        if ($user->getPersonalSeries()) {
            $series = $this->documentManager
                ->getRepository(Series::class)
                ->findOneBy(['_id' => new ObjectId($user->getPersonalSeries())])
            ;

            if ($series instanceof Series) {
                return $series;
            }
        }

        return $this->createPersonalSeriesForApi($user);
    }

    private function createPersonalSeriesForApi(User $user): Series
    {
        $series = $this->factoryService->createSeries(
            $user,
            $this->generateDefaultPersonalSeriesTitleForApi($user)
        );

        $series->setProperty(PersonalSeriesService::DEFAULT_PERSONAL_SERIES_PROPERTY, true);

        $user->setPersonalSeries($series->getId());
        $this->documentManager->flush();

        return $series;
    }

    private function generateDefaultPersonalSeriesTitleForApi(User $user): array
    {
        return [
            'en' => 'Videos of '.$user->getUsername(),
            'es' => 'Vídeos de '.$user->getUsername(),
            'ca' => 'Vídeos de '.$user->getUsername(),
            'eu' => $user->getUsername().'-ren bideoak',
            'gl' => 'Vídeos de '.$user->getUsername(),
            'fr' => 'Vidéos de '.$user->getUsername(),
            'de' => 'Videos von '.$user->getUsername(),
            'it' => 'Video di '.$user->getUsername(),
            'pt' => 'Vídeos de '.$user->getUsername(),
            'va' => 'Vídeos de '.$user->getUsername(),
            'ru' => 'Видео пользователя '.$user->getUsername(),
            'zh' => $user->getUsername().'的影片',
            'ja' => $user->getUsername().'のビデオ',
            'ko' => $user->getUsername().'님의 동영상',
        ];
    }
}
