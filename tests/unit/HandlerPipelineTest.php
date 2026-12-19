<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests\unit;

use kuaukutsu\queue\core\exception\FactoryException;
use kuaukutsu\queue\core\handler\FactoryInterface;
use kuaukutsu\queue\core\handler\HandlerInterface;
use kuaukutsu\queue\core\handler\Pipeline;
use kuaukutsu\queue\core\interceptor\InterceptorInterface;
use kuaukutsu\queue\core\QueueContext;
use kuaukutsu\queue\core\QueueMessage;
use kuaukutsu\queue\core\QueueTask;
use kuaukutsu\queue\core\TaskInterface;
use kuaukutsu\queue\core\tests\stub\Schema;
use RuntimeException;
use stdClass;
use Testo\Assert;
use Testo\Expect;
use Testo\Test;

#[Test]
final class HandlerPipelineTest
{
    public function runsInterceptorsInOrderThenInvokesTheResolvedTask(): void
    {
        $events = new PipelineTestEvents();
        $factory = new PipelineTestFactory($events);
        $pipeline = new Pipeline($factory);
        $message = new QueueMessage(new QueueTask(PipelineTestTask::class, ['value' => 7]), QueueContext::make(Schema::test));

        $pipeline->withInterceptors(
            new PipelineTestInterceptor('first', $events),
            new PipelineTestInterceptor('second', $events),
        )->handle($message);

        Assert::same($events->events, ['first:before', 'second:before', 'task:7:test', 'second:after', 'first:after']);
        Assert::same($factory->calls, [[PipelineTestTask::class, ['value' => 7]]]);
    }

    public function startsEachDeliveryAtTheFirstInterceptor(): void
    {
        $events = new PipelineTestEvents();
        $factory = new PipelineTestFactory($events);
        $message = new QueueMessage(new QueueTask(PipelineTestTask::class, ['value' => 4]), QueueContext::make(Schema::test));
        $pipeline = (new Pipeline($factory))->withInterceptors(
            new PipelineTestInterceptor('first', $events),
            new PipelineTestInterceptor('second', $events),
        );

        $pipeline->handle($message);
        $pipeline->handle($message);

        Assert::same($events->events, [
            'first:before', 'second:before', 'task:4:test', 'second:after', 'first:after',
            'first:before', 'second:before', 'task:4:test', 'second:after', 'first:after',
        ]);
    }

    public function stopsWhenAnInterceptorDoesNotContinue(): void
    {
        $events = new PipelineTestEvents();
        $factory = new PipelineTestFactory($events);
        $message = new QueueMessage(new QueueTask(PipelineTestTask::class, ['value' => 4]), QueueContext::make(Schema::test));

        (new Pipeline($factory))->withInterceptors(
            new PipelineTestInterceptor('stop', $events, continue: false),
            new PipelineTestInterceptor('never', $events),
        )->handle($message);

        Assert::same($events->events, ['stop:before']);
        Assert::same($factory->calls, []);
    }

    public function resolvesInterceptorClassesAndKeepsTheOriginalPipelineUnconfigured(): void
    {
        $events = new PipelineTestEvents();
        $factory = new PipelineTestFactory($events);
        $pipeline = new Pipeline($factory);
        $message = new QueueMessage(new QueueTask(PipelineTestTask::class, ['value' => 2]), QueueContext::make(Schema::test));

        $configured = $pipeline->withInterceptors(PipelineTestClassInterceptor::class);
        $configured->handle($message);
        $pipeline->handle($message);

        Assert::same($factory->calls, [
            [PipelineTestClassInterceptor::class, []],
            [PipelineTestTask::class, ['value' => 2]],
            [PipelineTestTask::class, ['value' => 2]],
        ]);
        Assert::same($events->events, ['class:before', 'task:2:test', 'class:after', 'task:2:test']);
    }

    public function wrapsFactoryFailuresAndPreservesTheirCause(): never
    {
        $cause = new RuntimeException('factory failed', 47);
        $factory = new PipelineTestFactory(new PipelineTestEvents(), failure: $cause);
        $message = new QueueMessage(new QueueTask(PipelineTestTask::class), QueueContext::make(Schema::test));

        Expect::exception(FactoryException::class)
            ->withPrevious(RuntimeException::class, static fn($previous) => $previous->withCode(47));

        (new Pipeline($factory))->handle($message);
    }

    public function startsAReplacementChainAtItsFirstInterceptorWhenCalledOnAContinuation(): void
    {
        $events = new PipelineTestEvents();
        $factory = new PipelineTestFactory($events);
        $message = new QueueMessage(new QueueTask(PipelineTestTask::class), QueueContext::make(Schema::test));

        (new Pipeline($factory))
            ->withInterceptors(new PipelineTestReplaceContinuationInterceptor($events))
            ->handle($message);

        Assert::same($events->events, [
            'outer:before',
            'replacement:before',
            'task:0:test',
            'replacement:after',
            'outer:after',
        ]);
    }

    public function rejectsAnIncompatibleTaskTargetBeforeCallingTheFactory(): never
    {
        $factory = new PipelineTestFactory(new PipelineTestEvents());
        $message = new QueueMessage(new QueueTask(stdClass::class), QueueContext::make(Schema::test));

        Expect::exception(FactoryException::class);

        (new Pipeline($factory))->handle($message);
    }
}

final class PipelineTestEvents
{
    /** @var list<string> */
    public array $events = [];
}

final class PipelineTestFactory implements FactoryInterface
{
    /** @var list<array{string, array}> */
    public array $calls = [];

    public function __construct(
        private PipelineTestEvents $events,
        private ?RuntimeException $failure = null,
        private ?object $result = null,
    ) {
    }

    public function make(string $name, array $parameters = []): object
    {
        $this->calls[] = [$name, $parameters];

        if ($this->failure !== null) {
            throw $this->failure;
        }

        if ($name === PipelineTestClassInterceptor::class) {
            return new PipelineTestClassInterceptor($this->events);
        }

        return $this->result ?? new PipelineTestTask($this->events, $parameters['value'] ?? 0);
    }
}

final class PipelineTestTask implements TaskInterface
{
    public function __construct(private PipelineTestEvents $events, private int $value = 0)
    {
    }

    public function handle(QueueContext $context): void
    {
        $this->events->events[] = 'task:' . $this->value . ':' . $context->routingKey;
    }
}

final class PipelineTestInterceptor implements InterceptorInterface
{
    public function __construct(private string $name, private PipelineTestEvents $events, private bool $continue = true)
    {
    }

    public function intercept(QueueMessage $message, \kuaukutsu\queue\core\handler\HandlerInterface $handler): void
    {
        $this->events->events[] = $this->name . ':before';

        if ($this->continue) {
            $handler->handle($message);
            $this->events->events[] = $this->name . ':after';
        }
    }
}

final class PipelineTestClassInterceptor implements InterceptorInterface
{
    public function __construct(private PipelineTestEvents $events)
    {
    }

    public function intercept(QueueMessage $message, \kuaukutsu\queue\core\handler\HandlerInterface $handler): void
    {
        $this->events->events[] = 'class:before';
        $handler->handle($message);
        $this->events->events[] = 'class:after';
    }
}

final readonly class PipelineTestReplaceContinuationInterceptor implements InterceptorInterface
{
    public function __construct(private PipelineTestEvents $events)
    {
    }

    public function intercept(QueueMessage $message, HandlerInterface $handler): void
    {
        $this->events->events[] = 'outer:before';
        $handler->withInterceptors(new PipelineTestInterceptor('replacement', $this->events))->handle($message);
        $this->events->events[] = 'outer:after';
    }
}
