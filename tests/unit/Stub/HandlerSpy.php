<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests\unit\Stub;

use kuaukutsu\queue\core\handler\HandlerInterface;
use kuaukutsu\queue\core\interceptor\InterceptorInterface;
use kuaukutsu\queue\core\QueueMessage;

final class HandlerSpy implements HandlerInterface
{
    public int $calls = 0;

    public ?QueueMessage $message = null;

    public function withInterceptors(InterceptorInterface|string ...$interceptors): self
    {
        return $this;
    }

    public function handle(QueueMessage $message): void
    {
        ++$this->calls;
        $this->message = $message;
    }
}
