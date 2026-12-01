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

namespace Sulu\Page\Tests\Unit\Infrastructure\Sulu\Route;

use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Page\Domain\Repository\PageRepositoryInterface;
use Sulu\Page\Infrastructure\Sulu\Route\PageResourceLocatorGenerator;
use Sulu\Route\Application\ResourceLocator\ResourceLocatorGeneratorInterface;
use Sulu\Route\Application\ResourceLocator\ResourceLocatorRequest;

class PageResourceLocatorGeneratorTest extends TestCase
{
    use ProphecyTrait;

    /** @var ObjectProphecy<ResourceLocatorGeneratorInterface> */
    private ObjectProphecy $inner;

    /** @var ObjectProphecy<PageRepositoryInterface> */
    private ObjectProphecy $pageRepository;

    private PageResourceLocatorGenerator $generator;

    protected function setUp(): void
    {
        $this->inner = $this->prophesize(ResourceLocatorGeneratorInterface::class);
        $this->pageRepository = $this->prophesize(PageRepositoryInterface::class);
        $this->generator = new PageResourceLocatorGenerator($this->inner->reveal(), $this->pageRepository->reveal());
    }

    public function testGenerateWithPublishedParent(): void
    {
        $request = $this->createRequest('pages', 'parent-uuid');

        $this->pageRepository->countBy(['uuid' => 'parent-uuid', 'locale' => 'en', 'stage' => 'live'])
            ->willReturn(1);
        $this->inner->generate($request)->willReturn('/parent/child');

        $this->assertSame('/parent/child', $this->generator->generate($request));
    }

    public function testGenerateWithUnpublishedParent(): void
    {
        $request = $this->createRequest('pages', 'parent-uuid');

        $this->pageRepository->countBy(['uuid' => 'parent-uuid', 'locale' => 'en', 'stage' => 'live'])
            ->willReturn(0);
        $this->inner->generate(Argument::that(
            fn (ResourceLocatorRequest $innerRequest): bool => null === $innerRequest->parentResourceId
                && ['title' => 'Child'] === $innerRequest->parts
                && 'child-uuid' === $innerRequest->resourceId
                && true === $innerRequest->relative,
        ))->willReturn('/child');

        $this->assertSame('/child', $this->generator->generate($request));
    }

    public function testGenerateWithoutParent(): void
    {
        $request = $this->createRequest('pages', null);

        $this->pageRepository->countBy(Argument::any())->shouldNotBeCalled();
        $this->inner->generate($request)->willReturn('/child');

        $this->assertSame('/child', $this->generator->generate($request));
    }

    public function testGenerateWithOtherParentResourceKey(): void
    {
        $request = $this->createRequest('categories', 'parent-id');

        $this->pageRepository->countBy(Argument::any())->shouldNotBeCalled();
        $this->inner->generate($request)->willReturn('/parent/child');

        $this->assertSame('/parent/child', $this->generator->generate($request));
    }

    private function createRequest(string $parentResourceKey, ?string $parentResourceId): ResourceLocatorRequest
    {
        return new ResourceLocatorRequest(
            ['title' => 'Child'],
            'en',
            'sulu-io',
            'pages',
            'child-uuid',
            $parentResourceId,
            $parentResourceKey,
            null,
            true,
        );
    }
}
