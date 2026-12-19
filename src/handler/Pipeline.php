<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\handler;

use kuaukutsu\queue\core\exception\FactoryException;
use kuaukutsu\queue\core\interceptor\InterceptorInterface;
use kuaukutsu\queue\core\QueueMessage;
use kuaukutsu\queue\core\TaskInterface;
use Override;
use Throwable;

/**
 * @see https://github.com/spiral/framework/blob/master/src/Interceptors/src/Handler/InterceptorPipeline.php
 */
final class Pipeline implements HandlerInterface
{
    /**
     * @var list<InterceptorInterface>
     */
    private array $interceptors = [];

    /**
     * @var non-negative-int
     */
    private int $position = 0;

    public function __construct(
        private readonly FactoryInterface $factory,
    ) {
    }

    #[Override]
    public function withInterceptors(InterceptorInterface|string ...$interceptors): self
    {
        $pipeline = new self($this->factory);
        foreach ($interceptors as $interceptor) {
            if (is_string($interceptor)) {
                $interceptor = $this->factory->make($interceptor);
            }

            $pipeline->interceptors[] = $interceptor;
        }

        return $pipeline;
    }

    #[Override]
    public function handle(QueueMessage $message): void
    {
        if (isset($this->interceptors[$this->position])) {
            $this->interceptors[$this->position]->intercept($message, $this->next());

            return;
        }

        $this->makeHandler($message->task->target, $message->task->arguments)->handle($message->context);
    }

    /**
     * @param array<non-empty-string, mixed> $arguments
     * @throws FactoryException
     */
    private function makeHandler(string $target, array $arguments): TaskInterface
    {
        try {
            if (is_a($target, TaskInterface::class, true)) {
                return $this->factory->make($target, $arguments);
            }
        } catch (Throwable $exception) {
            throw new FactoryException(sprintf('Unable to resolve task target "%s".', $target), $exception);
        }

        throw new FactoryException('Target must implement the TaskInterface.');
    }

    private function next(): self
    {
        $pipeline = clone $this;
        ++$pipeline->position;

        return $pipeline;
    }
}
