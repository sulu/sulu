<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\PreviewBundle\Tests\Functional\UserInterface\Controller;

use Sulu\Bundle\ContactBundle\Entity\Contact;
use Sulu\Bundle\PageBundle\Document\BasePageDocument;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

class PreviewControllerTest extends SuluTestCase
{
    private KernelBrowser $client;

    private string $query;

    private string $editorsToken;

    private string $expectedEditorsToken;

    public function setUp(): void
    {
        $this->client = static::createAuthenticatedClient();

        static::initPhpcr();
        static::purgeDatabase();

        /** @var BasePageDocument $homePage */
        $homePage = static::getContainer()->get('sulu_document_manager.document_manager')->find('/cmf/sulu_io/contents', 'en');
        $options = ['locale' => 'en', 'webspaceKey' => 'sulu_io'];
        $this->query = \http_build_query(['provider' => 'pages', 'id' => $homePage->getUuid()] + $options);

        $editorId = $this->createEditor()->getId();
        $this->editorsToken = static::getContainer()->get('sulu_preview.preview')
            ->start('pages', (string) $homePage->getUuid(), $editorId, [], $options);

        /** @var string $secret */
        $secret = static::getContainer()->getParameter('kernel.secret');
        $this->expectedEditorsToken = \hash_hmac('sha256', \sprintf('pages.%s.%s', $homePage->getUuid(), $editorId), $secret);
    }

    public function testStartSignsTheToken(): void
    {
        static::assertSame($this->expectedEditorsToken, $this->editorsToken);
    }

    public function testRenderOtherUsersSession(): void
    {
        $this->client->request('GET', '/admin/preview/render?' . $this->query . '&token=' . $this->editorsToken);

        static::assertHttpStatusCode(403, $this->client->getResponse());
    }

    public function testUpdateOtherUsersSession(): void
    {
        $this->client->jsonRequest('POST', '/admin/preview/update?' . $this->query . '&token=' . $this->editorsToken, ['data' => ['title' => 'Changed']]);

        static::assertHttpStatusCode(403, $this->client->getResponse());
    }

    public function testStopOtherUsersSession(): void
    {
        $this->client->request('GET', '/admin/preview/stop?token=' . $this->editorsToken);

        static::assertHttpStatusCode(403, $this->client->getResponse());
    }

    private function createEditor(): User
    {
        $contact = new Contact();
        $contact->setFirstName('Eddie');
        $contact->setLastName('Editor');
        $this->getEntityManager()->persist($contact);

        $user = new User();
        $user->setUsername('editor');
        $user->setPassword('editor');
        $user->setSalt('');
        $user->setLocale('en');
        $user->setContact($contact);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();

        return $user;
    }
}
