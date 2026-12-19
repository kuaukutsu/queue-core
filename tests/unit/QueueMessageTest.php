<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests\unit;

use InvalidArgumentException;
use kuaukutsu\queue\core\internal\QueuePayload;
use kuaukutsu\queue\core\QueueContext;
use kuaukutsu\queue\core\QueueMessage;
use kuaukutsu\queue\core\QueueTask;
use kuaukutsu\queue\core\tests\stub\Person;
use kuaukutsu\queue\core\tests\stub\Schema;
use kuaukutsu\queue\core\tests\stub\Task;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Core\Exception\SkipTest;
use Testo\Data\DataProvider;
use Testo\Data\DataSet;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(QueueMessage::class)]
#[Covers(QueuePayload::class)]
final class QueueMessageTest
{
    // Base64 of igbinary_serialize([new QueueTask(Task::class), QueueContext::make(Schema::test)]).
    private const string LEGACY_MESSAGE_V2 = 'AAAAAhQCBgAXHmt1YXVrdXRzdVxxdWV1ZVxjb3JlXFF1ZXVlVGFzaxQDEQR1dWlkESQw'
        . 'MWEyOGNmZS02NzMyLTcwOGYtOGQ4Yy03YTdiZGEyYjdlYWMRBnRhcmdldBEka3VhdWt1dHN1XHF1ZXVlXGNvcmVcdGVzdHNcc3R1YlxU'
        . 'YXNrEQlhcmd1bWVudHMUAAYBFyFrdWF1a3V0c3VccXVldWVcY29yZVxRdWV1ZUNvbnRleHQUBREHYXR0ZW1wdAYBEQd0aW1lb3V0BgARCn'
        . 'JvdXRpbmdLZXkRBHRlc3QRCWNyZWF0ZWRBdBEZMjAyNi0xMi0xOVQwNjozMDoxMiswMDowMBEIZXh0ZXJuYWwUAA==';

    public function writesTheExistingNativePhpFormat(): void
    {
        $task = new QueueTask(Task::class, ['payload' => ['name' => 'Ada']]);
        $context = QueueContext::make(Schema::test)->incrAttempt()->withTimeout(20);

        $message = QueueMessage::makeMessage($task, $context);

        Assert::same($message, serialize([$task, $context]));
    }

    #[DataSet([false], 'native decoding by default')]
    #[DataSet([true], 'native decoding with legacy enabled')]
    public function readsExistingNativePhpMessages(bool $allowLegacy): void
    {
        $arguments = ['payload' => ['flags' => [false, 0, null]]];
        $external = ['trace' => ['id' => 'request-1', 'sampled' => true]];
        $task = new QueueTask(Task::class, $arguments);
        $context = QueueContext::make(Schema::test)->withExternal($external)->incrAttempt(3)->withTimeout(20);
        $message = serialize([$task, $context]);

        $restored = QueueMessage::makeFromMessage($message, [], $allowLegacy);

        Assert::same($restored->task->getUuid(), $task->getUuid());
        Assert::same($restored->task->target, Task::class);
        Assert::same($restored->task->arguments, $arguments);
        Assert::same($restored->context->external, $external);
        Assert::same($restored->context->attempt, 3);
        Assert::same($restored->context->timeout, 20);
        Assert::same($restored->context->routingKey, $context->routingKey);
        Assert::same($restored->context->createdAt, $context->createdAt);
    }

    public function restoresAllowlistedObjectsAndRetainsSharedDtoIdentity(): void
    {
        $person = new Person('Ada');
        $task = new QueueTask(Task::class, ['payload' => ['recipient' => $person, 'schema' => Schema::test]]);
        $context = QueueContext::make(Schema::test)->withExternal(['trace' => ['recipient' => $person]]);
        $message = serialize([$task, $context]);

        $restored = QueueMessage::makeFromMessage($message, [Person::class, Schema::class]);

        $recipient = $restored->task->arguments['payload']['recipient'];
        Assert::instanceOf($recipient, Person::class);
        Assert::same($recipient->name, 'Ada');
        Assert::same($restored->task->arguments['payload']['schema'], Schema::test);
        Assert::same($restored->context->external['trace']['recipient'], $recipient);
    }

    #[DataSet([true], 'DTO in task arguments')]
    #[DataSet([false], 'DTO in context attributes')]
    public function rejectsNestedDtoWithoutAllowlist(bool $inTask): never
    {
        $person = new Person('Ada');
        $task = new QueueTask(Task::class, $inTask ? ['payload' => ['recipient' => $person]] : []);
        $context = QueueContext::make(Schema::test)->withExternal($inTask ? [] : ['trace' => ['recipient' => $person]]);
        $message = serialize([$task, $context]);
        Expect::exception(InvalidArgumentException::class);

        QueueMessage::makeFromMessage($message);
    }

    public function rejectsNestedEnumUnlessItIsAllowlisted(): never
    {
        $task = new QueueTask(Task::class, ['payload' => ['schema' => Schema::test]]);
        $message = serialize([$task, QueueContext::make(Schema::test)]);
        Expect::exception(InvalidArgumentException::class);

        QueueMessage::makeFromMessage($message, [Person::class]);
    }

    public function roundTripsRecursiveArrayArguments(): void
    {
        $metadata = ['requestId' => 'request-1'];
        $metadata['self'] = &$metadata;
        $task = new QueueTask(Task::class, ['metadata' => &$metadata]);
        $message = serialize([$task, QueueContext::make(Schema::test)]);

        $restored = QueueMessage::makeFromMessage($message);

        $restoredMetadata = $restored->task->arguments['metadata'];
        Assert::same($restoredMetadata['requestId'], 'request-1');
        $restoredMetadata['self']['requestId'] = 'request-2';
        Assert::same($restoredMetadata['self']['self']['requestId'], 'request-2');
    }

    public function keysEachTaskAttemptByAttemptNumberAndTaskUuid(): void
    {
        $task = new QueueTask(Task::class);
        $otherTask = new QueueTask(Task::class);
        $context = QueueContext::make(Schema::test);

        $firstAttempt = new QueueMessage($task, $context);
        $retry = new QueueMessage($task, $context->incrAttempt());
        $otherMessage = new QueueMessage($otherTask, $context);

        Assert::same($firstAttempt->getIdempotencyKey(), '1.' . $task->getUuid());
        Assert::same($retry->getIdempotencyKey(), '2.' . $task->getUuid());
        Assert::same($otherMessage->getIdempotencyKey(), '1.' . $otherTask->getUuid());
    }

    #[DataProvider('invalidNativeMessages')]
    #[Covers(QueueMessage::class)]
    #[Covers(QueuePayload::class)]
    #[Covers(QueueContext::class, '__unserialize')]
    #[Covers(QueueTask::class, '__unserialize')]
    public function rejectsInvalidNativeMessagesWithoutPhpDiagnostics(string $message): never
    {
        $this->expectInvalidMessage($message);
    }

    /** @return iterable<non-empty-string, array{string}> */
    public static function invalidNativeMessages(): iterable
    {
        $task = new QueueTask(Task::class);
        $context = QueueContext::make(Schema::test);
        $message = serialize([$task, $context]);

        yield 'empty message' => [''];
        yield 'serialized string' => [serialize('queue')];
        yield 'serialized null' => [serialize(null)];
        yield 'serialized false' => [serialize(false)];
        yield 'missing context' => [serialize([$task])];
        yield 'extra element' => [serialize([$task, $context, 'unused'])];
        yield 'named keys' => [serialize(['task' => $task, 'context' => $context])];
        yield 'nonconsecutive keys' => [serialize([0 => $task, 2 => $context])];
        yield 'reversed keys' => [serialize([1 => $context, 0 => $task])];
        yield 'reversed element types' => [serialize([$context, $task])];
        yield 'null context' => [serialize([$task, null])];
        yield 'truncated message' => [substr($message, 0, -1)];
        yield 'trailing bytes' => [$message . 'trailing'];

        foreach ([$task, $context] as $part) {
            $fields = $part->__serialize();
            foreach (array_keys($fields) as $name) {
                yield "missing $name" => [self::withFields($message, $part, array_diff_key($fields, [$name => null]))];
                yield "invalid $name type" => [
                    self::withFields($message, $part, array_replace($fields, [$name => null])),
                ];
            }
        }

        $taskFields = $task->__serialize();
        $invalidTaskFields = [
            'extra task field' => ['note' => 'unused'],
            'empty UUID' => ['uuid' => ''],
            'empty task target' => ['target' => ''],
            'positional task argument' => ['arguments' => ['Ada']],
        ];
        foreach ($invalidTaskFields as $label => $changes) {
            yield $label => [self::withFields($message, $task, array_replace($taskFields, $changes))];
        }

        $contextFields = $context->__serialize();
        $invalidContextFields = [
            'extra context field' => ['note' => 'unused'],
            'negative attempt' => ['attempt' => -1],
            'negative timeout' => ['timeout' => -1],
            'empty routing key' => ['routingKey' => ''],
            'empty creation time' => ['createdAt' => ''],
            'unnamed context attribute' => ['external' => ['' => 'request-1']],
        ];
        foreach ($invalidContextFields as $label => $changes) {
            yield $label => [self::withFields($message, $context, array_replace($contextFields, $changes))];
        }
    }

    #[DataSet([1], 'legacy version 1')]
    #[DataSet([2], 'legacy version 2')]
    public function readsTrustedLegacyMessagesWhenEnabled(int $version): void
    {
        if (!function_exists('igbinary_serialize') || !function_exists('igbinary_unserialize')) {
            throw new SkipTest('The igbinary encoder and decoder are required');
        }

        $task = new QueueTask(Task::class, ['payload' => ['recipient' => new Person('Ada')]]);
        $context = QueueContext::make(Schema::test)->incrAttempt(2);
        $message = self::legacyVersion(igbinary_serialize([$task, $context]), $version);

        $restored = QueueMessage::makeFromMessage($message, [], true);

        Assert::same($restored->task->getUuid(), $task->getUuid());
        Assert::same($restored->task->target, Task::class);
        $recipient = $restored->task->arguments['payload']['recipient'];
        Assert::instanceOf($recipient, Person::class);
        Assert::same($recipient->name, 'Ada');
        Assert::same(get_object_vars($restored->context), get_object_vars($context));
    }

    #[DataSet([1], 'legacy version 1')]
    #[DataSet([2], 'legacy version 2')]
    public function rejectsLegacyMessagesWithoutOptIn(int $version): never
    {
        $message = self::legacyVersion(self::legacyMessage(), $version);
        Expect::exception(InvalidArgumentException::class);

        QueueMessage::makeFromMessage($message);
    }

    public function rejectsTrustedLegacyMessagesWhenDecoderIsUnavailable(): never
    {
        if (function_exists('igbinary_unserialize')) {
            throw new SkipTest('The igbinary decoder must be unavailable');
        }

        $this->expectInvalidMessage(self::legacyMessage(), true);
    }

    public function rejectsTruncatedLegacyMessagesWithoutPhpDiagnostics(): never
    {
        if (!function_exists('igbinary_unserialize')) {
            throw new SkipTest('The igbinary decoder is required');
        }

        $this->expectInvalidMessage(substr(self::legacyMessage(), 0, -1), true);
    }

    public function rejectsTrustedLegacyMessagesWithExtraElements(): never
    {
        if (!function_exists('igbinary_serialize') || !function_exists('igbinary_unserialize')) {
            throw new SkipTest('The igbinary encoder and decoder are required');
        }

        $task = new QueueTask(Task::class);
        $context = QueueContext::make(Schema::test);
        $message = igbinary_serialize([$task, $context, 'unused']);
        Expect::exception(InvalidArgumentException::class);

        QueueMessage::makeFromMessage($message, [], true);
    }

    private static function legacyMessage(): string
    {
        if (function_exists('igbinary_serialize')) {
            return igbinary_serialize([new QueueTask(Task::class), QueueContext::make(Schema::test)]);
        }

        return base64_decode(self::LEGACY_MESSAGE_V2);
    }

    private static function legacyVersion(string $message, int $version): string
    {
        // These fields use the same igbinary representation in versions 1 and 2.
        return pack('N', $version) . substr($message, 4);
    }

    /** @param array<string, mixed> $fields */
    private static function withFields(string $message, QueueTask|QueueContext $part, array $fields): string
    {
        $className = $part::class;
        $object = sprintf('O:%d:"%s":%s', strlen($className), $className, substr(serialize($fields), 2));

        return str_replace(serialize($part), $object, $message);
    }

    private function expectInvalidMessage(string $message, bool $allowLegacy = false): never
    {
        $diagnostics = [];
        set_error_handler(static function (int $level, string $message) use (&$diagnostics): bool {
            $diagnostics[] = $message;

            return true;
        });
        Expect::exception(InvalidArgumentException::class);

        try {
            QueueMessage::makeFromMessage($message, [], $allowLegacy);
        } finally {
            restore_error_handler();
            Assert::same($diagnostics, []);
        }
    }
}
