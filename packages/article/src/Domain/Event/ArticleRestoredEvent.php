<?php

declare(strict_types=1);

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Article\Domain\Event;

use Sulu\Article\Domain\Model\ArticleInterface;
use Sulu\Article\Infrastructure\Sulu\Admin\ArticleAdmin;
use Sulu\Bundle\ActivityBundle\Domain\Event\DomainEvent;

class ArticleRestoredEvent extends DomainEvent
{
    /**
     * @param array{
     *     locales?: string[]
     * } $context
     * @param mixed[] $payload
     */
    public function __construct(
        private readonly ArticleInterface $article,
        private readonly ?string $articleTitle,
        private readonly array $context,
        private readonly array $payload,
    ) {
        parent::__construct();
    }

    public function getArticle(): ArticleInterface
    {
        return $this->article;
    }

    public function getEventType(): string
    {
        return 'restored';
    }

    public function getEventPayload(): ?array
    {
        return $this->payload;
    }

    public function getResourceKey(): string
    {
        return ArticleInterface::RESOURCE_KEY;
    }

    public function getResourceId(): string
    {
        return $this->article->getUuid();
    }

    public function getResourceTitle(): ?string
    {
        return $this->articleTitle;
    }

    public function getResourceSecurityContext(): ?string
    {
        return ArticleAdmin::SECURITY_CONTEXT;
    }

    /**
     * @return string[]|null
     */
    public function getAllLocales(): ?array
    {
        return $this->context['locales'] ?? null;
    }
}
