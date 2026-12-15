<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Core\Mercure;

use EMS\CoreBundle\Core\User\UserManager;
use EMS\CoreBundle\Entity\User;
use EMS\Helpers\Standard\Json;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

use function Symfony\Component\String\u;

class MercureService
{
    public function __construct(
        private readonly HubInterface $mercureHub,
        private readonly UserManager $userManager,
        private readonly string $userUrl,
    ) {
    }

    private function getBaseUrl(): string
    {
        if ('' === $this->userUrl) {
            throw new \RuntimeException('EMSCO_URL_USER is not defined');
        }

        return u($this->userUrl)->trimSuffix('/')->toString();
    }

    public function getPublicUrl(): string
    {
        return $this->mercureHub->getPublicUrl();
    }

    /**
     * @param array<string, mixed> $params
     */
    public function topic(Topic $type, array $params = []): string
    {
        $topic = $this->getBaseUrl().'/'.$type->value;

        if ([] !== $params) {
            $topic = \strtr($topic, \array_combine(
                \array_map(static fn ($k) => '{'.$k.'}', \array_keys($params)),
                \array_values($params)
            ));

            if (\preg_match('/\{[^}]+}/', $topic)) {
                throw new \RuntimeException(\sprintf('Replace all params for "%s"', $topic));
            }
        }

        return $topic;
    }

    /** @return string[] */
    public function getTopics(): array
    {
        $userId = $this->userManager->getAuthenticatedUser()->getId();

        return [
            $this->topic(Topic::NOTIFICATIONS),
            $this->topic(Topic::USER, ['id' => $userId]),
        ];
    }

    /**
     * @param array<mixed> $data
     */
    public function publish(array $data, string ...$topics): void
    {
        if ([] === $topics) {
            throw new \RuntimeException('No publish topics passed.');
        }

        $this->mercureHub->publish(new Update($topics, Json::encode($data), true));
    }

    /**
     * @param array<mixed> $data
     */
    public function publishForUser(array $data, User|string|null $user = null): void
    {
        $user ??= $this->userManager->getAuthenticatedUser();
        if (\is_string($user)) {
            $user = $this->userManager->getUserByUsername($user);
        }

        if (null === $user) {
            throw new \RuntimeException('User not found.');
        }

        $topic = $this->topic(Topic::USER, ['id' => $user->getId()]);

        $this->publish($data, $topic);
    }
}
