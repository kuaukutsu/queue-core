<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests\unit;

use Amp\Cache\Cache;
use Amp\Sync\KeyedMutex;
use Amp\Sync\Lock;
use Closure;
use Fiber;
use kuaukutsu\queue\core\handler\HandlerInterface;
use kuaukutsu\queue\core\interceptor\ExactlyOnceInterceptor;
use kuaukutsu\queue\core\QueueContext;
use kuaukutsu\queue\core\QueueMessage;
use kuaukutsu\queue\core\QueueTask;
use kuaukutsu\queue\core\tests\stub\Schema;
use LogicException;
use RuntimeException;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Expect;
use Testo\Test;
use Throwable;

#[Test]
#[Covers(ExactlyOnceInterceptor::class)]
final class ExactlyOnceInterceptorTest
{
    public function cachesSuccessfulIdAndHoldsMutexThroughTheHandler(): void
    {
        $message = $this->message();
        $cache = new ExactlyOnceCacheFake();
        $mutex = new ExactlyOnceMutexFake();
        $handler = new ExactlyOnceHandlerSpy($mutex);

        (new ExactlyOnceInterceptor($cache, $mutex, ttl: 37))->intercept($message, $handler);

        Assert::same($cache->gets, [$message->task->getUuid()]);
        Assert::same($cache->sets, [[$message->task->getUuid(), 1, 37]]);
        Assert::same($mutex->keys, [$message->task->getUuid()]);
        Assert::same($mutex->releases, 1);
        Assert::same($handler->calls, 1);
        Assert::true($handler->lockWasHeld);
    }

    public function skipsDuplicateDeliveryAndStillReleasesMutex(): void
    {
        $message = $this->message();
        $cache = new ExactlyOnceCacheFake([$message->task->getUuid() => 1]);
        $mutex = new ExactlyOnceMutexFake();
        $handler = new ExactlyOnceHandlerSpy($mutex);

        (new ExactlyOnceInterceptor($cache, $mutex))->intercept($message, $handler);

        Assert::same($handler->calls, 0);
        Assert::same($cache->sets, []);
        Assert::same($mutex->keys, [$message->task->getUuid()]);
        Assert::same($mutex->releases, 1);
    }

    public function usesDifferentKeysAndDefaultTtlForSeparateTaskIds(): void
    {
        $first = $this->message();
        $second = $this->message();
        $cache = new ExactlyOnceCacheFake();
        $mutex = new ExactlyOnceMutexFake();
        $handler = new ExactlyOnceHandlerSpy($mutex);
        $interceptor = new ExactlyOnceInterceptor($cache, $mutex);

        $interceptor->intercept($first, $handler);
        $interceptor->intercept($second, $handler);

        Assert::notSame($first->task->getUuid(), $second->task->getUuid());
        Assert::same($cache->sets, [
            [$first->task->getUuid(), 1, 600],
            [$second->task->getUuid(), 1, 600],
        ]);
        Assert::same($mutex->keys, [$first->task->getUuid(), $second->task->getUuid()]);
        Assert::same($handler->calls, 2);
        Assert::same($mutex->releases, 2);
    }

    public function allowsSameTaskUuidWithADifferentMutexInTheSameExecutionContext(): void
    {
        $message = $this->message();
        $firstCache = new ExactlyOnceCacheFake();
        $secondCache = new ExactlyOnceCacheFake();
        $firstMutex = new ExactlyOnceMutexFake();
        $secondMutex = new ExactlyOnceMutexFake();
        $firstInterceptor = new ExactlyOnceInterceptor($firstCache, $firstMutex);
        $handler = new ExactlyOnceHandlerSpy($firstMutex);
        $handler->reenterWith = new ExactlyOnceInterceptor($secondCache, $secondMutex);

        $firstInterceptor->intercept($message, $handler);

        Assert::same($handler->calls, 2);
        Assert::same($handler->lockHeldStates, [true, true]);
        Assert::same($firstMutex->acquisitions, 1);
        Assert::same($secondMutex->acquisitions, 1);
        Assert::same($firstCache->sets, [[$message->task->getUuid(), 1, 600]]);
        Assert::same($secondCache->sets, [[$message->task->getUuid(), 1, 600]]);
    }

    public function allowsDifferentTaskUuidWithTheSameMutexInTheSameExecutionContext(): void
    {
        $message = $this->message();
        $nestedMessage = $this->message();
        $cache = new ExactlyOnceCacheFake();
        $mutex = new ExactlyOnceMutexFake();
        $interceptor = new ExactlyOnceInterceptor($cache, $mutex);
        $handler = new ExactlyOnceHandlerSpy($mutex);
        $handler->reenterWith = $interceptor;
        $handler->reenterMessage = $nestedMessage;

        $interceptor->intercept($message, $handler);

        Assert::notSame($message->task->getUuid(), $nestedMessage->task->getUuid());
        Assert::same($handler->calls, 2);
        Assert::same($mutex->acquisitions, 2);
        Assert::same($mutex->keys, [$message->task->getUuid(), $nestedMessage->task->getUuid()]);
        Assert::same($cache->sets, [
            [$nestedMessage->task->getUuid(), 1, 600],
            [$message->task->getUuid(), 1, 600],
        ]);
    }

    public function allowsIndependentFibersToAcquireTheSameTaskUuidWithTheSameMutex(): void
    {
        $message = $this->message();
        $cache = new ExactlyOnceCacheFake();
        $mutex = new ExactlyOnceFiberMutexFake();
        $interceptor = new ExactlyOnceInterceptor($cache, $mutex);
        $handler = new ExactlyOnceFiberHandler(suspendOnFirstCall: true);
        $secondFailure = null;
        $firstFiber = new Fiber(static function () use ($interceptor, $message, $handler): void {
            $interceptor->intercept($message, $handler);
        });
        $secondFiber = new Fiber(static function () use ($interceptor, $message, $handler, &$secondFailure): void {
            try {
                $interceptor->intercept($message, $handler);
            } catch (Throwable $failure) {
                $secondFailure = $failure;
            }
        });

        try {
            $firstFiber->start();
            $secondFiber->start();
        } finally {
            if ($firstFiber->isSuspended()) {
                $firstFiber->resume();
            }

            if ($secondFiber->isSuspended()) {
                $secondFiber->resume();
            }
        }

        Assert::same($mutex->keys, [$message->task->getUuid(), $message->task->getUuid()]);
        Assert::same($mutex->waitingAcquisitions, 1);
        Assert::same($mutex->releases, 2);
        Assert::null($secondFailure);
        Assert::same($handler->calls, 1);
        Assert::same($cache->sets, [[$message->task->getUuid(), 1, 600]]);
    }

    public function rejectsSameFiberReentryBeforeReacquiringAndClearsTheGuard(): void
    {
        $message = $this->message();
        $cache = new ExactlyOnceCacheFake();
        $mutex = new ExactlyOnceMutexFake();
        $interceptor = new ExactlyOnceInterceptor($cache, $mutex);
        $reentrantHandler = new ExactlyOnceFiberReentryHandler($interceptor, $message);
        $retryCache = new ExactlyOnceCacheFake();
        $retryInterceptor = new ExactlyOnceInterceptor($retryCache, $mutex);
        $retryHandler = new ExactlyOnceHandlerSpy($mutex);
        $fiber = new Fiber(static function () use ($interceptor, $message, $reentrantHandler, $retryInterceptor, $retryHandler): void {
            $interceptor->intercept($message, $reentrantHandler);
            $retryInterceptor->intercept($message, $retryHandler);
        });

        $fiber->start();

        Assert::instanceOf($reentrantHandler->failure, LogicException::class);
        Assert::same($mutex->acquisitions, 2);
        Assert::same($mutex->releases, 2);
        Assert::same($retryHandler->calls, 1);
        Assert::same($cache->sets, [[$message->task->getUuid(), 1, 600]]);
        Assert::same($retryCache->sets, [[$message->task->getUuid(), 1, 600]]);
    }

    public function releasesMutexAndPropagatesCacheReadFailure(): never
    {
        $message = $this->message();
        $cause = new RuntimeException('cache unavailable');
        $cache = new ExactlyOnceCacheFake(failure: $cause);
        $mutex = new ExactlyOnceMutexFake();
        $mutex->onRelease = static function () use ($mutex): void {
            Assert::same($mutex->releases, 1);
        };

        Expect::exception(RuntimeException::class);

        (new ExactlyOnceInterceptor($cache, $mutex))->intercept($message, new ExactlyOnceHandlerSpy($mutex));
    }

    public function releasesMutexAndPropagatesCacheWriteFailure(): never
    {
        $message = $this->message();
        $cause = new RuntimeException('cache unavailable');
        $cache = new ExactlyOnceCacheFake(writeFailure: $cause);
        $mutex = new ExactlyOnceMutexFake();
        $mutex->onRelease = static function () use ($mutex): void {
            Assert::same($mutex->releases, 1);
        };

        Expect::exception(RuntimeException::class);

        (new ExactlyOnceInterceptor($cache, $mutex))->intercept($message, new ExactlyOnceHandlerSpy($mutex));
    }

    public function retriesAfterDownstreamFailureOnlyAfterTheLockAndGuardAreReleased(): never
    {
        $message = $this->message();
        $cache = new ExactlyOnceCacheFake();
        $mutex = new ExactlyOnceMutexFake();
        $failedHandler = new ExactlyOnceHandlerSpy($mutex, new RuntimeException('handler failed'));
        $retryHandler = new ExactlyOnceHandlerSpy($mutex);
        $interceptor = new ExactlyOnceInterceptor($cache, $mutex);
        $mutex->onRelease = static function () use ($cache, $failedHandler, $message, $mutex, $retryHandler): void {
            if ($mutex->releases === 1) {
                Assert::same($cache->sets, []);
                Assert::same($failedHandler->lockHeldStates, [true]);

                return;
            }

            Assert::same($retryHandler->calls, 1);
            Assert::true($retryHandler->lockWasHeld);
            Assert::same($cache->sets, [[$message->task->getUuid(), 1, 600]]);
            Assert::same($mutex->releases, 2);
        };

        Expect::exception(RuntimeException::class);

        try {
            $interceptor->intercept($message, $failedHandler);
        } finally {
            $interceptor->intercept($message, $retryHandler);
        }
    }

    public function rejectsSameContextReentryBeforeReacquiringAndAllowsRetryAfterGuardCleanup(): never
    {
        $message = $this->message();
        $cache = new ExactlyOnceCacheFake();
        $mutex = new ExactlyOnceMutexFake();
        $interceptor = new ExactlyOnceInterceptor($cache, $mutex);
        $reentrantHandler = new ExactlyOnceHandlerSpy($mutex);
        $reentrantHandler->reenterWith = $interceptor;
        $retryHandler = new ExactlyOnceHandlerSpy($mutex);
        $mutex->onRelease = static function () use ($cache, $message, $mutex, $retryHandler): void {
            if ($mutex->releases === 1) {
                Assert::same($mutex->acquisitions, 1);
                Assert::same($cache->sets, []);

                return;
            }

            Assert::same($retryHandler->calls, 1);
            Assert::same($cache->sets, [[$message->task->getUuid(), 1, 600]]);
            Assert::same($mutex->releases, 2);
        };

        Expect::exception(LogicException::class);

        try {
            $interceptor->intercept($message, $reentrantHandler);
        } finally {
            $interceptor->intercept($message, $retryHandler);
        }
    }

    private function message(): QueueMessage
    {
        return new QueueMessage(new QueueTask(ExactlyOnceTask::class), QueueContext::make(Schema::test));
    }
}

final class ExactlyOnceCacheFake implements Cache
{
    /** @var list<string> */
    public array $gets = [];

    /** @var list<array{string, mixed, ?int}> */
    public array $sets = [];

    /** @param array<string, mixed> $values */
    public function __construct(
        private array $values = [],
        private ?RuntimeException $failure = null,
        private ?RuntimeException $writeFailure = null,
    ) {
    }

    public function get(string $key): mixed
    {
        $this->gets[] = $key;

        if ($this->failure !== null) {
            throw $this->failure;
        }

        return $this->values[$key] ?? null;
    }

    public function set(string $key, mixed $value, ?int $ttl = null): void
    {
        if ($this->writeFailure !== null) {
            throw $this->writeFailure;
        }

        $this->sets[] = [$key, $value, $ttl];
        $this->values[$key] = $value;
    }

    public function delete(string $key): ?bool
    {
        unset($this->values[$key]);

        return true;
    }
}

final class ExactlyOnceMutexFake implements KeyedMutex
{
    /** @var list<string> */
    public array $keys = [];

    public int $releases = 0;

    public int $acquisitions = 0;

    public ?Lock $lock = null;

    public ?Closure $onRelease = null;

    /** @var array<string, true> */
    private array $activeKeys = [];

    public function acquire(string $key): Lock
    {
        ++$this->acquisitions;

        if (isset($this->activeKeys[$key])) {
            throw new ExactlyOnceUnexpectedReacquire();
        }

        $this->activeKeys[$key] = true;
        $this->keys[] = $key;
        $this->lock = new Lock(function () use ($key): void {
            ++$this->releases;
            unset($this->activeKeys[$key]);

            if ($this->onRelease !== null) {
                ($this->onRelease)();
            }
        });

        return $this->lock;
    }
}

final class ExactlyOnceHandlerSpy implements HandlerInterface
{
    public int $calls = 0;

    public bool $lockWasHeld = false;

    /** @var list<bool> */
    public array $lockHeldStates = [];

    public ?ExactlyOnceInterceptor $reenterWith = null;

    public ?QueueMessage $reenterMessage = null;

    public function __construct(private ExactlyOnceMutexFake $mutex, private ?RuntimeException $firstFailure = null)
    {
    }

    public function withInterceptors(\kuaukutsu\queue\core\interceptor\InterceptorInterface|string ...$interceptors): self
    {
        return $this;
    }

    public function handle(QueueMessage $message): void
    {
        $this->calls++;
        $this->lockWasHeld = !($this->mutex->lock?->isReleased() ?? true);
        $this->lockHeldStates[] = $this->lockWasHeld;

        if ($this->reenterWith !== null) {
            $interceptor = $this->reenterWith;
            $nestedMessage = $this->reenterMessage ?? $message;
            $this->reenterWith = null;
            $this->reenterMessage = null;
            $interceptor->intercept($nestedMessage, $this);
        }

        if ($this->calls === 1 && $this->firstFailure !== null) {
            throw $this->firstFailure;
        }
    }
}

final class ExactlyOnceFiberMutexFake implements KeyedMutex
{
    /** @var list<string> */
    public array $keys = [];

    public int $waitingAcquisitions = 0;

    public int $releases = 0;

    private bool $held = false;

    public function acquire(string $key): Lock
    {
        $this->keys[] = $key;

        if ($this->held) {
            ++$this->waitingAcquisitions;
            Fiber::suspend();
        }

        $this->held = true;

        return new Lock(function (): void {
            ++$this->releases;
            $this->held = false;
        });
    }
}

final class ExactlyOnceFiberHandler implements HandlerInterface
{
    public int $calls = 0;

    public function __construct(private bool $suspendOnFirstCall = false)
    {
    }

    public function withInterceptors(\kuaukutsu\queue\core\interceptor\InterceptorInterface|string ...$interceptors): self
    {
        return $this;
    }

    public function handle(QueueMessage $message): void
    {
        ++$this->calls;

        if ($this->suspendOnFirstCall && $this->calls === 1) {
            Fiber::suspend();
        }
    }
}

final class ExactlyOnceFiberReentryHandler implements HandlerInterface
{
    public ?LogicException $failure = null;

    public function __construct(private ExactlyOnceInterceptor $interceptor, private QueueMessage $message)
    {
    }

    public function withInterceptors(\kuaukutsu\queue\core\interceptor\InterceptorInterface|string ...$interceptors): self
    {
        return $this;
    }

    public function handle(QueueMessage $message): void
    {
        try {
            $this->interceptor->intercept($this->message, $this);
        } catch (LogicException $failure) {
            $this->failure = $failure;
        }
    }
}

final class ExactlyOnceUnexpectedReacquire extends RuntimeException
{
}

final class ExactlyOnceTask
{
}
