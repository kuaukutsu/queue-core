<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\interceptor;

use Amp\Cache\Cache;
use Amp\Sync\KeyedMutex;
use kuaukutsu\queue\core\handler\HandlerInterface;
use kuaukutsu\queue\core\QueueMessage;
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
     * @throws Throwable If locking, caching, or downstream handling fails.
     */
    #[Override]
    public function intercept(QueueMessage $message, HandlerInterface $handler): void
    {
        $uuid = $message->task->getUuid();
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
    }
}
