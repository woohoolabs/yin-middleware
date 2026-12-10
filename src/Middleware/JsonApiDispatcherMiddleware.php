<?php

declare(strict_types=1);

namespace WoohooLabs\YinMiddleware\Middleware;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use WoohooLabs\Yin\JsonApi\Exception\DefaultExceptionFactory;
use WoohooLabs\Yin\JsonApi\Exception\ExceptionFactoryInterface;
use WoohooLabs\Yin\JsonApi\JsonApi;
use WoohooLabs\Yin\JsonApi\Request\JsonApiRequestInterface;
use WoohooLabs\Yin\JsonApi\Serializer\JsonSerializer;
use WoohooLabs\Yin\JsonApi\Serializer\SerializerInterface;
use WoohooLabs\YinMiddleware\Exception\JsonApiRequestException;
use WoohooLabs\YinMiddleware\Internal\ControllerAction;
use WoohooLabs\YinMiddleware\Internal\DownstreamResponseFactory;

/** @deprecated Use \WoohooLabs\YinMiddleware\JsonApiDispatcher as the terminal request handler instead. */
class JsonApiDispatcherMiddleware implements MiddlewareInterface
{
    private ExceptionFactoryInterface $exceptionFactory;
    protected ?ContainerInterface $container;
    protected SerializerInterface $serializer;
    protected string $handlerAttributeName;

    public function __construct(
        private readonly StreamFactoryInterface $streamFactory,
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

        $factory = new DownstreamResponseFactory($handler->handle($jsonApiRequest), $this->streamFactory);

        $jsonApi = new JsonApi($jsonApiRequest, $factory, $this->exceptionFactory, $this->serializer);

        return ControllerAction::dispatch($callable, $jsonApi, $this->container);
    }

    protected function getJsonApiRequest(ServerRequestInterface $request): JsonApiRequestInterface
    {
        if ($request instanceof JsonApiRequestInterface) {
            return $request;
        }

        throw new JsonApiRequestException();
    }
}
