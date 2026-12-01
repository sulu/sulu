<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\MediaBundle\Entity;

use Doctrine\ORM\Tools\Pagination\Paginator;
use Sulu\Component\Security\Authentication\UserInterface;

/**
 * Defines the method for the doctrine repository.
 */
interface CollectionRepositoryInterface
{
    /**
     * Finds a collection set starting by given ID and depth.
     *
     * @param int $depth
     * @param array $filter
     * @param array $sortBy
     * @param UserInterface $user The user for which the additional access control should be checked
     * @param int $permission The permission mask the user requires, if it is passed for the access control check
     *
     * @return Collection[]
     */
    public function findCollectionSet(
        $depth = 0,
        $filter = [],
        ?CollectionInterface $collection = null,
        $sortBy = [],
        ?UserInterface $user = null,
        $permission = null
    );

    /**
     * Returns the number of matched collections by a given set of parameters.
     *
     * @param int $depth The depth to which collections are loaded
     * @param array $filter The array of filters to apply
     *
     * @return int The number of matched collections
     */
    public function countCollections($depth = 0, $filter = [], ?CollectionInterface $collection = null);

    /**
     * Returns the number of media contained in a given collection.
     *
     * @param CollectionInterface $collection The collection for which the number of media should be returned
     *
     * @return int The number of media in the given collection
     */
    public function countMedia(CollectionInterface $collection);

    /**
     * Returns the number of sub collections contained in a given collection.
     *
     * @param CollectionInterface $collection The collectionf or which the number of sub collections should be returned
     *
     * @return int The number of sub collection in the given collection
     */
    public function countSubCollections(CollectionInterface $collection);

    /**
     * Finds the collection with a given id.
     *
     * @param int $id
     *
     * @return CollectionInterface|null
     */
    public function findCollectionById($id);

    /**
     * finds all collections, can be filtered with parent and depth.
     *
     * If a search is given, the whole subtree of the parent (or all collections if no parent is given) is
     * searched by title, and the depth is ignored. The optional locale defines which title is searched.
     * For a search, system collections are excluded if "systemCollections" is false, and the access control is
     * applied if a "permission" (and optionally a "user") is given.
     *
     * @param array $filter
     * @param int $limit
     * @param int $offset
     * @param array $sortBy sort by e.g. array('title' => 'ASC')
     *
     * @return Paginator<CollectionInterface>|array{}
     */
    public function findCollections($filter = [], $limit = null, $offset = null, $sortBy = []);

    /**
     * Finds the breadcrumb of a collection with given id.
     *
     * @param int $id
     *
     * @return CollectionInterface[]
     */
    public function findCollectionBreadcrumbById($id);

    /**
     * Finds collection by key.
     *
     * @param string $key
     *
     * @return CollectionInterface|null
     */
    public function findCollectionByKey($key);

    /**
     * Finds the parent collections and all the sliblings of them + the children of given id.
     *
     * @param int $id
     * @param string $locale
     *
     * @return Collection[]
     */
    public function findTree($id, $locale);

    /**
     * Returns collection-type for collection-id.
     *
     * @param int $id
     *
     * @return string
     */
    public function findCollectionTypeById($id);

    /**
     * @return array<array{id: int, resourceKey: string, depth: int}>
     */
    public function findDescendantCollectionResources(int $ancestorId): array;

    public function countUnauthorizedDescendantCollections(int $ancestorId, UserInterface $user, int $permission): int;
}
