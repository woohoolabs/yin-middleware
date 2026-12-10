<?php

declare(strict_types=1);

namespace WoohooLabs\YinMiddleware\Tests\Middleware;

use Laminas\Diactoros\Response;
use Laminas\Diactoros\ResponseFactory;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\StreamFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use stdClass;
use WoohooLabs\Harmony\Harmony;
use WoohooLabs\Yin\JsonApi\Exception\DefaultExceptionFactory;
use WoohooLabs\Yin\JsonApi\Exception\ResourceNotFound;
use WoohooLabs\Yin\JsonApi\JsonApi;
use WoohooLabs\Yin\JsonApi\Request\JsonApiRequest;
use WoohooLabs\Yin\JsonApi\Request\JsonApiRequestInterface;
use WoohooLabs\YinMiddleware\Exception\JsonApiRequestException;
use WoohooLabs\YinMiddleware\Middleware\JsonApiDispatcherMiddleware;
use WoohooLabs\YinMiddleware\Middleware\YinCompatibilityMiddleware;
use WoohooLabs\YinMiddleware\Tests\Utils\FakeController;

class JsonApiDispatcherMiddlewareTest extends TestCase
{
    public function testError404WhenActionIsNull(): void
    {
        $middleware = new JsonApiDispatcherMiddleware(new StreamFactory());

        $this->expectException(ResourceNotFound::class);

        $middleware->process($this->createRequest(null), $this->createHandler());
    }

    public function testExceptionOnInvalidServerRequest(): void
    {
        $middleware = new JsonApiDispatcherMiddleware(new StreamFactory());

        $this->expectException(JsonApiRequestException::class);

        $middleware->process(new ServerRequest(), $this->createHandler());
    }

    public function testInvokeAsCallableObject(): void
    {
        $middleware = new JsonApiDispatcherMiddleware(new StreamFactory());

        $response = $middleware->process($this->createRequest([new FakeController(), "__invoke"]), $this->createHandler());

        $this->assertEquals("201", $response->getStatusCode());
    }

    public function testDispatchesAControllerThroughHarmony(): void
    {
        $pipeline = (new Harmony(new ResponseFactory()))
            ->withMiddleware(new YinCompatibilityMiddleware())
            ->withMiddleware(new JsonApiDispatcherMiddleware(new StreamFactory()));
        $request = (new ServerRequest())->withAttribute("__action", [FakeController::class, "__invoke"]);

        self::assertSame(201, $pipeline->handle($request)->getStatusCode());
    }

    public function testDownstreamHeadersArePreservedWithIndependentBodies(): void
    {
        $prototype = (new Response())->withHeader("X-Downstream", "kept");
        $prototype->getBody()->write("downstream");
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())->method("handle")->willReturn($prototype);
        $request = $this->createRequest(static function (JsonApi $api): ResponseInterface {
            $responder = $api->respond();
            $first = $responder->accepted();
            $first->getBody()->write("first");

            $second = $responder->noContent();

            self::assertSame("", (string) $second->getBody());
            self::assertSame("first", (string) $first->getBody());

            return $second;
        });

        $response = (new JsonApiDispatcherMiddleware(new StreamFactory()))->process($request, $handler);

        self::assertSame("kept", $response->getHeaderLine("X-Downstream"));
        self::assertSame(204, $response->getStatusCode());
        self::assertSame("downstream", (string) $prototype->getBody());
    }

    public function testContainerResolvesControllerEvenWhenItsMethodIsStatic(): void
    {
        $controller = new class {
            public static function dispatch(JsonApi $api): ResponseInterface
            {
                return $api->respond()->accepted();
            }
        };
        $replacement = new class {
            public function dispatch(JsonApi $api): ResponseInterface
            {
                return $api->respond()->noContent();
            }
        };
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())
            ->method("get")
            ->with($controller::class)
            ->willReturn($replacement);
        $middleware = new JsonApiDispatcherMiddleware(new StreamFactory(), $container);

        $response = $middleware->process($this->createRequest([$controller::class, "dispatch"]), $this->createHandler());

        self::assertSame(204, $response->getStatusCode());
    }

    public function testInvokeAsFunction(): void
    {
        $middleware = new JsonApiDispatcherMiddleware(new StreamFactory());

        $response = $middleware->process($this->createRequest(new FakeController()), $this->createHandler());

        $this->assertEquals("201", $response->getStatusCode());
    }

    public function testDispatchesTheControllerRegisteredUnderAServiceId(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())
            ->method("get")
            ->with("action.create")
            ->willReturn(new FakeController());
        $middleware = new JsonApiDispatcherMiddleware(new StreamFactory(), $container);

        $response = $middleware->process($this->createRequest("action.create"), $this->createHandler());

        self::assertSame(201, $response->getStatusCode());
    }

    public function testDispatchesAnInvokableClassWithoutAnExplicitContainer(): void
    {
        $middleware = new JsonApiDispatcherMiddleware(new StreamFactory());

        $response = $middleware->process($this->createRequest(FakeController::class), $this->createHandler());

        self::assertSame(201, $response->getStatusCode());
    }

    public function testThrowsResourceNotFoundWhenTheResolvedObjectIsNotCallable(): void
    {
        $middleware = new JsonApiDispatcherMiddleware(new StreamFactory());
        $this->expectException(ResourceNotFound::class);

        $middleware->process($this->createRequest(stdClass::class), $this->createHandler());
    }

    /**
     * @param (callable(JsonApi): ResponseInterface)|string|null $action
     */
    private function createRequest(callable|string|null $action): JsonApiRequestInterface
    {
        $request = new ServerRequest();
        $request = $request->withAttribute("__action", $action);

        return new JsonApiRequest($request, new DefaultExceptionFactory());
    }

    private function createHandler(): RequestHandlerInterface
    {
        return new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response();
            }
        };
    }
}
