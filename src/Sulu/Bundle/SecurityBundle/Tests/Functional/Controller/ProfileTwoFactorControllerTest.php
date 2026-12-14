<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\SecurityBundle\Tests\Functional\Controller;

use OTPHP\TOTP;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Bundle\SecurityBundle\Entity\UserTwoFactor;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

class ProfileTwoFactorControllerTest extends SuluTestCase
{
    /**
     * @var KernelBrowser
     */
    private $client;

    public function setUp(): void
    {
        $this->client = $this->createAuthenticatedClient();
        $this->purgeDatabase();
    }

    /**
     * Generates a TOTP code, waiting out a period boundary if necessary, so the code does
     * not expire between generating it here and verifying it in the request below.
     *
     * @param non-empty-string $secret
     */
    private function generateCode(string $secret): string
    {
        $totp = TOTP::create($secret);
        $period = $totp->getPeriod();

        while (($period - (\time() % $period)) < 5) {
            \usleep(200000);
        }

        return $totp->now();
    }

    public function testTotpSetup(): void
    {
        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/setup', ['method' => 'totp']);

        $this->assertHttpStatusCode(200, $this->client->getResponse());
        /** @var array{secret: non-empty-string, qrContent: string} $response */
        $response = \json_decode((string) $this->client->getResponse()->getContent(), true);

        $this->assertNotEmpty($response['secret']);
        $this->assertStringStartsWith('otpauth://totp/', $response['qrContent']);
        $this->assertStringContainsString($response['secret'], $response['qrContent']);

        // the method must not be activated before the code was confirmed
        $user = $this->refreshTestUser();
        $this->assertNotNull($user->getTwoFactor());
        $this->assertNull($user->getTwoFactor()->getMethod());
        $this->assertSame($response['secret'], $user->getTwoFactor()->getOptions()['pendingTotpSecret'] ?? null);
        $this->assertArrayNotHasKey('totpSecret', $user->getTwoFactor()->getOptions());
    }

    public function testTotpConfirm(): void
    {
        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/setup', ['method' => 'totp']);
        $this->assertHttpStatusCode(200, $this->client->getResponse());
        /** @var array{secret: non-empty-string} $setupResponse */
        $setupResponse = \json_decode((string) $this->client->getResponse()->getContent(), true);

        $code = $this->generateCode($setupResponse['secret']);

        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/confirm', ['method' => 'totp', 'code' => $code]);

        $this->assertHttpStatusCode(204, $this->client->getResponse());

        $user = $this->refreshTestUser();
        $this->assertNotNull($user->getTwoFactor());
        $this->assertSame('totp', $user->getTwoFactor()->getMethod());
        $this->assertSame($setupResponse['secret'], $user->getTwoFactor()->getOptions()['totpSecret'] ?? null);
        $this->assertArrayNotHasKey('pendingTotpSecret', $user->getTwoFactor()->getOptions());
    }

    public function testTotpConfirmInvalidCode(): void
    {
        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/setup', ['method' => 'totp']);
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/confirm', ['method' => 'totp', 'code' => 'invalid']);

        $this->assertHttpStatusCode(400, $this->client->getResponse());

        $user = $this->refreshTestUser();
        $this->assertNotNull($user->getTwoFactor());
        $this->assertNull($user->getTwoFactor()->getMethod());
    }

    public function testTotpConfirmWithoutSetup(): void
    {
        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/confirm', ['method' => 'totp', 'code' => '123456']);

        $this->assertHttpStatusCode(400, $this->client->getResponse());
    }

    public function testGoogleSetup(): void
    {
        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/setup', ['method' => 'google']);

        $this->assertHttpStatusCode(200, $this->client->getResponse());
        /** @var array{secret: non-empty-string, qrContent: string} $response */
        $response = \json_decode((string) $this->client->getResponse()->getContent(), true);

        $this->assertNotEmpty($response['secret']);
        $this->assertStringStartsWith('otpauth://totp/', $response['qrContent']);
        $this->assertStringContainsString($response['secret'], $response['qrContent']);

        // the method must not be activated before the code was confirmed
        $user = $this->refreshTestUser();
        $this->assertNotNull($user->getTwoFactor());
        $this->assertNull($user->getTwoFactor()->getMethod());
        $this->assertSame(
            $response['secret'],
            $user->getTwoFactor()->getOptions()['pendingGoogleAuthenticatorSecret'] ?? null,
        );
        $this->assertArrayNotHasKey('googleAuthenticatorSecret', $user->getTwoFactor()->getOptions());
    }

    public function testGoogleConfirm(): void
    {
        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/setup', ['method' => 'google']);
        $this->assertHttpStatusCode(200, $this->client->getResponse());
        /** @var array{secret: non-empty-string} $setupResponse */
        $setupResponse = \json_decode((string) $this->client->getResponse()->getContent(), true);

        $code = $this->generateCode($setupResponse['secret']);

        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/confirm', ['method' => 'google', 'code' => $code]);

        $this->assertHttpStatusCode(204, $this->client->getResponse());

        $user = $this->refreshTestUser();
        $this->assertNotNull($user->getTwoFactor());
        $this->assertSame('google', $user->getTwoFactor()->getMethod());
        $this->assertSame(
            $setupResponse['secret'],
            $user->getTwoFactor()->getOptions()['googleAuthenticatorSecret'] ?? null,
        );
        $this->assertArrayNotHasKey('pendingGoogleAuthenticatorSecret', $user->getTwoFactor()->getOptions());
    }

    public function testGoogleConfirmInvalidCode(): void
    {
        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/setup', ['method' => 'google']);
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/confirm', ['method' => 'google', 'code' => 'invalid']);

        $this->assertHttpStatusCode(400, $this->client->getResponse());

        $user = $this->refreshTestUser();
        $this->assertNotNull($user->getTwoFactor());
        $this->assertNull($user->getTwoFactor()->getMethod());
    }

    public function testConfirmClearsAbandonedPendingSecretOfOtherMethod(): void
    {
        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/setup', ['method' => 'totp']);
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/setup', ['method' => 'google']);
        $this->assertHttpStatusCode(200, $this->client->getResponse());
        /** @var array{secret: non-empty-string} $setupResponse */
        $setupResponse = \json_decode((string) $this->client->getResponse()->getContent(), true);

        $code = $this->generateCode($setupResponse['secret']);
        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/confirm', ['method' => 'google', 'code' => $code]);
        $this->assertHttpStatusCode(204, $this->client->getResponse());

        $user = $this->refreshTestUser();
        $this->assertNotNull($user->getTwoFactor());
        $this->assertSame('google', $user->getTwoFactor()->getMethod());
        $this->assertArrayNotHasKey('pendingTotpSecret', $user->getTwoFactor()->getOptions() ?? []);
        $this->assertArrayNotHasKey('totpSecret', $user->getTwoFactor()->getOptions() ?? []);

        // the abandoned totp setup must not be confirmable anymore
        $client = $this->createLoggedInClient($user);
        $client->jsonRequest('POST', '/admin/api/profile/two-factor/confirm', ['method' => 'totp', 'code' => '123456']);
        $this->assertHttpStatusCode(400, $client->getResponse());
    }

    public function testSetupInvalidMethod(): void
    {
        // trusting a device only skips the second factor of a later login, activating it as the
        // method would leave the user without any second factor at all
        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/setup', ['method' => 'trusted_devices']);

        $this->assertHttpStatusCode(404, $this->client->getResponse());
    }

    public function testSetupUnknownMethod(): void
    {
        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/setup', ['method' => 'carrier-pigeon']);

        $this->assertHttpStatusCode(404, $this->client->getResponse());
    }

    public function testSetupReplacesStaleMethodWithoutSecret(): void
    {
        /** @var User $user */
        $user = static::getTestUser();
        $twoFactor = new UserTwoFactor($user);
        // a method without its confirmed secret does not authenticate anybody, so a fresh setup
        // for the very same method has to stay possible
        $twoFactor->setMethod('totp');
        $twoFactor->setOptions([]);
        $user->setTwoFactor($twoFactor);

        $entityManager = $this->getEntityManager();
        $entityManager->persist($twoFactor);
        $entityManager->flush();

        $client = $this->createLoggedInClient($user);
        $client->jsonRequest('POST', '/admin/api/profile/two-factor/setup', ['method' => 'totp']);

        $this->assertHttpStatusCode(200, $client->getResponse());
    }

    public function testSetupConfirmedMethodAgain(): void
    {
        $user = $this->activateTwoFactor();
        $client = $this->createLoggedInClient($user);

        $client->jsonRequest('POST', '/admin/api/profile/two-factor/setup', ['method' => 'totp']);

        $this->assertHttpStatusCode(400, $client->getResponse());
        /** @var array{error: string} $response */
        $response = \json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertSame('method_already_enabled', $response['error']);
    }

    public function testEmailSetup(): void
    {
        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/setup', ['method' => 'email']);

        $this->assertHttpStatusCode(204, $this->client->getResponse());

        // the method must not be activated before the code was confirmed
        $user = $this->refreshTestUser();
        $this->assertNotNull($user->getTwoFactor());
        $this->assertNull($user->getTwoFactor()->getMethod());
        $this->assertNotEmpty($user->getTwoFactor()->getOptions()['authCode'] ?? null);
    }

    public function testEmailConfirm(): void
    {
        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/setup', ['method' => 'email']);
        $this->assertHttpStatusCode(204, $this->client->getResponse());

        $user = $this->refreshTestUser();
        $code = $user->getTwoFactor()?->getOptions()['authCode'] ?? null;

        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/confirm', ['method' => 'email', 'code' => $code]);

        $this->assertHttpStatusCode(204, $this->client->getResponse());

        $user = $this->refreshTestUser();
        $this->assertSame('email', $user->getTwoFactor()?->getMethod());
    }

    public function testEmailConfirmInvalidCode(): void
    {
        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/setup', ['method' => 'email']);
        $this->assertHttpStatusCode(204, $this->client->getResponse());

        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/confirm', ['method' => 'email', 'code' => 'invalid']);

        $this->assertHttpStatusCode(400, $this->client->getResponse());

        $user = $this->refreshTestUser();
        $this->assertNull($user->getTwoFactor()?->getMethod());
    }

    public function testEmailConfirmWithoutSetup(): void
    {
        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/confirm', ['method' => 'email', 'code' => '123456']);

        $this->assertHttpStatusCode(400, $this->client->getResponse());
    }

    public function testEmailSetupAlreadyEnabled(): void
    {
        /** @var User $user */
        $user = static::getTestUser();
        $twoFactor = new UserTwoFactor($user);
        $twoFactor->setMethod('email');
        $user->setTwoFactor($twoFactor);

        $entityManager = $this->getEntityManager();
        $entityManager->persist($twoFactor);
        $entityManager->flush();

        $client = $this->createLoggedInClient($user);
        $client->jsonRequest('POST', '/admin/api/profile/two-factor/setup', ['method' => 'email']);

        $this->assertHttpStatusCode(400, $client->getResponse());
        /** @var array{error: string} $response */
        $response = \json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertSame('method_already_enabled', $response['error']);
    }

    public function testEmailConfirmClearsAbandonedAuthenticatorSecret(): void
    {
        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/setup', ['method' => 'totp']);
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/setup', ['method' => 'email']);
        $this->assertHttpStatusCode(204, $this->client->getResponse());

        $user = $this->refreshTestUser();
        $code = $user->getTwoFactor()?->getOptions()['authCode'] ?? null;

        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/confirm', ['method' => 'email', 'code' => $code]);
        $this->assertHttpStatusCode(204, $this->client->getResponse());

        $user = $this->refreshTestUser();
        $options = $user->getTwoFactor()?->getOptions() ?? [];

        $this->assertArrayNotHasKey('totpSecret', $options);
        $this->assertArrayNotHasKey('pendingTotpSecret', $options);
    }

    public function testBackupCodes(): void
    {
        $user = $this->activateTwoFactor();
        $client = $this->createLoggedInClient($user);

        $client->jsonRequest('POST', '/admin/api/profile/two-factor/backup-codes');

        $this->assertHttpStatusCode(200, $client->getResponse());
        /** @var array{backupCodes: string[]} $response */
        $response = \json_decode((string) $client->getResponse()->getContent(), true);

        $this->assertCount(10, $response['backupCodes']);
        $this->assertNotContains('11111111', $response['backupCodes']);

        $user = $this->refreshTestUser();
        $this->assertNotNull($user->getTwoFactor());

        $this->assertFalse($user->isBackupCode('11111111'));
        $this->assertTrue($user->isBackupCode($response['backupCodes'][0]));

        $client->jsonRequest('GET', '/admin/api/profile');

        $this->assertHttpStatusCode(200, $client->getResponse());
        /** @var array{twoFactor: array{hasBackupCodes: bool}} $profileResponse */
        $profileResponse = \json_decode((string) $client->getResponse()->getContent(), true);

        $this->assertTrue($profileResponse['twoFactor']['hasBackupCodes']);
    }

    public function testBackupCodesWithEmailMethod(): void
    {
        /** @var User $user */
        $user = static::getTestUser();
        $twoFactor = new UserTwoFactor($user);
        $twoFactor->setMethod('email');
        $user->setTwoFactor($twoFactor);

        $entityManager = $this->getEntityManager();
        $entityManager->persist($twoFactor);
        $entityManager->flush();

        $client = $this->createLoggedInClient($user);

        $client->jsonRequest('POST', '/admin/api/profile/two-factor/backup-codes');

        $this->assertHttpStatusCode(200, $client->getResponse());
        /** @var array{backupCodes: string[]} $response */
        $response = \json_decode((string) $client->getResponse()->getContent(), true);

        $this->assertCount(10, $response['backupCodes']);
    }

    public function testBackupCodesWithoutTwoFactor(): void
    {
        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/backup-codes');

        $this->assertHttpStatusCode(400, $this->client->getResponse());
    }

    public function testDelete(): void
    {
        $user = $this->activateTwoFactor();
        $client = $this->createLoggedInClient($user);

        $client->jsonRequest('DELETE', '/admin/api/profile/two-factor');

        $this->assertHttpStatusCode(204, $client->getResponse());

        $user = $this->refreshTestUser();
        $this->assertNull($user->getTwoFactor());
    }

    public function testPutProfileTotpMethodWithoutSetup(): void
    {
        $this->client->jsonRequest('PUT', '/admin/api/profile', [
            'firstName' => 'Max',
            'lastName' => 'Mustermann',
            'username' => 'test',
            'email' => 'test@example.localhost',
            'locale' => 'en',
            'twoFactor' => ['method' => 'totp'],
        ]);

        $this->assertHttpStatusCode(400, $this->client->getResponse());

        $user = $this->refreshTestUser();
        $this->assertNull($user->getTwoFactor()?->getMethod());
    }

    public function testPutProfileTotpMethodAfterUnconfirmedSetup(): void
    {
        $this->client->jsonRequest('POST', '/admin/api/profile/two-factor/setup', ['method' => 'totp']);
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->client->jsonRequest('PUT', '/admin/api/profile', [
            'firstName' => 'Max',
            'lastName' => 'Mustermann',
            'username' => 'test',
            'email' => 'test@example.localhost',
            'locale' => 'en',
            'twoFactor' => ['method' => 'totp'],
        ]);

        // a pending secret that was never confirmed must not activate the method
        $this->assertHttpStatusCode(400, $this->client->getResponse());

        $user = $this->refreshTestUser();
        $this->assertNull($user->getTwoFactor()?->getMethod());
    }

    public function testPutProfileTotpMethodAfterConfirmedSetup(): void
    {
        $user = $this->activateTwoFactor();
        $client = $this->createLoggedInClient($user);

        $client->jsonRequest('PUT', '/admin/api/profile', [
            'firstName' => 'Max',
            'lastName' => 'Mustermann',
            'username' => 'test',
            'email' => 'test@example.localhost',
            'locale' => 'en',
            'twoFactor' => ['method' => 'totp'],
        ]);

        $this->assertHttpStatusCode(200, $client->getResponse());

        $user = $this->refreshTestUser();
        $this->assertSame('totp', $user->getTwoFactor()?->getMethod());
    }

    public function testPutProfileGoogleMethodWithoutSetup(): void
    {
        $this->client->jsonRequest('PUT', '/admin/api/profile', [
            'firstName' => 'Max',
            'lastName' => 'Mustermann',
            'username' => 'test',
            'email' => 'test@example.localhost',
            'locale' => 'en',
            'twoFactor' => ['method' => 'google'],
        ]);

        $this->assertHttpStatusCode(400, $this->client->getResponse());

        $user = $this->refreshTestUser();
        $this->assertNull($user->getTwoFactor()?->getMethod());
    }

    public function testPutProfileMethodSwitchClearsSecretOfPreviousMethod(): void
    {
        $user = $this->activateTwoFactor();
        $client = $this->createLoggedInClient($user);

        $client->jsonRequest('PUT', '/admin/api/profile', [
            'firstName' => 'Max',
            'lastName' => 'Mustermann',
            'username' => 'test',
            'email' => 'test@example.localhost',
            'locale' => 'en',
            'twoFactor' => ['method' => 'email'],
        ]);

        $this->assertHttpStatusCode(200, $client->getResponse());

        $user = $this->refreshTestUser();
        $this->assertSame('email', $user->getTwoFactor()?->getMethod());
        $this->assertArrayNotHasKey('totpSecret', $user->getTwoFactor()->getOptions() ?? []);

        // switching back requires a fresh guided setup because the old secret was cleared
        $client->jsonRequest('PUT', '/admin/api/profile', [
            'firstName' => 'Max',
            'lastName' => 'Mustermann',
            'username' => 'test',
            'email' => 'test@example.localhost',
            'locale' => 'en',
            'twoFactor' => ['method' => 'totp'],
        ]);

        $this->assertHttpStatusCode(400, $client->getResponse());
    }

    private function activateTwoFactor(): User
    {
        /** @var User $user */
        $user = static::getTestUser();
        $twoFactor = new UserTwoFactor($user);
        $twoFactor->setMethod('totp');
        $twoFactor->setOptions(['totpSecret' => 'SECRET', 'backupCodes' => ['11111111']]);
        $user->setTwoFactor($twoFactor);

        $entityManager = $this->getEntityManager();
        $entityManager->persist($twoFactor);
        $entityManager->flush();

        return $user;
    }

    /**
     * Creates a client with a session based token, because the http basic authentication of the
     * test firewall would require the second factor for a user with active two factor method.
     */
    private function createLoggedInClient(User $user): KernelBrowser
    {
        static::ensureKernelShutdown();
        $client = static::createClient();
        $client->loginUser($user, 'admin');

        return $client;
    }

    private function refreshTestUser(): User
    {
        $entityManager = $this->getEntityManager();
        $entityManager->clear();

        /** @var User $user */
        $user = $entityManager->getRepository(User::class)->findOneBy(['username' => 'test']);

        return $user;
    }
}
