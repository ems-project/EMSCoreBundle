<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Controller;

use EMS\CoreBundle\Core\Mercure\MercureService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mercure\Authorization;

class MercureController
{
    public function __construct(
        private readonly MercureService $mercureService,
        private readonly Authorization $authorization,
    ) {
    }

    public function getToken(Request $request): JsonResponse
    {
        $topics = $this->mercureService->getTopics();

        $this->authorization->setCookie($request, $topics);

        return new JsonResponse([
            'url' => $this->mercureService->getPublicUrl(),
            'topics' => $topics,
        ]);
    }
}
