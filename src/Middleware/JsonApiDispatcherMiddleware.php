<?php

declare(strict_types=1);

namespace WoohooLabs\YinMiddleware\Middleware;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use WoohooLabs\Harmony\Container\BasicContainer;
use WoohooLabs\Yin\JsonApi\Exception\DefaultExceptionFactory;
use WoohooLabs\Yin\JsonApi\Exception\ExceptionFactoryInterface;
use WoohooLabs\Yin\JsonApi\JsonApi;
use WoohooLabs\Yin\JsonApi\Request\JsonApiRequestInterface;
use WoohooLabs\Yin\JsonApi\Serializer\JsonSerializer;
use WoohooLabs\Yin\JsonApi\Serializer\SerializerInterface;
use WoohooLabs\YinMiddleware\Exception\JsonApiRequestException;

use function array_is_list;
use function count;
use function is_array;
use function is_callable;
use function is_string;

class JsonApiDispatcherMiddleware implements MiddlewareInterface
{
    private ExceptionFactoryInterface $exceptionFactory;
    protected ?ContainerInterface $container;
    protected SerializerInterface $serializer;
    protected string $handlerAttributeName;

    public function __construct(
        ?ContainerInterface $container = null,
        ?ExceptionFactoryInterface $exceptionFactory = null,
        ?SerializerInterface $serializer = null,
        string $handlerAttributeName = "__action"
    ) {
        $this->container = $container;
        $this->exceptionFactory = $exceptionFactory ?? new DefaultExceptionFactory();
        $this->serializer = $serializer ?? new JsonSerializer();
        $this->handlerAttributeName = $handlerAttributeName;
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $callable = $request->getAttribute($this->handlerAttributeName);
        $jsonApiRequest = $this->getJsonApiRequest($request);

        $response = $handler->handle($jsonApiRequest);

        if ($callable === null) {
            throw $this->exceptionFactory->createResourceNotFoundException($jsonApiRequest);
        }

        $jsonApi = new JsonApi($jsonApiRequest, $response, $this->exceptionFactory, $this->serializer);

        if (is_array($callable) && array_is_list($callable) && count($callable) === 2 && is_string($callable[0]) && is_string($callable[1])) {
            $container = $this->container ?? new BasicContainer();
            $callable = [$container->get($callable[0]), $callable[1]];
        } elseif (is_string($callable) && !is_callable($callable)) {
            $container = $this->container ?? new BasicContainer();
            $callable = $container->get($callable);
        }

        if (!is_callable($callable)) {
            throw $this->exceptionFactory->createResourceNotFoundException($jsonApiRequest);
        }

        return $callable($jsonApi);
    }

    protected function getJsonApiRequest(ServerRequestInterface $request): JsonApiRequestInterface
    {
        if ($request instanceof JsonApiRequestInterface) {
            return $request;
        }

        throw new JsonApiRequestException();
    }
}
