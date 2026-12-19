<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests\unit;

use kuaukutsu\queue\core\exception\UnsupportedException;
use kuaukutsu\queue\core\internal\SerializableDeprecated;
use kuaukutsu\queue\core\QueueTask;
use kuaukutsu\queue\core\tests\stub\Task;
use Ramsey\Uuid\Uuid;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(QueueTask::class)]
final class QueueTaskTest
{
    public function assignsDistinctUuidsAndDefaultsToEmptyArguments(): void
    {
        $first = new QueueTask(Task::class);
        $second = new QueueTask(Task::class);

        Assert::true(Uuid::isValid($first->getUuid()));
        Assert::true(Uuid::isValid($second->getUuid()));
        Assert::notSame($first->getUuid(), $second->getUuid());
        Assert::same($first->target, Task::class);
        Assert::same($first->arguments, []);
    }

    public function preservesTargetUuidAndNestedArgumentsThroughSerialization(): void
    {
        $arguments = ['payload' => ['name' => 'Ada', 'flags' => [false, 1, null]]];
        $task = new QueueTask(Task::class, $arguments);

        $restored = unserialize(serialize($task), ['allowed_classes' => [QueueTask::class]]);

        Assert::instanceOf($restored, QueueTask::class);
        Assert::same($restored->getUuid(), $task->getUuid());
        Assert::same($restored->target, Task::class);
        Assert::same($restored->arguments, $arguments);
        Assert::same($task->__serialize(), [
            'uuid' => $task->getUuid(),
            'target' => Task::class,
            'arguments' => $arguments,
        ]);
    }

    #[Covers(SerializableDeprecated::class)]
    public function rejectsDeprecatedSerialize(): never
    {
        $task = new QueueTask(Task::class);
        Expect::exception(UnsupportedException::class);

        $task->serialize();
    }

    #[Covers(SerializableDeprecated::class)]
    public function rejectsDeprecatedUnserialize(): never
    {
        $task = new QueueTask(Task::class);
        $payload = serialize($task);
        Expect::exception(UnsupportedException::class);

        $task->unserialize($payload);
    }
}
