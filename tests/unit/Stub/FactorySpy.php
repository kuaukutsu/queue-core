<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests\unit\Stub;

use kuaukutsu\queue\core\exception\FactoryException;
use kuaukutsu\queue\core\handler\FactoryInterface;
use kuaukutsu\queue\core\tests\unit\Fixture\Events;
use kuaukutsu\queue\core\tests\unit\Fixture\Task;
use kuaukutsu\queue\core\tests\unit\Fixture\TracingClassInterceptor;
use RuntimeException;

final class FactorySpy implements FactoryInterface
{
    /** @var list<array{string, array}> */
    public array $calls = [];

    public function __construct(private Events $events, private ?RuntimeException $failure = null)
    {
    }

    public function make(string $name, array $parameters = []): object
    {
        $this->calls[] = [$name, $parameters];

        if ($this->failure !== null) {
            throw $this->failure;
        }

        if ($name === TracingClassInterceptor::class) {
            return new TracingClassInterceptor($this->events);
        }

        if ($name !== Task::class) {
            throw new FactoryException('Unexpected fixture requested by pipeline test.');
        }

        return new Task($this->events, $parameters['value'] ?? 0);
    }
}
