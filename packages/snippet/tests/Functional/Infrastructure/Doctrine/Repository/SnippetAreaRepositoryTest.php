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

namespace Sulu\Snippet\Tests\Functional\Infrastructure\Doctrine\Repository;

use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Sulu\Snippet\Domain\Repository\SnippetAreaRepositoryInterface;
use Sulu\Snippet\Tests\Traits\CreateSnippetTrait;

class SnippetAreaRepositoryTest extends SuluTestCase
{
    use CreateSnippetTrait;

    public function testFindByReturnsOnlyTheAreasOfTheSnippet(): void
    {
        self::purgeDatabase();
        $chosen = static::createSnippet(['en' => ['live' => ['template' => 'snippet', 'title' => 'Chosen']]]);
        $other = static::createSnippet(['en' => ['live' => ['template' => 'snippet', 'title' => 'Other']]]);
        static::createSnippetArea('hotel', 'sulu-io', $chosen);
        static::createSnippetArea('with-cache', 'sulu-io', $other);
        self::getEntityManager()->flush();
        self::getEntityManager()->clear();

        /** @var SnippetAreaRepositoryInterface $repository */
        $repository = self::getContainer()->get('sulu_snippet.snippet_area_repository');

        $areaKeys = [];
        foreach ($repository->findBy(['snippetUuid' => $chosen->getUuid()]) as $snippetArea) {
            $areaKeys[] = $snippetArea->getAreaKey();
        }

        $this->assertSame(['hotel'], $areaKeys);
    }
}
