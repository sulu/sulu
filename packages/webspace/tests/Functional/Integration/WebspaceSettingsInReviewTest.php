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
use Sulu\Bundle\ContactBundle\Entity\Contact;
use Sulu\Bundle\SecurityBundle\Entity\Permission;
use Sulu\Bundle\SecurityBundle\Entity\Role;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Bundle\SecurityBundle\Entity\UserRole;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Sulu\Content\Application\ContentManager\ContentManagerInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Domain\Exception\UnavailableContentTransitionException;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Repository\WorkflowTransitionRequestRepositoryInterface;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Webspace\Domain\Repository\WebspaceSettingsRepositoryInterface;
use Sulu\Webspace\Infrastructure\Sulu\Admin\WebspaceSettingsAdmin;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * The admin submits every toolbar action as one request carrying the whole form plus an action, and
 * the controller persists before applying the action. These tests pin both halves of that: content
 * saves are refused while a review is open, and the transitions that end a review still get through.
 */
#[CoversNothing]
class WebspaceSettingsInReviewTest extends SuluTestCase
{
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = $this->createAuthenticatedClient(
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
        );

        self::purgeDatabase();
    }

    public function testDraftSaveIsRejectedWhileInReview(): void
    {
        $id = $this->createSettingsInReview();

        $this->put($id, ['action' => 'draft'], 'Edited While In Review');

        $response = $this->client->getResponse();
        $this->assertSame(409, $response->getStatusCode(), (string) $response->getContent());

        /** @var array{detail?: string} $content */
        $content = \json_decode((string) $response->getContent(), true);
        $this->assertStringContainsString('in review', (string) ($content['detail'] ?? ''));

        $this->client->request('GET', \sprintf('/admin/api/webspace-settings/%s?locale=en', $id));

        /** @var array{companyName: string} $content */
        $content = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame('Settings In Review', $content['companyName']);
    }

    public function testCancelReviewIsAllowedAndClearsTheLock(): void
    {
        $id = $this->createSettingsInReview();

        $this->trigger($id, 'cancel_review');
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        /** @var array{workflowPlace: string, _locked: bool, activeWorkflowTransitionRequest: mixed, companyName: string} $content */
        $content = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame('unpublished', $content['workflowPlace']);
        $this->assertFalse($content['_locked']);
        $this->assertNull($content['activeWorkflowTransitionRequest']);

        $this->assertSame('Settings In Review', $content['companyName']);
    }

    public function testPublishWithoutReviewSucceedsWithLivePermission(): void
    {
        $id = $this->createSettingsInReview();

        $this->trigger($id, 'publish');
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        /** @var array{workflowPlace: string, _locked: bool, activeWorkflowTransitionRequest: mixed} $content */
        $content = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame('published', $content['workflowPlace']);
        $this->assertFalse($content['_locked']);
        $this->assertNull($content['activeWorkflowTransitionRequest']);

        $settings = self::getContainer()->get(WebspaceSettingsRepositoryInterface::class)->getOneBy(['webspaceKey' => $id]);
        $liveContent = self::getContainer()->get(ContentManagerInterface::class)->resolve(
            $settings,
            ['stage' => DimensionContentInterface::STAGE_LIVE, 'locale' => 'en'],
        );
        $this->assertSame('Settings In Review', $liveContent->getTemplateData()['companyName'] ?? null);
    }

    public function testPublishWithoutReviewIsForbiddenWithoutLivePermission(): void
    {
        $id = $this->createSettingsInReview();
        $this->createUserWithoutLivePermission();

        self::ensureKernelShutdown();

        $limitedClient = $this->createAuthenticatedClient(
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'PHP_AUTH_USER' => 'limiteduser',
                'PHP_AUTH_PW' => 'test',
            ],
        );

        $limitedClient->request(
            'POST',
            \sprintf('/admin/api/webspace-settings/%s?%s', $id, \http_build_query(['action' => 'publish', 'locale' => 'en'])),
        );

        $response = $limitedClient->getResponse();
        $this->assertHttpStatusCode(403, $response);

        /** @var array{message?: string} $content */
        $content = \json_decode((string) $response->getContent(), true);
        $this->assertStringContainsString('"live" permission', (string) ($content['message'] ?? ''));
    }

    public function testCopyLocaleIntoReviewedLocaleIsRejected(): void
    {
        $id = $this->createSettingsInReview();

        $this->put($id, ['action' => 'draft', 'locale' => 'de'], 'Einstellungen In Review');
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->client->request(
            'POST',
            \sprintf('/admin/api/webspace-settings/%s?%s', $id, \http_build_query([
                'action' => 'copy_locale',
                'locale' => 'en',
                'src' => 'de',
                'dest' => 'en',
            ])),
        );

        $response = $this->client->getResponse();
        $this->assertSame(409, $response->getStatusCode(), (string) $response->getContent());

        $this->client->request('GET', \sprintf('/admin/api/webspace-settings/%s?locale=en', $id));

        /** @var array{companyName: string, _locked: bool, activeWorkflowTransitionRequest: mixed} $content */
        $content = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame('Settings In Review', $content['companyName']);
        $this->assertTrue($content['_locked']);
        $this->assertNotNull($content['activeWorkflowTransitionRequest']);
    }

    public function testRestoreIntoReviewedLocaleIsRejected(): void
    {
        // A version only exists once the content was published, and a workflow only lets a bypass do that.
        $id = $this->createSettingsInReview();

        $this->trigger($id, 'publish');
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->put($id, ['action' => 'draft'], 'Draft Awaiting Review');
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->client->request('POST', \sprintf('/admin/api/webspace-settings/%s?locale=en&action=request_for_review_draft', $id));
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->submit($this->findActiveRequestId(), ['message' => 'Please check']);
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->client->request(
            'POST',
            \sprintf('/admin/api/webspace-settings/%s?locale=en&action=restore&version=%s', $id, $this->latestVersion($id)),
        );

        $response = $this->client->getResponse();
        $this->assertSame(409, $response->getStatusCode(), (string) $response->getContent());

        $this->client->request('GET', \sprintf('/admin/api/webspace-settings/%s?locale=en', $id));

        /** @var array{companyName: string, _locked: bool, activeWorkflowTransitionRequest: mixed} $content */
        $content = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame('Draft Awaiting Review', $content['companyName']);
        $this->assertTrue($content['_locked']);
        $this->assertNotNull($content['activeWorkflowTransitionRequest']);
    }

    private function latestVersion(string $id): int
    {
        $this->client->request(
            'GET',
            \sprintf('/admin/api/webspace-settings/%s/versions?page=1&locale=en&fields=version,changer,id', $id),
        );
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        /** @var array{_embedded: array{webspace_settings_versions: array<int, array{version: int}>}} $content */
        $content = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $version = $content['_embedded']['webspace_settings_versions'][0]['version'] ?? null;
        $this->assertNotEmpty($version, 'Publishing has to leave a version behind for the restore.');

        return $version;
    }

    public function testRequestForReviewCreatesARequestThatTheSubmitActionOpens(): void
    {
        $id = $this->createSettings();

        $this->putRequestForReview($id, 'Requested');
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        /** @var array{workflowPlace: string, _locked: bool, activeWorkflowTransitionRequest: array{id: string, place: string}} $content */
        $content = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame('unpublished', $content['workflowPlace'], 'The click leaves the place as it is.');
        $this->assertFalse($content['_locked'], 'A created request does not lock the content.');
        $this->assertSame('created', $content['activeWorkflowTransitionRequest']['place']);
        $requestId = $content['activeWorkflowTransitionRequest']['id'];

        $request = $this->findRequest($requestId);
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $request->getPlace());
        $this->assertSame([], $request->getData());
        $this->assertSame([], $request->getDecisions());

        $this->submit($requestId, ['message' => 'Please check', 'tags' => ['a', 'b']]);
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        /** @var array{place: string, data: array<string, mixed>} $submitted */
        $submitted = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame('open', $submitted['place']);
        $this->assertEquals(['message' => 'Please check', 'tags' => ['a', 'b']], $submitted['data']);

        $request = $this->findRequest($requestId);
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::OPEN, $request->getPlace());
        // The JSON column does not keep the order of the keys.
        $this->assertEquals(['message' => 'Please check', 'tags' => ['a', 'b']], $request->getData());

        $this->client->request('GET', \sprintf('/admin/api/webspace-settings/%s?%s', $id, \http_build_query(['locale' => 'en'])));

        /** @var array<string, mixed> $draft */
        $draft = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame('Requested', $draft['companyName'] ?? null);
        $this->assertSame('review', $draft['workflowPlace'] ?? null, 'The submit moves the content into review.');
        $this->assertTrue($draft['_locked'] ?? false);
        $this->assertArrayNotHasKey('workflowTransitionRequestData', $draft);
    }

    public function testSubmitIsRefusedForAnotherUser(): void
    {
        $this->createSettingsWithCreatedRequest();
        $requestId = $this->findActiveRequestId();
        $this->createUserWithoutLivePermission();

        self::ensureKernelShutdown();

        $limitedClient = $this->createAuthenticatedClient(
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'PHP_AUTH_USER' => 'limiteduser',
                'PHP_AUTH_PW' => 'test',
            ],
        );

        $limitedClient->request(
            'POST',
            \sprintf('/admin/api/workflow-transition-requests/%s.json?action=submit', $requestId),
            [],
            [],
            [],
            (string) \json_encode(['message' => 'Taken over']),
        );

        $this->assertHttpStatusCode(403, $limitedClient->getResponse());
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $this->findRequest($requestId)->getPlace());
    }

    public function testSubmitIsRefusedWhenTheRequestIsAlreadyOpen(): void
    {
        $this->createSettingsWithCreatedRequest();
        $requestId = $this->findActiveRequestId();

        $this->submit($requestId, ['message' => 'First']);
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->submit($requestId, ['message' => 'Second']);
        $this->assertHttpStatusCode(409, $this->client->getResponse());
        $this->assertSame(['message' => 'First'], $this->findRequest($requestId)->getData());
    }

    public function testASecondRequestForReviewIsRefusedWhileTheRequestIsOpen(): void
    {
        $id = $this->createSettingsInReview();
        $requestId = $this->findActiveRequestId();

        $this->put($id, ['action' => 'request_for_review'], 'Again');

        // The edit lock of the open request refuses the save that comes with the second request.
        $this->assertSame(409, $this->client->getResponse()->getStatusCode());
        $this->assertSame([$requestId], $this->findRequestIds());
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::OPEN, $this->findRequest($requestId)->getPlace());
    }

    public function testACreatedRequestDoesNotLockTheContent(): void
    {
        $id = $this->createSettingsWithCreatedRequest();

        $this->put($id, ['action' => 'draft'], 'Edited While Created');
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        /** @var array{companyName: string, workflowPlace: string, _locked: bool, activeWorkflowTransitionRequest: array{place: string}} $content */
        $content = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame('Edited While Created', $content['companyName']);
        $this->assertSame('unpublished', $content['workflowPlace']);
        $this->assertFalse($content['_locked']);
        $this->assertSame('created', $content['activeWorkflowTransitionRequest']['place']);
    }

    public function testPublishIsAllowedWhileTheRequestIsCreated(): void
    {
        $id = $this->createSettingsWithCreatedRequest();

        $this->trigger($id, 'publish');
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        /** @var array{workflowPlace: string, _locked: bool, activeWorkflowTransitionRequest: mixed} $content */
        $content = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame('published', $content['workflowPlace']);
        $this->assertFalse($content['_locked']);
        $this->assertNull($content['activeWorkflowTransitionRequest']);
        $this->assertSame([], $this->findRequestIds(), 'The request that was never submitted is removed by the publish.');
    }

    /**
     * The settings are not in review, so there is no review to cancel.
     */
    public function testCancelReviewIsNotAvailableWhileTheRequestIsCreated(): void
    {
        $id = $this->createSettingsWithCreatedRequest();
        $requestId = $this->findActiveRequestId();

        $this->trigger($id, 'cancel_review');
        $this->assertSame(500, $this->client->getResponse()->getStatusCode(), 'The transition is unavailable, which no exception map covers.');

        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $this->findRequest($requestId)->getPlace());
    }

    public function testUnpublishStaysAvailableWhileTheRequestIsCreated(): void
    {
        $id = $this->createDraftWithCreatedRequest();
        $requestId = $this->findActiveRequestId();

        $this->trigger($id, 'unpublish');
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        /** @var array{workflowPlace: string} $content */
        $content = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame('unpublished', $content['workflowPlace']);
        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $this->findRequest($requestId)->getPlace());
    }

    public function testRemoveDraftStaysAvailableWhileTheRequestIsCreated(): void
    {
        $id = $this->createDraftWithCreatedRequest();

        $this->trigger($id, 'remove_draft');
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        /** @var array{workflowPlace: string} $content */
        $content = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame('published', $content['workflowPlace']);
    }

    public function testSubmitAfterThePlaceDriftedAnswersWith409AndKeepsTheRequest(): void
    {
        $id = $this->createDraftWithCreatedRequest();
        $requestId = $this->findActiveRequestId();

        $this->trigger($id, 'remove_draft');
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->submit($requestId, ['message' => 'Too late']);
        $this->assertHttpStatusCode(409, $this->client->getResponse());

        $this->assertSame(WorkflowTransitionRequestPlaceEnum::CREATED, $this->findRequest($requestId)->getPlace());
    }

    private function createDraftWithCreatedRequest(): string
    {
        $id = $this->createSettings();
        $this->trigger($id, 'publish');
        $this->assertHttpStatusCode(200, $this->client->getResponse());
        $this->put($id, ['action' => 'draft'], 'Draft Of Published Settings');
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->trigger($id, 'request_for_review_draft');
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        /** @var array{workflowPlace: string} $content */
        $content = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame('draft', $content['workflowPlace']);

        return $id;
    }

    public function testTheTransitionOfARequestForReviewNeedsACreatedRequest(): void
    {
        $id = $this->createSettings();
        $settings = self::getContainer()->get(WebspaceSettingsRepositoryInterface::class)->getOneBy(
            ['webspaceKey' => $id],
            [WebspaceSettingsRepositoryInterface::SELECT_WEBSPACE_SETTINGS_CONTENT => ['dimensionAttributes' => ['locale' => 'en', 'stage' => [DimensionContentInterface::STAGE_DRAFT, DimensionContentInterface::STAGE_LIVE]]]],
        );

        $this->expectException(UnavailableContentTransitionException::class);

        self::getContainer()->get(ContentWorkflowInterface::class)->apply($settings, ['locale' => 'en'], 'request_for_review');
    }

    public function testANewRequestForReviewReplacesTheCreatedRequest(): void
    {
        $id = $this->createSettingsWithCreatedRequest();
        $oldRequestId = $this->findActiveRequestId();

        $this->put($id, ['action' => 'request_for_review'], 'Requested Again');
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        /** @var array{companyName: string, workflowPlace: string, activeWorkflowTransitionRequest: array{id: string, place: string}} $content */
        $content = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame('Requested Again', $content['companyName']);
        $this->assertSame('unpublished', $content['workflowPlace']);
        $this->assertSame('created', $content['activeWorkflowTransitionRequest']['place']);
        $this->assertNotSame($oldRequestId, $content['activeWorkflowTransitionRequest']['id']);

        $this->assertSame([$content['activeWorkflowTransitionRequest']['id']], $this->findRequestIds(), 'The old request leaves no row behind.');
    }

    public function testANewRequestForReviewOfAnotherUserTakesOverTheCreatedRequest(): void
    {
        $id = $this->createSettingsWithCreatedRequest();
        $oldRequestId = $this->findActiveRequestId();
        $this->createUserWithoutLivePermission();

        self::ensureKernelShutdown();

        $otherClient = $this->createAuthenticatedClient(
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'PHP_AUTH_USER' => 'limiteduser',
                'PHP_AUTH_PW' => 'test',
            ],
        );

        $otherClient->request('POST', \sprintf('/admin/api/webspace-settings/%s?locale=en&action=request_for_review', $id));
        $this->assertHttpStatusCode(200, $otherClient->getResponse());

        /** @var array{activeWorkflowTransitionRequest: array{id: string}} $content */
        $content = \json_decode((string) $otherClient->getResponse()->getContent(), true);
        $newRequestId = $content['activeWorkflowTransitionRequest']['id'];
        $this->assertNotSame($oldRequestId, $newRequestId);
        $this->assertSame([$newRequestId], $this->findRequestIds());

        $creatorUsername = self::getEntityManager()->getConnection()->fetchOne(
            \sprintf(
                'SELECT u.username FROM %s r INNER JOIN se_users u ON u.id = r.creator_id WHERE r.id = :id',
                self::getEntityManager()->getClassMetadata(WorkflowTransitionRequest::class)->getTableName(),
            ),
            ['id' => $newRequestId],
        );
        $this->assertSame('limiteduser', $creatorUsername);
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

    private function putRequestForReview(string $id, string $companyName): void
    {
        $this->client->request(
            'PUT',
            \sprintf('/admin/api/webspace-settings/%s?%s', $id, \http_build_query(['action' => 'request_for_review', 'locale' => 'en'])),
            [],
            [],
            [],
            (string) \json_encode([
                'companyName' => $companyName,
            ]),
        );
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

    private function trigger(string $id, string $action): void
    {
        $this->client->request(
            'POST',
            \sprintf('/admin/api/webspace-settings/%s?%s', $id, \http_build_query(['action' => $action, 'locale' => 'en'])),
        );
    }

    /**
     * @param array<string, string> $query
     */
    private function put(string $id, array $query, string $companyName): void
    {
        $this->client->request(
            'PUT',
            \sprintf('/admin/api/webspace-settings/%s?%s', $id, \http_build_query($query + ['locale' => 'en'])),
            [],
            [],
            [],
            (string) \json_encode([
                'companyName' => $companyName,
            ]),
        );
    }

    private function createSettings(): string
    {
        $this->client->request(
            'PUT',
            '/admin/api/webspace-settings/sulu-io?locale=en',
            [],
            [],
            [],
            (string) \json_encode([
                'companyName' => 'Settings In Review',
            ]),
        );
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        return 'sulu-io';
    }

    private function createSettingsWithCreatedRequest(): string
    {
        $id = $this->createSettings();

        $this->client->request(
            'POST',
            \sprintf('/admin/api/webspace-settings/%s?locale=en&action=request_for_review', $id),
        );
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        /** @var array{workflowPlace: string, _locked: bool, activeWorkflowTransitionRequest: array{place: string}|null} $content */
        $content = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame('unpublished', $content['workflowPlace']);
        $this->assertSame('created', $content['activeWorkflowTransitionRequest']['place'] ?? null, 'A workflow must be configured for webspace settings in this kernel.');
        $this->assertFalse($content['_locked'], 'A created request does not lock the content.');

        return $id;
    }

    private function createSettingsInReview(): string
    {
        $id = $this->createSettingsWithCreatedRequest();

        $this->submit($this->findActiveRequestId(), ['message' => 'Please check']);
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->client->request('GET', \sprintf('/admin/api/webspace-settings/%s?locale=en', $id));

        /** @var array{_locked: bool} $content */
        $content = \json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertTrue($content['_locked'], 'An open request locks the content.');

        return $id;
    }

    private function createUserWithoutLivePermission(): void
    {
        $entityManager = self::getEntityManager();

        $role = new Role();
        $role->setName('Reviewer Without Live');
        $role->setSystem('Sulu');
        $entityManager->persist($role);

        $permission = new Permission();
        $permission->setRole($role);
        $permission->setPermissions(253); // everything except `live`
        $permission->setContext(WebspaceSettingsAdmin::getSecurityContext('sulu-io'));
        $entityManager->persist($permission);

        $contact = new Contact();
        $contact->setFirstName('Limited');
        $contact->setLastName('User');
        $entityManager->persist($contact);

        $user = new User();
        $user->setUsername('limiteduser');
        $user->setSalt('');
        $user->setLocale('en');
        $user->setEmail('limiteduser@test.com');
        $user->setContact($contact);

        $passwordHasherFactory = self::getContainer()->get('security.password_hasher_factory');
        $user->setPassword($passwordHasherFactory->getPasswordHasher($user)->hash('test'));
        $entityManager->persist($user);

        $userRole = new UserRole();
        $userRole->setRole($role);
        $userRole->setUser($user);
        $userRole->setLocale((string) \json_encode(['en']));
        $user->addUserRole($userRole);
        $entityManager->persist($userRole);

        $entityManager->flush();
    }
}
