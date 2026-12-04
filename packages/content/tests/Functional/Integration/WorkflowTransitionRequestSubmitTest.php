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

namespace Sulu\Content\Tests\Functional\Integration;

use Doctrine\ORM\Event\PostLoadEventArgs;
use Doctrine\ORM\Events;
use PHPUnit\Framework\Attributes\CoversNothing;
use Sulu\Bundle\ActivityBundle\Domain\Model\ActivityInterface;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Content\Application\ContentManager\ContentManagerInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestSettledEvent;
use Sulu\Content\Application\WorkflowTransitionRequest\WorkflowTransitionRequestCreator;
use Sulu\Content\Domain\Exception\InvalidWorkflowTransitionRequestDataException;
use Sulu\Content\Domain\Exception\UnavailableContentTransitionException;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Repository\WorkflowTransitionRequestRepositoryInterface;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestDecisionStatusEnum;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestStatusEnum;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\Example;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\ExampleDimensionContent;
use Sulu\Content\Tests\Traits\WorkflowTransitionRequestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

#[CoversNothing]
class WorkflowTransitionRequestSubmitTest extends SuluTestCase
{
    use WorkflowTransitionRequestTrait;

    private const CONFIGURED_TEMPLATE = 'example-configured-workflow';

    private KernelBrowser $client;

    private ContentManagerInterface $contentManager;

    private WorkflowTransitionRequestRepositoryInterface $workflowTransitionRequestRepository;

    private WorkflowTransitionRequestCreator $workflowTransitionRequestCreator;

    protected function setUp(): void
    {
        $this->client = $this->createAuthenticatedClient(
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
        );

        self::purgeDatabase();

        $this->contentManager = static::getContainer()->get(ContentManagerInterface::class);
        $this->workflowTransitionRequestRepository = static::getContainer()->get(WorkflowTransitionRequestRepositoryInterface::class);
        /** @var WorkflowTransitionRequestCreator $creator */
        $creator = static::getContainer()->get('sulu_content.workflow_transition_request_creator');
        $this->workflowTransitionRequestCreator = $creator;
        $this->authenticateAsRequestCreator();
    }

    public function testRequestForReviewOverHttpCreatesACreatedRequestWithoutChecks(): void
    {
        $example = $this->createExampleAtDraft(self::CONFIGURED_TEMPLATE);

        $this->client->request('POST', \sprintf('/admin/api/examples/%d?action=request_for_review_draft&locale=en', $example->getId()));
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        /** @var array{workflowPlace: string} $content */
        $content = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame(WorkflowInterface::WORKFLOW_PLACE_DRAFT, $content['workflowPlace'], 'The click leaves the place as it is.');

        static::getEntityManager()->clear();
        $request = $this->findActiveRequest($example);
        $this->assertSame(WorkflowInterface::WORKFLOW_PLACE_DRAFT, $this->draftPlace($example));

        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $request->getPlace());
        $this->assertSame([], $request->getData());
        $this->assertSame([], $request->getDecisions(), 'The checks start when the request is submitted.');
        $this->assertSame(WorkflowTransitionRequestStatusEnum::PENDING, $this->resolveRequestStatus($request));
    }

    public function testSubmitStoresTheDataAndOpensTheRequest(): void
    {
        $request = $this->createCreatedRequest(static::getTestUser());

        $this->postSubmit($request, ['publishAt' => '2026-12-01T10:00:00+00:00']);
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        /** @var array{place: string, status: string, data: array<string, mixed>, checks: list<mixed>} $content */
        $content = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame('open', $content['place']);
        $this->assertSame('pending', $content['status']);
        $this->assertSame(['publishAt' => '2026-12-01T10:00:00+00:00'], $content['data']);
        $this->assertCount(1, $content['checks']);

        static::getEntityManager()->clear();
        $reloaded = $this->workflowTransitionRequestRepository->getOneBy(['id' => $request->getId()]);
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::OPEN, $reloaded->getPlace());
        $this->assertSame(WorkflowInterface::WORKFLOW_PLACE_REVIEW_DRAFT, $this->draftPlace($this->exampleOf($request)), 'The submit moves the content into review.');
        $this->assertSame(['publishAt' => '2026-12-01T10:00:00+00:00'], $reloaded->getData());
        $this->assertSame(
            WorkflowTransitionRequestDecisionStatusEnum::PENDING,
            $reloaded->getValidatorDecision('test_configured_result')?->getStatus(),
        );
    }

    public function testSubmitIsRefusedForAnotherUser(): void
    {
        $request = $this->createCreatedRequest($this->createRequestCreator('somebody_else'));

        $this->postSubmit($request, []);

        $this->assertHttpStatusCode(403, $this->client->getResponse());
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $this->reload($request)->getPlace());
    }

    public function testSubmitIsRefusedWithoutTheEditPermission(): void
    {
        $this->grantTestUserNoPermissions();
        $request = $this->createCreatedRequest(static::getTestUser());
        $this->renameTestUserTo('creator_without_edit');
        $this->client->setServerParameter('PHP_AUTH_USER', 'creator_without_edit');
        $this->client->setServerParameter('PHP_AUTH_PW', 'test');

        $this->postSubmit($request, []);

        $this->assertHttpStatusCode(403, $this->client->getResponse());
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $this->reload($request)->getPlace());
    }

    public function testSubmitIsRefusedWhenTheRequestIsNotCreated(): void
    {
        $request = $this->createCreatedRequest(static::getTestUser());

        $this->postSubmit($request, ['note' => 'first']);
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->postSubmit($request, ['note' => 'second']);
        $this->assertHttpStatusCode(409, $this->client->getResponse());

        static::getEntityManager()->clear();
        $this->assertSame(['note' => 'first'], $this->reload($request)->getData());
    }

    public function testASubmitDoesNotOverwriteACancelCommittedAfterTheRequestWasLoaded(): void
    {
        $request = $this->createCreatedRequest(static::getTestUser());

        // The request stays in the unit of work as created, like one a slow handler loaded before the cancel.
        $tableName = static::getEntityManager()->getClassMetadata(WorkflowTransitionRequest::class)->getTableName();
        static::getEntityManager()->getConnection()->executeStatement(
            \sprintf('UPDATE %s SET place = :place, active_key = NULL WHERE id = :id', $tableName),
            ['place' => WorkflowTransitionRequestPlaceEnum::CANCELLED->value, 'id' => $request->getId()],
        );

        $this->postSubmit($request, ['note' => 'late']);

        $response = $this->client->getResponse();
        $this->assertHttpStatusCode(409, $response);

        $reloaded = $this->reload($request);
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CANCELLED, $reloaded->getPlace());
        $this->assertNull($reloaded->getActiveKey());
        $this->assertSame([], $reloaded->getData());
        $this->assertSame([], $reloaded->getDecisions());
    }

    public function testAListenerRefusalAnswersWith400AndLeavesTheRequestCreated(): void
    {
        $request = $this->createCreatedRequest(static::getTestUser());

        $this->postSubmit($request, ['reject' => true]);

        $response = $this->client->getResponse();
        $this->assertHttpStatusCode(400, $response);

        /** @var array<string, mixed> $content */
        $content = \json_decode((string) $response->getContent(), true);
        $this->assertSame(InvalidWorkflowTransitionRequestDataException::EXCEPTION_CODE_INVALID_DATA, $content['code']);

        static::getEntityManager()->clear();
        $reloaded = $this->reload($request);
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $reloaded->getPlace());
        $this->assertSame([], $reloaded->getData());
        $this->assertSame([], $reloaded->getDecisions());
    }

    public function testACreatedRequestCannotBeReviewed(): void
    {
        $request = $this->createCreatedRequest($this->createRequestCreator('somebody_else'));
        $url = \sprintf('/admin/api/workflow-transition-requests/%s.json', $request->getId());

        $this->client->request('POST', $url . '?action=approve', ['comment' => 'Fine']);
        $this->assertHttpStatusCode(409, $this->client->getResponse());

        $this->client->request('POST', $url . '?action=reject', ['comment' => 'No']);
        $this->assertHttpStatusCode(409, $this->client->getResponse());

        $this->assertSame([], $this->reload($request)->getDecisions());
    }

    public function testTheViewOfACreatedRequestOffersNoActions(): void
    {
        $request = $this->createCreatedRequest($this->createRequestCreator('somebody_else'));

        $this->client->request('GET', \sprintf('/admin/api/workflow-transition-requests/%s.json', $request->getId()));
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        /** @var array<string, mixed> $content */
        $content = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame('created', $content['place']);
        $this->assertSame('pending', $content['status']);
        $this->assertSame([], $content['actions']);
    }

    public function testACreatedRequestDoesNotLockTheContentAndAnOpenOneBlocksASecondRequest(): void
    {
        $example = $this->createExampleAtDraft(self::CONFIGURED_TEMPLATE);

        $this->client->request('POST', \sprintf('/admin/api/examples/%d?action=request_for_review_draft&locale=en', $example->getId()));
        $this->assertHttpStatusCode(200, $this->client->getResponse());
        static::getEntityManager()->clear();
        $request = $this->findActiveRequest($example);

        $this->client->request(
            'PUT',
            \sprintf('/admin/api/examples/%d?locale=en', $example->getId()),
            [],
            [],
            [],
            (string) \json_encode(['template' => self::CONFIGURED_TEMPLATE, 'title' => 'Edited', 'url' => '/edited']),
        );
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->client->request('POST', \sprintf('/admin/api/workflow-transition-requests/%s.json?action=submit', $request->getId()), [], [], [], (string) \json_encode(['message' => 'Please check']));
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->client->request('POST', \sprintf('/admin/api/examples/%d?action=request_for_review_draft&locale=en', $example->getId()));
        $this->assertHttpStatusCode(409, $this->client->getResponse());
        static::getEntityManager()->clear();
        $this->assertCount(1, $this->workflowTransitionRequestRepository->findBy(['resourceKey' => Example::RESOURCE_KEY, 'resourceId' => (string) $example->getId(), 'locale' => 'en']));
    }

    public function testTheClickLeavesTheContentOutOfReviewSoItsTransitionsStayAvailable(): void
    {
        $example = $this->createExampleAtDraft(self::CONFIGURED_TEMPLATE);

        $this->client->request('POST', \sprintf('/admin/api/examples/%d?action=request_for_review_draft&locale=en', $example->getId()));
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->client->request('POST', \sprintf('/admin/api/examples/%d?action=unpublish&locale=en', $example->getId()));
        $this->assertHttpStatusCode(200, $this->client->getResponse());
        static::getEntityManager()->clear();
        $this->assertSame(WorkflowInterface::WORKFLOW_PLACE_UNPUBLISHED, $this->draftPlace($example));
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $this->findActiveRequest($example)->getPlace());
    }

    public function testASecondClickReplacesTheCreatedRequest(): void
    {
        $example = $this->createExampleAtDraft(self::CONFIGURED_TEMPLATE);

        $this->client->request('POST', \sprintf('/admin/api/examples/%d?action=request_for_review_draft&locale=en', $example->getId()));
        $this->assertHttpStatusCode(200, $this->client->getResponse());
        static::getEntityManager()->clear();
        $first = $this->findActiveRequest($example);

        $this->client->request('POST', \sprintf('/admin/api/examples/%d?action=request_for_review_draft&locale=en', $example->getId()));
        $this->assertHttpStatusCode(200, $this->client->getResponse());
        static::getEntityManager()->clear();
        $second = $this->findActiveRequest($example);

        $this->assertNotSame($first->getId(), $second->getId());
        $this->assertCount(1, $this->workflowTransitionRequestRepository->findBy(['resourceKey' => Example::RESOURCE_KEY, 'resourceId' => (string) $example->getId(), 'locale' => 'en']));
        $this->assertSame(WorkflowInterface::WORKFLOW_PLACE_DRAFT, $this->draftPlace($example));
    }

    public function testASecondClickDoesNotDeleteARequestThatWasSubmittedAfterItWasRead(): void
    {
        $request = $this->createCreatedRequest(static::getTestUser());
        $example = $this->exampleOf($request);

        // The request stays in the unit of work as created, like one a second click read before the submit committed.
        $tableName = static::getEntityManager()->getClassMetadata(WorkflowTransitionRequest::class)->getTableName();
        static::getEntityManager()->getConnection()->executeStatement(
            \sprintf('UPDATE %s SET place = :place WHERE id = :id', $tableName),
            ['place' => WorkflowTransitionRequestPlaceEnum::OPEN->value, 'id' => $request->getId()],
        );

        $this->client->request('POST', \sprintf('/admin/api/examples/%d?action=request_for_review_draft&locale=en', $example->getId()));

        $this->assertHttpStatusCode(409, $this->client->getResponse());
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::OPEN, $this->reload($request)->getPlace());
    }

    public function testASubmitForARequestThatANewerClickDeletedAnswersWith404(): void
    {
        $request = $this->createCreatedRequest(static::getTestUser());
        $id = $request->getId();
        $tableName = static::getEntityManager()->getClassMetadata(WorkflowTransitionRequest::class)->getTableName();
        $connection = static::getEntityManager()->getConnection();
        static::getEntityManager()->clear();

        // Fires when the controller has loaded the request: a newer click deletes it before the handler asks again.
        $deleted = false;
        static::getEntityManager()->getEventManager()->addEventListener(
            [Events::postLoad],
            new class(static function() use (&$deleted, $connection, $tableName, $id): void {
                if (!$deleted) {
                    $deleted = true;
                    $connection->executeStatement(\sprintf('DELETE FROM %s WHERE id = :id', $tableName), ['id' => $id]);
                }
            }) {
                public function __construct(private readonly \Closure $onLoad)
                {
                }

                public function postLoad(PostLoadEventArgs $args): void
                {
                    if ($args->getObject() instanceof WorkflowTransitionRequest) {
                        ($this->onLoad)();
                    }
                }
            },
        );

        $this->postSubmit($request, ['note' => 'late']);

        $this->assertTrue($deleted);
        $this->assertHttpStatusCode(404, $this->client->getResponse());
    }

    public function testPublishingRemovesACreatedRequestWithoutSettlingIt(): void
    {
        $example = $this->createExampleAtDraft(self::CONFIGURED_TEMPLATE);
        $this->workflowTransitionRequestCreator->create($example, 'en');
        static::getEntityManager()->flush();

        $settled = 0;
        static::getContainer()->get('event_dispatcher')->addListener(
            WorkflowTransitionRequestSettledEvent::class,
            static function() use (&$settled): void {
                ++$settled;
            },
        );

        $this->client->request('POST', \sprintf('/admin/api/examples/%d?action=publish&locale=en', $example->getId()));
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        static::getEntityManager()->clear();
        $this->assertSame([], $this->workflowTransitionRequestRepository->findBy(['resourceKey' => Example::RESOURCE_KEY, 'resourceId' => (string) $example->getId(), 'locale' => 'en']));
        $this->assertSame(0, $settled);
        $this->assertSame(WorkflowInterface::WORKFLOW_PLACE_PUBLISHED, $this->draftPlace($example));
    }

    public function testPublishingDoesNotDeleteARequestThatWasSubmittedAfterItWasRead(): void
    {
        $request = $this->createCreatedRequest(static::getTestUser());
        $example = $this->exampleOf($request);

        // The request stays in the unit of work as created, like one the publish read before the submit committed.
        $tableName = static::getEntityManager()->getClassMetadata(WorkflowTransitionRequest::class)->getTableName();
        static::getEntityManager()->getConnection()->executeStatement(
            \sprintf('UPDATE %s SET place = :place WHERE id = :id', $tableName),
            ['place' => WorkflowTransitionRequestPlaceEnum::OPEN->value, 'id' => $request->getId()],
        );

        $this->client->request('POST', \sprintf('/admin/api/examples/%d?action=publish&locale=en', $example->getId()));

        $this->assertHttpStatusCode(409, $this->client->getResponse());
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::OPEN, $this->reload($request)->getPlace());
        $this->assertNotSame(WorkflowInterface::WORKFLOW_PLACE_PUBLISHED, $this->draftPlace($example));
    }

    public function testSubmitMovesTheContentIntoReviewAndLocksIt(): void
    {
        $request = $this->createCreatedRequest(static::getTestUser());
        $example = $this->exampleOf($request);

        $this->postSubmit($request, []);
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        static::getEntityManager()->clear();
        $this->assertSame(WorkflowInterface::WORKFLOW_PLACE_REVIEW_DRAFT, $this->draftPlace($example));

        $this->client->request(
            'PUT',
            \sprintf('/admin/api/examples/%d?locale=en', $example->getId()),
            [],
            [],
            [],
            (string) \json_encode(['template' => self::CONFIGURED_TEMPLATE, 'title' => 'Edited', 'url' => '/edited']),
        );
        $this->assertHttpStatusCode(409, $this->client->getResponse());
    }

    public function testSubmitLogsTheRequestForReviewOnce(): void
    {
        $request = $this->createCreatedRequest(static::getTestUser());

        $this->postSubmit($request, []);
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        static::getEntityManager()->clear();
        $this->assertCount(1, static::getEntityManager()->getRepository(ActivityInterface::class)->findBy(['type' => 'workflow_transition_request.submitted']));
    }

    public function testSubmitAfterTheContentWasUnpublishedMovesItIntoReviewFromThere(): void
    {
        $request = $this->createCreatedRequest(static::getTestUser());
        $example = $this->exampleOf($request);

        $this->client->request('POST', \sprintf('/admin/api/examples/%d?action=unpublish&locale=en', $example->getId()));
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->postSubmit($request, []);
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        static::getEntityManager()->clear();
        $this->assertSame(WorkflowInterface::WORKFLOW_PLACE_REVIEW, $this->draftPlace($example));
    }

    public function testSubmitAfterThePlaceDriftedAnswersWith409AndKeepsTheRequest(): void
    {
        $request = $this->createCreatedRequest(static::getTestUser());
        $example = $this->exampleOf($request);

        $this->client->request('POST', \sprintf('/admin/api/examples/%d?action=remove_draft&locale=en', $example->getId()));
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->postSubmit($request, []);
        $this->assertHttpStatusCode(409, $this->client->getResponse());

        $reloaded = $this->reload($request);
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $reloaded->getPlace());
        $this->assertSame(WorkflowInterface::WORKFLOW_PLACE_PUBLISHED, $this->draftPlace($example));
    }

    public function testTheTransitionIsRefusedWithoutACreatedRequest(): void
    {
        $example = $this->createExampleAtDraft(self::CONFIGURED_TEMPLATE);

        try {
            $this->contentManager->applyTransition(
                $example,
                ['stage' => DimensionContentInterface::STAGE_DRAFT, 'locale' => 'en'],
                WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT,
            );
            $this->fail('The transition needs a created request.');
        } catch (UnavailableContentTransitionException) {
            static::getEntityManager()->clear();
            $this->assertSame(WorkflowInterface::WORKFLOW_PLACE_DRAFT, $this->draftPlace($example));
        }
    }

    public function testCancellingTheReviewClosesTheRequestOfContentInReview(): void
    {
        $request = $this->createCreatedRequest(static::getTestUser());
        $example = $this->exampleOf($request);
        $this->postSubmit($request, []);
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->client->request('POST', \sprintf('/admin/api/examples/%d?action=cancel_review_draft&locale=en', $example->getId()));
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        static::getEntityManager()->clear();
        $cancelled = $this->reload($request);
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CANCELLED, $cancelled->getPlace());
        $this->assertNull($cancelled->getActiveKey());
        $this->assertSame(WorkflowInterface::WORKFLOW_PLACE_DRAFT, $this->draftPlace($example));
    }

    public function testACreatedRequestCannotBeCancelledThroughTheContentTransition(): void
    {
        $request = $this->createCreatedRequest(static::getTestUser());
        $example = $this->exampleOf($request);

        $this->client->request('POST', \sprintf('/admin/api/examples/%d?action=cancel_review_draft&locale=en', $example->getId()));
        $this->assertGreaterThanOrEqual(400, $this->client->getResponse()->getStatusCode());

        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $this->reload($request)->getPlace());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function postSubmit(WorkflowTransitionRequest $request, array $data): void
    {
        $this->client->request(
            'POST',
            \sprintf('/admin/api/workflow-transition-requests/%s.json?action=submit', $request->getId()),
            [],
            [],
            [],
            (string) \json_encode($data),
        );
    }

    private function createCreatedRequest(UserInterface $creator): WorkflowTransitionRequest
    {
        $example = $this->createExampleAtDraft(self::CONFIGURED_TEMPLATE);

        $request = $this->workflowTransitionRequestCreator->create($example, 'en');
        $request->setCreator($creator);
        static::getEntityManager()->flush();

        return $request;
    }

    private function exampleOf(WorkflowTransitionRequest $request): Example
    {
        /** @var Example $example */
        $example = static::getEntityManager()->getReference(Example::class, (int) $request->getResourceId());

        return $example;
    }

    private function draftPlace(Example $example): ?string
    {
        static::getEntityManager()->clear();

        /** @var ExampleDimensionContent $draft */
        $draft = static::getEntityManager()->getRepository(ExampleDimensionContent::class)->findOneBy([
            'example' => $example->getId(),
            'stage' => DimensionContentInterface::STAGE_DRAFT,
            'locale' => 'en',
            'version' => DimensionContentInterface::CURRENT_VERSION,
        ]);

        return $draft->getWorkflowPlace();
    }

    private function findActiveRequest(Example $example): WorkflowTransitionRequest
    {
        return $this->workflowTransitionRequestRepository->getOneBy([
            'resourceKey' => Example::RESOURCE_KEY,
            'resourceId' => (string) $example->getId(),
            'locale' => 'en',
            'active' => true,
        ]);
    }

    private function reload(WorkflowTransitionRequest $request): WorkflowTransitionRequest
    {
        static::getEntityManager()->clear();

        return $this->workflowTransitionRequestRepository->getOneBy(['id' => $request->getId()]);
    }
}
