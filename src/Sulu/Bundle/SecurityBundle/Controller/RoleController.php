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

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use FOS\RestBundle\View\View;
use FOS\RestBundle\View\ViewHandlerInterface;
use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Bundle\SecurityBundle\Domain\Event\RoleCreatedEvent;
use Sulu\Bundle\SecurityBundle\Domain\Event\RoleModifiedEvent;
use Sulu\Bundle\SecurityBundle\Domain\Event\RoleRemovedEvent;
use Sulu\Bundle\SecurityBundle\Entity\Permission;
use Sulu\Bundle\SecurityBundle\Exception\RoleKeyAlreadyExistsException;
use Sulu\Bundle\SecurityBundle\Exception\RoleNameAlreadyExistsException;
use Sulu\Component\Rest\Exception\EntityIdAlreadySetException;
use Sulu\Component\Rest\Exception\EntityNotFoundException;
use Sulu\Component\Rest\Exception\InvalidArgumentException;
use Sulu\Component\Rest\Exception\RestException;
use Sulu\Component\Rest\ListBuilder\CollectionRepresentation;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilderFactoryInterface;
use Sulu\Component\Rest\ListBuilder\FieldDescriptorInterface;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldDescriptorFactoryInterface;
use Sulu\Component\Rest\ListBuilder\PaginatedRepresentation;
use Sulu\Component\Rest\RestHelperInterface;
use Sulu\Component\Security\Authentication\RoleInterface;
use Sulu\Component\Security\Authentication\RoleRepositoryInterface;
use Sulu\Component\Security\Authorization\MaskConverterInterface;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes the roles accessible through a REST-API.
 *
 * @phpstan-import-type Permissions from MaskConverterInterface
 */
class RoleController implements SecuredControllerInterface
{
    /** @var class-string */
    public const ENTITY_NAME_PERMISSION = Permission::class;

    /**
     * @deprecated Since 3.0, it's not used anywhere
     *
     * @var string
     */
    protected $bundlePrefix = 'security.roles.';

    /**
     * @var array<FieldDescriptorInterface> - Holds the field descriptors for the list response
     */
    protected $fieldDescriptors = [];

    /**
     * @param class-string $roleClass
     */
    public function __construct(
        private ViewHandlerInterface $viewHandler,
        private FieldDescriptorFactoryInterface $fieldDescriptorFactory,
        private RestHelperInterface $restHelper,
        private DoctrineListBuilderFactoryInterface $doctrineListBuilderFactory,
        private MaskConverterInterface $maskConverter,
        private RoleRepositoryInterface $roleRepository,
        private EntityManagerInterface $entityManager,
        private DomainEventCollectorInterface $eventCollector,
        private string $roleClass
    ) {
    }

    /**
     * @return array<FieldDescriptorInterface>
     */
    protected function getFieldDescriptors()
    {
        if (empty($this->fieldDescriptors)) {
            $this->fieldDescriptors = $this->fieldDescriptorFactory
                 ->getFieldDescriptors('roles') ?? [];
        }

        return $this->fieldDescriptors;
    }

    /**
     * returns all roles.
     *
     * @return Response
     */
    public function cgetAction(Request $request)
    {
        if ('true' == $request->query->get('flat')) {
            $listBuilder = $this->doctrineListBuilderFactory->create($this->roleClass);
            $fieldDescriptor = $this->getFieldDescriptors();

            if (!$request->query->getBoolean('include-anonymous')) {
                $listBuilder->where($fieldDescriptor['anonymous'], false);
            }

            $this->restHelper->initializeListBuilder($listBuilder, $this->getFieldDescriptors());

            $list = new PaginatedRepresentation(
                $listBuilder->execute(),
                RoleInterface::RESOURCE_KEY,
                (int) $listBuilder->getCurrentPage(),
                (int) $listBuilder->getLimit(),
                (int) $listBuilder->count()
            );
        } else {
            $filter = [];
            if (!$request->query->getBoolean('include-anonymous')) {
                $filter['anonymous'] = false;
            }
            $roles = $this->roleRepository->findAllRoles($filter);
            $convertedRoles = [];
            if (null != $roles) {
                foreach ($roles as $role) {
                    \array_push($convertedRoles, $this->convertRole($role));
                }
            }
            $list = new CollectionRepresentation($convertedRoles, RoleInterface::RESOURCE_KEY);
        }

        return $this->viewHandler->handle(View::create($list, Response::HTTP_OK));
    }

    /**
     * Returns the role with the given id.
     *
     * @param string|int $id
     *
     * @return Response
     */
    public function getAction($id)
    {
        $role = $this->roleRepository->findRoleById((int) $id);

        if (null === $role) {
            $exception = new EntityNotFoundException($this->roleRepository->getClassName(), $id);
            // Return a 404 together with an error message, given by the exception, if the entity is not found
            $view = View::create($exception->toArray(), 404);
        } else {
            $entityData = $this->convertRole($role);
            $view = View::create($entityData, 200);
        }

        return $this->viewHandler->handle($view);
    }

    /**
     * Creates a new role with the given data.
     *
     * @return Response
     *
     * @throws EntityIdAlreadySetException
     * @throws EntityNotFoundException
     */
    public function postAction(Request $request)
    {
        $name = $request->request->getString('name') ?: null;
        $key = $request->request->getString('key') ?: null;
        $system = $request->request->getString('system') ?: null;

        try {
            if (null === $name) {
                throw new InvalidArgumentException('Role', 'name');
            }
            if (null === $system) {
                throw new InvalidArgumentException('Role', 'system');
            }

            /** @var RoleInterface $role */
            $role = $this->roleRepository->createNew();
            $role->setName($name);
            $role->setKey($key);
            $role->setSystem($system);

            $permissions = $request->request->all('permissions');

            if (!empty($permissions)) {
                foreach ($permissions as $permissionData) {
                    /** @var array{id?: int|string, context: string, permissions: Permissions} $permissionData */
                    $this->addPermission($role, $permissionData);
                }
            }

            try {
                $this->entityManager->persist($role);
                $this->eventCollector->collect(new RoleCreatedEvent($role, $request->request->all()));
                $this->entityManager->flush();

                $view = View::create($this->convertRole($role), 200);
            } catch (UniqueConstraintViolationException $e) {
                if ($this->isNameViolation($e, $role->getName())) {
                    throw new RoleNameAlreadyExistsException($name, $e);
                } else {
                    // @phpstan-ignore-next-line argument.type
                    throw new RoleKeyAlreadyExistsException($key, $e);
                }
            }
        } catch (RestException $e) {
            $view = View::create($e->toArray(), 400);
        }

        return $this->viewHandler->handle($view);
    }

    /**
     * Updates the role with the given id and the data given by the request.
     *
     * @param int $id
     *
     * @return Response
     */
    public function putAction(Request $request, $id)
    {
        $role = $this->roleRepository->findRoleById((int) $id);

        $name = $request->request->getString('name') ?: null;
        $key = $request->request->getString('key') ?: null;
        $system = $request->request->getString('system') ?: null;

        try {
            if (!$role) {
                throw new EntityNotFoundException($this->roleRepository->getClassName(), $id);
            } else {
                if (null === $name) {
                    throw new InvalidArgumentException('Role', 'name');
                }
                if (null === $system) {
                    throw new InvalidArgumentException('Role', 'system');
                }

                $role->setName($name);
                $role->setKey($key);
                $role->setSystem($system);

                if (!$this->processPermissions($role, $request->request->all('permissions'))) {
                    throw new RestException('Could not update dependencies!');
                }

                $this->eventCollector->collect(new RoleModifiedEvent($role, $request->request->all()));
                $this->entityManager->flush();
                $view = View::create($this->convertRole($role), 200);
            }
        } catch (EntityNotFoundException $enfe) {
            $view = View::create($enfe->toArray(), 404);
        } catch (UniqueConstraintViolationException $e) {
            if ($this->isNameViolation($e, $role->getName())) {
                throw new RoleNameAlreadyExistsException($name, $e);
            } else {
                // @phpstan-ignore-next-line argument.type
                throw new RoleKeyAlreadyExistsException($key, $e);
            }
        } catch (RestException $re) {
            $view = View::create($re->toArray(), 400);
        }

        return $this->viewHandler->handle($view);
    }

    /**
     * Deletes the role with the given id.
     *
     * @param string|int $id
     *
     * @return Response
     */
    public function deleteAction($id)
    {
        $role = $this->roleRepository->findRoleById((int) $id);

        if (null === $role) {
            $exception = new EntityNotFoundException($this->roleRepository->getClassName(), $id);

            return $this->viewHandler->handle(View::create($exception->toArray(), Response::HTTP_NOT_FOUND));
        }

        $this->eventCollector->collect(new RoleRemovedEvent((int) $id, $role->getName()));

        foreach ($role->getPermissions() as $permission) {
            $this->entityManager->detach($permission);
        }

        $this->entityManager->remove($role);
        $this->entityManager->flush();

        return $this->viewHandler->handle(View::create(null, Response::HTTP_NO_CONTENT));
    }

    /**
     * Process all permissions from request.
     *
     * @param RoleInterface $role The contact on which is worked
     * @param array<mixed> $permissions
     *
     * @return bool True if the processing was successful, otherwise false
     */
    protected function processPermissions(RoleInterface $role, $permissions)
    {
        $get = function($entity) {
            /* @var Permission $entity */

            return $entity->getId();
        };

        $delete = function($permission): void {
            $this->entityManager->remove($permission);
        };

        $update = function($permission, $permissionData) {
            /** @var array{id?: int|string, context: string, permissions: Permissions} $permissionData */
            return $this->updatePermission($permission, $permissionData);
        };

        $add = function($permission) use ($role) {
            /** @var array{id?: int|string, context: string, permissions: Permissions} $permission */
            return $this->addPermission($role, $permission);
        };

        return $this->restHelper->processSubEntities(
            $role->getPermissions(), $permissions, $get, $add, $update, $delete
        );
    }

    /**
     * Adds a permission to the given role.
     *
     * @param array{id: int|string}|array{context: string, permissions: Permissions} $permissionData
     *
     * @return bool
     *
     * @throws EntityNotFoundException
     */
    protected function addPermission(RoleInterface $role, $permissionData)
    {
        $alreadyContains = false;

        if (isset($permissionData['id'])) {
            $permission = $this->entityManager->getRepository(static::ENTITY_NAME_PERMISSION)->find($permissionData['id']);
            if (!$permission) {
                throw new EntityNotFoundException(static::ENTITY_NAME_PERMISSION, $permissionData['id']);
            }
            // only add if not already contains
            $alreadyContains = $role->getPermissions()->contains($permission);
        } else {
            $permission = new Permission();
            $permission->setContext($permissionData['context']);
            $permission->setPermissions(
                $this->maskConverter->convertPermissionsToNumber($permissionData['permissions'])
            );
        }
        if (false === $alreadyContains) {
            $permission->setRole($role);
            $this->entityManager->persist($permission);
            $role->addPermission($permission);
        }

        return true;
    }

    /**
     * Updates an already existing permission.
     *
     * @param array{id?: int|string, context: string, permissions: Permissions} $permissionData
     */
    private function updatePermission(Permission $permission, $permissionData): bool
    {
        $permission->setContext($permissionData['context']);

        $permission->setPermissions(
            $this->maskConverter->convertPermissionsToNumber($permissionData['permissions'])
        );

        return true;
    }

    /**
     * Converts a role object into an array for the rest service.
     *
     * @return array
     */
    protected function convertRole(RoleInterface $role)
    {
        $roleData = [];
        $roleData['id'] = $role->getId();
        $roleData['name'] = $role->getName();
        $roleData['key'] = $role->getKey();
        $roleData['identifier'] = $role->getIdentifier();
        $roleData['system'] = $role->getSystem();
        $roleData['permissions'] = [];

        $permissions = $role->getPermissions();

        foreach ($permissions as $permission) {
            $roleData['permissions'][] = [
                'id' => $permission->getId(),
                'context' => $permission->getContext(),
                'permissions' => $this->maskConverter->convertPermissionsToArray($permission->getPermissions()),
            ];
        }

        return $roleData;
    }

    public function getSecurityContext()
    {
        return 'sulu.security.roles';
    }

    public function getLocale(Request $request)
    {
        return $request->query->get('locale', $request->getLocale());
    }

    /**
     * The message of the database depends on the platform: `Duplicate entry 'name' for key` on MySQL and
     * `Key (name)=(name) already exists` on PostgreSQL.
     */
    private function isNameViolation(UniqueConstraintViolationException $exception, string $name): bool
    {
        $message = $exception->getMessage();

        return \str_contains($message, 'Duplicate entry \'' . $name)
            || \str_contains($message, 'Key (name)=(' . $name . ')');
    }
}
