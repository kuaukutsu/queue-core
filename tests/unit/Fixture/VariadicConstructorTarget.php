<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests\unit\Fixture;

final class VariadicConstructorTarget
{
    public function __construct(public string $required, mixed ...$options)
    {
    }
}
