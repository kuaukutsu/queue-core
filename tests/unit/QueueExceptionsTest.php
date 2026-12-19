<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests\unit;

use Error;
use kuaukutsu\queue\core\exception\FactoryException;
use kuaukutsu\queue\core\exception\QueueConsumeException;
use kuaukutsu\queue\core\exception\QueueDeclareException;
use kuaukutsu\queue\core\exception\QueuePublishException;
use kuaukutsu\queue\core\exception\UnsupportedException;
use kuaukutsu\queue\core\tests\stub\Schema;
use Psr\Container\ContainerExceptionInterface;
use RuntimeException;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

#[Test]
#[Covers(FactoryException::class)]
#[Covers(QueueConsumeException::class)]
#[Covers(QueueDeclareException::class)]
#[Covers(QueuePublishException::class)]
#[Covers(UnsupportedException::class)]
final class QueueExceptionsTest
{
    public function factoryExceptionImplementsContainerContractAndRetainsOptionalCause(): void
    {
        $cause = new RuntimeException('resolution failed');
        $withoutCause = new FactoryException('custom factory error');
        $withCause = new FactoryException('wrapped factory error', $cause);

        Assert::instanceOf($withoutCause, ContainerExceptionInterface::class);
        Assert::null($withoutCause->getPrevious());
        Assert::same($withCause->getPrevious(), $cause);
        Assert::same($withCause->getCode(), 0);
    }

    public function queueExceptionsPreserveOriginalCausesAndRuntimeType(): void
    {
        $cause = new RuntimeException('transport failed');
        $consume = new QueueConsumeException(Schema::test, $cause);
        $declare = new QueueDeclareException(Schema::test, $cause);
        $publish = new QueuePublishException(Schema::test, $cause);

        Assert::instanceOf($consume, RuntimeException::class);
        Assert::same($consume->getPrevious(), $cause);
        Assert::instanceOf($declare, RuntimeException::class);
        Assert::same($declare->getPrevious(), $cause);
        Assert::instanceOf($publish, RuntimeException::class);
        Assert::same($publish->getPrevious(), $cause);
        Assert::same([$consume->getCode(), $declare->getCode(), $publish->getCode()], [0, 0, 0]);
    }

    public function unsupportedExceptionIsAnErrorWithDefaultMessageAndNoCode(): void
    {
        $exception = new UnsupportedException();

        Assert::instanceOf($exception, Error::class);
        Assert::null($exception->getPrevious());
        Assert::same($exception->getCode(), 0);
    }
}
