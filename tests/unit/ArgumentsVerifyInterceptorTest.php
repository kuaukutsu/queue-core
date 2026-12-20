<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\tests\unit;

use kuaukutsu\queue\core\exception\FactoryException;
use kuaukutsu\queue\core\interceptor\ArgumentsVerifyInterceptor;
use kuaukutsu\queue\core\QueueContext;
use kuaukutsu\queue\core\QueueMessage;
use kuaukutsu\queue\core\QueueTask;
use kuaukutsu\queue\core\tests\stub\Schema;
use kuaukutsu\queue\core\tests\unit\Fixture\InheritedConstructorTarget;
use kuaukutsu\queue\core\tests\unit\Fixture\NoConstructorTarget;
use kuaukutsu\queue\core\tests\unit\Fixture\VariadicConstructorTarget;
use kuaukutsu\queue\core\tests\unit\Stub\HandlerSpy;
use ReflectionException;
use Testo\Assert;
use Testo\Data\DataSet;
use Testo\Expect;
use Testo\Test;

#[Test]
final class ArgumentsVerifyInterceptorTest
{
    public function forwardsOverridesForAnInheritedConstructorAndAllowsOmittedDependencies(): void
    {
        $message = $this->message(InheritedConstructorTarget::class, ['first' => 1, 'optional' => 'custom']);
        $handler = new HandlerSpy();

        (new ArgumentsVerifyInterceptor())->intercept($message, $handler);

        Assert::same($handler->calls, 1);
        Assert::same($handler->message, $message);
    }

    public function acceptsNamedVariadicOverridesInAdditionToDeclaredParameters(): void
    {
        $message = $this->message(VariadicConstructorTarget::class, [
            'required' => 'work',
            'traceId' => 'trace-1',
            'source' => 'queue',
        ]);
        $handler = new HandlerSpy();

        (new ArgumentsVerifyInterceptor())->intercept($message, $handler);

        Assert::same($handler->calls, 1);
        Assert::same($handler->message, $message);
    }

    public function allowsNoOverridesWithoutInspectingTheTargetConstructor(): void
    {
        $message = $this->message('kuaukutsu\\queue\\core\\tests\\unit\\DeferredTaskFromPriorRelease', []);
        $handler = new HandlerSpy();

        (new ArgumentsVerifyInterceptor())->intercept($message, $handler);

        Assert::same($handler->calls, 1);
        Assert::same($handler->message, $message);
    }

    #[DataSet([['first' => 1, 'unknown' => 2]], 'unknown override')]
    #[DataSet([[0 => 'value']], 'numeric override key')]
    #[DataSet([['' => 'value']], 'empty override key')]
    public function rejectsInvalidConstructorOverrides(array $arguments): void
    {
        $message = $this->message(InheritedConstructorTarget::class, $arguments);
        $handler = new HandlerSpy();

        Expect::exception(FactoryException::class);

        try {
            (new ArgumentsVerifyInterceptor())->intercept($message, $handler);
        } catch (FactoryException $exception) {
            Assert::same($handler->calls, 0);
            throw $exception;
        }
    }

    public function wrapsFailureToInspectANonexistentTaskConstructor(): void
    {
        $missingClass = __NAMESPACE__ . '\\MissingTaskConstructorFixture';
        $message = $this->message($missingClass, ['first' => 1]);
        $handler = new HandlerSpy();

        Expect::exception(FactoryException::class)
            ->withPrevious(ReflectionException::class);

        try {
            (new ArgumentsVerifyInterceptor())->intercept($message, $handler);
        } catch (FactoryException $exception) {
            Assert::instanceOf($exception->getPrevious(), ReflectionException::class);
            Assert::same($handler->calls, 0);
            throw $exception;
        }
    }

    public function rejectsAnOverrideWhenTheTargetHasNoConstructor(): void
    {
        $message = $this->message(NoConstructorTarget::class, ['value' => 1]);
        $handler = new HandlerSpy();

        Expect::exception(FactoryException::class);

        try {
            (new ArgumentsVerifyInterceptor())->intercept($message, $handler);
        } catch (FactoryException $exception) {
            Assert::same($handler->calls, 0);
            throw $exception;
        }
    }

    private function message(string $target, array $arguments): QueueMessage
    {
        return new QueueMessage(new QueueTask($target, $arguments), QueueContext::make(Schema::test));
    }
}
