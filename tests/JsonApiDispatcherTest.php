<?php

declare(strict_types=1);

namespace WoohooLabs\YinMiddleware\Tests;

use Laminas\Diactoros\Response;
use Laminas\Diactoros\ResponseFactory;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use WoohooLabs\Harmony\Harmony;
use WoohooLabs\Yin\JsonApi\Exception\ResourceNotFound;
use WoohooLabs\Yin\JsonApi\JsonApi;
use WoohooLabs\Yin\JsonApi\Schema\Document\MetaDocument;
use WoohooLabs\YinMiddleware\Exception\JsonApiRequestException;
use WoohooLabs\YinMiddleware\JsonApiDispatcher;
use WoohooLabs\YinMiddleware\Middleware\YinCompatibilityMiddleware;
use WoohooLabs\YinMiddleware\Tests\Utils\FakeController;

final class JsonApiDispatcherTest extends TestCase
{
    public function testRoutedActionUsesTheFactoryResponse(): void
    {
        $factory = $this->createMock(ResponseFactoryInterface::class);
        $factory->expects(self::once())
            ->method("createResponse")
            ->with(201)
            ->willReturn((new Response())->withStatus(201)->withHeader("X-Example", "factory"));
        $pipeline = (new Harmony(new JsonApiDispatcher($factory, handlerAttributeName: "controller")))
            ->withMiddleware(new YinCompatibilityMiddleware());

        $response = $pipeline->handle((new ServerRequest())->withAttribute("controller", FakeController::class));

        self::assertSame(201, $response->getStatusCode());
        self::assertSame("factory", $response->getHeaderLine("X-Example"));
    }

    public function testControllerCanReturnAStandaloneMetaDocument(): void
    {
        $pipeline = (new Harmony(new JsonApiDispatcher(new ResponseFactory())))
            ->withMiddleware(new YinCompatibilityMiddleware());
        $request = (new ServerRequest())->withAttribute(
            "__action",
            static fn (JsonApi $api): ResponseInterface => $api->respond()->okWithMeta(new MetaDocument(["count" => 42]))
        );

        $response = $pipeline->handle($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"meta":{"count":42}}', (string) $response->getBody());
    }

    public function testEarlyResponseSkipsDispatch(): void
    {
        $factory = $this->createMock(ResponseFactoryInterface::class);
        $factory->expects(self::never())->method("createResponse");
        $pipeline = (new Harmony(new JsonApiDispatcher($factory)))
            ->withMiddleware(new YinCompatibilityMiddleware())
            ->withMiddleware(new class implements MiddlewareInterface {
                public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
                {
                    return (new Response())->withStatus(304);
                }
            });

        self::assertSame(304, $pipeline->handle(new ServerRequest())->getStatusCode());
    }

    public function testMissingRouteThrowsJsonApiException(): void
    {
        $factory = $this->createMock(ResponseFactoryInterface::class);
        $factory->expects(self::never())->method("createResponse");
        $pipeline = (new Harmony(new JsonApiDispatcher($factory)))
            ->withMiddleware(new YinCompatibilityMiddleware());

        $this->expectException(ResourceNotFound::class);
        $pipeline->handle(new ServerRequest());
    }

    public function testRequiresJsonApiRequest(): void
    {
        $this->expectException(JsonApiRequestException::class);
        (new JsonApiDispatcher(new ResponseFactory()))->handle(new ServerRequest());
    }
}
