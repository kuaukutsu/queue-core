<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests\unit\Fixture;

use kuaukutsu\queue\core\handler\HandlerInterface;
use kuaukutsu\queue\core\interceptor\InterceptorInterface;
use kuaukutsu\queue\core\QueueMessage;

final class TracingInterceptor implements InterceptorInterface
{
    public function __construct(private string $name, private Events $events, private bool $continue = true)
    {
    }

    public function intercept(QueueMessage $message, HandlerInterface $handler): void
    {
        $this->events->events[] = $this->name . ':before';

        if ($this->continue) {
            $handler->handle($message);
            $this->events->events[] = $this->name . ':after';
        }
    }
}
