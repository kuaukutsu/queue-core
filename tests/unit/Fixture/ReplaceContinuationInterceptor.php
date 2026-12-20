<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests\unit\Fixture;

use kuaukutsu\queue\core\handler\HandlerInterface;
use kuaukutsu\queue\core\interceptor\InterceptorInterface;
use kuaukutsu\queue\core\QueueMessage;

final readonly class ReplaceContinuationInterceptor implements InterceptorInterface
{
    public function __construct(private Events $events)
    {
    }

    public function intercept(QueueMessage $message, HandlerInterface $handler): void
    {
        $this->events->events[] = 'outer:before';
        $handler->withInterceptors(new TracingInterceptor('replacement', $this->events))->handle($message);
        $this->events->events[] = 'outer:after';
    }
}
