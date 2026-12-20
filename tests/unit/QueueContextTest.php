<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests\unit;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use kuaukutsu\queue\core\QueueContext;
use kuaukutsu\queue\core\SchemaInterface;
use kuaukutsu\queue\core\tests\stub\Person;
use kuaukutsu\queue\core\tests\stub\Schema;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataSet;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(QueueContext::class)]
final class QueueContextTest
{
    public function createsFirstAttemptWithUtcTimestamp(): void
    {
        $context = QueueContext::make(Schema::test);
        $createdAt = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $context->createdAt);

        Assert::same($context->attempt, 1);
        Assert::same($context->timeout, 0);
        Assert::same($context->routingKey, Schema::test->getRoutingKey());
        Assert::same($context->external, []);
        Assert::instanceOf($createdAt, DateTimeImmutable::class);
        Assert::same($createdAt->getOffset(), 0);
    }

    public function rejectsEmptyRoutingKey(): never
    {
        $schema = new class implements SchemaInterface {
            public function getRoutingKey(): string
            {
                return '';
            }
        };
        Expect::exception(InvalidArgumentException::class);

        QueueContext::make($schema);
    }

    /** @param array<array-key, mixed> $external */
    #[DataSet([['trace' => 'request-1', 0 => 'value']], 'numeric external key')]
    #[DataSet([['trace' => 'request-1', '' => 'value']], 'empty external key')]
    public function rejectsUnnamedTopLevelExternalAttributes(array $external): never
    {
        $context = QueueContext::make(Schema::test);
        Expect::exception(InvalidArgumentException::class);

        $context->withExternal($external);
    }

    public function replacesExternalAttributesAndPreservesOtherFields(): void
    {
        $context = QueueContext::make(Schema::test)
            ->incrAttempt(3)
            ->withTimeout(15)
            ->withExternal(['requestId' => 'original']);
        $original = get_object_vars($context);
        $external = ['trace' => ['id' => 'replacement', 'recipients' => [new Person('Ada')]]];

        $updated = $context->withExternal($external);

        Assert::notSame($updated, $context);
        Assert::same(get_object_vars($updated), array_replace($original, ['external' => $external]));
        Assert::same(get_object_vars($context), $original);
    }

    public function rejectsNegativeTimeout(): never
    {
        $context = QueueContext::make(Schema::test);
        Expect::exception(InvalidArgumentException::class);

        $context->withTimeout(-1);
    }

    #[DataSet([0], 'zero timeout')]
    #[DataSet([30], 'positive timeout')]
    public function replacesTimeoutAndPreservesOtherFields(int $timeout): void
    {
        $context = QueueContext::make(Schema::test)
            ->incrAttempt(3)
            ->withTimeout(15)
            ->withExternal(['trace' => ['id' => 'request-1']]);
        $original = get_object_vars($context);

        $updated = $context->withTimeout($timeout);

        Assert::notSame($updated, $context);
        Assert::same(get_object_vars($updated), array_replace($original, ['timeout' => $timeout]));
        Assert::same(get_object_vars($context), $original);
    }

    public function rejectsNegativeAttempt(): never
    {
        $context = QueueContext::make(Schema::test);
        Expect::exception(InvalidArgumentException::class);

        $context->incrAttempt(-1);
    }

    #[DataSet([null, 4], 'next attempt')]
    #[DataSet([0, 0], 'zero attempt')]
    #[DataSet([7, 7], 'specified attempt')]
    public function changesAttemptAndPreservesOtherFields(?int $attempt, int $expected): void
    {
        $context = QueueContext::make(Schema::test)
            ->incrAttempt(3)
            ->withTimeout(15)
            ->withExternal(['trace' => ['id' => 'request-1']]);
        $original = get_object_vars($context);

        $updated = $context->incrAttempt($attempt);

        Assert::notSame($updated, $context);
        Assert::same(get_object_vars($updated), array_replace($original, ['attempt' => $expected]));
        Assert::same(get_object_vars($context), $original);
    }

    public function preservesEveryFieldThroughSerialization(): void
    {
        $external = ['trace' => ['id' => 'request-1', 'flags' => [true, 0, null]]];
        $context = QueueContext::make(Schema::test)->incrAttempt(3)->withTimeout(15)->withExternal($external);
        $expected = [
            'attempt' => 3,
            'timeout' => 15,
            'routingKey' => Schema::test->getRoutingKey(),
            'createdAt' => $context->createdAt,
            'external' => $external,
        ];

        $restored = unserialize(serialize($context), ['allowed_classes' => [QueueContext::class]]);

        Assert::instanceOf($restored, QueueContext::class);
        Assert::same(get_object_vars($restored), $expected);
        Assert::same($context->__serialize(), $expected);
    }

    public function restoresZeroAttemptFromSerializedContext(): void
    {
        $context = QueueContext::make(Schema::test);
        $serialized = str_replace('s:7:"attempt";i:1;', 's:7:"attempt";i:0;', serialize($context));

        $restored = unserialize($serialized, ['allowed_classes' => [QueueContext::class]]);

        Assert::same($restored->attempt, 0);
    }
}
