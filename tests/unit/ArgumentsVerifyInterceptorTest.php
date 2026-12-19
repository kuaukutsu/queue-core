<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests\unit;

use kuaukutsu\queue\core\exception\FactoryException;
use kuaukutsu\queue\core\handler\HandlerInterface;
use kuaukutsu\queue\core\interceptor\ArgumentsVerifyInterceptor;
use kuaukutsu\queue\core\QueueContext;
use kuaukutsu\queue\core\QueueMessage;
use kuaukutsu\queue\core\QueueTask;
use kuaukutsu\queue\core\tests\stub\Schema;
use ReflectionException;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(ArgumentsVerifyInterceptor::class)]
final class ArgumentsVerifyInterceptorTest
{
    public function forwardsOverridesForAnInheritedConstructorAndAllowsOmittedDependencies(): void
    {
        $message = $this->message(ArgumentsVerifyInheritedFixture::class, ['first' => 1, 'optional' => 'custom']);
        $handler = new ArgumentsVerifyHandlerSpy();

        (new ArgumentsVerifyInterceptor())->intercept($message, $handler);

        Assert::same($handler->calls, 1);
        Assert::same($handler->message, $message);
    }

    public function acceptsNamedVariadicOverridesInAdditionToDeclaredParameters(): void
    {
        $message = $this->message(ArgumentsVerifyVariadicFixture::class, [
            'required' => 'work',
            'traceId' => 'trace-1',
            'source' => 'queue',
        ]);
        $handler = new ArgumentsVerifyHandlerSpy();

        (new ArgumentsVerifyInterceptor())->intercept($message, $handler);

        Assert::same($handler->calls, 1);
        Assert::same($handler->message, $message);
    }

    public function allowsNoOverridesWithoutInspectingTheTargetConstructor(): void
    {
        $message = $this->message(ArgumentsVerifyNoConstructorFixture::class, []);
        $handler = new ArgumentsVerifyHandlerSpy();

        (new ArgumentsVerifyInterceptor())->intercept($message, $handler);

        Assert::same($handler->calls, 1);
        Assert::same($handler->message, $message);
    }

    public function rejectsUnknownConstructorOverrides(): never
    {
        $message = $this->message(ArgumentsVerifyInheritedFixture::class, ['first' => 1, 'unknown' => 2]);

        Expect::exception(FactoryException::class);

        (new ArgumentsVerifyInterceptor())->intercept($message, new ArgumentsVerifyHandlerSpy());
    }

    public function rejectsNumericOverrideKeys(): never
    {
        $message = $this->message(ArgumentsVerifyInheritedFixture::class, [0 => 'value']);

        Expect::exception(FactoryException::class);

        (new ArgumentsVerifyInterceptor())->intercept($message, new ArgumentsVerifyHandlerSpy());
    }

    public function rejectsEmptyOverrideKeys(): never
    {
        $message = $this->message(ArgumentsVerifyInheritedFixture::class, ['' => 'value']);

        Expect::exception(FactoryException::class);

        (new ArgumentsVerifyInterceptor())->intercept($message, new ArgumentsVerifyHandlerSpy());
    }

    public function wrapsFailureToInspectANonexistentTaskConstructor(): never
    {
        $missingClass = __NAMESPACE__ . '\\MissingTaskConstructorFixture';
        $message = $this->message($missingClass, ['first' => 1]);

        Expect::exception(FactoryException::class)
            ->withPrevious(ReflectionException::class);

        (new ArgumentsVerifyInterceptor())->intercept($message, new ArgumentsVerifyHandlerSpy());
    }

    public function rejectsAnOverrideWhenTheTargetHasNoConstructor(): never
    {
        $message = $this->message(ArgumentsVerifyNoConstructorFixture::class, ['value' => 1]);

        Expect::exception(FactoryException::class);

        (new ArgumentsVerifyInterceptor())->intercept($message, new ArgumentsVerifyHandlerSpy());
    }

    private function message(string $target, array $arguments): QueueMessage
    {
        return new QueueMessage(new QueueTask($target, $arguments), QueueContext::make(Schema::test));
    }
}

abstract class ArgumentsVerifyConstructorFixture
{
    public function __construct(
        public int $first,
        public ?object $service = null,
        public string $optional = 'default',
    ) {
    }
}

final class ArgumentsVerifyInheritedFixture extends ArgumentsVerifyConstructorFixture
{
}

final class ArgumentsVerifyVariadicFixture
{
    public function __construct(public string $required, mixed ...$options)
    {
    }
}

final class ArgumentsVerifyNoConstructorFixture
{
}

final class ArgumentsVerifyHandlerSpy implements HandlerInterface
{
    public int $calls = 0;

    public ?QueueMessage $message = null;

    public function withInterceptors(\kuaukutsu\queue\core\interceptor\InterceptorInterface|string ...$interceptors): self
    {
        return $this;
    }

    public function handle(QueueMessage $message): void
    {
        ++$this->calls;
        $this->message = $message;
    }
}
