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

namespace Sulu\Bundle\DocumentManagerBundle\Tests\Unit\Command;

use PHPCR\NodeInterface;
use PHPCR\NodeType\NodeTypeInterface;
use PHPCR\PathNotFoundException;
use PHPCR\PropertyInterface;
use PHPCR\SessionInterface;
use PHPCR\WorkspaceInterface;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Bundle\DocumentManagerBundle\Command\PHPCRCleanupSingleNodeCommand;
use Sulu\Component\Content\Document\Behavior\WorkflowStageBehavior;
use Sulu\Component\Content\Document\WorkflowStage;
use Sulu\Component\Content\Metadata\Factory\StructureMetadataFactoryInterface;
use Sulu\Component\DocumentManager\Behavior\Mapping\UuidBehavior;
use Sulu\Component\DocumentManager\DocumentManagerInterface;
use Sulu\Component\DocumentManager\NamespaceRegistry;
use Sulu\Component\Localization\Localization;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class PHPCRCleanupSingleNodeCommandTest extends TestCase
{
    use ProphecyTrait;

    /** @var ObjectProphecy<SessionInterface> */
    private ObjectProphecy $liveSession;
    /** @var ObjectProphecy<SessionInterface> */
    private ObjectProphecy $session;
    /** @var ObjectProphecy<StructureMetadataFactoryInterface> */
    private ObjectProphecy $structureMetadataFactory;
    /** @var ObjectProphecy<NamespaceRegistry> */
    private ObjectProphecy $namespaceRegistry;
    /** @var ObjectProphecy<EventDispatcherInterface> */
    private ObjectProphecy $eventDispatcher;
    /** @var ObjectProphecy<DocumentManagerInterface> */
    private ObjectProphecy $documentManager;
    /** @var ObjectProphecy<WebspaceManagerInterface> */
    private ObjectProphecy $webspaceManager;
    private PHPCRCleanupSingleNodeCommand $command;

    protected function setUp(): void
    {
        $this->liveSession = $this->prophesize(SessionInterface::class);
        $this->session = $this->prophesize(SessionInterface::class);
        $this->structureMetadataFactory = $this->prophesize(StructureMetadataFactoryInterface::class);
        $this->namespaceRegistry = $this->prophesize(NamespaceRegistry::class);
        $this->namespaceRegistry->getPrefix('system_localized')->willReturn('i18n');
        $this->eventDispatcher = $this->prophesize(EventDispatcherInterface::class);
        $this->eventDispatcher->dispatch(Argument::type('object'), Argument::type('string'))
            ->will(function(array $arguments) {
                return $arguments[0];
            });
        $this->documentManager = $this->prophesize(DocumentManagerInterface::class);
        $this->documentManager->clear()->willReturn(null);
        $this->webspaceManager = $this->prophesize(WebspaceManagerInterface::class);

        $this->command = new PHPCRCleanupSingleNodeCommand(
            $this->liveSession->reveal(),
            $this->session->reveal(),
            $this->structureMetadataFactory->reveal(),
            $this->namespaceRegistry->reveal(),
            $this->eventDispatcher->reveal(),
            $this->documentManager->reveal(),
            [['phpcr_type' => 'sulu:page', 'alias' => 'page']],
            $this->webspaceManager->reveal(),
        );
    }

    public function testGetValidLocalesForPageNode(): void
    {
        $node = $this->prophesize(NodeInterface::class);
        $node->getPath()->willReturn('/cmf/sulu_io/contents/page-1');

        $deLocalization = new Localization('de');
        $enLocalization = new Localization('en');

        $this->webspaceManager->getAllLocalesByWebspaces()->willReturn([
            'sulu_io' => ['de' => $deLocalization, 'en' => $enLocalization],
        ]);

        $result = $this->command->getValidLocales($node->reveal());

        $this->assertEqualsCanonicalizing(['de', 'en'], $result);
    }

    public function testGetValidLocalesForSnippetNode(): void
    {
        $node = $this->prophesize(NodeInterface::class);
        $node->getPath()->willReturn('/cmf/snippets/hotel/snippet-1');

        $this->webspaceManager->getAllLocales()->willReturn(['de', 'en', 'fr']);

        $result = $this->command->getValidLocales($node->reveal());

        $this->assertEqualsCanonicalizing(['de', 'en', 'fr'], $result);
    }

    public function testGetValidLocalesForArticleNode(): void
    {
        $node = $this->prophesize(NodeInterface::class);
        $node->getPath()->willReturn('/cmf/articles/default/some-uuid/article-1');

        $this->webspaceManager->getAllLocales()->willReturn(['de', 'en']);

        $result = $this->command->getValidLocales($node->reveal());

        $this->assertEqualsCanonicalizing(['de', 'en'], $result);
    }

    public function testGetValidLocalesForRemovedWebspace(): void
    {
        $node = $this->prophesize(NodeInterface::class);
        $node->getPath()->willReturn('/cmf/removed_webspace/contents/page-1');

        $this->webspaceManager->getAllLocalesByWebspaces()->willReturn([
            'sulu_io' => ['de' => new Localization('de')],
        ]);

        $result = $this->command->getValidLocales($node->reveal());

        $this->assertSame([], $result);
    }

    public function testRemoveStaleLocaleProperties(): void
    {
        $node = $this->prophesize(NodeInterface::class);

        $staleProperty1 = $this->prophesize(PropertyInterface::class);
        $staleProperty1->getName()->willReturn('i18n:fr-template');
        $staleProperty1->remove()->shouldBeCalledOnce();

        $staleProperty2 = $this->prophesize(PropertyInterface::class);
        $staleProperty2->getName()->willReturn('i18n:fr-title');
        $staleProperty2->remove()->shouldBeCalledOnce();

        $validProperty = $this->prophesize(PropertyInterface::class);
        $validProperty->getName()->willReturn('i18n:de-template');
        $validProperty->remove()->shouldNotBeCalled();

        $unlocalizedProperty = $this->prophesize(PropertyInterface::class);
        $unlocalizedProperty->getName()->willReturn('sulu:order');
        $unlocalizedProperty->remove()->shouldNotBeCalled();

        $node->getProperties()->willReturn([
            $staleProperty1->reveal(),
            $staleProperty2->reveal(),
            $validProperty->reveal(),
            $unlocalizedProperty->reveal(),
        ]);

        $count = $this->command->removeStaleLocaleProperties($node->reveal(), ['fr'], false);

        $this->assertSame(2, $count);
    }

    public function testRemoveStaleLocalePropertiesDryRun(): void
    {
        $node = $this->prophesize(NodeInterface::class);

        $staleProperty = $this->prophesize(PropertyInterface::class);
        $staleProperty->getName()->willReturn('i18n:fr-template');
        $staleProperty->remove()->shouldNotBeCalled();

        $node->getProperties()->willReturn([$staleProperty->reveal()]);

        $count = $this->command->removeStaleLocaleProperties($node->reveal(), ['fr'], true);

        $this->assertSame(1, $count);
    }

    public function testRemoveStaleLocalePropertiesNoStaleLocales(): void
    {
        $node = $this->prophesize(NodeInterface::class);

        $count = $this->command->removeStaleLocaleProperties($node->reveal(), [], false);

        $this->assertSame(0, $count);
    }

    public function testRemoveStaleLocalePropertiesReadsPropertyNameOncePerProperty(): void
    {
        $node = $this->prophesize(NodeInterface::class);

        $nonStaleProperty = $this->prophesize(PropertyInterface::class);
        $nonStaleProperty->getName()->willReturn('i18n:de-template')->shouldBeCalledOnce();
        $nonStaleProperty->remove()->shouldNotBeCalled();

        $staleProperty = $this->prophesize(PropertyInterface::class);
        $staleProperty->getName()->willReturn('i18n:fr-template')->shouldBeCalledOnce();
        $staleProperty->remove()->shouldBeCalledOnce();

        $node->getProperties()->willReturn([
            $nonStaleProperty->reveal(),
            $staleProperty->reveal(),
        ]);

        $count = $this->command->removeStaleLocaleProperties($node->reveal(), ['fr', 'it'], false);

        $this->assertSame(1, $count);
    }

    public function testCleanInvalidShadowReferences(): void
    {
        $node = $this->prophesize(NodeInterface::class);

        // i18n:en-shadow-on = true, i18n:en-shadow-base = "fr" (fr no longer exists)
        $shadowOnProp = $this->prophesize(PropertyInterface::class);
        $shadowOnProp->getName()->willReturn('i18n:en-shadow-on');
        $node->hasProperty('i18n:en-shadow-on')->willReturn(true);
        $node->getProperty('i18n:en-shadow-on')->willReturn($shadowOnProp->reveal());
        $shadowOnProp->getValue()->willReturn(true);
        $shadowOnProp->setValue(null)->shouldBeCalledOnce();

        $shadowBaseProp = $this->prophesize(PropertyInterface::class);
        $shadowBaseProp->getName()->willReturn('i18n:en-shadow-base');
        $node->hasProperty('i18n:en-shadow-base')->willReturn(true);
        $node->getProperty('i18n:en-shadow-base')->willReturn($shadowBaseProp->reveal());
        $shadowBaseProp->getValue()->willReturn('fr');
        $shadowBaseProp->setValue(null)->shouldBeCalledOnce();

        // de locale has no shadow properties
        $node->hasProperty('i18n:de-shadow-on')->willReturn(false);

        $result = $this->command->cleanInvalidShadowReferences($node->reveal(), ['en', 'de'], false);

        $this->assertSame(1, $result);
    }

    public function testCleanInvalidShadowReferencesValidShadow(): void
    {
        $node = $this->prophesize(NodeInterface::class);

        $shadowOnProp = $this->prophesize(PropertyInterface::class);
        $shadowOnProp->getName()->willReturn('i18n:en-shadow-on');
        $node->hasProperty('i18n:en-shadow-on')->willReturn(true);
        $node->getProperty('i18n:en-shadow-on')->willReturn($shadowOnProp->reveal());
        $shadowOnProp->getValue()->willReturn(true);
        $shadowOnProp->setValue(null)->shouldNotBeCalled();

        $shadowBaseProp = $this->prophesize(PropertyInterface::class);
        $shadowBaseProp->getName()->willReturn('i18n:en-shadow-base');
        $node->hasProperty('i18n:en-shadow-base')->willReturn(true);
        $node->getProperty('i18n:en-shadow-base')->willReturn($shadowBaseProp->reveal());
        $shadowBaseProp->getValue()->willReturn('de');
        $shadowBaseProp->setValue(null)->shouldNotBeCalled();

        // de locale has no shadow properties
        $node->hasProperty('i18n:de-shadow-on')->willReturn(false);

        $result = $this->command->cleanInvalidShadowReferences($node->reveal(), ['en', 'de'], false);

        $this->assertSame(0, $result);
    }

    public function testHasLocalizedPropertiesReturnsTrueWhenLocaleMatches(): void
    {
        $node = $this->prophesize(NodeInterface::class);

        $matching = $this->prophesize(PropertyInterface::class);

        $node->getProperties('i18n:de-*')->willReturn([$matching->reveal()]);

        $this->assertTrue($this->command->hasLocalizedProperties($node->reveal(), 'de'));
    }

    public function testHasLocalizedPropertiesReturnsFalseWhenNoMatch(): void
    {
        $node = $this->prophesize(NodeInterface::class);
        $node->getProperties('i18n:de-*')->willReturn([]);

        $this->assertFalse($this->command->hasLocalizedProperties($node->reveal(), 'de'));
    }

    public function testHasLocalizedPropertiesReturnsFalseForEmptyNode(): void
    {
        $node = $this->prophesize(NodeInterface::class);
        $node->getProperties('i18n:de-*')->willReturn([]);

        $this->assertFalse($this->command->hasLocalizedProperties($node->reveal(), 'de'));
    }

    public function testExecuteCleansLiveWorkspaceForUnpublishedDocument(): void
    {
        $path = '/cmf/sulu_io/contents/page-1';

        $defaultNode = $this->prophesize(NodeInterface::class);
        $defaultNode->getPath()->willReturn($path);
        $defaultNode->hasProperty('i18n:en-changed')->willReturn(false);

        $nodeType = $this->prophesize(NodeTypeInterface::class);
        $nodeType->getName()->willReturn('sulu:page');
        $defaultNode->getMixinNodeTypes()->willReturn([$nodeType->reveal()]);

        $defaultTemplateProp = $this->prophesize(PropertyInterface::class);
        $defaultTemplateProp->getName()->willReturn('i18n:en-template');
        $defaultTemplateProp->remove()->shouldBeCalled();
        $defaultNode->getProperties()->willReturn([$defaultTemplateProp->reveal()]);

        $defaultWorkspace = $this->prophesize(WorkspaceInterface::class);
        $defaultWorkspace->getName()->willReturn('default');
        $this->session->getWorkspace()->willReturn($defaultWorkspace->reveal());
        $defaultNode->getSession()->willReturn($this->session->reveal());

        $liveNode = $this->prophesize(NodeInterface::class);
        $liveNode->getPath()->willReturn($path);

        $liveTemplateProp = $this->prophesize(PropertyInterface::class);
        $liveTemplateProp->getName()->willReturn('i18n:en-template');
        $liveTemplateProp->remove()->shouldBeCalled();

        // Orphan from a previous schema; live sweep must remove it even though unpublished.
        $liveOrphanProp = $this->prophesize(PropertyInterface::class);
        $liveOrphanProp->getName()->willReturn('i18n:en-content-blocks#0-description#2');
        $liveOrphanProp->remove()->shouldBeCalled();

        $liveNode->getProperties()->willReturn([
            $liveTemplateProp->reveal(),
            $liveOrphanProp->reveal(),
        ]);
        $liveNode->getProperties('i18n:en-*')->willReturn([
            $liveTemplateProp->reveal(),
            $liveOrphanProp->reveal(),
        ]);

        $liveWorkspace = $this->prophesize(WorkspaceInterface::class);
        $liveWorkspace->getName()->willReturn('default_live');
        $this->liveSession->getWorkspace()->willReturn($liveWorkspace->reveal());
        $liveNode->getSession()->willReturn($this->liveSession->reveal());

        $this->session->getNodeByIdentifier('uuid-1')->willReturn($defaultNode->reveal());
        $this->liveSession->getNode($path)->willReturn($liveNode->reveal());
        $this->session->save()->shouldBeCalled();
        $this->liveSession->save()->shouldBeCalled();

        $this->structureMetadataFactory->hasStructuresFor('page')->willReturn(true);
        $this->webspaceManager->getAllLocalesByWebspaces()->willReturn([
            'sulu_io' => ['en' => new Localization('en')],
        ]);

        $document = new class() implements UuidBehavior, WorkflowStageBehavior {
            public function getUuid()
            {
                return 'uuid-1';
            }

            public function getWorkflowStage(): int
            {
                return WorkflowStage::TEST;
            }

            public function setWorkflowStage($workflowStage): self
            {
                return $this;
            }

            public function getPublished()
            {
                return null;
            }
        };
        $this->documentManager->find('uuid-1', 'en')->willReturn($document);

        $command = new class(
            $this->liveSession->reveal(),
            $this->session->reveal(),
            $this->structureMetadataFactory->reveal(),
            $this->namespaceRegistry->reveal(),
            $this->eventDispatcher->reveal(),
            $this->documentManager->reveal(),
            [['phpcr_type' => 'sulu:page', 'alias' => 'page']],
            $this->webspaceManager->reveal(),
        ) extends PHPCRCleanupSingleNodeCommand {
            // Stub out stale-locale and shadow handling; covered by their own tests.
            public function removeStaleLocaleProperties(NodeInterface $node, array $staleLocales, bool $dryRun): int
            {
                return 0;
            }

            /**
             * @param string[] $validLocales
             */
            public function cleanInvalidShadowReferences(NodeInterface $node, array $validLocales, bool $dryRun): int
            {
                return 0;
            }
        };

        $result = $command->run(new ArrayInput([
            'node' => ['uuid-1'],
        ]), new BufferedOutput());

        $this->assertSame(0, $result);
    }

    public function testExecuteUsesConfiguredLocalesForShadowValidation(): void
    {
        $node = $this->prophesize(NodeInterface::class);
        $node->getPath()->willReturn('/cmf/sulu_io/contents/page-1');
        $node->hasProperty('i18n:en-changed')->willReturn(false);

        $nodeType = $this->prophesize(NodeTypeInterface::class);
        $nodeType->getName()->willReturn('sulu:page');
        $node->getMixinNodeTypes()->willReturn([$nodeType->reveal()]);

        $templateProperty = $this->prophesize(PropertyInterface::class);
        $templateProperty->getName()->willReturn('i18n:en-template');
        $node->getProperties()->willReturn([$templateProperty->reveal()]);

        $this->session->getNodeByIdentifier('uuid-1')->willReturn($node->reveal());

        $workspace = $this->prophesize(WorkspaceInterface::class);
        $workspace->getName()->willReturn('default');
        $this->session->getWorkspace()->willReturn($workspace->reveal());
        $node->getSession()->willReturn($this->session->reveal());

        $this->structureMetadataFactory->hasStructuresFor('page')->willReturn(true);
        $this->webspaceManager->getAllLocalesByWebspaces()->willReturn([
            'sulu_io' => ['en' => new Localization('en'), 'de' => new Localization('de')],
        ]);

        $document = new class() implements UuidBehavior {
            public function getUuid()
            {
                return 'uuid-1';
            }
        };
        $this->documentManager->find('uuid-1', 'en')->willReturn($document);

        $command = new class(
            $this->liveSession->reveal(),
            $this->session->reveal(),
            $this->structureMetadataFactory->reveal(),
            $this->namespaceRegistry->reveal(),
            $this->eventDispatcher->reveal(),
            $this->documentManager->reveal(),
            [['phpcr_type' => 'sulu:page', 'alias' => 'page']],
            $this->webspaceManager->reveal(),
        ) extends PHPCRCleanupSingleNodeCommand {
            /** @var string[][] */
            public array $shadowValidationLocales = [];

            /**
             * @param string[] $validLocales
             */
            public function cleanInvalidShadowReferences(NodeInterface $node, array $validLocales, bool $dryRun): int
            {
                $this->shadowValidationLocales[] = $validLocales;

                return 0;
            }
        };

        $result = $command->run(new ArrayInput([
            'node' => ['uuid-1'],
            '--dry-run' => true,
        ]), new BufferedOutput());

        $this->assertSame(0, $result);
        $this->assertSame([['en', 'de']], $command->shadowValidationLocales);
    }

    public function testExecuteKeepsChangedDateOfPublishedDocument(): void
    {
        $path = '/cmf/sulu_io/contents/page-1';
        $draftChanged = new \DateTimeImmutable('2020-01-01 10:00:00');
        $liveChanged = new \DateTimeImmutable('2020-02-01 10:00:00');

        $nodeType = $this->prophesize(NodeTypeInterface::class);
        $nodeType->getName()->willReturn('sulu:page');

        $defaultTemplateProp = $this->prophesize(PropertyInterface::class);
        $defaultTemplateProp->getName()->willReturn('i18n:en-template');
        $defaultTemplateProp->remove()->shouldBeCalled();

        $defaultNode = $this->prophesize(NodeInterface::class);
        $defaultNode->getPath()->willReturn($path);
        $defaultNode->getMixinNodeTypes()->willReturn([$nodeType->reveal()]);
        $defaultNode->getProperties()->willReturn([$defaultTemplateProp->reveal()]);
        $defaultNode->hasProperty('i18n:en-changed')->willReturn(true);
        $defaultNode->getPropertyValue('i18n:en-changed')->willReturn($draftChanged);
        // Persist and publish set the changed date to now; the cleanup has to put the old one back.
        $defaultNode->setProperty('i18n:en-changed', $draftChanged)->shouldBeCalled();

        $defaultWorkspace = $this->prophesize(WorkspaceInterface::class);
        $defaultWorkspace->getName()->willReturn('default');
        $this->session->getWorkspace()->willReturn($defaultWorkspace->reveal());
        $defaultNode->getSession()->willReturn($this->session->reveal());

        $liveTemplateProp = $this->prophesize(PropertyInterface::class);
        $liveTemplateProp->getName()->willReturn('i18n:en-template');
        $liveTemplateProp->remove()->shouldBeCalled();

        $liveNode = $this->prophesize(NodeInterface::class);
        $liveNode->getPath()->willReturn($path);
        $liveNode->getProperties()->willReturn([$liveTemplateProp->reveal()]);
        $liveNode->getProperties('i18n:en-*')->willReturn([$liveTemplateProp->reveal()]);
        $liveNode->hasProperty('i18n:en-changed')->willReturn(true);
        $liveNode->getPropertyValue('i18n:en-changed')->willReturn($liveChanged);
        $liveNode->setProperty('i18n:en-changed', $liveChanged)->shouldBeCalled();

        $liveWorkspace = $this->prophesize(WorkspaceInterface::class);
        $liveWorkspace->getName()->willReturn('default_live');
        $this->liveSession->getWorkspace()->willReturn($liveWorkspace->reveal());
        $liveNode->getSession()->willReturn($this->liveSession->reveal());

        $this->session->getNodeByIdentifier('uuid-1')->willReturn($defaultNode->reveal());
        $this->liveSession->getNodeByIdentifier('uuid-1')->willReturn($liveNode->reveal());
        $this->liveSession->getNode($path)->willReturn($liveNode->reveal());
        $this->session->save()->shouldBeCalled();
        $this->liveSession->save()->shouldBeCalled();

        $this->structureMetadataFactory->hasStructuresFor('page')->willReturn(true);
        $this->webspaceManager->getAllLocalesByWebspaces()->willReturn([
            'sulu_io' => ['en' => new Localization('en')],
        ]);

        $document = new class() implements UuidBehavior, WorkflowStageBehavior {
            public function getUuid()
            {
                return 'uuid-1';
            }

            public function getWorkflowStage(): int
            {
                return WorkflowStage::PUBLISHED;
            }

            public function setWorkflowStage($workflowStage): self
            {
                return $this;
            }

            public function getPublished()
            {
                return null;
            }
        };
        $this->documentManager->find('uuid-1', 'en')->willReturn($document);

        $command = new class(
            $this->liveSession->reveal(),
            $this->session->reveal(),
            $this->structureMetadataFactory->reveal(),
            $this->namespaceRegistry->reveal(),
            $this->eventDispatcher->reveal(),
            $this->documentManager->reveal(),
            [['phpcr_type' => 'sulu:page', 'alias' => 'page']],
            $this->webspaceManager->reveal(),
        ) extends PHPCRCleanupSingleNodeCommand {
            public function removeStaleLocaleProperties(NodeInterface $node, array $staleLocales, bool $dryRun): int
            {
                return 0;
            }

            /**
             * @param string[] $validLocales
             */
            public function cleanInvalidShadowReferences(NodeInterface $node, array $validLocales, bool $dryRun): int
            {
                return 0;
            }
        };

        $result = $command->run(new ArrayInput([
            'node' => ['uuid-1'],
        ]), new BufferedOutput());

        $this->assertSame(0, $result);
    }

    public function testExecuteSavesStaleLocaleRemovalBeforeProcessingActiveLocales(): void
    {
        $path = '/cmf/sulu_io/contents/page-1';
        $calls = [];

        $nodeType = $this->prophesize(NodeTypeInterface::class);
        $nodeType->getName()->willReturn('sulu:page');

        $activeProperty = $this->prophesize(PropertyInterface::class);
        $activeProperty->getName()->willReturn('i18n:en-template');
        $activeProperty->remove()->willReturn(null);

        $staleProperty = $this->prophesize(PropertyInterface::class);
        $staleProperty->getName()->willReturn('i18n:sv-template');
        $staleProperty->remove()->will(function() use (&$calls): void {
            $calls[] = 'remove stale';
        })->shouldBeCalledOnce();

        $node = $this->prophesize(NodeInterface::class);
        $node->getPath()->willReturn($path);
        $node->getMixinNodeTypes()->willReturn([$nodeType->reveal()]);
        $node->getProperties()->willReturn([$activeProperty->reveal(), $staleProperty->reveal()]);
        $node->hasProperty('i18n:en-changed')->willReturn(false);

        $workspace = $this->prophesize(WorkspaceInterface::class);
        $workspace->getName()->willReturn('default');
        $this->session->getWorkspace()->willReturn($workspace->reveal());
        $node->getSession()->willReturn($this->session->reveal());

        $this->session->getNodeByIdentifier('uuid-1')->willReturn($node->reveal());
        $this->liveSession->getNode($path)->willThrow(PathNotFoundException::class);
        $this->session->save()->will(function() use (&$calls): void {
            $calls[] = 'save';
        });
        $this->documentManager->clear()->will(function() use (&$calls): void {
            $calls[] = 'clear';
        });

        $this->structureMetadataFactory->hasStructuresFor('page')->willReturn(true);
        $this->webspaceManager->getAllLocalesByWebspaces()->willReturn([
            'sulu_io' => ['en' => new Localization('en')],
        ]);

        $document = new class() implements UuidBehavior {
            public function getUuid()
            {
                return 'uuid-1';
            }
        };
        $this->documentManager->find('uuid-1', 'en')->willReturn($document);

        $command = new class(
            $this->liveSession->reveal(),
            $this->session->reveal(),
            $this->structureMetadataFactory->reveal(),
            $this->namespaceRegistry->reveal(),
            $this->eventDispatcher->reveal(),
            $this->documentManager->reveal(),
            [['phpcr_type' => 'sulu:page', 'alias' => 'page']],
            $this->webspaceManager->reveal(),
        ) extends PHPCRCleanupSingleNodeCommand {
            /**
             * @param string[] $validLocales
             */
            public function cleanInvalidShadowReferences(NodeInterface $node, array $validLocales, bool $dryRun): int
            {
                return 0;
            }
        };

        $result = $command->run(new ArrayInput([
            'node' => ['uuid-1'],
        ]), new BufferedOutput());

        $this->assertSame(0, $result);
        $this->assertSame(['remove stale', 'save', 'clear'], \array_slice($calls, 0, 3));
    }
}
