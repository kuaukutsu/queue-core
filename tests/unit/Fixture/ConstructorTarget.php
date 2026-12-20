<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests\unit\Fixture;

abstract class ConstructorTarget
{
    public function __construct(
        public int $first,
        public ?object $service = null,
        public string $optional = 'default',
    ) {
    }
}
