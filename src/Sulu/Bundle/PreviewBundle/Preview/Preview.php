<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\PreviewBundle\Preview;

use Doctrine\Common\Cache\Cache;
use Psr\Cache\CacheItemPoolInterface;
use Sulu\Bundle\PreviewBundle\Preview\Exception\TokenNotFoundException;
use Sulu\Bundle\PreviewBundle\Preview\Exception\TokenNotOwnedException;
use Sulu\Bundle\PreviewBundle\Preview\Object\PreviewObjectProviderInterface;
use Sulu\Bundle\PreviewBundle\Preview\Object\PreviewObjectProviderRegistryInterface;
use Sulu\Bundle\PreviewBundle\Preview\Renderer\PreviewRendererInterface;
use Sulu\Component\Security\Authentication\UserInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

class Preview implements PreviewInterface
{
    public const CONTENT_REPLACER = '<!-- CONTENT-REPLACER -->';

    /**
     * @var PreviewCache
     */
    private $cache;

    /**
     * @param CacheItemPoolInterface|Cache $cache
     */
    public function __construct(
        private PreviewObjectProviderRegistryInterface $previewObjectProviderRegistry,
        $cache,
        private PreviewRendererInterface $renderer,
        private int $cacheLifeTime = 3600,
        private ?TokenStorageInterface $tokenStorage = null,
        private ?string $secret = null,
    ) {
        $this->cache = new PreviewCache($cache);

        if (null === $this->tokenStorage) {
            @trigger_deprecation('sulu/sulu', '2.6.30', 'Instantiating Preview without the $tokenStorage argument is deprecated.');
        }

        if (null === $this->secret) {
            @trigger_deprecation('sulu/sulu', '2.6.30', 'Instantiating Preview without the $secret argument is deprecated.');
        }
    }

    public function start(string $providerKey, string $id, int $userId, array $data = [], array $options = []): string
    {
        $locale = $options['locale'] ?? null;
        $provider = $this->getProvider($providerKey);
        $object = $provider->getObject($id, $locale);

        $cacheItem = new PreviewCacheItem($id, $userId, $providerKey, $object, $this->secret);
        if (!empty($data)) {
            $provider->setValues($object, $locale, $data);
        }

        $this->save($cacheItem);

        return $cacheItem->getToken();
    }

    public function stop(string $token): void
    {
        if (!$this->exists($token)) {
            return;
        }

        $this->fetchData($token);

        $this->cache->delete($token);
    }

    public function exists(string $token): bool
    {
        return $this->cache->contains($token);
    }

    public function update(
        string $token,
        array $data,
        array $options = []
    ): string {
        $locale = $options['locale'] ?? null;
        $cacheItem = $this->fetch($token);

        $provider = $this->getProvider($cacheItem->getProviderKey());
        if (!empty($data)) {
            $provider->setValues($cacheItem->getObject(), $locale, $data);
            $this->save($cacheItem);
        }

        return $this->renderPartial($cacheItem, $options);
    }

    public function updateContext(
        string $token,
        array $context,
        array $data,
        array $options = []
    ): string {
        $locale = $options['locale'] ?? null;
        $cacheItem = $this->fetch($token);

        $provider = $this->getProvider($cacheItem->getProviderKey());
        if (!empty($data)) {
            $provider->setValues($cacheItem->getObject(), $locale, $data);
        }

        if (0 === \count($context)) {
            return $this->renderer->render(
                $cacheItem->getObject(),
                $cacheItem->getId(),
                false,
                $options
            );
        }

        $cacheItem->setObject($provider->setContext($cacheItem->getObject(), $locale, $context));

        $html = $this->renderer->render(
            $cacheItem->getObject(),
            $cacheItem->getId(),
            false,
            $options
        );

        $cacheItem->setHtml($this->removeContent($html));
        $this->save($cacheItem);

        return $this->renderPartial($cacheItem, $options);
    }

    public function render(
        string $token,
        array $options = []
    ): string {
        $cacheItem = $this->fetch($token);

        $html = $this->renderer->render(
            $cacheItem->getObject(),
            $cacheItem->getId(),
            false,
            $options
        );

        $cacheItem->setHtml($this->removeContent($html));
        $this->save($cacheItem);

        return $this->renderPartial($cacheItem, $options);
    }

    protected function renderPartial(
        PreviewCacheItem $cacheItem,
        array $options = []
    ): string {
        $partialHtml = $this->renderer->render(
            $cacheItem->getObject(),
            $cacheItem->getId(),
            true,
            $options
        );

        return \str_replace(self::CONTENT_REPLACER, $partialHtml, $cacheItem->getHtml());
    }

    protected function removeContent(string $html): string
    {
        $parts = \explode(self::CONTENT_REPLACER, $html);

        if (!isset($parts[2])) {
            throw new \RuntimeException('The "{% block content %}" could not be found in the twig template.');
        }

        return $parts[0] . self::CONTENT_REPLACER . $parts[2];
    }

    protected function getProvider(string $providerKey): PreviewObjectProviderInterface
    {
        return $this->previewObjectProviderRegistry->getPreviewObjectProvider($providerKey);
    }

    protected function save(PreviewCacheItem $item): void
    {
        $data = [
            'id' => $item->getId(),
            'userId' => $item->getUserId(),
            'providerKey' => $item->getProviderKey(),
            'html' => $item->getHtml(),
            'object' => $this->getProvider($item->getProviderKey())->serialize($item->getObject()),
            'objectClass' => \get_class($item->getObject()),
        ];

        $this->cache->save($item->getToken(), \json_encode($data), $this->cacheLifeTime);
    }

    protected function fetch(string $token): PreviewCacheItem
    {
        $data = $this->fetchData($token);
        $provider = $this->getProvider($data['providerKey']);

        $cacheItem = new PreviewCacheItem(
            $data['id'],
            $data['userId'],
            $data['providerKey'],
            $provider->deserialize($data['object'], $data['objectClass']),
            $this->secret,
        );
        if ($data['html']) {
            $cacheItem->setHtml($data['html']);
        }

        return $cacheItem;
    }

    /**
     * @return array{id: string, userId: int, providerKey: string, html: string|null, object: string, objectClass: string}
     */
    private function fetchData(string $token): array
    {
        if (!$this->exists($token)) {
            throw new TokenNotFoundException($token);
        }

        /** @var array{id: string, userId: int, providerKey: string, html: string|null, object: string, objectClass: string} $data */
        $data = \json_decode($this->cache->fetch($token), true);
        $this->assertOwner($token, $data['userId']);

        return $data;
    }

    private function assertOwner(string $token, int $ownerUserId): void
    {
        if (null === $this->tokenStorage) {
            return;
        }

        $user = $this->tokenStorage->getToken()?->getUser();
        $userId = $user instanceof UserInterface ? $user->getId() : null;
        if ($ownerUserId !== $userId) {
            throw new TokenNotOwnedException($token, $ownerUserId, $userId);
        }
    }
}
