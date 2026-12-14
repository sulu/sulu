<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\SecurityBundle;

use Sulu\Bundle\PersistenceBundle\PersistenceBundleTrait;
use Sulu\Bundle\SecurityBundle\DependencyInjection\Compiler\TwoFactorCompilerPass;
use Sulu\Component\Security\Authentication\RoleInterface;
use Sulu\Component\Security\Authentication\RoleSettingInterface;
use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Component\Security\Authorization\AccessControl\AccessControlInterface;
use Sulu\Component\Security\Authorization\AccessControl\AccessControlProviderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

final class SuluSecurityBundle extends Bundle
{
    use PersistenceBundleTrait;

    /**
     * Name of the security firewall which protects the admin.
     *
     * @internal
     */
    public const ADMIN_FIREWALL_NAME = 'admin';

    /**
     * @internal this method is not part of the public API and should only be called by the Symfony framework classes
     */
    public function build(ContainerBuilder $container): void
    {
        $this->buildPersistence(
            [
                UserInterface::class => 'sulu.model.user.class',
                RoleInterface::class => 'sulu.model.role.class',
                RoleSettingInterface::class => 'sulu.model.role_setting.class',
                AccessControlInterface::class => 'sulu.model.access_control.class',
            ],
            $container
        );

        $container->addCompilerPass(new TwoFactorCompilerPass());

        $container->registerForAutoconfiguration(AccessControlProviderInterface::class)
            ->addTag('sulu.access_control');

        parent::build($container);
    }
}
