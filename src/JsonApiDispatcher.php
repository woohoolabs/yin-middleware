<?php

declare(strict_types=1);

namespace WoohooLabs\YinMiddleware;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use WoohooLabs\Yin\JsonApi\Exception\DefaultExceptionFactory;
use WoohooLabs\Yin\JsonApi\Exception\ExceptionFactoryInterface;
use WoohooLabs\Yin\JsonApi\JsonApi;
use WoohooLabs\Yin\JsonApi\Request\JsonApiRequestInterface;
use WoohooLabs\Yin\JsonApi\Serializer\JsonSerializer;
use WoohooLabs\Yin\JsonApi\Serializer\SerializerInterface;
use WoohooLabs\YinMiddleware\Exception\JsonApiRequestException;
use WoohooLabs\YinMiddleware\Internal\ControllerAction;

final readonly class JsonApiDispatcher implements RequestHandlerInterface
{
    public function __construct(
        private ResponseFactoryInterface $responseFactory,
        private ?ContainerInterface $container = null,
        private ExceptionFactoryInterface $exceptionFactory = new DefaultExceptionFactory(),
        private SerializerInterface $serializer = new JsonSerializer(),
        private string $handlerAttributeName = "__action"
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if (!$request instanceof JsonApiRequestInterface) {
            throw new JsonApiRequestException();
        }

        $jsonApi = new JsonApi($request, $this->responseFactory->createResponse(), $this->exceptionFactory, $this->serializer);

        return ControllerAction::dispatch($request->getAttribute($this->handlerAttributeName), $jsonApi, $this->container);
    }
}
