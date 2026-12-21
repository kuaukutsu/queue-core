<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\interceptor;

use kuaukutsu\queue\core\handler\HandlerInterface;
use kuaukutsu\queue\core\QueueMessage;
use Throwable;

/**
 * @api
 */
interface InterceptorInterface
{
    /**
     * @throws Throwable while executing a deferred task.
     */
    public function intercept(QueueMessage $message, HandlerInterface $handler): void;
}
