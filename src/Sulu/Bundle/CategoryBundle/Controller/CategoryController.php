<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\CategoryBundle\Controller;

use FOS\RestBundle\View\ViewHandlerInterface;
use Sulu\Bundle\CategoryBundle\Admin\CategoryAdmin;
use Sulu\Bundle\CategoryBundle\Api\Category;
use Sulu\Bundle\CategoryBundle\Api\RootCategory;
use Sulu\Bundle\CategoryBundle\Category\CategoryManagerInterface;
use Sulu\Bundle\CategoryBundle\Entity\CategoryInterface;
use Sulu\Bundle\CategoryBundle\Entity\CategoryRepositoryInterface;
use Sulu\Component\Rest\AbstractRestController;
use Sulu\Component\Rest\Exception\MissingParameterException;
use Sulu\Component\Rest\Exception\RestException;
use Sulu\Component\Rest\ListBuilder\CollectionRepresentation;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilderFactoryInterface;
use Sulu\Component\Rest\ListBuilder\FieldDescriptorInterface;
use Sulu\Component\Rest\ListBuilder\ListBuilderInterface;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldDescriptorFactoryInterface;
use Sulu\Component\Rest\ListBuilder\PaginatedRepresentation;
use Sulu\Component\Rest\RestHelperInterface;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Makes categories available through a REST API.
 */
class CategoryController extends AbstractRestController implements SecuredControllerInterface
{
    /**
     * @param class-string $categoryClass
     */
    public function __construct(
        ViewHandlerInterface $viewHandler,
        private CategoryRepositoryInterface $categoryRepository,
        private TranslatorInterface $translator,
        private RestHelperInterface $restHelper,
        private DoctrineListBuilderFactoryInterface $listBuilderFactory,
        private FieldDescriptorFactoryInterface $fieldDescriptorFactory,
        private CategoryManagerInterface $categoryManager,
        private string $categoryClass
    ) {
        parent::__construct($viewHandler);
    }

    public function getAction($id, Request $request)
    {
        $locale = $this->getLocale($request) ?: throw new MissingParameterException(self::class, 'locale');
        $findCallback = function($id) use ($locale) {
            $entity = $this->categoryManager->findById($id);

            $category = $this->categoryManager->getApiObject($entity, $locale);
            $category->setPath($this->getPath($entity, $category, $locale));

            return $category;
        };

        $view = $this->responseGetById($id, $findCallback);

        return $this->handleView($view);
    }

    public function cgetAction(Request $request)
    {
        $locale = $this->getLocale($request) ?: throw new MissingParameterException(self::class, 'locale');
        $rootKey = $request->query->get('rootKey');
        $parentId = $request->query->get('parentId');
        $includeRoot = $request->query->getBoolean('includeRoot');

        if ('root' === $parentId) {
            $includeRoot = false;
            $parentId = null;
        }

        if ('true' == $request->query->get('flat')) {
            $rootId = ($rootKey) ? $this->categoryManager->findByKey($rootKey)->getId() : null;
            $expandedIds = \array_filter(\explode(',', $request->query->getString('expandedIds', $request->query->getString('selectedIds', $request->query->getString('ids', '')))));
            $defaultSort = !$request->query->has('sortBy');
            $list = $this->getListRepresentation(
                $request,
                $locale,
                $parentId ?? $rootId,
                $expandedIds,
                $request->query->has('expandedIds'),
                $includeRoot,
                $defaultSort
            );
        } elseif ($request->query->has('ids')) {
            $ids = \array_filter(\explode(',', $request->query->getString('ids')));
            $entities = $this->categoryManager->findByIds($ids);
            $categories = $this->categoryManager->getApiObjects($entities, $locale);
            $list = new CollectionRepresentation($categories, CategoryInterface::RESOURCE_KEY);
        } else {
            $entities = $this->categoryManager->findChildrenByParentKey($rootKey);
            $categories = $this->categoryManager->getApiObjects($entities, $locale);
            $list = new CollectionRepresentation($categories, CategoryInterface::RESOURCE_KEY);
        }

        return $this->handleView($this->view($list, 200));
    }

    public function postTriggerAction($id, Request $request)
    {
        $action = $request->query->getString('action') ?: throw new MissingParameterException(self::class, 'action');

        try {
            return match ($action) {
                'move' => $this->move($id, $request),
                default => throw new RestException(\sprintf('Unrecognized action: "%s"', $action)),
            };
        } catch (RestException $ex) {
            $view = $this->view($ex->toArray(), 400);

            return $this->handleView($view);
        }
    }

    /**
     * The names of the ancestors and of the category itself, e.g. "Shop > Shirts". Every name falls back to the
     * default locale of its own category, like getName() does.
     */
    private function getPath(CategoryInterface $entity, Category $category, string $locale): string
    {
        $names = [];
        $ancestors = $this->categoryRepository->findAncestorCategories($entity);
        foreach ($this->categoryManager->getApiObjects($ancestors, $locale) as $ancestor) {
            $names[] = $ancestor->getName();
        }
        $names[] = $category->getName();

        // a category without any translation has no name
        return \implode(' > ', \array_filter($names, static fn (?string $name): bool => null !== $name));
    }

    private function move($id, Request $request)
    {
        $destination = $request->query->get('destination') ?: throw new MissingParameterException(self::class, 'destination');
        if ('root' === $destination) {
            $destination = null;
        }

        $category = $this->categoryManager->move($id, $destination);

        return $this->handleView($this->view(
            $this->categoryManager->getApiObject($category, $this->getLocale($request)))
        );
    }

    public function postAction(Request $request)
    {
        return $this->saveCategory($request);
    }

    public function putAction($id, Request $request)
    {
        return $this->saveCategory($request, $id);
    }

    public function patchAction(Request $request, $id)
    {
        return $this->saveCategory($request, $id, true);
    }

    public function deleteAction($id)
    {
        $deleteCallback = function($id): void {
            $this->categoryManager->delete($id);
        };

        $view = $this->responseDelete($id, $deleteCallback);

        return $this->handleView($view);
    }

    /**
     * @return Response
     */
    protected function saveCategory(Request $request, $id = null, $patch = false)
    {
        $payload = $request->getPayload();
        $mediasData = $payload->all('medias');
        $medias = null;
        if ($mediasData && \array_key_exists('ids', $mediasData)) {
            $medias = $mediasData['ids'];
        }

        $locale = $this->getLocale($request) ?: throw new MissingParameterException(self::class, 'locale');
        $data = [
            'id' => $id,
            'name' => (empty($payload->get('name'))) ? null : $payload->get('name'),
            'description' => (empty($payload->get('description'))) ? null : $payload->get('description'),
            'medias' => $medias,
            'key' => (empty($payload->get('key'))) ? null : $payload->get('key'),
            'parent' => $request->query->get('parentId') ?? $payload->get('parentId'),
        ];
        $entity = $this->categoryManager->save($data, null, $locale, $patch);
        $category = $this->categoryManager->getApiObject($entity, $locale);

        return $this->handleView($this->view($category, 200));
    }

    protected function getListRepresentation(
        Request $request,
        $locale,
        $parentId = null,
        $expandedIds = [],
        $expandSelf = false,
        $includeRoot = false,
        bool $defaultSort = true
    ) {
        $listBuilder = $this->initializeListBuilder($locale, $defaultSort);

        // disable pagination to simplify tree handling
        $listBuilder->limit(null);

        // collect categories which children should get loaded
        $idsToExpand = [$parentId];
        if ($expandedIds) {
            $pathIds = $this->categoryRepository->findCategoryIdsBetween([$parentId], $expandedIds);
            $idsToExpand = \array_merge($idsToExpand, $pathIds);
            if ($expandSelf) {
                $idsToExpand = \array_merge($idsToExpand, $expandedIds);
            }
        }

        if ('csv' === $request->getRequestFormat()) {
            $idsToExpand = \array_filter($idsToExpand);
        }

        // generate expressions for collected parent-categories
        $parentExpressions = [];
        /** @var FieldDescriptorInterface $parentFieldDescriptor */
        $parentFieldDescriptor = $listBuilder->getFieldDescriptor('parent');
        foreach ($idsToExpand as $idToExpand) {
            $parentExpressions[] = $listBuilder->createWhereExpression(
                $parentFieldDescriptor,
                $idToExpand,
                ListBuilderInterface::WHERE_COMPARATOR_EQUAL
            );
        }

        $search = $request->query->get('search');

        if (!$search) {
            // expand collected parents if search is not set
            if (\count($parentExpressions) >= 2) {
                $listBuilder->addExpression($listBuilder->createOrExpression($parentExpressions));
            } elseif (\count($parentExpressions) >= 1) {
                $listBuilder->addExpression($parentExpressions[0]);
            }
        } elseif ($search && $parentId && !$expandedIds) {
            // filter for parentId when search is active and no expandedIds are set
            $listBuilder->addExpression($parentExpressions[0]);
        }

        $categories = $listBuilder->execute();

        foreach ($categories as &$category) {
            $category['hasChildren'] = ($category['lft'] + 1) !== $category['rgt'];

            $category['ghostLocale'] = null; // need always be set as the csv requires all columns have the same count
            if ($category['locale'] !== $locale) {
                $category['ghostLocale'] = $category['locale'];
            }
        }

        $usesIdsFallback = $request->query->has('ids')
                    && !$request->query->has('expandedIds')
                    && !$request->query->has('selectedIds');

        if (!empty($expandedIds) && !$search && !$usesIdsFallback) {
            $categoriesByParentId = [];
            foreach ($categories as &$category) {
                $categoryParentId = $category['parent'];
                if (!isset($categoriesByParentId[$categoryParentId])) {
                    $categoriesByParentId[$categoryParentId] = [];
                }
                $categoriesByParentId[$categoryParentId][] = &$category;
            }

            foreach ($categories as &$category) {
                if (!isset($categoriesByParentId[$category['id']])) {
                    continue;
                }

                $category['_embedded'] = [
                    CategoryInterface::RESOURCE_KEY => $categoriesByParentId[$category['id']],
                ];
            }

            $categories = $categoriesByParentId[$parentId] ?? [];
        }

        if ($includeRoot && !$parentId) {
            $categories = [
                new RootCategory(
                    $this->translator->trans('sulu_category.all_categories', [], 'admin'),
                    $categories
                ),
            ];
        }

        return new PaginatedRepresentation(
            $categories,
            CategoryInterface::RESOURCE_KEY,
            (int) $listBuilder->getCurrentPage(),
            (int) $listBuilder->getLimit(),
            (int) $listBuilder->count()
        );
    }

    private function initializeListBuilder($locale, bool $defaultSort = false): ListBuilderInterface
    {
        $fieldDescriptors = $this->fieldDescriptorFactory->getFieldDescriptors(CategoryInterface::RESOURCE_KEY);

        $listBuilder = $this->listBuilderFactory->create($this->categoryClass);
        $listBuilder->setParameter('locale', $locale);
        // sort by depth before initializing listbuilder with request parameter to avoid wrong sorting in frontend
        $listBuilder->sort($fieldDescriptors['depth']);
        $this->restHelper->initializeListBuilder($listBuilder, $fieldDescriptors);

        // add default sort order
        if ($defaultSort && isset($fieldDescriptors['name'])) {
            $listBuilder->sort($fieldDescriptors['name']);
        }
        $listBuilder->addSelectField($fieldDescriptors['depth']);
        $listBuilder->addSelectField($fieldDescriptors['parent']);
        $listBuilder->addSelectField($fieldDescriptors['locale']);
        $listBuilder->addSelectField($fieldDescriptors['defaultLocale']);
        $listBuilder->addSelectField($fieldDescriptors['lft']);
        $listBuilder->addSelectField($fieldDescriptors['rgt']);

        return $listBuilder;
    }

    public function getSecurityContext()
    {
        return CategoryAdmin::SECURITY_CONTEXT;
    }
}
