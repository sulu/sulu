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

namespace Sulu\Bundle\AdminBundle\Tests\Functional\Controller;

use Sulu\Bundle\TestBundle\Testing\SuluTestCase;

class WebsiteEditButtonControllerTest extends SuluTestCase
{
    public function testReturnsPrivatelyCachedScript(): void
    {
        $client = $this->createAuthenticatedClient();
        $client->request('GET', '/admin/website-edit-button');

        $response = $client->getResponse();
        $this->assertHttpStatusCode(200, $response);
        $this->assertSame('text/javascript; charset=UTF-8', $response->headers->get('Content-Type'));
        $this->assertSame('max-age=300, private', $response->headers->get('Cache-Control'));
        $this->assertNotNull($response->getExpires());
        $this->assertEqualsWithDelta(\time() + 300, $response->getExpires()->getTimestamp(), 5);

        $script = (string) $response->getContent();
        $this->assertStringContainsString('<span part="label">Open\u0020in\u0020admin</span>', $script);
        $this->assertStringContainsString(
            'var ENDPOINT = "http:\/\/localhost\/admin\/resource-view-url-redirect";',
            $script,
        );
    }

    public function testRejectsAnonymousRequest(): void
    {
        $client = $this->createClient();
        $client->request('GET', '/admin/website-edit-button');

        $this->assertHttpStatusCode(401, $client->getResponse());
    }
}
