<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests\unit;

use DateTimeImmutable;
use DateTimeInterface;
use kuaukutsu\queue\core\QueueContext;
use kuaukutsu\queue\core\tests\stub\Schema;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataSet;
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

    public function replacesExternalAttributesAndPreservesOtherFields(): void
    {
        $context = QueueContext::make(Schema::test)
            ->incrAttempt(3)
            ->withTimeout(15)
            ->withExternal(['requestId' => 'original']);
        $original = get_object_vars($context);
        $external = ['trace' => ['id' => 'replacement', 'sampled' => true]];

        $updated = $context->withExternal($external);

        Assert::notSame($updated, $context);
        Assert::same(get_object_vars($updated), array_replace($original, ['external' => $external]));
        Assert::same(get_object_vars($context), $original);
    }

    public function replacesTimeoutAndPreservesOtherFields(): void
    {
        $context = QueueContext::make(Schema::test)
            ->incrAttempt(3)
            ->withExternal(['trace' => ['id' => 'request-1']]);
        $original = get_object_vars($context);

        $updated = $context->withTimeout(30);

        Assert::notSame($updated, $context);
        Assert::same(get_object_vars($updated), array_replace($original, ['timeout' => 30]));
        Assert::same(get_object_vars($context), $original);
    }

    #[DataSet([null, 4], 'next attempt')]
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
