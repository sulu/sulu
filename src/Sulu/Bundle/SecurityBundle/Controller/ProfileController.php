<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\SecurityBundle\Controller;

use Doctrine\Persistence\ObjectManager;
use FOS\RestBundle\Context\Context;
use FOS\RestBundle\View\View;
use FOS\RestBundle\View\ViewHandlerInterface;
use HandcraftedInTheAlps\RestRoutingBundle\Routing\ClassResourceInterface;
use Sulu\Bundle\AdminBundle\UserManager\UserManagerInterface;
use Sulu\Bundle\SecurityBundle\Entity\TwoFactor\TwoFactorInterface;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Bundle\SecurityBundle\Entity\UserSetting;
use Sulu\Bundle\SecurityBundle\Entity\UserTwoFactor;
use Sulu\Bundle\SecurityBundle\TwoFactor\TwoFactorForceChecker;
use Sulu\Component\Rest\Exception\MissingArgumentException;
use Sulu\Component\Rest\Exception\RestException;
use Sulu\Component\Security\Authentication\UserSettingRepositoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * This controller handles everything a user is allowed to change on its own.
 */
class ProfileController implements ClassResourceInterface
{
    protected static $entityNameUserSetting = UserSetting::class;

    public function __construct(
        private TokenStorageInterface $tokenStorage,
        private ObjectManager $objectManager,
        private ViewHandlerInterface $viewHandler,
        private UserSettingRepositoryInterface $userSettingRepository,
        private UserManagerInterface $userManager,
        private string $userClass,
        private string $contactClass,
        private ?TwoFactorForceChecker $twoFactorForceChecker = null,
    ) {
    }

    /**
     * Gets the profile information of a user.
     *
     * @return Response
     */
    public function getAction()
    {
        /** @var User $user */
        $user = $this->tokenStorage->getToken()->getUser();
        $view = View::create($user);

        $context = new Context();
        $context->setGroups(['profile']);
        $context->setSerializeNull(false); // required for sub entity as twoFactor/method can else not be written

        $view->setContext($context);

        return $this->viewHandler->handle($view);
    }

    /**
     * Sets the given profile information of a user.
     *
     * @return Response
     *
     * @throws \Exception
     */
    public function putAction(Request $request)
    {
        $this->checkArguments($request);
        /** @var User $user */
        $user = $this->tokenStorage->getToken()->getUser();

        /** @var array{method?: string|null} $twoFactorData */
        $twoFactorData = $request->request->all('twoFactor');
        $twoFactorMethod = $twoFactorData['method'] ?? null;

        // the request may change the email the force pattern matches against and may drop the
        // two factor method, so both are validated against the state before saving: otherwise a
        // forced user could disable the second factor, or leave the enforced pattern to do so in
        // a later request, before anything was persisted
        if ($this->twoFactorForceChecker?->isForced($user)) {
            if (!$this->twoFactorForceChecker->isForcedForEmail((string) $request->request->get('email'))) {
                throw new AccessDeniedHttpException('Two factor authentication is forced for this user and the email can not be changed to leave the pattern it is enforced for.');
            }

            if (!$twoFactorMethod) {
                throw new AccessDeniedHttpException('Two factor authentication is forced for this user and can not be disabled.');
            }
        }

        $this->userManager->save($this->getData($request), $request->get('locale'), $user->getId(), true);

        $user->setFirstName($request->request->get('firstName'));
        $user->setLastName($request->request->get('lastName'));

        if ($user instanceof TwoFactorInterface) {
            if ($twoFactorMethod) {
                $twoFactor = $user->getTwoFactor();
                if (!$twoFactor) {
                    $twoFactor = new UserTwoFactor($user);
                }

                $confirmedSecretOption = ProfileTwoFactorController::SECRET_OPTIONS[$twoFactorMethod]['secret'] ?? null;
                if ($confirmedSecretOption && !isset($twoFactor->getOptions()[$confirmedSecretOption])) {
                    // the authenticator app based methods must not be activated before a secret was
                    // set up and confirmed via the ProfileTwoFactorController, because the user
                    // would be locked out otherwise
                    throw new BadRequestHttpException(\sprintf(
                        'The two factor method "%s" requires a confirmed setup via the "/profile/two-factor/setup" and "/profile/two-factor/confirm" endpoints.',
                        $twoFactorMethod,
                    ));
                }

                $twoFactor->setMethod($twoFactorMethod);

                // the secrets of the other methods are cleared, so switching back to a
                // previously confirmed method requires a fresh guided setup
                $options = $twoFactor->getOptions() ?? [];
                foreach (ProfileTwoFactorController::SECRET_OPTIONS as $method => $secretOptions) {
                    if ($method === $twoFactorMethod) {
                        continue;
                    }

                    unset($options[$secretOptions['secret']], $options[$secretOptions['pendingSecret']]);
                }
                $twoFactor->setOptions($options);

                $user->setTwoFactor($twoFactor);
            } else {
                $twoFactor = $user->getTwoFactor();
                if ($twoFactor) {
                    $user->setTwoFactor(null);
                    $this->objectManager->remove($twoFactor);
                }
            }
        }

        $this->objectManager->flush();

        $view = View::create($user);

        $context = new Context();
        $context->setGroups(['profile']);

        $view->setContext($context);

        return $this->viewHandler->handle($view);
    }

    /**
     * Takes a key, value pair and stores it as settings for the user.
     *
     * @return Response
     */
    public function patchSettingsAction(Request $request)
    {
        $settings = $request->request->all();

        try {
            /** @var User $user */
            $user = $this->tokenStorage->getToken()->getUser();

            foreach ($settings as $settingKey => $settingValue) {
                // get setting
                // TODO: move this logic into own service (UserSettingManager?)
                $setting = $this->userSettingRepository->findOneBy(['user' => $user, 'key' => $settingKey]);

                // or create new one
                if (!$setting) {
                    $setting = new UserSetting();
                    $setting->setKey($settingKey);
                    $setting->setUser($user);
                    $this->objectManager->persist($setting);
                }

                // persist setting
                $setting->setValue(\json_encode($settingValue, flags: \JSON_THROW_ON_ERROR));
            }
            $this->objectManager->flush();

            //create view
            $view = View::create($settings, 200);
        } catch (RestException $exc) {
            $view = View::create($exc->toArray(), 400);
        }

        return $this->viewHandler->handle($view);
    }

    /**
     * Deletes a user setting by a given key.
     *
     * @return Response
     */
    public function deleteSettingsAction(Request $request)
    {
        $key = $request->get('key');

        try {
            if (!$key) {
                throw new MissingArgumentException(static::$entityNameUserSetting, 'key');
            }

            /** @var User $user */
            $user = $this->tokenStorage->getToken()->getUser();

            // get setting
            // TODO: move this logic into own service (UserSettingManager?)
            $setting = $this->userSettingRepository->findOneBy(['user' => $user, 'key' => $key]);

            if ($setting) {
                $this->objectManager->remove($setting);
                $this->objectManager->flush();
                $view = View::create(null, 204);
            } else {
                $view = View::create(null, 400);
            }
        } catch (RestException $exc) {
            $view = View::create($exc->toArray(), 400);
        }

        return $this->viewHandler->handle($view);
    }

    /**
     * Checks the arguments of the given request.
     *
     * @throws MissingArgumentException
     */
    private function checkArguments(Request $request): void
    {
        if (null === $request->get('firstName')) {
            throw new MissingArgumentException($this->contactClass, 'firstName');
        }
        if (null === $request->get('lastName')) {
            throw new MissingArgumentException($this->contactClass, 'lastName');
        }
        if (null === $request->get('username')) {
            throw new MissingArgumentException($this->userClass, 'username');
        }
        if (null === $request->get('email')) {
            throw new MissingArgumentException($this->userClass, 'email');
        }
        if (null === $request->get('locale')) {
            throw new MissingArgumentException($this->userClass, 'locale');
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(Request $request): array
    {
        $data = [];

        foreach ($request->request->all() as $key => $value) {
            if (\in_array($key, ['firstName', 'lastName', 'username', 'email', 'password', 'locale'], true)) {
                $data[$key] = $value;
            }
        }

        return $data;
    }
}
