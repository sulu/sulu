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

namespace Sulu\Webspace\Tests\Functional\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Repository\WorkflowTransitionRequestRepositoryInterface;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * The settings form of the webspace `publish-required` opts into a workflow with the `publish_required` check.
 * The webspace exists in the kernel `test_publish_required` only, so the other tests keep the webspaces they
 * count. Sulu's `adminWebspaceCollectionCache` uses a hardcoded class name and would clash with the default
 * kernel in the same PHP process, so the test runs in isolation.
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
class WebspaceSettingsPublishRequiredTest extends SuluTestCase
{
    private const WEBSPACE_KEY = 'publish-required';

    protected KernelBrowser $client;

    /**
     * @return array<string, string>
     */
    protected static function getKernelConfiguration(): array
    {
        return ['environment' => 'test_publish_required'];
    }

    protected function setUp(): void
    {
        $this->client = $this->createAuthenticatedClient(
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
        );

        self::purgeDatabase();
    }

    public function testARedCheckKeepsTheCreatedRequest(): void
    {
        $id = $this->createPublishRequired('Complete');

        $this->putPublishRequired($id, 'request_for_review', 'Complete', true);
        $this->assertHttpStatusCode(200, $this->client->getResponse());
        $requestId = $this->findActiveRequestId();

        $this->putPublishRequired($id, 'request_for_review', 'Incomplete', false);
        $this->assertSame(422, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());

        $this->assertSame([$requestId], $this->findRequestIds(), 'Nothing new arises, so the created request stays.');
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $this->findRequest($requestId)->getPlace());
    }

    public function testSubmitRunsThePreValidatorsAgainAndKeepsTheRequestCreated(): void
    {
        $id = $this->createPublishRequired('Complete');

        $this->putPublishRequired($id, 'request_for_review', 'Complete', true);
        $this->assertHttpStatusCode(200, $this->client->getResponse());
        $requestId = $this->findActiveRequestId();

        // The content stays editable while the request is created, so the check can turn red.
        $this->putPublishRequired($id, 'draft', 'Incomplete', false);
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->submit($requestId, ['message' => 'Please check']);

        $response = $this->client->getResponse();
        $this->assertSame(422, $response->getStatusCode(), (string) $response->getContent());

        /** @var array{code?: int, preValidationResults?: list<array{key: string, passed: bool}>} $content */
        $content = \json_decode((string) $response->getContent(), true);
        $this->assertSame(1108, $content['code'] ?? null);
        $this->assertSame([['key' => 'publish_required', 'passed' => false]], \array_map(
            static fn (array $result) => ['key' => $result['key'], 'passed' => $result['passed']],
            $content['preValidationResults'] ?? [],
        ));

        $request = $this->findRequest($requestId);
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $request->getPlace());
        $this->assertSame([], $request->getData());
        $this->assertSame('unpublished', $this->workflowPlace($id), 'A red check leaves the place as it is.');
    }

    public function testSubmitOpensTheRequestWhenThePreValidatorsPassAgain(): void
    {
        $id = $this->createPublishRequired('Complete');

        $this->putPublishRequired($id, 'request_for_review', 'Complete', true);
        $this->assertHttpStatusCode(200, $this->client->getResponse());
        $requestId = $this->findActiveRequestId();

        $this->putPublishRequired($id, 'draft', 'Changed', true);
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->submit($requestId, ['message' => 'Please check']);
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->assertSame(WorkflowTransitionRequestPlaceEnum::OPEN, $this->findRequest($requestId)->getPlace());
    }

    private function createPublishRequired(string $companyName): string
    {
        $this->client->request(
            'PUT',
            \sprintf('/admin/api/webspace-settings/%s?locale=en', self::WEBSPACE_KEY),
            [],
            [],
            [],
            $this->publishRequiredPayload($companyName, true),
        );
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        return self::WEBSPACE_KEY;
    }

    private function putPublishRequired(string $id, string $action, string $companyName, bool $complete): void
    {
        $this->client->request(
            'PUT',
            \sprintf('/admin/api/webspace-settings/%s?%s', $id, \http_build_query(['action' => $action, 'locale' => 'en'])),
            [],
            [],
            [],
            $this->publishRequiredPayload($companyName, $complete),
        );
    }

    private function publishRequiredPayload(string $companyName, bool $complete): string
    {
        return (string) \json_encode([
            'companyName' => $companyName,
            'email' => $complete ? 'hello@sulu.io' : '',
        ]);
    }

    /**
     * @return list<string>
     */
    private function findRequestIds(): array
    {
        $entityManager = self::getEntityManager();
        $tableName = $entityManager->getClassMetadata(WorkflowTransitionRequest::class)->getTableName();

        /** @var list<string> $ids */
        $ids = $entityManager->getConnection()->fetchFirstColumn(\sprintf('SELECT id FROM %s ORDER BY id', $tableName));

        return $ids;
    }

    private function findActiveRequestId(): string
    {
        // Read without entities, so nothing is left in the unit of work of the test.
        $entityManager = self::getEntityManager();
        $tableName = $entityManager->getClassMetadata(WorkflowTransitionRequest::class)->getTableName();

        $id = $entityManager->getConnection()->fetchOne(\sprintf('SELECT id FROM %s WHERE active_key IS NOT NULL', $tableName));
        $this->assertIsString($id);

        return $id;
    }

    private function findRequest(string $requestId): WorkflowTransitionRequest
    {
        self::getEntityManager()->clear();

        return self::getContainer()->get(WorkflowTransitionRequestRepositoryInterface::class)->getOneBy(['id' => $requestId]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function submit(string $requestId, array $data): void
    {
        $this->client->request(
            'POST',
            \sprintf('/admin/api/workflow-transition-requests/%s.json?action=submit', $requestId),
            [],
            [],
            [],
            (string) \json_encode($data),
        );
    }

    private function workflowPlace(string $id): string
    {
        $this->client->request('GET', \sprintf('/admin/api/webspace-settings/%s?locale=en', $id));

        /** @var array{workflowPlace: string} $content */
        $content = \json_decode((string) $this->client->getResponse()->getContent(), true);

        return $content['workflowPlace'];
    }
}
