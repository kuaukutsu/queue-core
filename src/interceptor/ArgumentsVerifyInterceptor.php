<?php

declare(strict_types=1);

namespace kuaukutsu\queue\core\interceptor;

use kuaukutsu\queue\core\exception\FactoryException;
use kuaukutsu\queue\core\handler\HandlerInterface;
use kuaukutsu\queue\core\QueueMessage;
use Override;
use ReflectionClass;
use ReflectionParameter;
use Throwable;

/**
 * @api
 */
final readonly class ArgumentsVerifyInterceptor implements InterceptorInterface
{
    /**
     * Verifies supplied constructor override names. Variadics accept additional named overrides.
     * The factory resolves omitted parameters. Tasks without a constructor accept an empty override set.
     *
     * @throws FactoryException If the constructor cannot be inspected or an override name is unknown.
     * @throws Throwable While executing a deferred task.
     */
    #[Override]
    public function intercept(QueueMessage $message, HandlerInterface $handler): void
    {
        $this->verifyOverrides($message->task->target, $message->task->arguments);
        $handler->handle($message);
    }

    /**
     * @param class-string $target
     * @param array<array-key, mixed> $overrides
     * @throws FactoryException
     */
    private function verifyOverrides(string $target, array $overrides): void
    {
        if ($overrides === []) {
            return;
        }

        try {
            $constructor = (new ReflectionClass($target))->getConstructor();
        } catch (Throwable $exception) {
            throw new FactoryException(
                sprintf('Unable to inspect the constructor of task "%s".', $target),
                $exception,
            );
        }

        $parameterNames = $constructor?->isVariadic() === true
            ? null
            : array_map(
                static fn(ReflectionParameter $parameter): string => $parameter->getName(),
                $constructor?->getParameters() ?? [],
            );

        foreach (array_keys($overrides) as $name) {
            if (
                is_string($name)
                && $name !== ''
                && ($parameterNames === null || in_array($name, $parameterNames, true))
            ) {
                continue;
            }

            throw new FactoryException(
                sprintf('Unknown constructor override "%s" for task "%s".', $name, $target),
            );
        }
    }
}
