<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests;

use InvalidArgumentException;
use kuaukutsu\queue\core\QueueContext;
use kuaukutsu\queue\core\QueueMessage;
use kuaukutsu\queue\core\QueueTask;
use kuaukutsu\queue\core\tests\stub\Person;
use kuaukutsu\queue\core\tests\stub\Schema;
use kuaukutsu\queue\core\tests\stub\Task;
use Testo\Assert;
use Testo\Expect;
use Testo\Test;

#[Test]
final class MarshallerTest
{
    public function marshall(): void
    {
        $task = new QueueTask(Task::class, ['person' => new Person('test')]);
        $message = QueueMessage::makeMessage(
            $task,
            QueueContext::make(Schema::test),
        );

        Assert::string($message)->contains(Task::class);
        Assert::string($message)->contains($task->getUuid());
    }

    public function unmarshall(): void
    {
        $task = new QueueTask(Task::class, ['person' => new Person('test')]);
        $message = QueueMessage::makeMessage(
            $task,
            QueueContext::make(Schema::test),
        );

        $queueMessage = QueueMessage::makeFromMessage($message, allowedClasses: [Person::class]);
        Assert::same($queueMessage->task->getUuid(), $task->getUuid());
    }

    public function unmarshallMessageEmpty(): never
    {
        Expect::exception(InvalidArgumentException::class);

        QueueMessage::makeFromMessage('');
    }

    public function unmarshallMessageNotValid(): never
    {
        Expect::exception(InvalidArgumentException::class);

        QueueMessage::makeFromMessage(serialize(''));
    }
}
