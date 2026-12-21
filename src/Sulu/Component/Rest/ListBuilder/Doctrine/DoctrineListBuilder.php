<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Component\Rest\ListBuilder\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Sulu\Bundle\SecurityBundle\AccessControl\AccessControlQueryEnhancerInterface;
use Sulu\Component\Rest\ListBuilder\AbstractListBuilder;
use Sulu\Component\Rest\ListBuilder\Doctrine\FieldDescriptor\DoctrineCaseFieldDescriptor;
use Sulu\Component\Rest\ListBuilder\Doctrine\FieldDescriptor\DoctrineCountFieldDescriptor;
use Sulu\Component\Rest\ListBuilder\Doctrine\FieldDescriptor\DoctrineFieldDescriptor;
use Sulu\Component\Rest\ListBuilder\Doctrine\FieldDescriptor\DoctrineFieldDescriptorInterface;
use Sulu\Component\Rest\ListBuilder\Doctrine\FieldDescriptor\DoctrineGroupConcatFieldDescriptor;
use Sulu\Component\Rest\ListBuilder\Doctrine\FieldDescriptor\DoctrineJoinDescriptor;
use Sulu\Component\Rest\ListBuilder\Event\ListBuilderCreateEvent;
use Sulu\Component\Rest\ListBuilder\Event\ListBuilderEvents;
use Sulu\Component\Rest\ListBuilder\Expression\BasicExpressionInterface;
use Sulu\Component\Rest\ListBuilder\Expression\ConjunctionExpressionInterface;
use Sulu\Component\Rest\ListBuilder\Expression\Doctrine\AbstractDoctrineExpression;
use Sulu\Component\Rest\ListBuilder\Expression\Doctrine\DoctrineAndExpression;
use Sulu\Component\Rest\ListBuilder\Expression\Doctrine\DoctrineBetweenExpression;
use Sulu\Component\Rest\ListBuilder\Expression\Doctrine\DoctrineInExpression;
use Sulu\Component\Rest\ListBuilder\Expression\Doctrine\DoctrineIsNotNullExpression;
use Sulu\Component\Rest\ListBuilder\Expression\Doctrine\DoctrineIsNullExpression;
use Sulu\Component\Rest\ListBuilder\Expression\Doctrine\DoctrineNotExpression;
use Sulu\Component\Rest\ListBuilder\Expression\Doctrine\DoctrineOrExpression;
use Sulu\Component\Rest\ListBuilder\Expression\Doctrine\DoctrineWhereExpression;
use Sulu\Component\Rest\ListBuilder\Expression\Exception\InvalidExpressionArgumentException;
use Sulu\Component\Rest\ListBuilder\Expression\ExpressionInterface;
use Sulu\Component\Rest\ListBuilder\FieldDescriptorInterface;
use Sulu\Component\Rest\ListBuilder\Filter\FilterTypeRegistry;
use Sulu\Component\Security\Authentication\UserInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * The listbuilder implementation for doctrine.
 */
class DoctrineListBuilder extends AbstractListBuilder
{
    use EncodeAliasTrait;

    /**
     * @var DoctrineFieldDescriptorInterface[]
     */
    protected $selectFields = [];

    /**
     * @var DoctrineFieldDescriptorInterface[]
     */
    protected $searchFields = [];

    /**
     * @var AbstractDoctrineExpression[]
     */
    protected $expressions = [];

    /**
     * Array of unique field descriptors from expressions.
     *
     * @var array
     */
    protected $expressionFields = [];

    /**
     * @var QueryBuilder
     */
    protected $queryBuilder;

    /**
     * @var bool
     */
    private $distinct = false;

    /**
     * @var DoctrineFieldDescriptorInterface
     */
    private $idField;

    /**
     * @var bool
     */
    private $permissionCheckWithDynamicEntityClass = false;

    /**
     * @var class-string
     */
    private $securedEntityName;

    /**
     * @var string
     */
    private $securedEntityClassField;

    /**
     * @var string
     */
    private $securedEntityIdField;

    /**
     * Array of unique field descriptors needed for secure-check.
     *
     * @var array
     */
    private $permissionCheckFields = [];

    /**
     * @param class-string $entityName
     */
    public function __construct(
        private readonly EntityManagerInterface $em,
        private $entityName,
        FilterTypeRegistry $filterTypeRegistry,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly array $permissions,
        private readonly AccessControlQueryEnhancerInterface $accessControlQueryEnhancer,
    ) {
        parent::__construct($filterTypeRegistry);
        $this->idField = new DoctrineFieldDescriptor(
            'id',
            'id',
            $this->entityName,
            'public.id'
        );

        $this->securedEntityName = $this->entityName;
    }

    public function setSelectFields($fieldDescriptors)
    {
        parent::setSelectFields($fieldDescriptors);
        $this->selectFields = \array_filter(
            $this->selectFields,
            function(FieldDescriptorInterface $fieldDescriptor) {
                return $fieldDescriptor instanceof DoctrineFieldDescriptorInterface;
            }
        );
    }

    public function addSelectField(FieldDescriptorInterface $fieldDescriptor)
    {
        if ($fieldDescriptor instanceof DoctrineFieldDescriptorInterface) {
            return parent::addSelectField($fieldDescriptor);
        }

        return $this;
    }

    /**
     * @param string $permission
     * @param string|null $securedEntityName
     *
     * @return self
     */
    public function setPermissionCheck(
        UserInterface $user,
        $permission,
        $securedEntityName = null
    ) {
        parent::setPermissionCheck($user, $permission);

        $this->permissionCheckWithDynamicEntityClass = false;
        $this->securedEntityName = $securedEntityName ?: $this->entityName;

        return $this;
    }

    public function setPermissionCheckWithDynamicEntityClass(
        UserInterface $user,
        string $permission,
        string $securedEntityClassField,
        string $securedEntityIdField
    ): self {
        parent::setPermissionCheck($user, $permission);

        $this->permissionCheckWithDynamicEntityClass = true;
        $this->securedEntityClassField = $securedEntityClassField;
        $this->securedEntityIdField = $securedEntityIdField;

        return $this;
    }

    public function addPermissionCheckField(DoctrineFieldDescriptor $fieldDescriptor)
    {
        $this->permissionCheckFields[$fieldDescriptor->getEntityName()] = $fieldDescriptor;
    }

    public function count()
    {
        $applyDistinct = $this->distinct || $this->hasJoins();

        $countExpression = $applyDistinct
            ? 'COUNT(DISTINCT ' . $this->idField->getSelect() . ')'
            : 'COUNT(' . $this->idField->getSelect() . ')';

        $subQueryBuilder = $this->createSubQueryBuilder($countExpression, false);

        $this->assignParameters($subQueryBuilder);

        $result = $subQueryBuilder->getQuery()->getScalarResult();
        $numResults = \count($result);
        if ($numResults > 1) {
            return $numResults;
        } elseif (1 == $numResults) {
            $result = \array_values($result[0]);

            return (int) $result[0];
        }

        return 0;
    }

    /**
     * @return array<mixed>
     */
    public function execute()
    {
        parent::execute();

        // emit listbuilder.create event
        $event = new ListBuilderCreateEvent($this);
        $this->eventDispatcher->dispatch($event, ListBuilderEvents::LISTBUILDER_CREATE);
        $this->expressionFields = $this->getUniqueExpressionFieldDescriptors($this->expressions);

        // first create simplified id query
        // select ids with all necessary filter data
        $ids = $this->findIdsByGivenCriteria();

        // if no results are found - return
        if (\count($ids) < 1) {
            return [];
        }

        $this->queryBuilder = $this->createNonGroupQueryBuilder(
            $this->em->createQueryBuilder()->from($this->entityName, $this->encodeAlias($this->entityName))
        );

        // now select all data
        $this->assignJoins($this->queryBuilder, $this->getNonGroupJoins());

        // use ids previously selected ids for query
        $select = $this->idField->getSelect();
        $this->queryBuilder->where($select . ' IN (:ids)')->setParameter('ids', $ids);

        $sortFieldIsGrouped = \count(\array_filter($this->sortFields, fn (FieldDescriptorInterface $field) => $this->isGroupingFieldDescriptor($field))) > 0;
        // index the result to properly merge the grouped and non-grouped results and do not mess up sorting
        if ($sortFieldIsGrouped) {
            $this->queryBuilder->indexBy($this->encodeAlias($this->entityName), $this->idField->getSelect());
        }

        $this->assignParameters($this->queryBuilder);

        $nonGroupResult = $this->queryBuilder->getQuery()->getArrayResult();

        if (!$this->hasGroupingFieldDescriptor()) {
            return $nonGroupResult;
        }

        $this->queryBuilder = $this->createGroupQueryBuilder(
            $this->em->createQueryBuilder()->from($this->entityName, $this->encodeAlias($this->entityName))
        );

        // now select all data
        $this->assignJoins($this->queryBuilder, $this->getGroupJoins());

        // use ids previously selected ids for query
        $select = $this->idField->getSelect();
        $this->queryBuilder->where($select . ' IN (:ids)')->setParameter('ids', $ids);
        if (!$sortFieldIsGrouped) {
            $this->queryBuilder->indexBy($this->encodeAlias($this->entityName), $this->idField->getSelect());
        }

        $this->assignParameters($this->queryBuilder);

        $groupResult = $this->queryBuilder->getQuery()->getArrayResult();

        $result = [];
        $primaryResult = $sortFieldIsGrouped ? $groupResult : $nonGroupResult;
        $secondaryResult = $sortFieldIsGrouped ? $nonGroupResult : $groupResult;

        foreach ($primaryResult as $item) {
            $result[] = \array_merge($item, $secondaryResult[$item[$this->idField->getName()]] ?? []);
        }

        return $result;
    }

    protected function hasGroupingFieldDescriptor(): bool
    {
        foreach ($this->selectFields as $field) {
            if ($this->isGroupingFieldDescriptor($field)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return QueryBuilder
     */
    protected function createGroupQueryBuilder(QueryBuilder $queryBuilder)
    {
        $queryBuilder->addSelect($this->getSelectAs($this->idField));

        // Add all select fields
        foreach ($this->selectFields as $field) {
            if ($this->isGroupingFieldDescriptor($field)) {
                $queryBuilder->addSelect($this->getSelectAs($field));
            }
        }

        // group by
        $this->assignGroupBy($queryBuilder);

        $this->assignSortFields($queryBuilder);

        $queryBuilder->distinct($this->distinct);

        return $queryBuilder;
    }

    /**
     * @return QueryBuilder
     */
    protected function createNonGroupQueryBuilder(QueryBuilder $queryBuilder)
    {
        $hasId = false;

        // Add all select fields
        foreach ($this->selectFields as $field) {
            if (!$this->isGroupingFieldDescriptor($field)) {
                $queryBuilder->addSelect($this->getSelectAs($field));

                if ($field->getName() === $this->idField->getName()) {
                    $hasId = true;
                }
            }
        }

        if (!$hasId) {
            $queryBuilder->addSelect($this->getSelectAs($this->idField));
        }

        // assign sort-fields
        $this->assignSortFields($queryBuilder, false);

        $queryBuilder->distinct($this->distinct);

        return $queryBuilder;
    }

    /**
     * Function that finds all IDs of entities that match the
     * search criteria.
     *
     * @return array
     */
    protected function findIdsByGivenCriteria()
    {
        $applyDistinct = $this->distinct || $this->hasJoins();

        $subQueryBuilder = $this->createSubQueryBuilder(
            $this->getSelectAs($this->idField),
            true,
            $applyDistinct
        );
        if (null != $this->limit) {
            $subQueryBuilder->setMaxResults((int) $this->limit)->setFirstResult((int) ($this->limit * ($this->page - 1)));
        }

        foreach ($this->sortFields as $sortField) {
            if ($sortField->getName() !== $this->idField->getName()) {
                $subQueryBuilder->addSelect($this->getSelectAs($sortField));

                if ($this->isGroupingFieldDescriptor($sortField)) {
                    $subQueryBuilder->addGroupBy($this->idField->getSelect());
                }
            }
        }

        $this->assignSortFields($subQueryBuilder);
        $this->assignParameters($this->queryBuilder);

        $ids = $subQueryBuilder->getQuery()->getArrayResult();

        // if no results are found - return
        if (\count($ids) < 1) {
            return [];
        }

        return \array_map(
            function($array) {
                return $array[$this->idField->getName()];
            },
            $ids
        );
    }

    private function assignParameters(QueryBuilder $queryBuilder): void
    {
        $dql = $queryBuilder->getDQL();

        foreach ($this->parameters as $key => $parameter) {
            if (false !== \strpos($dql, ':' . $key)) {
                $queryBuilder->setParameter($key, $parameter);
            }
        }
    }

    /**
     * Assigns ORDER BY clauses to querybuilder.
     *
     * @param QueryBuilder $queryBuilder
     */
    protected function assignSortFields($queryBuilder, bool $includeGroupBy = true)
    {
        // if no sort has been assigned add order by id ASC as default
        if (0 === \count($this->sortFields)) {
            $queryBuilder->addOrderBy($this->idField->getSelect(), 'ASC');
        }

        foreach ($this->sortFields as $index => $sortField) {
            $statement = $this->getSelectAs($sortField);
            if (!$includeGroupBy && $this->isGroupingFieldDescriptor($sortField)) {
                continue;
            }

            if (!$this->hasSelectStatement($queryBuilder, $statement)) {
                $queryBuilder->addSelect($this->getSelectAs($sortField, true));
            }

            $queryBuilder->addOrderBy($sortField->getName(), $this->sortOrders[$index]);
        }
    }

    protected function hasSelectStatement(QueryBuilder $queryBuilder, $statement)
    {
        foreach ($queryBuilder->getDQLPart('select') as $selectPart) {
            foreach ($selectPart->getParts() as $part) {
                if ($part === $statement) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Sets group by fields to querybuilder.
     *
     * @param QueryBuilder $queryBuilder
     */
    protected function assignGroupBy($queryBuilder)
    {
        $groupByFields = \array_merge($this->groupByFields, $this->sortFields);

        if (!empty($groupByFields)) {
            foreach ($groupByFields as $field) {
                // aggregate fields (e.g. COUNT or GROUP_CONCAT sort fields) must
                // not be added to the GROUP BY clause - grouping by an aggregate
                // is invalid SQL and rejected by the DQL parser
                if ($field instanceof DoctrineFieldDescriptor && !$this->isGroupingFieldDescriptor($field)) {
                    $queryBuilder->addGroupBy($field->getSelect());
                }
            }
        }
    }

    /**
     * Returns all the joins required for the query.
     *
     * @return array<string, DoctrineJoinDescriptor>
     */
    protected function getJoins()
    {
        $joins = [];
        /** @var DoctrineFieldDescriptorInterface[] $fields */
        $fields = \array_merge($this->sortFields, $this->selectFields);

        foreach ($fields as $field) {
            $joins = \array_merge($joins, $field->getJoins());
        }

        return $joins;
    }

    protected function getGroupJoins()
    {
        $joins = [];

        foreach ($this->selectFields as $field) {
            if ($this->isGroupingFieldDescriptor($field)) {
                $joins = \array_merge($joins, $field->getJoins());
            }
        }

        /** @var DoctrineFieldDescriptorInterface $field */
        foreach ($this->sortFields as $field) {
            $joins = \array_merge($joins, $field->getJoins());
        }

        return $joins;
    }

    protected function getNonGroupJoins()
    {
        $joins = [];
        /** @var DoctrineFieldDescriptorInterface[] $fields */
        $fields = \array_merge($this->sortFields, $this->selectFields);

        foreach ($fields as $field) {
            if (!$this->isGroupingFieldDescriptor($field)) {
                $joins = \array_merge($joins, $field->getJoins());
            }
        }

        return $joins;
    }

    /**
     * Returns all DoctrineFieldDescriptors that were passed to list builder.
     *
     * @param bool $onlyReturnFilterFields Define if only filtering FieldDescriptors should be returned
     *
     * @return DoctrineFieldDescriptorInterface[]
     */
    protected function getAllFields(bool $onlyReturnFilterFields = false, bool $returnSortFields = true)
    {
        $fields = \array_merge(
            $this->searchFields,
            $this->getUniqueExpressionFieldDescriptors($this->expressions)
        );

        if ($returnSortFields) {
            $fields = \array_merge($fields, $this->sortFields);
        }

        if (true !== $onlyReturnFilterFields) {
            $fields = \array_merge($fields, $this->selectFields);
        }

        return \array_filter($fields, function(FieldDescriptorInterface $fieldDescriptor) {
            return $fieldDescriptor instanceof DoctrineFieldDescriptorInterface;
        });
    }

    /**
     * Creates a query-builder for sub-selecting ID's.
     *
     * @return QueryBuilder
     */
    protected function createSubQueryBuilder(string $select, bool $includeSortFields = true, bool $applyDistinct = false)
    {
        // get all filter-fields
        $filterFields = $this->getAllFields(true, $includeSortFields);

        // get entity names
        $entityNames = $this->getEntityNamesOfFieldDescriptors($filterFields);

        // get necessary joins to achieve filtering
        $addJoins = $this->getNecessaryJoins($entityNames);

        // create querybuilder and add select
        $queryBuilder = $this->createQueryBuilder($addJoins)->select($select);

        if ($applyDistinct) {
            $queryBuilder->distinct(true);
        }

        if ($this->user && $this->permission && \array_key_exists($this->permission, $this->permissions)) {
            if ($this->permissionCheckWithDynamicEntityClass) {
                $this->accessControlQueryEnhancer->enhanceWithDynamicEntityClass(
                    $queryBuilder,
                    $this->user,
                    $this->permissions[$this->permission],
                    $this->securedEntityName,
                    $this->encodeAlias($this->securedEntityName),
                    $this->securedEntityClassField,
                    $this->securedEntityIdField
                );
            } else {
                $this->accessControlQueryEnhancer->enhance(
                    $queryBuilder,
                    $this->user,
                    $this->permissions[$this->permission],
                    $this->securedEntityName,
                    $this->encodeAlias($this->securedEntityName)
                );
            }
        }

        return $queryBuilder;
    }

    /**
     * Function returns all necessary joins for filtering result.
     *
     * @param string[] $necessaryEntityNames
     *
     * @return DoctrineJoinDescriptor[]
     */
    protected function getNecessaryJoins($necessaryEntityNames)
    {
        $addJoins = [];

        // iterate through all field descriptors to find necessary joins
        foreach ($this->getAllFields() as $field) {
            // if field is in any conditional clause -> add join
            if (($field instanceof DoctrineFieldDescriptor || $field instanceof DoctrineJoinDescriptor)
                && false !== \array_search($field->getEntityName(), $necessaryEntityNames)
                && $field->getEntityName() !== $this->entityName
            ) {
                $addJoins = \array_merge($addJoins, $field->getJoins());
            } else {
                // include inner joins
                foreach ($field->getJoins() as $entityName => $join) {
                    if (DoctrineJoinDescriptor::JOIN_METHOD_INNER !== $join->getJoinMethod()
                        && false === \array_search($entityName, $necessaryEntityNames)
                    ) {
                        break;
                    }
                    $addJoins = \array_merge($addJoins, [$entityName => $join]);
                }
            }
        }

        if ($this->user && $this->permission && \array_key_exists($this->permission, $this->permissions)) {
            foreach ($this->permissionCheckFields as $permissionCheckField) {
                $addJoins = \array_merge($addJoins, $permissionCheckField->getJoins());
            }
        }

        return $addJoins;
    }

    /**
     * Returns array of field-descriptor aliases.
     *
     * @param array $filterFields
     *
     * @return string[]
     */
    protected function getEntityNamesOfFieldDescriptors($filterFields)
    {
        $fields = [];

        // filter array for DoctrineFieldDescriptors
        foreach ($filterFields as $field) {
            // add joins of field
            $fields = \array_merge($fields, $field->getJoins());

            if ($field instanceof DoctrineFieldDescriptor
                || $field instanceof DoctrineJoinDescriptor
            ) {
                $fields[] = $field;
            }
        }

        $fieldEntityNames = [];
        foreach ($fields as $key => $field) {
            // special treatment for join descriptors
            if ($field instanceof DoctrineJoinDescriptor) {
                $fieldEntityNames[] = $key;
            }
            $fieldEntityNames[] = $field->getEntityName();
        }

        // unify result
        return \array_unique($fieldEntityNames); // @phpstan-ignore return.type, argument.type
    }

    /**
     * Creates Querybuilder.
     *
     * @param DoctrineJoinDescriptor[]|null $joins Define which joins should be made
     *
     * @return QueryBuilder
     */
    protected function createQueryBuilder($joins = null)
    {
        $this->queryBuilder = $this->em->createQueryBuilder()
            ->from($this->entityName, $this->encodeAlias($this->entityName));

        $this->assignJoins($this->queryBuilder, $joins);

        if (null !== $this->ids) {
            $this->in($this->idField, !empty($this->ids) ? $this->ids : [null]);
        }

        if (null !== $this->excludedIds && !empty($this->excludedIds)) {
            $this->notIn($this->idField, $this->excludedIds);
        }

        // set expressions
        if (!empty($this->expressions)) {
            foreach ($this->expressions as $expression) {
                $this->queryBuilder->andWhere('(' . $expression->getStatement($this->queryBuilder) . ')');
            }
        }

        if (null !== $this->search) {
            $searchParts = [];
            foreach ($this->searchFields as $searchField) {
                $searchParts[] = $this->getSearchStatement($searchField);
            }

            $this->queryBuilder->andWhere('(' . \implode(' OR ', $searchParts) . ')');
            $this->queryBuilder->setParameter('search', '%' . \str_replace('*', '%', $this->search) . '%');
        }

        return $this->queryBuilder;
    }

    /**
     * Returns the search statement of the given field descriptor. The column is casted, because strict
     * database platforms like PostgreSQL do not allow LOWER() to be used on a column which is not of a
     * text type. Descriptors which build their own statement keep it, because it can not be casted.
     */
    private function getSearchStatement(DoctrineFieldDescriptorInterface $searchField): string
    {
        if (!$searchField instanceof DoctrineFieldDescriptor
            || $searchField instanceof DoctrineCountFieldDescriptor
        ) {
            return $searchField->getSearch();
        }

        return \sprintf('LOWER(CAST(%s AS STRING)) LIKE LOWER(:search)', $searchField->getSelect());
    }

    /**
     * Adds joins to querybuilder.
     *
     * @param array<string, DoctrineJoinDescriptor>|null $joins
     */
    protected function assignJoins(QueryBuilder $queryBuilder, ?array $joins = null)
    {
        if (null === $joins) {
            $joins = $this->getJoins();
        }

        // Collect join entity names referenced by WHERE expressions (filters) and search fields.
        // When an expression filters on a LEFT JOINed table (e.g. templateKey IN (...)),
        // it eliminates NULL rows, making LEFT JOIN semantically equivalent to INNER JOIN.
        // Using INNER JOIN allows MySQL to reorder tables and choose better query plans.
        $filteredJoinEntityNames = $this->getFilteredJoinEntityNames();

        foreach ($joins as $entity => $join) {
            $joinMethod = $join->getJoinMethod();

            if (DoctrineJoinDescriptor::JOIN_METHOD_LEFT === $joinMethod
                && \in_array($entity, $filteredJoinEntityNames, true)
            ) {
                $joinMethod = DoctrineJoinDescriptor::JOIN_METHOD_INNER;
            }

            switch ($joinMethod) {
                case DoctrineJoinDescriptor::JOIN_METHOD_LEFT:
                    $queryBuilder->leftJoin(
                        $join->getJoin() ?: $entity,
                        $this->encodeAlias($entity),
                        $join->getJoinConditionMethod(),
                        $join->getJoinCondition()
                    );
                    break;
                case DoctrineJoinDescriptor::JOIN_METHOD_INNER:
                    $queryBuilder->innerJoin(
                        $join->getJoin() ?: $entity,
                        $this->encodeAlias($entity),
                        $join->getJoinConditionMethod(),
                        $join->getJoinCondition()
                    );
                    break;
            }
        }
    }

    /**
     * Returns entity names of joins that are referenced by filter expressions or search fields.
     * These joins have WHERE conditions that eliminate NULL rows, so LEFT JOIN
     * can safely be upgraded to INNER JOIN for better query optimization.
     *
     * @return list<string>
     */
    private function getFilteredJoinEntityNames(): array
    {
        $entityNames = [];

        foreach ($this->expressions as $expression) {
            $entityNames = \array_merge($entityNames, $this->getStrictJoinEntityNamesForExpression($expression));
        }

        if (null !== $this->search && [] !== $this->searchFields) {
            $searchFields = \array_values(
                \array_filter(
                    $this->searchFields,
                    static fn (DoctrineFieldDescriptorInterface $field): bool => !$field instanceof DoctrineCaseFieldDescriptor,
                ),
            );

            if ([] !== $searchFields) {
                $searchJoinSets = \array_map(
                    static fn (DoctrineFieldDescriptorInterface $field): array => \array_keys($field->getJoins()),
                    $searchFields,
                );

                $entityNames = \array_merge(
                    $entityNames,
                    \array_intersect(...$searchJoinSets),
                );
            }
        }

        return \array_values(\array_unique($entityNames));
    }

    /**
     * @return list<string>
     */
    private function getStrictJoinEntityNamesForExpression(AbstractDoctrineExpression $expression): array
    {
        if ($expression instanceof DoctrineAndExpression) {
            $entityNames = [];
            $nullAssertedEntityNames = [];

            foreach ($expression->getExpressions() as $subExpression) {
                if (!$subExpression instanceof AbstractDoctrineExpression) {
                    continue;
                }

                if ($subExpression instanceof BasicExpressionInterface && $this->allowsNullJoinResult($subExpression)) {
                    $nullAssertedEntityNames = \array_merge(
                        $nullAssertedEntityNames,
                        $this->getJoinEntityNamesForField($subExpression->getFieldName())
                    );

                    continue;
                }

                $entityNames = \array_merge($entityNames, $this->getStrictJoinEntityNamesForExpression($subExpression));
            }

            return \array_values(\array_diff(\array_unique($entityNames), $nullAssertedEntityNames));
        }

        if ($expression instanceof DoctrineOrExpression) {
            $strictJoinEntityNames = null;

            foreach ($expression->getExpressions() as $subExpression) {
                if (!$subExpression instanceof AbstractDoctrineExpression) {
                    continue;
                }

                $subExpressionStrictJoinEntityNames = $this->getStrictJoinEntityNamesForExpression($subExpression);
                $strictJoinEntityNames = null === $strictJoinEntityNames
                    ? $subExpressionStrictJoinEntityNames
                    : \array_values(\array_intersect($strictJoinEntityNames, $subExpressionStrictJoinEntityNames));
            }

            return $strictJoinEntityNames ?? [];
        }

        if (!$expression instanceof BasicExpressionInterface || $this->allowsNullJoinResult($expression)) {
            return [];
        }

        return $this->getJoinEntityNamesForField($expression->getFieldName());
    }

    /**
     * @return list<string>
     */
    private function getJoinEntityNamesForField(string $fieldName): array
    {
        $field = $this->fieldDescriptors[$fieldName] ?? null;
        if (!$field instanceof DoctrineFieldDescriptorInterface) {
            return [];
        }

        return \array_keys($field->getJoins());
    }

    private function allowsNullJoinResult(AbstractDoctrineExpression $expression): bool
    {
        if (!$expression instanceof BasicExpressionInterface) {
            return false;
        }

        if ($expression instanceof DoctrineIsNullExpression) {
            return true;
        }

        return $expression instanceof DoctrineWhereExpression
            && null === $expression->getValue()
            && self::WHERE_COMPARATOR_EQUAL === $expression->getComparator();
    }

    public function createNotExpression(ExpressionInterface $expression)
    {
        if (!$expression instanceof AbstractDoctrineExpression) {
            throw new InvalidExpressionArgumentException('not', 'expression');
        }

        return new DoctrineNotExpression($expression);
    }

    public function createWhereExpression(FieldDescriptorInterface $fieldDescriptor, $value, $comparator)
    {
        if (!$fieldDescriptor instanceof DoctrineFieldDescriptorInterface) {
            throw new InvalidExpressionArgumentException('where', 'fieldDescriptor');
        }

        return new DoctrineWhereExpression($fieldDescriptor, $value, $comparator);
    }

    public function createInExpression(FieldDescriptorInterface $fieldDescriptor, array $values)
    {
        if (!$fieldDescriptor instanceof DoctrineFieldDescriptorInterface) {
            throw new InvalidExpressionArgumentException('in', 'fieldDescriptor');
        }

        if ($fieldDescriptor instanceof DoctrineCaseFieldDescriptor) {
            return $this->createCaseInExpression($fieldDescriptor, $values); // @phpstan-ignore return.type, argument.type
        }

        return new DoctrineInExpression($fieldDescriptor, $values);
    }

    /**
     * Expand an IN expression on a case-property into the optimal OR pattern.
     *
     * Instead of: (CASE WHEN a IS NOT NULL THEN a ELSE b END) IN (:values)
     * Generates:  (a IS NOT NULL AND a IN (:values)) OR (a IS NULL AND b IN (:values))
     *
     * This allows the database to use indexes on both branches.
     *
     * @param list<mixed> $values
     */
    private function createCaseInExpression(
        DoctrineCaseFieldDescriptor $caseField,
        array $values,
    ): AbstractDoctrineExpression {
        $case1Original = $caseField->getCase1FieldDescriptor();
        $case2Original = $caseField->getCase2FieldDescriptor();

        /** @var array<DoctrineJoinDescriptor> $case1Joins */
        $case1Joins = $case1Original->getJoins();
        /** @var array<DoctrineJoinDescriptor> $case2Joins */
        $case2Joins = $case2Original->getJoins();

        $case1 = new DoctrineFieldDescriptor(
            $case1Original->getFieldName(),
            $caseField->getName() . '__case1',
            $case1Original->getEntityName(),
            null,
            $case1Joins,
        );
        $case2 = new DoctrineFieldDescriptor(
            $case2Original->getFieldName(),
            $caseField->getName() . '__case2',
            $case2Original->getEntityName(),
            null,
            $case2Joins,
        );

        $this->fieldDescriptors[$case1->getName()] = $case1;
        $this->fieldDescriptors[$case2->getName()] = $case2;

        return new DoctrineOrExpression([
            new DoctrineAndExpression([
                new DoctrineIsNotNullExpression($case1),
                new DoctrineInExpression($case1, $values),
            ]),
            new DoctrineAndExpression([
                new DoctrineIsNullExpression($case1),
                new DoctrineInExpression($case2, $values),
            ]),
        ]);
    }

    public function createBetweenExpression(FieldDescriptorInterface $fieldDescriptor, array $values)
    {
        if (!$fieldDescriptor instanceof DoctrineFieldDescriptorInterface) {
            throw new InvalidExpressionArgumentException('between', 'fieldDescriptor');
        }

        return new DoctrineBetweenExpression($fieldDescriptor, $values[0], $values[1]);
    }

    /**
     * Eliminates duplicated rows.
     *
     * @param bool $flag
     */
    public function distinct($flag = true)
    {
        $this->distinct = $flag;
    }

    /**
     * This is used to determine if DISTINCT should be applied to ID subqueries
     * to prevent duplicate IDs when filtering by joined fields.
     */
    protected function hasJoins(): bool
    {
        $filterFields = $this->getAllFields(true, true);
        foreach ($filterFields as $field) {
            if (!empty($field->getJoins())) {
                return true;
            }
        }

        return false;
    }

    /**
     * Set id-field of the "root" entity.
     */
    public function setIdField(DoctrineFieldDescriptorInterface $idField)
    {
        $this->idField = $idField;
    }

    /**
     * Returns an array of unique expression field descriptors.
     *
     * @param AbstractDoctrineExpression[] $expressions
     *
     * @return array
     */
    protected function getUniqueExpressionFieldDescriptors(array $expressions)
    {
        if (0 === \count($this->expressionFields)) {
            $descriptors = [];
            $uniqueNames = \array_unique($this->getAllFieldNames($expressions)); // @phpstan-ignore argument.type
            foreach ($uniqueNames as $uniqueName) {
                $descriptors[] = $this->fieldDescriptors[$uniqueName];
            }

            $this->expressionFields = $descriptors;

            return $descriptors;
        }

        return $this->expressionFields;
    }

    /**
     * Returns all fieldnames used in the expressions.
     *
     * @param AbstractDoctrineExpression[] $expressions
     *
     * @return array<string>
     */
    protected function getAllFieldNames($expressions)
    {
        $fieldNames = [];
        foreach ($expressions as $expression) {
            if ($expression instanceof ConjunctionExpressionInterface) {
                $fieldNames = \array_merge($fieldNames, $expression->getFieldNames());
            } elseif ($expression instanceof BasicExpressionInterface) {
                $fieldNames[] = $expression->getFieldName();
            }
        }

        return $fieldNames; // @phpstan-ignore return.type
    }

    public function createAndExpression(array $expressions)
    {
        if (\count($expressions) >= 2) {
            return new DoctrineAndExpression($expressions);
        }

        throw new InvalidExpressionArgumentException('and', 'expressions');
    }

    public function createOrExpression(array $expressions)
    {
        if (\count($expressions) >= 2) {
            return new DoctrineOrExpression($expressions);
        }

        throw new InvalidExpressionArgumentException('or', 'expressions');
    }

    /**
     * Get select as from doctrine field descriptor.
     *
     * @param bool $hidden
     *
     * @return string
     */
    private function getSelectAs(DoctrineFieldDescriptorInterface $field, $hidden = false)
    {
        $select = $field->getSelect() . ' AS ';

        if ($hidden) {
            $select .= 'HIDDEN ';
        }

        return $select . $field->getName();
    }

    protected function isGroupingFieldDescriptor(FieldDescriptorInterface $field): bool
    {
        return $field instanceof DoctrineCountFieldDescriptor
            || $field instanceof DoctrineGroupConcatFieldDescriptor;
    }

    public function createIsNullExpression(FieldDescriptorInterface $fieldDescriptor)
    {
        if (!$fieldDescriptor instanceof DoctrineFieldDescriptorInterface) {
            throw new InvalidExpressionArgumentException('is_null', 'fieldDescriptor');
        }

        return new DoctrineIsNullExpression($fieldDescriptor);
    }

    public function createIsNotNullExpression(FieldDescriptorInterface $fieldDescriptor)
    {
        if (!$fieldDescriptor instanceof DoctrineFieldDescriptorInterface) {
            throw new InvalidExpressionArgumentException('is_not_null', 'fieldDescriptor');
        }

        return new DoctrineIsNotNullExpression($fieldDescriptor);
    }
}
