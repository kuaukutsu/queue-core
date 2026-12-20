<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests\unit\Fixture;

use kuaukutsu\queue\core\handler\HandlerInterface;
use kuaukutsu\queue\core\interceptor\InterceptorInterface;
use kuaukutsu\queue\core\QueueMessage;

final class TracingClassInterceptor implements InterceptorInterface
{
    public function __construct(private Events $events)
    {
    }

    public function intercept(QueueMessage $message, HandlerInterface $handler): void
    {
        $this->events->events[] = 'class:before';
        $handler->handle($message);
        $this->events->events[] = 'class:after';
    }
}
