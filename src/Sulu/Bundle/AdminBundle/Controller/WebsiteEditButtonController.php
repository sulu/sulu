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

namespace Sulu\Bundle\AdminBundle\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Twig\Environment;

/**
 * Returns the script that shows the edit button on the website, in the language of the admin user.
 *
 * @internal No BC promises are given for this class. It may be changed or removed at any time.
 */
final class WebsiteEditButtonController
{
    private const MAX_AGE = 300;

    public function __construct(private readonly Environment $twig)
    {
    }

    public function scriptAction(): Response
    {
        $response = new Response(
            $this->twig->render('@SuluAdmin/WebsiteEditButton/website_edit_button.js.twig'),
            Response::HTTP_OK,
            ['Content-Type' => 'text/javascript; charset=UTF-8'],
        );
        $response->setPrivate();
        $response->setMaxAge(self::MAX_AGE);
        // Apache mod_expires adds a year long max age to a response without this header.
        $response->setExpires(new \DateTimeImmutable(\sprintf('+%d seconds', self::MAX_AGE)));
        // Without this header Symfony resets the max age, because the firewall uses the session.
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');

        return $response;
    }
}
