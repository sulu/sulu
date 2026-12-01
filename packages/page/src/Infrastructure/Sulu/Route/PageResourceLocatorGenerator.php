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

namespace Sulu\Page\Infrastructure\Sulu\Route;

use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Page\Domain\Model\PageInterface;
use Sulu\Page\Domain\Repository\PageRepositoryInterface;
use Sulu\Route\Application\ResourceLocator\ResourceLocatorGeneratorInterface;
use Sulu\Route\Application\ResourceLocator\ResourceLocatorRequest;

/**
 * A page route already exists for the draft, so an unpublished parent page would otherwise
 * prefix the generated resource locator with a path which is not public.
 *
 * @internal this class is internal and should not be extended or relied on in custom code
 */
final readonly class PageResourceLocatorGenerator implements ResourceLocatorGeneratorInterface
{
    public function __construct(
        private ResourceLocatorGeneratorInterface $inner,
        private PageRepositoryInterface $pageRepository,
    ) {
    }

    public function generate(ResourceLocatorRequest $request): string
    {
        if (null !== $request->parentResourceId
            && PageInterface::RESOURCE_KEY === $request->resourceKey
            && PageInterface::RESOURCE_KEY === $request->parentResourceKey
            && !$this->isPublished($request->parentResourceId, $request->locale)
        ) {
            $request = new ResourceLocatorRequest(
                $request->parts,
                $request->locale,
                $request->webspace,
                $request->resourceKey,
                $request->resourceId,
                null,
                $request->parentResourceKey,
                $request->routeSchema,
                $request->relative,
            );
        }

        return $this->inner->generate($request);
    }

    private function isPublished(string $uuid, string $locale): bool
    {
        return 0 < $this->pageRepository->countBy([
            'uuid' => $uuid,
            'locale' => $locale,
            'stage' => DimensionContentInterface::STAGE_LIVE,
        ]);
    }
}
