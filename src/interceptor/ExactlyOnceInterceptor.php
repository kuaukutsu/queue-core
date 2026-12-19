<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\interceptor;

use Amp\Cache\Cache;
use Amp\Sync\KeyedMutex;
use Fiber;
use kuaukutsu\queue\core\handler\HandlerInterface;
use kuaukutsu\queue\core\QueueMessage;
use LogicException;
use Override;
use Throwable;

/**
 * @api
 */
final readonly class ExactlyOnceInterceptor implements InterceptorInterface
{
    /**
     * @param non-negative-int $ttl Time in seconds. Default 10 min.
     */
    public function __construct(
        private Cache $cache,
        private KeyedMutex $mutex,
        private int $ttl = 600,
    ) {
    }

    /**
     * Suppresses repeated execution of the same task UUID while its success marker is cached.
     *
     * @throws LogicException If this execution context is already processing the UUID with the same mutex.
     * @throws Throwable If locking, caching, or downstream handling fails.
     */
    #[Override]
    public function intercept(QueueMessage $message, HandlerInterface $handler): void
    {
        /** @var array<string, null> $activeCalls */
        static $activeCalls = [];

        $uuid = $message->task->getUuid();
        $fiber = Fiber::getCurrent();
        $executionId = $fiber === null ? 'main' : sprintf('fiber:%d', spl_object_id($fiber));
        $guardKey = sprintf('%s:%d:%s', $executionId, spl_object_id($this->mutex), $uuid);

        if (array_key_exists($guardKey, $activeCalls)) {
            throw new LogicException(
                sprintf('Reentrant ExactlyOnceInterceptor call for task UUID "%s" with the same mutex.', $uuid),
            );
        }

        $activeCalls[$guardKey] = null;

        try {
            $lock = $this->mutex->acquire($uuid);

            try {
                if ($this->cache->get($uuid) !== null) {
                    return;
                }

                $handler->handle($message);
                $this->cache->set($uuid, 1, $this->ttl);
            } finally {
                $lock->release();
            }
        } finally {
            unset($activeCalls[$guardKey]);
        }
    }
}
