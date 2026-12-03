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

namespace Sulu\Content\Tests\Functional\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestNotFoundException;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequestDecision;
use Sulu\Content\Domain\Repository\WorkflowTransitionRequestRepositoryInterface;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestDecisionStatusEnum;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Content\Tests\Traits\WorkflowTransitionRequestTrait;

class WorkflowTransitionRequestRepositoryTest extends SuluTestCase
{
    use WorkflowTransitionRequestTrait;

    private WorkflowTransitionRequestRepositoryInterface $repository;

    protected function setUp(): void
    {
        self::purgeDatabase();

        $this->repository = static::getContainer()->get(WorkflowTransitionRequestRepositoryInterface::class);
    }

    public function testSettleDecisionCountsOnlyTheChecksOfItsOwnRequest(): void
    {
        $request = new WorkflowTransitionRequest('pages', 'res-1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::OPEN);
        $request->addValidatorDecision('first');
        $request->addValidatorDecision('second');
        $request->addValidatorDecision('third');
        $request->addApproval($this->createRequestCreator('repository-reviewer'));

        $otherRequest = new WorkflowTransitionRequest('pages', 'res-2', 'en', 'default', WorkflowTransitionRequestPlaceEnum::OPEN);
        $otherRequest->addValidatorDecision('first');

        $this->repository->add($request);
        $this->repository->add($otherRequest);
        static::getEntityManager()->flush();

        $this->assertSame(
            ['approved' => 1, 'rejected' => 0, 'pending' => 2],
            $this->repository->settleDecision($this->decision($request, 'first'), WorkflowTransitionRequestDecisionStatusEnum::APPROVED, []),
            'The reviewer\'s approval is not a check, and the other request\'s pending check is not ours.',
        );
        $this->assertSame(
            ['approved' => 1, 'rejected' => 1, 'pending' => 1],
            $this->repository->settleDecision($this->decision($request, 'second'), WorkflowTransitionRequestDecisionStatusEnum::REJECTED, []),
        );
        $this->assertSame(
            ['approved' => 2, 'rejected' => 1, 'pending' => 0],
            $this->repository->settleDecision($this->decision($request, 'third'), WorkflowTransitionRequestDecisionStatusEnum::APPROVED, []),
        );
        $this->assertSame(
            WorkflowTransitionRequestDecisionStatusEnum::PENDING,
            $this->decision($otherRequest, 'first')->getStatus(),
        );
    }

    public function testSettleDecisionOfAnAlreadySettledCheckReturnsNull(): void
    {
        $request = new WorkflowTransitionRequest('pages', 'res-1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::OPEN);
        $request->addValidatorDecision('first');

        $this->repository->add($request);
        static::getEntityManager()->flush();

        $decision = $this->decision($request, 'first');
        $this->assertNotNull($this->repository->settleDecision($decision, WorkflowTransitionRequestDecisionStatusEnum::APPROVED, []));
        $this->assertNull(
            $this->repository->settleDecision($decision, WorkflowTransitionRequestDecisionStatusEnum::REJECTED, []),
            'The first answer wins.',
        );
        $this->assertSame(WorkflowTransitionRequestDecisionStatusEnum::APPROVED, $decision->getStatus());
    }

    public function testSettleDecisionOfAClosedRequestWritesNothing(): void
    {
        foreach (['cancel', 'publish'] as $closing) {
            $request = new WorkflowTransitionRequest('pages', 'res-' . $closing, 'en', 'default', WorkflowTransitionRequestPlaceEnum::OPEN);
            $request->addValidatorDecision('first');
            $this->repository->add($request);
            static::getEntityManager()->flush();

            // A slow check answers after the request was closed, the entity in hand still says it is open.
            $decision = $this->decision($request, 'first');
            static::getEntityManager()->getConnection()->executeStatement(
                \sprintf('UPDATE %s SET place = :place WHERE id = :id', static::getEntityManager()->getClassMetadata(WorkflowTransitionRequest::class)->getTableName()),
                ['place' => 'cancel' === $closing ? 'cancelled' : 'published', 'id' => $request->getId()],
            );

            $this->assertNull(
                $this->repository->settleDecision($decision, WorkflowTransitionRequestDecisionStatusEnum::APPROVED, []),
                \sprintf('A verdict that comes after "%s" is dropped.', $closing),
            );
            $this->assertSame(WorkflowTransitionRequestDecisionStatusEnum::PENDING, $decision->getStatus());
            $this->assertSame(
                WorkflowTransitionRequestDecisionStatusEnum::PENDING->value,
                static::getEntityManager()->getConnection()->fetchOne(
                    \sprintf('SELECT status FROM %s WHERE id = :id', static::getEntityManager()->getClassMetadata(WorkflowTransitionRequestDecision::class)->getTableName()),
                    ['id' => $decision->getId()],
                ),
            );
        }
    }

    public function testSettleDecisionWaitsForTheLockOnTheRequest(): void
    {
        $request = new WorkflowTransitionRequest('pages', 'res-1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::OPEN);
        $request->addValidatorDecision('first');
        $request->addValidatorDecision('second');

        $this->repository->add($request);
        static::getEntityManager()->flush();

        $connection = static::getEntityManager()->getConnection();
        $platform = $connection->getDatabasePlatform();
        if ($platform instanceof AbstractMySQLPlatform) {
            $setTimeout = 'SET SESSION innodb_lock_wait_timeout = 1';
            $resetTimeout = 'SET SESSION innodb_lock_wait_timeout = DEFAULT';
        } elseif ($platform instanceof PostgreSQLPlatform) {
            $setTimeout = "SET lock_timeout = '1s'";
            $resetTimeout = 'RESET lock_timeout';
        } else {
            $this->markTestSkipped('The row lock is only observable on MySQL, MariaDB and PostgreSQL.');
        }

        $tableName = static::getEntityManager()->getClassMetadata(WorkflowTransitionRequest::class)->getTableName();
        // DBAL 3 lets a leftover `url` param win over the suffixed `dbname` of the test schema.
        $params = $connection->getParams();
        unset($params['url']);
        $otherWorker = DriverManager::getConnection($params); // @phpstan-ignore argument.type
        $otherWorker->beginTransaction();

        try {
            $otherWorker->fetchOne(\sprintf('SELECT id FROM %s WHERE id = :id FOR UPDATE', $tableName), ['id' => $request->getId()]);
            $connection->executeStatement($setTimeout);

            try {
                $this->expectException(DriverException::class);
                $this->repository->settleDecision($this->decision($request, 'first'), WorkflowTransitionRequestDecisionStatusEnum::APPROVED, []);
            } finally {
                $connection->executeStatement($resetTimeout);
            }
        } finally {
            $this->release($otherWorker);
        }
    }

    public function testModifyLockedShowsWhatAnotherWriterCommittedSinceTheRequestWasLoaded(): void
    {
        $request = new WorkflowTransitionRequest('pages', 'res-1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED);
        $this->repository->add($request);
        static::getEntityManager()->flush();

        $tableName = static::getEntityManager()->getClassMetadata(WorkflowTransitionRequest::class)->getTableName();
        static::getEntityManager()->getConnection()->executeStatement(
            \sprintf('UPDATE %s SET place = :place, active_key = NULL WHERE id = :id', $tableName),
            ['place' => WorkflowTransitionRequestPlaceEnum::CANCELLED->value, 'id' => $request->getId()],
        );
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $request->getPlace(), 'The loaded entity is stale.');

        $seen = null;
        $this->repository->modifyLocked($request, static function(WorkflowTransitionRequest $locked) use (&$seen): void {
            $seen = $locked->getPlace();
        });

        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CANCELLED, $seen);
    }

    public function testModifyLockedFlushesTheChangesAndLeavesNothingOpenOnFailure(): void
    {
        $request = new WorkflowTransitionRequest('pages', 'res-1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED);
        $this->repository->add($request);
        static::getEntityManager()->flush();

        $this->repository->modifyLocked($request, static function(WorkflowTransitionRequest $locked): void {
            $locked->submit(['note' => 'x']);
        });

        $connection = static::getEntityManager()->getConnection();
        $this->assertFalse($connection->isTransactionActive(), 'The lock is released.');
        $tableName = static::getEntityManager()->getClassMetadata(WorkflowTransitionRequest::class)->getTableName();
        $this->assertSame(
            WorkflowTransitionRequestPlaceEnum::OPEN->value,
            $connection->fetchOne(\sprintf('SELECT place FROM %s WHERE id = :id', $tableName), ['id' => $request->getId()]),
            'The write is committed without a flush by the caller.',
        );

        try {
            $this->repository->modifyLocked($request, static function(): void {
                throw new \RuntimeException('refused');
            });
            $this->fail('The exception must reach the caller.');
        } catch (\RuntimeException) {
            $this->assertFalse($connection->isTransactionActive());
        }
    }

    public function testModifyLockedOfADeletedRequestThrowsAndRunsNothing(): void
    {
        $request = new WorkflowTransitionRequest('pages', 'res-1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED);
        $this->repository->add($request);
        static::getEntityManager()->flush();

        $tableName = static::getEntityManager()->getClassMetadata(WorkflowTransitionRequest::class)->getTableName();
        $connection = static::getEntityManager()->getConnection();
        $connection->executeStatement(\sprintf('DELETE FROM %s WHERE id = :id', $tableName), ['id' => $request->getId()]);

        $called = false;

        try {
            $this->repository->modifyLocked($request, static function() use (&$called): void {
                $called = true;
            });
            $this->fail('A deleted request must not be modified.');
        } catch (WorkflowTransitionRequestNotFoundException) {
            $this->assertFalse($called);
            $this->assertFalse($connection->isTransactionActive(), 'The lock is released.');
        }
    }

    public function testRemoveCreatedDeletesACreatedRequestAtOnce(): void
    {
        $request = new WorkflowTransitionRequest('pages', 'res-1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED);
        $this->repository->add($request);
        static::getEntityManager()->flush();

        $this->assertTrue($this->repository->removeCreated($request));

        $this->assertFalse(static::getEntityManager()->contains($request));
        $this->assertSame(0, $this->repository->countBy(['resourceId' => 'res-1']));
    }

    public function testRemoveCreatedKeepsARequestThatWasSubmittedMeanwhile(): void
    {
        $request = new WorkflowTransitionRequest('pages', 'res-1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED);
        $this->repository->add($request);
        static::getEntityManager()->flush();

        $tableName = static::getEntityManager()->getClassMetadata(WorkflowTransitionRequest::class)->getTableName();
        static::getEntityManager()->getConnection()->executeStatement(
            \sprintf('UPDATE %s SET place = :place WHERE id = :id', $tableName),
            ['place' => WorkflowTransitionRequestPlaceEnum::OPEN->value, 'id' => $request->getId()],
        );

        $this->assertFalse($this->repository->removeCreated($request));
        $this->assertSame(1, $this->repository->countBy(['resourceId' => 'res-1']));
    }

    public function testModifyLockedWaitsForTheLockOnTheRequest(): void
    {
        $request = new WorkflowTransitionRequest('pages', 'res-1', 'en', 'default', WorkflowTransitionRequestPlaceEnum::CREATED);
        $this->repository->add($request);
        static::getEntityManager()->flush();

        $connection = static::getEntityManager()->getConnection();
        $platform = $connection->getDatabasePlatform();
        if ($platform instanceof AbstractMySQLPlatform) {
            $setTimeout = 'SET SESSION innodb_lock_wait_timeout = 1';
            $resetTimeout = 'SET SESSION innodb_lock_wait_timeout = DEFAULT';
        } elseif ($platform instanceof PostgreSQLPlatform) {
            $setTimeout = "SET lock_timeout = '1s'";
            $resetTimeout = 'RESET lock_timeout';
        } else {
            $this->markTestSkipped('The row lock is only observable on MySQL, MariaDB and PostgreSQL.');
        }

        $tableName = static::getEntityManager()->getClassMetadata(WorkflowTransitionRequest::class)->getTableName();
        $params = $connection->getParams();
        unset($params['url']);
        $otherWorker = DriverManager::getConnection($params); // @phpstan-ignore argument.type
        $otherWorker->beginTransaction();

        try {
            $otherWorker->fetchOne(\sprintf('SELECT id FROM %s WHERE id = :id FOR UPDATE', $tableName), ['id' => $request->getId()]);
            $connection->executeStatement($setTimeout);

            $called = false;
            try {
                $this->expectException(DriverException::class);
                $this->repository->modifyLocked($request, static function() use (&$called): void {
                    $called = true;
                });
            } finally {
                $connection->executeStatement($resetTimeout);
                $this->assertFalse($called, 'The closure must not run while another writer holds the row.');
            }
        } finally {
            $this->release($otherWorker);
        }
    }

    private function release(Connection $connection): void
    {
        $connection->rollBack();
        $connection->close();
    }

    private function decision(WorkflowTransitionRequest $request, string $validatorKey): WorkflowTransitionRequestDecision
    {
        $decision = $request->getValidatorDecision($validatorKey);
        $this->assertNotNull($decision);

        return $decision;
    }
}
