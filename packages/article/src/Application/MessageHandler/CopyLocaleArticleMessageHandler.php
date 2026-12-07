<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Article\Application\MessageHandler;

use Sulu\Article\Application\Message\CopyLocaleArticleMessage;
use Sulu\Article\Domain\Event\ArticleTranslationCopiedEvent;
use Sulu\Article\Domain\Model\ArticleInterface;
use Sulu\Article\Domain\Repository\ArticleRepositoryInterface;
use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Content\Application\ContentCopier\ContentCopierInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;

/**
 * @internal This class should not be instantiated by a project.
 *           Create your own Message and Handler instead.
 */
final class CopyLocaleArticleMessageHandler
{
    public function __construct(
        private readonly ArticleRepositoryInterface $articleRepository,
        private readonly ContentCopierInterface $contentCopier,
        private readonly DomainEventCollectorInterface $domainEventCollector
    ) {
    }

    public function __invoke(CopyLocaleArticleMessage $message): ArticleInterface
    {
        $article = $this->articleRepository->getOneBy(
            $message->getIdentifier(),
            [
                ArticleRepositoryInterface::SELECT_ARTICLE_CONTENT => [
                    'selects' => [],
                    'dimensionAttributes' => [
                        'locale' => [$message->getSourceLocale(), $message->getTargetLocale()],
                        'stage' => DimensionContentInterface::STAGE_DRAFT,
                    ],
                ],
            ]
        );

        $this->contentCopier->copy(
            $article,
            [
                'stage' => DimensionContentInterface::STAGE_DRAFT,
                'locale' => $message->getSourceLocale(),
            ],
            $article,
            [
                'stage' => DimensionContentInterface::STAGE_DRAFT,
                'locale' => $message->getTargetLocale(),
            ],
            [
                'ignoredAttributes' => ['mainWebspace', 'additionalWebspaces'],
            ]
        );

        $this->domainEventCollector->collect(new ArticleTranslationCopiedEvent($article, $message->getTargetLocale(), $message->getSourceLocale(), []));

        return $article;
    }
}
