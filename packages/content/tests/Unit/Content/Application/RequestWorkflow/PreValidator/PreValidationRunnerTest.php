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

namespace Sulu\Content\Tests\Unit\Content\Application\RequestWorkflow\PreValidator;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Content\Application\ContentMerger\ContentMergerInterface;
use Sulu\Content\Application\RequestWorkflow\PreValidator\PreValidationContext;
use Sulu\Content\Application\RequestWorkflow\PreValidator\PreValidationRunner;
use Sulu\Content\Application\RequestWorkflow\PreValidator\RequestWorkflowPreValidatorInterface;
use Sulu\Content\Application\RequestWorkflow\RequestWorkflow;
use Sulu\Content\Application\RequestWorkflow\RequestWorkflowResolverInterface;
use Sulu\Content\Application\RequestWorkflow\Validator\ValidationResult;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestPreValidationFailedException;
use Sulu\Content\Domain\Model\DimensionContentCollectionInterface;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequestDecisionMessage;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\Example;
use Sulu\Content\Tests\Application\ExampleTestBundle\Entity\ExampleDimensionContent;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

#[CoversClass(PreValidationRunner::class)]
class PreValidationRunnerTest extends TestCase
{
    use ProphecyTrait;

    public function testPassingChecksReturn(): void
    {
        $dimensionContent = $this->createDimensionContent();

        $this->createRunner($dimensionContent, new RequestWorkflow('review', [], 1, [], [
            'seo_required' => ['pre_validator' => $this->createPreValidator(ValidationResult::approve()), 'config' => []],
        ]))->run($dimensionContent);

        $this->expectNotToPerformAssertions();
    }

    public function testEveryCheckRunsAndTheFailureCarriesTheResultOfAllOfThem(): void
    {
        $dimensionContent = $this->createDimensionContent();

        $runner = $this->createRunner($dimensionContent, new RequestWorkflow('review', [], 1, [], [
            'seo_required' => [
                'pre_validator' => $this->createPreValidator(ValidationResult::reject(WorkflowTransitionRequestDecisionMessage::translated('seo.missing', ['fields' => 'title']))),
                'config' => [],
            ],
            'excerpt_required' => ['pre_validator' => $this->createPreValidator(ValidationResult::approve()), 'config' => []],
            'publish_required' => [
                'pre_validator' => $this->createPreValidator(ValidationResult::reject(WorkflowTransitionRequestDecisionMessage::translated('publish.missing'))),
                'config' => [],
            ],
        ]));

        try {
            $runner->run($dimensionContent);
            $this->fail('Expected the pre-validators to refuse the content.');
        } catch (WorkflowTransitionRequestPreValidationFailedException $exception) {
            $this->assertSame(
                [
                    [
                        'key' => 'seo_required',
                        'passed' => false,
                        'messages' => [['key' => 'seo.missing', 'parameters' => ['fields' => 'title'], 'text' => null]],
                    ],
                    ['key' => 'excerpt_required', 'passed' => true, 'messages' => []],
                    [
                        'key' => 'publish_required',
                        'passed' => false,
                        'messages' => [['key' => 'publish.missing', 'parameters' => [], 'text' => null]],
                    ],
                ],
                $exception->getResponseData()['preValidationResults'],
                'A later check still runs after an earlier one failed, so the author sees every open point at once.',
            );
            $this->assertSame('1', $exception->getResponseData()['id'] ?? null);
        }
    }

    public function testContentWithoutAWorkflowIsLetThrough(): void
    {
        $dimensionContent = $this->createDimensionContent();

        $this->createRunner($dimensionContent, null)->run($dimensionContent);

        $this->expectNotToPerformAssertions();
    }

    public function testChecksGetTheContentMergedFromTheCollection(): void
    {
        $dimensionContent = $this->createDimensionContent();
        $merged = $this->createDimensionContent();
        $collection = $this->prophesize(DimensionContentCollectionInterface::class)->reveal();

        $contentMerger = $this->prophesize(ContentMergerInterface::class);
        $contentMerger->merge($collection)->willReturn($merged);

        $preValidator = $this->prophesize(RequestWorkflowPreValidatorInterface::class);
        $preValidator->check(Argument::that(static fn (PreValidationContext $context): bool => $context->dimensionContent === $merged))
            ->shouldBeCalled()
            ->willReturn(ValidationResult::approve());

        $this->createRunner($dimensionContent, new RequestWorkflow('review', [], 1, [], [
            'seo_required' => ['pre_validator' => $preValidator->reveal(), 'config' => []],
        ]), $contentMerger->reveal())->run($dimensionContent, $collection);
    }

    /**
     * Merging is the costly part, so content outside every request workflow does not pay for it.
     */
    public function testContentWithoutAWorkflowIsNotMerged(): void
    {
        $dimensionContent = $this->createDimensionContent();

        $contentMerger = $this->prophesize(ContentMergerInterface::class);
        $contentMerger->merge(Argument::cetera())->shouldNotBeCalled();

        $this->createRunner($dimensionContent, null, $contentMerger->reveal())
            ->run($dimensionContent, $this->prophesize(DimensionContentCollectionInterface::class)->reveal());
    }

    /**
     * A command, a fixture or a consumer has no editor to tell what is missing. The admin check asks the
     * same runner, so it must agree with the transition.
     */
    public function testASystemCallWithoutAnAuthenticatedUserRunsNoCheck(): void
    {
        $dimensionContent = $this->createDimensionContent();

        $resolver = $this->prophesize(RequestWorkflowResolverInterface::class);
        $resolver->resolveForContent(Argument::any())->shouldNotBeCalled();

        $tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $tokenStorage->getToken()->willReturn(null);

        (new PreValidationRunner($tokenStorage->reveal(), $resolver->reveal(), $this->prophesize(ContentMergerInterface::class)->reveal()))
            ->run($dimensionContent);
    }

    public function testATokenWithoutASuluUserRunsNoCheck(): void
    {
        $dimensionContent = $this->createDimensionContent();

        $resolver = $this->prophesize(RequestWorkflowResolverInterface::class);
        $resolver->resolveForContent(Argument::any())->shouldNotBeCalled();

        $token = $this->prophesize(TokenInterface::class);
        $token->getUser()->willReturn(null);
        $tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $tokenStorage->getToken()->willReturn($token->reveal());

        (new PreValidationRunner($tokenStorage->reveal(), $resolver->reveal(), $this->prophesize(ContentMergerInterface::class)->reveal()))
            ->run($dimensionContent);
    }

    private function createPreValidator(ValidationResult $result): RequestWorkflowPreValidatorInterface
    {
        $preValidator = $this->prophesize(RequestWorkflowPreValidatorInterface::class);
        $preValidator->check(Argument::type(PreValidationContext::class))->willReturn($result);

        return $preValidator->reveal();
    }

    private function createRunner(
        ExampleDimensionContent $dimensionContent,
        ?RequestWorkflow $workflow,
        ?ContentMergerInterface $contentMerger = null,
    ): PreValidationRunner {
        $resolver = $this->prophesize(RequestWorkflowResolverInterface::class);
        $resolver->resolveForContent($dimensionContent)->willReturn($workflow);

        $token = $this->prophesize(TokenInterface::class);
        $token->getUser()->willReturn($this->prophesize(UserInterface::class)->reveal());
        $tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $tokenStorage->getToken()->willReturn($token->reveal());

        return new PreValidationRunner($tokenStorage->reveal(), $resolver->reveal(), $contentMerger ?? $this->prophesize(ContentMergerInterface::class)->reveal());
    }

    private function createDimensionContent(): ExampleDimensionContent
    {
        $example = new Example();
        (new \ReflectionClass($example))->getProperty('id')->setValue($example, '1');

        $dimensionContent = new ExampleDimensionContent($example);
        $dimensionContent->setLocale('en');

        return $dimensionContent;
    }
}
