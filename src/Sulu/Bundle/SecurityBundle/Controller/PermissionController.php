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

use FOS\RestBundle\View\View;
use FOS\RestBundle\View\ViewHandlerInterface;
use Sulu\Component\Rest\Exception\MissingParameterException;
use Sulu\Component\Rest\Exception\RestException;
use Sulu\Component\Security\Authentication\RoleRepositoryInterface;
use Sulu\Component\Security\Authorization\AccessControl\AccessControlManagerInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * This controller handles all object based securities.
 */
class PermissionController
{
    public function __construct(
        private readonly AccessControlManagerInterface $accessControlManager,
        private readonly SecurityCheckerInterface $securityChecker,
        private readonly RoleRepositoryInterface $roleRepository,
        private readonly ViewHandlerInterface $viewHandler,
        private readonly array $resources,
    ) {
    }

    public function cgetAction(Request $request)
    {
        try {
            $identifier = $request->query->get('id') ?: throw new MissingParameterException(static::class, 'id');
            $resourceKey = $request->query->getString('resourceKey') ?: throw new MissingParameterException(static::class, 'resourceKey');

            if (!$this->resources[$resourceKey]) {
                throw new RestException('The resourceKey "' . $resourceKey . '" does not exist!');
            }

            $permissions = $this->accessControlManager->getPermissions(
                $this->resources[$resourceKey]['security_class'],
                $identifier
            );

            return $this->viewHandler->handle(View::create(
                [
                    'permissions' => $permissions,
                ]
            ));
        } catch (RestException $exc) {
            return $this->viewHandler->handle(View::create($exc->toArray(), 400));
        }
    }

    public function cputAction(Request $request)
    {
        try {
            $resourceKey = $request->query->getString('resourceKey') ?: throw new MissingParameterException(static::class, 'resourceKey');
            $identifier = $request->query->getString('id') ?: throw new MissingParameterException(static::class, 'id');
            $permissions = $request->getPayload()->all('permissions');
            $webspace = $request->query->getString('webspace');
            $inherit = $request->query->getBoolean('inherit', false);

            $rawSecurityContext = $this->resources[$resourceKey]['security_context'] ?? null;
            $securityContext = $rawSecurityContext ? \str_replace('#webspace#', $webspace, $rawSecurityContext) : null;

            if (!$this->resources[$resourceKey]) {
                throw new RestException('The resourceKey "' . $resourceKey . '" does not exist!');
            }

            if ($securityContext) {
                $this->securityChecker->checkPermission($securityContext, PermissionTypes::SECURITY);
            }

            // transfer all permission strings to booleans
            foreach ($permissions as &$permission) {
                \array_walk($permission, function(&$permissionLine): void {
                    $permissionLine = 'true' === $permissionLine || true === $permissionLine;
                });
            }

            $this->accessControlManager->setPermissions(
                $this->resources[$resourceKey]['security_class'],
                $identifier,
                $permissions,
                $inherit
            );

            return $this->viewHandler->handle(View::create([
                'permissions' => $permissions,
            ]));
        } catch (RestException $exc) {
            return $this->viewHandler->handle(View::create($exc->toArray(), 400));
        }
    }
}
