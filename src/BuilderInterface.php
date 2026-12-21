<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core;

use Closure;
use kuaukutsu\queue\core\interceptor\InterceptorInterface;
use Psr\Container\ContainerExceptionInterface;
use Throwable;

/**
 * @api
 */
interface BuilderInterface
{
    /**
     * @param Closure(string|null, Throwable):void $catch
     */
    public function withCatch(Closure $catch): self;

    /**
     * @param InterceptorInterface|class-string<InterceptorInterface> ...$interceptors
     * @throws ContainerExceptionInterface
     * @noinspection PhpDocSignatureInspection
     */
    public function withInterceptors(InterceptorInterface|string ...$interceptors): self;

    /**
     * Return a copy with the specified payload classes and enums allowed when decoding trusted messages,
     * including nested values. By default, the consumer allows no additional classes.
     * QueueTask and QueueContext are always allowed. The publisher ignores this setting.
     *
     * @param list<class-string> $allowedPayloadClasses
     */
    public function withAllowedPayloadClasses(array $allowedPayloadClasses): self;

    public function buildPublisher(): PublisherInterface;

    public function buildConsumer(): ConsumerInterface;
}
