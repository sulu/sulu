<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Snippet\Application\MessageHandler;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Content\Application\ContentCopier\ContentCopierInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Snippet\Application\Message\CopyLocaleSnippetMessage;
use Sulu\Snippet\Domain\Event\SnippetTranslationCopiedEvent;
use Sulu\Snippet\Domain\Model\SnippetInterface;
use Sulu\Snippet\Domain\Repository\SnippetRepositoryInterface;

/**
 * @internal This class should not be instantiated by a project.
 *           Create your own Message and Handler instead.
 */
final class CopyLocaleSnippetMessageHandler
{
    public function __construct(
        private readonly SnippetRepositoryInterface $snippetRepository,
        private readonly ContentCopierInterface $contentCopier,
        private readonly DomainEventCollectorInterface $domainEventCollector,
    ) {
    }

    public function __invoke(CopyLocaleSnippetMessage $message): SnippetInterface
    {
        $snippet = $this->snippetRepository->getOneBy(
            $message->getIdentifier(),
            [
                SnippetRepositoryInterface::SELECT_SNIPPET_CONTENT => [
                    'selects' => [],
                    'dimensionAttributes' => [
                        'locale' => [$message->getSourceLocale(), $message->getTargetLocale()],
                        'stage' => DimensionContentInterface::STAGE_DRAFT,
                    ],
                ],
            ]
        );

        $this->contentCopier->copy(
            $snippet,
            [
                'stage' => DimensionContentInterface::STAGE_DRAFT,
                'locale' => $message->getSourceLocale(),
            ],
            $snippet,
            [
                'stage' => DimensionContentInterface::STAGE_DRAFT,
                'locale' => $message->getTargetLocale(),
            ]
        );

        $this->domainEventCollector->collect(new SnippetTranslationCopiedEvent($snippet, $message->getTargetLocale(), $message->getSourceLocale(), []));

        return $snippet;
    }
}
