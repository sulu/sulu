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

namespace Sulu\Article\Tests\Functional\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use Sulu\Article\Application\Message\ApplyWorkflowTransitionArticleMessage;
use Sulu\Article\Application\Message\ModifyArticleMessage;
use Sulu\Article\Tests\Traits\CreateArticleTrait;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Messenger\Infrastructure\Symfony\Messenger\FlushMiddleware\EnableFlushStamp;
use Sulu\Page\Tests\Traits\CreatePageTrait;
use Sulu\Route\Domain\Model\Route;
use Sulu\Route\Domain\Repository\RouteRepositoryInterface;
use Sulu\Route\Domain\Value\RequestAttributeEnum;
use Symfony\Component\Messenger\Envelope;

#[CoversNothing]
class ArticleShadowPublishPageTreeRouteTest extends SuluTestCase
{
    use CreateArticleTrait;
    use CreatePageTrait;

    public function testPublishShadowLocaleKeepsItsOwnPageTreeRoute(): void
    {
        self::purgeDatabase();
        self::getContainer()->get('router.request_context')
            ->setParameter(RequestAttributeEnum::WEBSPACE->value, 'sulu-io');

        $page = self::createPage([
            'en' => ['live' => ['title' => 'Blog', 'url' => '/blog', 'template' => 'default']],
            'de' => ['live' => ['title' => 'Blog', 'url' => '/blog-de', 'template' => 'default']],
        ]);
        $pageUuid = $page->getUuid();

        $uuid = self::createArticle([
            'en' => ['live' => [
                'template' => 'page-tree-article',
                'title' => 'Source EN',
                'url' => ['page' => ['uuid' => $pageUuid, 'path' => '/blog'], 'suffix' => '/source-en'],
            ]],
        ])->getUuid();
        self::getEntityManager()->clear();

        $messageBus = self::getContainer()->get('sulu_message_bus');
        $messageBus->dispatch(new Envelope(
            new ModifyArticleMessage(['uuid' => $uuid], [
                'locale' => 'de',
                'template' => 'page-tree-article',
                'title' => 'Source EN',
                'url' => ['page' => ['uuid' => $pageUuid, 'path' => '/blog-de'], 'suffix' => '/quelle-de'],
                'shadowOn' => true,
                'shadowLocale' => 'en',
            ]),
            [new EnableFlushStamp()],
        ));
        $messageBus->dispatch(new Envelope(
            new ApplyWorkflowTransitionArticleMessage(['uuid' => $uuid], 'de', WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH),
            [new EnableFlushStamp()],
        ));

        /** @var RouteRepositoryInterface $routeRepository */
        $routeRepository = self::getContainer()->get('sulu_route.route_repository');
        $route = $routeRepository->findOneBy(['resourceKey' => 'articles', 'resourceId' => $uuid, 'locale' => 'de']);

        self::assertInstanceOf(Route::class, $route);
        self::assertSame('/blog-de/quelle-de', $route->getSlug());
    }
}
