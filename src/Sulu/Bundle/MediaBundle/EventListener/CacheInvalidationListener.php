<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\MediaBundle\EventListener;

use Doctrine\Common\Collections\Collection;
use Doctrine\Persistence\Event\LifecycleEventArgs;
use Sulu\Bundle\CategoryBundle\Entity\CategoryInterface;
use Sulu\Bundle\HttpCacheBundle\Cache\CacheManagerInterface;
use Sulu\Bundle\MediaBundle\Entity\CollectionInterface;
use Sulu\Bundle\MediaBundle\Entity\CollectionMeta;
use Sulu\Bundle\MediaBundle\Entity\File;
use Sulu\Bundle\MediaBundle\Entity\FileVersion;
use Sulu\Bundle\MediaBundle\Entity\FileVersionMeta;
use Sulu\Bundle\MediaBundle\Entity\MediaInterface;
use Sulu\Bundle\TagBundle\Tag\TagInterface;

/**
 * Invalidate references when media is persisted.
 */
class CacheInvalidationListener
{
    public function __construct(private ?CacheManagerInterface $cacheManager)
    {
    }

    /**
     * @param LifecycleEventArgs<\Doctrine\Persistence\ObjectManager> $eventArgs
     *
     * @return void
     */
    public function postPersist(LifecycleEventArgs $eventArgs)
    {
        $this->invalidateEntity($eventArgs->getObject());
    }

    /**
     * @param LifecycleEventArgs<\Doctrine\Persistence\ObjectManager> $eventArgs
     *
     * @return void
     */
    public function postUpdate(LifecycleEventArgs $eventArgs)
    {
        $this->invalidateEntity($eventArgs->getObject());
    }

    /**
     * @param LifecycleEventArgs<\Doctrine\Persistence\ObjectManager> $eventArgs
     *
     * @return void
     */
    public function preRemove(LifecycleEventArgs $eventArgs)
    {
        $this->invalidateEntity($eventArgs->getObject());
    }

    /**
     * @return void
     */
    private function invalidateEntity(object $object)
    {
        $cacheManager = $this->cacheManager;

        if (!$cacheManager) {
            return;
        }

        if ($object instanceof MediaInterface) {
            $cacheManager->invalidateReference(MediaInterface::RESOURCE_KEY, (string) $object->getId());
        } elseif ($object instanceof CollectionInterface) {
            $cacheManager->invalidateReference(CollectionInterface::RESOURCE_KEY, (string) $object->getId());
        } elseif ($object instanceof CollectionMeta) {
            $collection = $object->getCollection();
            $this->invalidateEntity($collection);
        } elseif ($object instanceof File) {
            $this->invalidateEntity($object->getMedia());
        } elseif ($object instanceof FileVersion) {
            $file = $object->getFile();
            if ($file) {
                $this->invalidateEntity($file);
            }
            $this->invalidateTags($cacheManager, $object->getTags());
            $this->invalidateCategories($cacheManager, $object->getCategories());
        } elseif ($object instanceof FileVersionMeta) {
            $this->invalidateEntity($object->getFileVersion());
        }
    }

    /**
     * @param Collection<int, TagInterface> $tags
     *
     * @return void
     */
    private function invalidateTags(CacheManagerInterface $cacheManager, \Doctrine\Common\Collections\Collection $tags)
    {
        foreach ($tags as $tag) {
            $cacheManager->invalidateReference(TagInterface::RESOURCE_KEY, (string) $tag->getId());
        }
    }

    /**
     * @param Collection<int, CategoryInterface> $categories
     *
     * @return void
     */
    private function invalidateCategories(CacheManagerInterface $cacheManager, \Doctrine\Common\Collections\Collection $categories)
    {
        foreach ($categories as $category) {
            $cacheManager->invalidateReference(CategoryInterface::RESOURCE_KEY, (string) $category->getId());
        }
    }
}
