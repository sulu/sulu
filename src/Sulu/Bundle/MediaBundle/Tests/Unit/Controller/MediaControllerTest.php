<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\MediaBundle\Tests\Unit\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use FOS\RestBundle\View\ViewHandlerInterface;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Admin\View\ResourceViewParameterProviderInterface;
use Sulu\Bundle\MediaBundle\Controller\MediaController;
use Sulu\Bundle\MediaBundle\Entity\CollectionInterface;
use Sulu\Bundle\MediaBundle\Entity\Media;
use Sulu\Bundle\MediaBundle\Media\Exception\MediaNotFoundException;
use Sulu\Bundle\MediaBundle\Media\ListBuilderFactory\MediaListBuilderFactory;
use Sulu\Bundle\MediaBundle\Media\ListRepresentationFactory\MediaListRepresentationFactory;
use Sulu\Bundle\MediaBundle\Media\Manager\MediaManagerInterface;
use Sulu\Bundle\MediaBundle\Media\Storage\StorageInterface;
use Sulu\Bundle\ReferenceBundle\Domain\Repository\ReferenceRepositoryInterface;
use Sulu\Component\Rest\Exception\ReferencingResourcesFoundException;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldDescriptorFactoryInterface;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

class MediaControllerTest extends TestCase
{
    public function testDeleteReturnsStoredAndProvidedViewAttributes(): void
    {
        $viewParameterProvider = new class() implements ResourceViewParameterProviderInterface {
            public static function getResourceKey(): string
            {
                return 'pages';
            }

            public function getViewParameters(string $resourceView, array $viewParameters): array
            {
                return ['group' => $resourceView . '-' . $viewParameters['id'], 'locale' => 'provided'];
            }
        };

        $referencingResources = $this->deleteReferencedMedia(
            [
                $this->createReference('page-uuid-1', 'en', ['locale' => 'en'], 'A'),
                [...$this->createReference('other-uuid-1', 'en', ['locale' => 'en'], 'B'), 'referenceResourceKey' => 'other'],
            ],
            null,
            [$viewParameterProvider],
        )->getReferencingResources();

        $this->assertSame(
            [['group' => 'detail-page-uuid-1', 'locale' => 'en'], ['locale' => 'en']],
            \array_column($referencingResources, 'resourceViewAttributes'),
        );
    }

    public function testDeletePrefersReferenceInRequestLocale(): void
    {
        $references = [
            $this->createReference('page-uuid-1', 'de', ['locale' => 'de'], 'Team (Deutsch)'),
            $this->createReference('page-uuid-1', 'en', ['locale' => 'en'], 'Team (English)'),
            $this->createReference('page-uuid-1', 'fr', ['locale' => 'fr'], 'Team (Francais)'),
        ];

        // a media which is only used in other locales must not be deleted without a warning
        foreach (['en' => 'en', 'fr' => 'fr', 'it' => 'de'] as $requestLocale => $expectedLocale) {
            $referencingResources = $this->deleteReferencedMedia($references, $requestLocale)->getReferencingResources();

            $this->assertCount(1, $referencingResources);
            $this->assertSame(['locale' => $expectedLocale], $referencingResources[0]['resourceViewAttributes'] ?? null);
        }
    }

    public function testDeleteSortsByTitleInRequestLocale(): void
    {
        $referencingResources = $this->deleteReferencedMedia([
            $this->createReference('page-uuid-1', 'de', ['locale' => 'de'], 'Apfel'),
            $this->createReference('page-uuid-2', 'en', ['locale' => 'en'], 'Mango'),
            $this->createReference('page-uuid-1', 'en', ['locale' => 'en'], 'Zebra'),
        ], 'en')->getReferencingResources();

        $this->assertSame(['Mango', 'Zebra'], \array_column($referencingResources, 'title'));
    }

    /**
     * @param array<string, mixed> $routerAttributes
     *
     * @return array<string, mixed>
     */
    private function createReference(
        string $resourceId,
        string $locale,
        array $routerAttributes,
        string $title = 'Team',
    ): array {
        return [
            'referenceResourceKey' => 'pages',
            'referenceResourceId' => $resourceId,
            'referenceTitle' => $title,
            'referenceLocale' => $locale,
            'referenceRouterAttributes' => $routerAttributes,
        ];
    }

    /**
     * @param array<array<string, mixed>> $references
     * @param ResourceViewParameterProviderInterface[] $viewParameterProviders
     */
    private function deleteReferencedMedia(
        array $references,
        ?string $locale = null,
        array $viewParameterProviders = [],
    ): ReferencingResourcesFoundException {
        $referenceRepository = $this->createStub(ReferenceRepositoryInterface::class);
        $referenceRepository->method('findFlatBy')->willReturn($references);

        $collection = $this->createStub(CollectionInterface::class);
        $collection->method('getId')->willReturn(1);
        $media = new Media();
        $media->setCollection($collection);

        $mediaManager = $this->createStub(MediaManagerInterface::class);
        $mediaManager->method('getEntityById')->willReturn($media);
        $mediaManager->method('getById')->willThrowException(new MediaNotFoundException('1'));

        $mediaRepository = $this->createStub(EntityRepository::class);
        $mediaRepository->method('findBy')->willReturn([]);

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($mediaRepository);

        $requestStack = new RequestStack();
        $requestStack->push(new Request(null !== $locale ? ['locale' => $locale] : []));

        $controller = new MediaController(
            $this->createStub(ViewHandlerInterface::class),
            $this->createStub(TokenStorageInterface::class),
            $mediaManager,
            $entityManager,
            $this->createStub(StorageInterface::class),
            $this->createStub(SecurityCheckerInterface::class),
            $this->createStub(FieldDescriptorFactoryInterface::class),
            Media::class,
            $this->createStub(MediaListBuilderFactory::class),
            $this->createStub(MediaListRepresentationFactory::class),
            $referenceRepository,
            $requestStack,
            $viewParameterProviders,
        );

        try {
            $controller->deleteAction(1);
        } catch (ReferencingResourcesFoundException $exception) {
            return $exception;
        }

        $this->fail('The media is referenced, the delete should have been refused.');
    }
}
