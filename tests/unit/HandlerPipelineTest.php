<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests\unit;

use kuaukutsu\queue\core\exception\FactoryException;
use kuaukutsu\queue\core\handler\Pipeline;
use kuaukutsu\queue\core\QueueContext;
use kuaukutsu\queue\core\QueueMessage;
use kuaukutsu\queue\core\QueueTask;
use kuaukutsu\queue\core\tests\stub\Schema;
use kuaukutsu\queue\core\tests\unit\Fixture\Events;
use kuaukutsu\queue\core\tests\unit\Fixture\ReplaceContinuationInterceptor;
use kuaukutsu\queue\core\tests\unit\Fixture\Task;
use kuaukutsu\queue\core\tests\unit\Fixture\TracingClassInterceptor;
use kuaukutsu\queue\core\tests\unit\Fixture\TracingInterceptor;
use kuaukutsu\queue\core\tests\unit\Stub\FactorySpy;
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
        $events = new Events();
        $factory = new FactorySpy($events);
        $pipeline = new Pipeline($factory);
        $message = new QueueMessage(new QueueTask(Task::class, ['value' => 7]), QueueContext::make(Schema::test));

        $pipeline->withInterceptors(
            new TracingInterceptor('first', $events),
            new TracingInterceptor('second', $events),
        )->handle($message);

        Assert::same($events->events, ['first:before', 'second:before', 'task:7:test', 'second:after', 'first:after']);
        Assert::same($factory->calls, [[Task::class, ['value' => 7]]]);
    }

    public function startsEachDeliveryAtTheFirstInterceptor(): void
    {
        $events = new Events();
        $factory = new FactorySpy($events);
        $message = new QueueMessage(new QueueTask(Task::class, ['value' => 4]), QueueContext::make(Schema::test));
        $pipeline = (new Pipeline($factory))->withInterceptors(
            new TracingInterceptor('first', $events),
            new TracingInterceptor('second', $events),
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
        $events = new Events();
        $factory = new FactorySpy($events);
        $message = new QueueMessage(new QueueTask(Task::class, ['value' => 4]), QueueContext::make(Schema::test));

        (new Pipeline($factory))->withInterceptors(
            new TracingInterceptor('stop', $events, continue: false),
            new TracingInterceptor('never', $events),
        )->handle($message);

        Assert::same($events->events, ['stop:before']);
        Assert::same($factory->calls, []);
    }

    public function resolvesInterceptorClassesAndKeepsTheOriginalPipelineUnconfigured(): void
    {
        $events = new Events();
        $factory = new FactorySpy($events);
        $pipeline = new Pipeline($factory);
        $message = new QueueMessage(new QueueTask(Task::class, ['value' => 2]), QueueContext::make(Schema::test));

        $configured = $pipeline->withInterceptors(TracingClassInterceptor::class);
        $configured->handle($message);
        $pipeline->handle($message);

        Assert::same($factory->calls, [
            [TracingClassInterceptor::class, []],
            [Task::class, ['value' => 2]],
            [Task::class, ['value' => 2]],
        ]);
        Assert::same($events->events, ['class:before', 'task:2:test', 'class:after', 'task:2:test']);
    }

    public function wrapsFactoryFailuresAndPreservesTheirCause(): never
    {
        $cause = new RuntimeException('factory failed', 47);
        $factory = new FactorySpy(new Events(), failure: $cause);
        $message = new QueueMessage(new QueueTask(Task::class), QueueContext::make(Schema::test));

        Expect::exception(FactoryException::class)
            ->withPrevious(RuntimeException::class, static fn($previous) => $previous->withCode(47));

        (new Pipeline($factory))->handle($message);
    }

    public function startsAReplacementChainAtItsFirstInterceptorWhenCalledOnAContinuation(): void
    {
        $events = new Events();
        $factory = new FactorySpy($events);
        $message = new QueueMessage(new QueueTask(Task::class), QueueContext::make(Schema::test));

        (new Pipeline($factory))
            ->withInterceptors(new ReplaceContinuationInterceptor($events))
            ->handle($message);

        Assert::same($events->events, [
            'outer:before',
            'replacement:before',
            'task:0:test',
            'replacement:after',
            'outer:after',
        ]);
    }

    public function rejectsAnIncompatibleTaskTargetBeforeCallingTheFactory(): void
    {
        $factory = new FactorySpy(new Events());
        $message = new QueueMessage(new QueueTask(stdClass::class), QueueContext::make(Schema::test));

        Expect::exception(FactoryException::class);

        try {
            (new Pipeline($factory))->handle($message);
        } catch (FactoryException $exception) {
            Assert::same($factory->calls, []);
            throw $exception;
        }
    }
}
