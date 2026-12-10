<?php

namespace Pumukit\TeamsBundle\Services;

use Doctrine\ODM\MongoDB\DocumentManager;
use Pumukit\CoreBundle\Services\i18nService;
use Pumukit\SchemaBundle\Document\MultimediaObject;
use Pumukit\SchemaBundle\Document\User;
use Pumukit\TeamsBundle\PumukitTeamsBundle;

class MultimediaObjectUpdaterService
{
    private DocumentManager $documentManager;

    private i18nService $i18nService;

    public function __construct(DocumentManager $documentManager, i18nService $i18nService)
    {
        $this->documentManager = $documentManager;
        $this->i18nService = $i18nService;
    }

    public function addTeamsData(MultimediaObject $multimediaObject, User $user, ImportData $data): void
    {
        $multimediaObject->setProperty('teamsId', $data->teamsId);
        $multimediaObject->setProperty(PumukitTeamsBundle::IMPORTED_BY_PROPERTY, (string) $user->getId());

        $properties = [
            PumukitTeamsBundle::CONTENT_HASH_PROPERTY => $data->contentHash,
            'teamsOrigin' => $data->origin,
            'teamsTeamId' => $data->teamId,
            'teamsChannelId' => $data->channelId,
        ];
        foreach ($properties as $name => $value) {
            if (null !== $value) {
                $multimediaObject->setProperty($name, $value);
            }
        }

        if (null !== $data->title && '' !== $data->title) {
            $multimediaObject->setI18nTitle($this->i18nService->generateI18nText($data->title));
        }

        $this->documentManager->flush();
    }
}
