<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\CategoryBundle\Tests\Functional\Api;

use JMS\Serializer\SerializationContext;
use Sulu\Bundle\CategoryBundle\Api\Category as ApiCategory;
use Sulu\Bundle\CategoryBundle\Entity\Category;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;

class CategorySerializationTest extends SuluTestCase
{
    /**
     * @param string[]|null $groups
     *
     * @return array<mixed>
     */
    private function serialize(?array $groups): array
    {
        $this->purgeDatabase();
        $em = $this->getEntityManager();

        $category = new Category();
        $category->setKey('shop');
        $category->setDefaultLocale('en');
        $em->persist($category);
        $em->flush();

        $apiCategory = new ApiCategory($category, 'en');
        $apiCategory->setPath('Shop > Shirts');

        $context = SerializationContext::create();
        if (null !== $groups) {
            $context->setGroups($groups);
        }

        $json = $this->getContainer()->get('jms_serializer')->serialize($apiCategory, 'json', $context);
        $data = \json_decode($json, true);
        $this->assertIsArray($data);

        return $data;
    }

    public function testPathWithTheFullCategoryGroup(): void
    {
        $this->assertSame('Shop > Shirts', $this->serialize(['fullCategory'])['path'] ?? null);
    }

    public function testPathWithoutGroups(): void
    {
        $this->assertSame('Shop > Shirts', $this->serialize(null)['path'] ?? null);
    }

    public function testNoPathWithThePartialCategoryGroup(): void
    {
        $this->assertArrayNotHasKey('path', $this->serialize(['partialCategory']));
    }
}
