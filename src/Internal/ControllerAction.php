<?php

declare(strict_types=1);

namespace WoohooLabs\YinMiddleware\Internal;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use WoohooLabs\Harmony\Container\BasicContainer;
use WoohooLabs\Yin\JsonApi\JsonApi;

use function array_is_list;
use function count;
use function is_array;
use function is_callable;
use function is_string;

/** @internal */
final class ControllerAction
{
    public static function dispatch(mixed $callable, JsonApi $jsonApi, ?ContainerInterface $container): ResponseInterface
    {
        if (is_array($callable) && array_is_list($callable) && count($callable) === 2 && is_string($callable[0]) && is_string($callable[1])) {
            $container = $container ?? new BasicContainer();
            $callable = [$container->get($callable[0]), $callable[1]];
        } elseif (is_string($callable) && !is_callable($callable)) {
            $container = $container ?? new BasicContainer();
            $callable = $container->get($callable);
        }

        if (!is_callable($callable)) {
            throw $jsonApi->getExceptionFactory()->createResourceNotFoundException($jsonApi->getRequest());
        }

        return $callable($jsonApi);
    }
}
