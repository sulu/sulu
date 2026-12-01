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

namespace Sulu\Content\Infrastructure\Sulu\Security;

use Psr\Container\ContainerInterface;
use Sulu\Component\Security\Authorization\SecurityCondition;
use Sulu\Content\Application\Security\SecurityConditionProviderInterface;
use Sulu\Content\Application\Security\WorkflowTransitionRequestSecurityContextResolverInterface;
use Sulu\Content\Domain\Exception\UnresolvableSecurityContextException;

/**
 * Resolves the security condition from `sulu_admin.resources`, the same declaration the permission
 * tab reads, so a resource joins the request workflow without a service of its own. A resource whose
 * context depends on the single object registers a {@see SecurityConditionProviderInterface}.
 *
 * @internal
 */
final class WorkflowTransitionRequestSecurityContextResolver implements WorkflowTransitionRequestSecurityContextResolverInterface
{
    /**
     * @param array<string, array{security_context?: string}> $resources
     */
    public function __construct(
        private readonly array $resources,
        private readonly ContainerInterface $securityConditionProviders,
    ) {
    }

    public function resolve(string $resourceKey, string $resourceId, string $locale): SecurityCondition
    {
        if ($this->securityConditionProviders->has($resourceKey)) {
            /** @var SecurityConditionProviderInterface $provider */
            $provider = $this->securityConditionProviders->get($resourceKey);

            return $provider->resolve($resourceId, $locale);
        }

        $securityContext = $this->resources[$resourceKey]['security_context'] ?? null;

        if (!\is_string($securityContext)) {
            throw new UnresolvableSecurityContextException(\sprintf(
                'Resource "%s" declares no "security_context", so a workflow transition on it cannot be'
                . ' authorized. Add it to "sulu_admin.resources.%s". Resources declaring one: %s.',
                $resourceKey,
                $resourceKey,
                \implode(', ', $this->securedResourceKeys()) ?: 'none',
            ));
        }

        // A placeholder is filled by a provider only; the literal context would match no role
        // today, but deny by accident rather than by design.
        if (\preg_match('/#\w+#/', $securityContext)) {
            throw new UnresolvableSecurityContextException(\sprintf(
                'The security context "%s" of resource "%s" has a placeholder, which only a "%s" registered'
                . ' for the resource can fill.',
                $securityContext,
                $resourceKey,
                SecurityConditionProviderInterface::class,
            ));
        }

        return new SecurityCondition($securityContext, $locale);
    }

    public function has(string $resourceKey): bool
    {
        return $this->securityConditionProviders->has($resourceKey)
            || \is_string($this->resources[$resourceKey]['security_context'] ?? null);
    }

    /**
     * @return list<string>
     */
    private function securedResourceKeys(): array
    {
        $resourceKeys = [];

        foreach ($this->resources as $resourceKey => $resource) {
            if (\is_string($resource['security_context'] ?? null)) {
                $resourceKeys[] = $resourceKey;
            }
        }

        return $resourceKeys;
    }
}
