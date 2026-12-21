<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\handler;

use InvalidArgumentException;
use kuaukutsu\queue\core\exception\FactoryException;
use kuaukutsu\queue\core\interceptor\InterceptorInterface;
use kuaukutsu\queue\core\QueueMessage;
use Psr\Container\ContainerExceptionInterface;
use Throwable;

/**
 * @api
 */
interface HandlerInterface
{
    /**
     * @param InterceptorInterface|class-string<InterceptorInterface> ...$interceptors
     * @throws InvalidArgumentException The name parameter must be of type string.
     * @throws ContainerExceptionInterface Error while resolving the entry.
     * @noinspection PhpDocSignatureInspection
     */
    public function withInterceptors(InterceptorInterface|string ...$interceptors): self;

    /**
     * @throws FactoryException Error while resolving the entry.
     * @throws Throwable while executing a deferred task.
     */
    public function handle(QueueMessage $message): void;
}
