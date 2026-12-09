<?php

declare(strict_types=1);

namespace Pumukit\TeamsBundle\Controller;

use Pumukit\TeamsBundle\Services\APIService;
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
            $teamsId = $this->teamsId($request);
            $file = $request->files->get('file');
            if (!$file instanceof UploadedFile || !$file->isValid()) {
                throw TeamsApiException::badRequest('Missing recording');
            }
        } catch (TeamsApiException $exception) {
            return $this->error($exception);
        }

        $this->apiService->create($user, $teamsId, $file);

        return new JsonResponse('Imported!', Response::HTTP_OK);
    }

    /**
     * @Route("/check", name="teams.check")
     */
    public function wasImported(Request $request): Response
    {
        try {
            $this->authenticator->authenticate($request);
            $teamsId = $this->teamsId($request);
        } catch (TeamsApiException $exception) {
            return $this->error($exception);
        }

        return new JsonResponse(['imported' => $this->apiService->find($teamsId)]);
    }

    private function teamsId(Request $request): string
    {
        $teamsId = $request->request->all()['teamsId'] ?? '';
        $teamsId = is_string($teamsId) ? trim($teamsId) : '';
        if ('' === $teamsId || strlen($teamsId) > 1024) {
            throw TeamsApiException::badRequest('Missing teamsId');
        }

        return $teamsId;
    }

    private function error(TeamsApiException $exception): JsonResponse
    {
        $headers = Response::HTTP_UNAUTHORIZED === $exception->status ? ['WWW-Authenticate' => 'Bearer'] : [];

        return new JsonResponse(['error' => $exception->getMessage()], $exception->status, $headers);
    }
}
