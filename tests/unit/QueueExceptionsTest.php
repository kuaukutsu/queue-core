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
use Testo\Data\DataSet;
use Testo\Test;

#[Test]
final class QueueExceptionsTest
{
    public function factoryExceptionWithoutCauseImplementsContainerContract(): void
    {
        $exception = new FactoryException('custom factory error');

        Assert::instanceOf($exception, ContainerExceptionInterface::class);
        Assert::null($exception->getPrevious());
        Assert::same($exception->getCode(), 0);
    }

    public function factoryExceptionWithCauseImplementsContainerContract(): void
    {
        $cause = new RuntimeException('resolution failed');
        $exception = new FactoryException('wrapped factory error', $cause);

        Assert::instanceOf($exception, ContainerExceptionInterface::class);
        Assert::same($exception->getPrevious(), $cause);
        Assert::same($exception->getCode(), 0);
    }

    /**
     * @param class-string<QueueConsumeException|QueueDeclareException|QueuePublishException> $exceptionClass
     */
    #[DataSet([QueueConsumeException::class], 'consume failure')]
    #[DataSet([QueueDeclareException::class], 'declare failure')]
    #[DataSet([QueuePublishException::class], 'publish failure')]
    public function queueExceptionsPreserveOriginalCauseAndRuntimeType(string $exceptionClass): void
    {
        $cause = new RuntimeException('transport failed');
        $exception = new $exceptionClass(Schema::test, $cause);

        Assert::instanceOf($exception, RuntimeException::class);
        Assert::same($exception->getPrevious(), $cause);
        Assert::same($exception->getCode(), 0);
    }

    public function unsupportedExceptionIsAnErrorWithDefaultMessageAndNoCode(): void
    {
        $exception = new UnsupportedException();

        Assert::instanceOf($exception, Error::class);
        Assert::null($exception->getPrevious());
        Assert::same($exception->getCode(), 0);
    }
}
