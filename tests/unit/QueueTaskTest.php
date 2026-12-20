<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests\unit;

use InvalidArgumentException;
use kuaukutsu\queue\core\exception\UnsupportedException;
use kuaukutsu\queue\core\QueueTask;
use kuaukutsu\queue\core\tests\stub\Person;
use kuaukutsu\queue\core\tests\stub\Task;
use Ramsey\Uuid\Uuid;
use Testo\Assert;
use Testo\Data\DataSet;
use Testo\Expect;
use Testo\Test;

#[Test]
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

    public function rejectsEmptyTarget(): never
    {
        Expect::exception(InvalidArgumentException::class);

        new QueueTask('');
    }

    /** @param array<array-key, mixed> $arguments */
    #[DataSet([['recipient' => 'Ada', 0 => 'value']], 'numeric argument key')]
    #[DataSet([['recipient' => 'Ada', '' => 'value']], 'empty argument key')]
    public function rejectsUnnamedTopLevelArguments(array $arguments): never
    {
        Expect::exception(InvalidArgumentException::class);

        new QueueTask(Task::class, $arguments);
    }

    public function acceptsDeferredTargetWithoutAutoloadingIt(): void
    {
        $target = __NAMESPACE__ . '\\DeferredTaskFromAnotherWorker';
        $autoloaded = false;
        $loader = static function (string $class) use ($target, &$autoloaded): void {
            if ($class === $target) {
                $autoloaded = true;
            }
        };
        spl_autoload_register($loader, prepend: true);

        try {
            $task = new QueueTask($target);
        } finally {
            spl_autoload_unregister($loader);
        }

        Assert::same($task->target, $target);
        Assert::false($autoloaded);
    }

    public function acceptsDtoInNestedArgumentList(): void
    {
        $arguments = ['recipients' => [new Person('Ada')]];

        $task = new QueueTask(Task::class, $arguments);

        Assert::same($task->arguments, $arguments);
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

    public function rejectsDeprecatedSerialize(): never
    {
        $task = new QueueTask(Task::class);
        Expect::exception(UnsupportedException::class);

        $task->serialize();
    }

    public function rejectsDeprecatedUnserialize(): never
    {
        $task = new QueueTask(Task::class);
        $payload = serialize($task);
        Expect::exception(UnsupportedException::class);

        $task->unserialize($payload);
    }
}
