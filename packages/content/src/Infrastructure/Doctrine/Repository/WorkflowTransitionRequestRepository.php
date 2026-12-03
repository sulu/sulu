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

namespace Sulu\Content\Infrastructure\Doctrine\Repository;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\QueryBuilder;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestNotFoundException;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequestDecision;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequestDecisionMessage;
use Sulu\Content\Domain\Repository\WorkflowTransitionRequestRepositoryInterface;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestDecisionStatusEnum;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;

/**
 * @phpstan-type WorkflowTransitionRequestFilters array{
 *     id?: string,
 *     resourceKey?: string,
 *     resourceId?: string,
 *     locale?: string,
 *     active?: bool,
 * }
 *
 * @internal
 */
final class WorkflowTransitionRequestRepository implements WorkflowTransitionRequestRepositoryInterface
{
    private const ALLOWED_FILTER_KEYS = ['id', 'resourceKey', 'resourceId', 'locale', 'active'];

    /**
     * @var EntityRepository<WorkflowTransitionRequest>
     */
    private readonly EntityRepository $entityRepository;

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
        $this->entityRepository = $entityManager->getRepository(WorkflowTransitionRequest::class);
    }

    public function getOneBy(array $filters): WorkflowTransitionRequest
    {
        try {
            /** @var WorkflowTransitionRequest $workflowTransitionRequest */
            $workflowTransitionRequest = $this->createQueryBuilder($filters)->getQuery()->getSingleResult();
        } catch (NoResultException $e) {
            throw new WorkflowTransitionRequestNotFoundException($filters, 0, $e);
        }

        return $workflowTransitionRequest;
    }

    public function findOneBy(array $filters): ?WorkflowTransitionRequest
    {
        try {
            /** @var WorkflowTransitionRequest $workflowTransitionRequest */
            $workflowTransitionRequest = $this->createQueryBuilder($filters)->getQuery()->getSingleResult();
        } catch (NoResultException) {
            return null;
        }

        return $workflowTransitionRequest;
    }

    public function countBy(array $filters = []): int
    {
        $queryBuilder = $this->createQueryBuilder($filters);
        $queryBuilder->select('COUNT(workflowTransitionRequest.id)');

        return (int) $queryBuilder->getQuery()->getSingleScalarResult();
    }

    public function findBy(array $filters, ?int $limit = null, ?int $offset = null): array
    {
        $queryBuilder = $this->joinCreator($this->createQueryBuilder($filters))
            ->orderBy('workflowTransitionRequest.created', 'DESC')
            // `created` only holds seconds, the UUIDv7 id breaks the tie in the same order.
            ->addOrderBy('workflowTransitionRequest.id', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset);

        // The status is derived from the reviewer rows by the aggregate, so the rows are projected
        // from hydrated entities instead of selected as scalars.
        /** @var list<WorkflowTransitionRequest> $workflowTransitionRequests */
        $workflowTransitionRequests = $queryBuilder->getQuery()->getResult();

        $this->preloadDecisions($workflowTransitionRequests);

        return $workflowTransitionRequests;
    }

    /**
     * Loaded in one extra query: joining them into the paged query would break `setMaxResults`.
     *
     * @param list<WorkflowTransitionRequest> $workflowTransitionRequests
     */
    private function preloadDecisions(array $workflowTransitionRequests): void
    {
        if ([] === $workflowTransitionRequests) {
            return;
        }

        $this->entityRepository->createQueryBuilder('workflowTransitionRequest')
            ->addSelect('decisions')
            ->leftJoin('workflowTransitionRequest.decisions', 'decisions')
            ->where('workflowTransitionRequest.id IN (:ids)')
            ->setParameter('ids', \array_map(
                static fn (WorkflowTransitionRequest $workflowTransitionRequest) => $workflowTransitionRequest->getId(),
                $workflowTransitionRequests,
            ))
            ->getQuery()
            ->getResult();
    }

    public function add(WorkflowTransitionRequest $workflowTransitionRequest): void
    {
        $this->entityManager->persist($workflowTransitionRequest);
    }

    public function remove(WorkflowTransitionRequest $workflowTransitionRequest, bool $flush = true): void
    {
        $this->entityManager->remove($workflowTransitionRequest);

        if ($flush) {
            $this->entityManager->flush();
        }
    }

    public function removeCreated(WorkflowTransitionRequest $workflowTransitionRequest): bool
    {
        $tableName = $this->entityManager->getClassMetadata(WorkflowTransitionRequest::class)->getTableName();

        $deleted = (int) $this->entityManager->getConnection()->executeStatement(
            \sprintf('DELETE FROM %s WHERE id = :id AND place = :created', $tableName),
            [
                'id' => $workflowTransitionRequest->getId(),
                'created' => WorkflowTransitionRequestPlaceEnum::CREATED->value,
            ],
        );

        if (0 === $deleted) {
            return false;
        }

        // The statement bypasses the unit of work, which must not hold on to or write a deleted row.
        $this->entityManager->detach($workflowTransitionRequest);

        return true;
    }

    public function settleDecision(
        WorkflowTransitionRequestDecision $decision,
        WorkflowTransitionRequestDecisionStatusEnum $status,
        array $messages,
    ): ?array {
        $connection = $this->entityManager->getConnection();

        return $connection->transactional(function() use ($connection, $decision, $status, $messages): ?array {
            // The first read of the transaction, so that no snapshot predates the lock and the count below
            // sees every check the other workers settled before they released it. A request closed by a
            // cancel or a publish while the check ran is not found, so a late verdict is dropped.
            $requestId = $connection->createQueryBuilder()
                ->select('r.id')
                ->from($this->entityManager->getClassMetadata(WorkflowTransitionRequest::class)->getTableName(), 'r')
                ->innerJoin('r', $this->entityManager->getClassMetadata(WorkflowTransitionRequestDecision::class)->getTableName(), 'd', 'd.workflow_transition_request_id = r.id')
                ->where('d.id = :id')
                ->andWhere('r.place = :open')
                ->setParameter('id', $decision->getId())
                ->setParameter('open', WorkflowTransitionRequestPlaceEnum::OPEN->value)
                ->forUpdate()
                ->fetchOne();

            if (!\is_string($requestId) || !$this->claimDecision($decision, $status, $messages)) {
                return null;
            }

            return $this->countValidatorDecisions($requestId);
        });
    }

    public function modifyLocked(WorkflowTransitionRequest $workflowTransitionRequest, \Closure $modify): void
    {
        $connection = $this->entityManager->getConnection();

        $connection->transactional(function() use ($connection, $workflowTransitionRequest, $modify): void {
            $lockedId = $connection->createQueryBuilder()
                ->select('r.id')
                ->from($this->entityManager->getClassMetadata(WorkflowTransitionRequest::class)->getTableName(), 'r')
                ->where('r.id = :id')
                ->setParameter('id', $workflowTransitionRequest->getId())
                ->forUpdate()
                ->fetchOne();

            if (false === $lockedId) {
                throw new WorkflowTransitionRequestNotFoundException(['id' => $workflowTransitionRequest->getId()]);
            }

            // After the lock, so no snapshot predates it and the entity shows what the last writer committed.
            $this->entityManager->refresh($workflowTransitionRequest);

            $modify($workflowTransitionRequest);

            $this->entityManager->flush();
        });
    }

    /**
     * @param list<WorkflowTransitionRequestDecisionMessage> $messages
     */
    private function claimDecision(
        WorkflowTransitionRequestDecision $decision,
        WorkflowTransitionRequestDecisionStatusEnum $status,
        array $messages,
    ): bool {
        $decidedAt = new \DateTimeImmutable();
        $tableName = $this->entityManager->getClassMetadata(WorkflowTransitionRequestDecision::class)->getTableName();

        $claimed = (int) $this->entityManager->getConnection()->executeStatement(
            \sprintf(
                'UPDATE %s SET status = :status, messages = :messages, decided_at = :decidedAt
                    WHERE id = :id AND status = :pending',
                $tableName,
            ),
            [
                'status' => $status->value,
                'messages' => \array_map(static fn (WorkflowTransitionRequestDecisionMessage $message) => $message->toArray(), $messages),
                'decidedAt' => $decidedAt,
                'id' => $decision->getId(),
                'pending' => WorkflowTransitionRequestDecisionStatusEnum::PENDING->value,
            ],
            [
                'messages' => Types::JSON,
                'decidedAt' => Types::DATETIME_IMMUTABLE,
            ],
        );

        if (1 !== $claimed) {
            return false;
        }

        // The statement bypasses the unit of work, so the hydrated row would otherwise stay `pending`
        // for the rest of an inline run and the response would contradict the database.
        $decision->settle($status, $messages, $decidedAt);

        return true;
    }

    /**
     * @return array{approved: int, rejected: int, pending: int}
     */
    private function countValidatorDecisions(string $workflowTransitionRequestId): array
    {
        $tableName = $this->entityManager->getClassMetadata(WorkflowTransitionRequestDecision::class)->getTableName();

        /** @var array<string, int|string> $countsByStatus */
        $countsByStatus = $this->entityManager->getConnection()->fetchAllKeyValue(
            \sprintf(
                'SELECT status, COUNT(*) FROM %s WHERE workflow_transition_request_id = :id AND validator_key IS NOT NULL GROUP BY status',
                $tableName,
            ),
            ['id' => $workflowTransitionRequestId],
        );

        return [
            'approved' => (int) ($countsByStatus[WorkflowTransitionRequestDecisionStatusEnum::APPROVED->value] ?? 0),
            'rejected' => (int) ($countsByStatus[WorkflowTransitionRequestDecisionStatusEnum::REJECTED->value] ?? 0),
            'pending' => (int) ($countsByStatus[WorkflowTransitionRequestDecisionStatusEnum::PENDING->value] ?? 0),
        ];
    }

    /**
     * Kept out of createQueryBuilder(): countBy() would join for nothing, and a to-many join there
     * would fan the rows out and count pairs instead of requests.
     */
    private function joinCreator(QueryBuilder $queryBuilder): QueryBuilder
    {
        return $queryBuilder
            ->addSelect('creator', 'creatorContact')
            ->leftJoin('workflowTransitionRequest.creator', 'creator')
            ->leftJoin('creator.contact', 'creatorContact');
    }

    /**
     * @param WorkflowTransitionRequestFilters $filters
     */
    private function createQueryBuilder(array $filters): QueryBuilder
    {
        // Every filter narrows, so an unknown key would widen the result instead of failing.
        $unknownKeys = \array_diff(\array_keys($filters), self::ALLOWED_FILTER_KEYS);
        if ([] !== $unknownKeys) {
            throw new \InvalidArgumentException(\sprintf(
                'Unknown filter key(s) "%s", allowed are: %s.',
                \implode('", "', $unknownKeys),
                \implode(', ', self::ALLOWED_FILTER_KEYS),
            ));
        }

        $queryBuilder = $this->entityRepository->createQueryBuilder('workflowTransitionRequest');

        $id = $filters['id'] ?? null;
        if (null !== $id) {
            $queryBuilder->andWhere('workflowTransitionRequest.id = :id')
                ->setParameter('id', $id);
        }

        $resourceKey = $filters['resourceKey'] ?? null;
        if (null !== $resourceKey) {
            $queryBuilder->andWhere('workflowTransitionRequest.resourceKey = :resourceKey')
                ->setParameter('resourceKey', $resourceKey);
        }

        $resourceId = $filters['resourceId'] ?? null;
        if (null !== $resourceId) {
            $queryBuilder->andWhere('workflowTransitionRequest.resourceId = :resourceId')
                ->setParameter('resourceId', $resourceId);
        }

        $locale = $filters['locale'] ?? null;
        if (null !== $locale) {
            $queryBuilder->andWhere('workflowTransitionRequest.locale = :locale')
                ->setParameter('locale', $locale);
        }

        $active = $filters['active'] ?? null;
        if (null !== $active) {
            if ($active) {
                $queryBuilder->andWhere('workflowTransitionRequest.activeKey IS NOT NULL');
            } else {
                $queryBuilder->andWhere('workflowTransitionRequest.activeKey IS NULL');
            }
        }

        return $queryBuilder;
    }
}
