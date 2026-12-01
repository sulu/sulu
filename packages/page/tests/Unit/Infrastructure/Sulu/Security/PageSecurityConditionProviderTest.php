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

namespace Sulu\Page\Tests\Unit\Infrastructure\Sulu\Security;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Sulu\Content\Domain\Exception\UnresolvableSecurityContextException;
use Sulu\Page\Domain\Model\Page;
use Sulu\Page\Domain\Model\PageInterface;
use Sulu\Page\Infrastructure\Sulu\Security\PageSecurityConditionProvider;

#[CoversClass(PageSecurityConditionProvider::class)]
class PageSecurityConditionProviderTest extends TestCase
{
    use ProphecyTrait;

    public function testResolveTakesTheContextOfTheWebspaceOfThePage(): void
    {
        $page = $this->prophesize(PageInterface::class);
        $page->getSecurityContext()->willReturn('sulu.webspaces.example');
        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $entityManager->find(Page::class, 'page-id-1')->willReturn($page->reveal());

        $condition = (new PageSecurityConditionProvider($entityManager->reveal()))->resolve('page-id-1', 'en');

        $this->assertSame('sulu.webspaces.example', $condition->getSecurityContext());
        $this->assertSame('en', $condition->getLocale());
        $this->assertSame(Page::class, $condition->getObjectType());
        $this->assertSame('page-id-1', $condition->getObjectId());
    }

    public function testResolveThrowsWhenThePageIsGone(): void
    {
        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $entityManager->find(Page::class, 'page-id-1')->willReturn(null);

        $this->expectException(UnresolvableSecurityContextException::class);
        $this->expectExceptionMessage('with id "page-id-1": it does not exist');

        (new PageSecurityConditionProvider($entityManager->reveal()))->resolve('page-id-1', 'en');
    }
}
