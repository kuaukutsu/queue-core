<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests\unit\Fixture;

use kuaukutsu\queue\core\QueueContext;
use kuaukutsu\queue\core\TaskInterface;

final class Task implements TaskInterface
{
    public function __construct(private Events $events, private int $value = 0)
    {
    }

    public function handle(QueueContext $context): void
    {
        $this->events->events[] = 'task:' . $this->value . ':' . $context->routingKey;
    }
}
