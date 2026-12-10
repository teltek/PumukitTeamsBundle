<?php

declare(strict_types=1);

namespace Pumukit\TeamsBundle\Controller;

use Pumukit\TeamsBundle\Services\APIService;
use Pumukit\TeamsBundle\Services\ImportData;
use Pumukit\TeamsBundle\Services\TeamsApiException;
use Pumukit\TeamsBundle\Services\TeamsAuthenticator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * @Route("/teams", methods="POST")
 */
class APIController extends AbstractController
{
    private TeamsAuthenticator $authenticator;
    private APIService $apiService;

    public function __construct(TeamsAuthenticator $authenticator, APIService $APIService)
    {
        $this->authenticator = $authenticator;
        $this->apiService = $APIService;
    }

    /**
     * @Route("/import", name="teams.import")
     */
    public function import(Request $request): Response
    {
        try {
            $user = $this->authenticator->authenticate($request);
            $data = $this->importData($request);
            if ($this->apiService->find($user, $data->teamsId, $data->contentHash)) {
                return new JsonResponse(['imported' => true], Response::HTTP_CONFLICT);
            }
            $file = $request->files->get('file');
            if (!$file instanceof UploadedFile || !$file->isValid()) {
                throw TeamsApiException::badRequest('Missing recording');
            }
        } catch (TeamsApiException $exception) {
            return $this->error($exception);
        }

        $this->apiService->create($user, $data, $file);

        return new JsonResponse('Imported!', Response::HTTP_OK);
    }

    /**
     * @Route("/check", name="teams.check")
     */
    public function wasImported(Request $request): Response
    {
        try {
            $user = $this->authenticator->authenticate($request);
            $data = $this->importData($request);
        } catch (TeamsApiException $exception) {
            return $this->error($exception);
        }

        return new JsonResponse(['imported' => $this->apiService->find($user, $data->teamsId, $data->contentHash)]);
    }

    private function importData(Request $request): ImportData
    {
        $teamsId = $this->field($request, 'teamsId') ?? '';
        if ('' === $teamsId || strlen($teamsId) > 1024) {
            throw TeamsApiException::badRequest('Missing teamsId');
        }

        $contentHash = $this->field($request, 'contentHash');
        if (null !== $contentHash && 1 !== preg_match('/^[A-Za-z0-9+\/]{27}=$/', $contentHash)) {
            throw TeamsApiException::badRequest('Invalid contentHash');
        }

        $origin = $this->field($request, 'origin');
        if (null !== $origin && !in_array($origin, ['meeting', 'onedrive', 'channel'], true)) {
            throw TeamsApiException::badRequest('Invalid origin');
        }

        return new ImportData(
            $teamsId,
            $contentHash,
            $origin,
            $this->limitedField($request, 'teamId'),
            $this->limitedField($request, 'channelId'),
            $this->field($request, 'title')
        );
    }

    private function limitedField(Request $request, string $name): ?string
    {
        $value = $this->field($request, $name);
        if (null !== $value && strlen($value) > 256) {
            throw TeamsApiException::badRequest('Invalid '.$name);
        }

        return $value;
    }

    private function field(Request $request, string $name): ?string
    {
        $value = $request->request->all()[$name] ?? null;
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return '' === $value ? null : $value;
    }

    private function error(TeamsApiException $exception): JsonResponse
    {
        $headers = Response::HTTP_UNAUTHORIZED === $exception->status ? ['WWW-Authenticate' => 'Bearer'] : [];

        return new JsonResponse(['error' => $exception->getMessage()], $exception->status, $headers);
    }
}
