<?php

declare(strict_types=1);

namespace Pumukit\TeamsBundle\Services;

final class ImportData
{
    public function __construct(
        public readonly string $teamsId,
        public readonly ?string $contentHash = null,
        public readonly ?string $origin = null,
        public readonly ?string $teamId = null,
        public readonly ?string $channelId = null,
        public readonly ?string $title = null
    ) {}
}
