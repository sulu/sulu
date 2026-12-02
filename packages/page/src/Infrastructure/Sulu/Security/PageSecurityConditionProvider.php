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

namespace Sulu\Page\Infrastructure\Sulu\Security;

use Doctrine\ORM\EntityManagerInterface;
use Sulu\Component\Security\Authorization\SecurityCondition;
use Sulu\Content\Application\Security\SecurityConditionProviderInterface;
use Sulu\Content\Domain\Exception\UnresolvableSecurityContextException;
use Sulu\Page\Domain\Model\Page;
use Sulu\Page\Domain\Model\PageInterface;

/**
 * The context of a page is the one of its webspace, and a page has its own permissions.
 *
 * @internal
 */
final class PageSecurityConditionProvider implements SecurityConditionProviderInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function resolve(string $resourceId, string $locale): SecurityCondition
    {
        $page = $this->entityManager->find(Page::class, $resourceId);

        if (!$page instanceof PageInterface) {
            throw new UnresolvableSecurityContextException(\sprintf(
                'Cannot resolve a security context from "%s" with id "%s": it does not exist.',
                Page::class,
                $resourceId,
            ));
        }

        return new SecurityCondition($page->getSecurityContext(), $locale, Page::class, $resourceId);
    }
}
