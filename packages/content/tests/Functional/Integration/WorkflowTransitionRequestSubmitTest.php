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

use PHPUnit\Framework\Attributes\CoversNothing;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Content\Application\ContentManager\ContentManagerInterface;
use Sulu\Content\Domain\Exception\DuplicateActiveWorkflowTransitionRequestException;
use Sulu\Content\Domain\Exception\InvalidWorkflowTransitionRequestDataException;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Repository\WorkflowTransitionRequestRepositoryInterface;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestDecisionStatusEnum;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestStatusEnum;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\Example;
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

    protected function setUp(): void
    {
        $this->client = $this->createAuthenticatedClient(
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
        );

        self::purgeDatabase();

        $this->contentManager = static::getContainer()->get(ContentManagerInterface::class);
        $this->workflowTransitionRequestRepository = static::getContainer()->get(WorkflowTransitionRequestRepositoryInterface::class);
        $this->authenticateAsRequestCreator();
    }

    public function testRequestForReviewOverHttpCreatesACreatedRequestWithoutChecks(): void
    {
        $example = $this->createExampleAtDraft(self::CONFIGURED_TEMPLATE);

        $this->client->request('POST', \sprintf('/admin/api/examples/%d?action=request_for_review_draft&locale=en', $example->getId()));
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        static::getEntityManager()->clear();
        $request = $this->findActiveRequest($example);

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
        $dimensionAttributes = ['stage' => DimensionContentInterface::STAGE_DRAFT, 'locale' => 'en'];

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

        // Refused while the request is open: the content is in review.
        try {
            $this->contentManager->applyTransition($example, $dimensionAttributes, WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT);
            $this->fail('A second request must be blocked.');
        } catch (DuplicateActiveWorkflowTransitionRequestException) {
            $this->assertCount(1, $this->workflowTransitionRequestRepository->findBy(['resourceKey' => Example::RESOURCE_KEY, 'resourceId' => (string) $example->getId(), 'locale' => 'en']));
        }
    }

    public function testCancellingTheReviewClosesACreatedRequest(): void
    {
        $example = $this->createExampleAtDraft(self::CONFIGURED_TEMPLATE);
        $dimensionAttributes = ['stage' => DimensionContentInterface::STAGE_DRAFT, 'locale' => 'en'];

        $this->contentManager->applyTransition($example, $dimensionAttributes, WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT);
        static::getEntityManager()->flush();
        $request = $this->findActiveRequest($example);

        $this->client->request('POST', \sprintf('/admin/api/examples/%d?action=cancel_review_draft&locale=en', $example->getId()));
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        static::getEntityManager()->clear();
        $cancelled = $this->reload($request);
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CANCELLED, $cancelled->getPlace());
        $this->assertNull($cancelled->getActiveKey());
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

        $this->contentManager->applyTransition(
            $example,
            ['stage' => DimensionContentInterface::STAGE_DRAFT, 'locale' => 'en'],
            WorkflowInterface::WORKFLOW_TRANSITION_REQUEST_FOR_REVIEW_DRAFT,
        );
        static::getEntityManager()->flush();

        $request = $this->findActiveRequest($example);
        $request->setCreator($creator);
        static::getEntityManager()->flush();

        return $request;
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
