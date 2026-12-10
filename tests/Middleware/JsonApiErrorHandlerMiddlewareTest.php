<?php

declare(strict_types=1);

namespace WoohooLabs\YinMiddleware\Tests\Middleware;

use Laminas\Diactoros\ResponseFactory;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use WoohooLabs\Yin\JsonApi\Exception\DefaultExceptionFactory;
use WoohooLabs\Yin\JsonApi\Request\JsonApiRequest;
use WoohooLabs\Yin\JsonApi\Request\JsonApiRequestInterface;
use WoohooLabs\YinMiddleware\Middleware\JsonApiExceptionHandlerMiddleware;
use WoohooLabs\YinMiddleware\Tests\Utils\DummyException;

use function json_decode;

class JsonApiErrorHandlerMiddlewareTest extends TestCase
{
    public function testExceptionWhenNotCatching(): void
    {
        $middleware = new JsonApiExceptionHandlerMiddleware(new ResponseFactory(), false, false);

        $this->expectException(DummyException::class);

        $middleware->process($this->createRequest(), $this->createHandler());
    }

    public function testResponseWhenException(): void
    {
        $middleware = new JsonApiExceptionHandlerMiddleware(new ResponseFactory(), true, false);

        $response = $middleware->process($this->createRequest(), $this->createHandler());

        $this->assertEquals("555", $response->getStatusCode());
    }

    public function testNotVerboseResponseWhenException(): void
    {
        $middleware = new JsonApiExceptionHandlerMiddleware(new ResponseFactory(), true, false);

        $response = $middleware->process($this->createRequest(), $this->createHandler());

        $this->assertArrayNotHasKey("meta", $this->getBody($response));
    }

    public function testVerboseResponseWhenException(): void
    {
        $middleware = new JsonApiExceptionHandlerMiddleware(new ResponseFactory(), true, true);
        $response = $middleware->process($this->createRequest(), $this->createHandler());

        $body = $this->getBody($response);

        $this->assertEquals("0", $body["meta"]["code"]);
        $this->assertEquals("Dummy exception", $body["meta"]["message"]);
    }

    public function testSuccessiveErrorsHaveIndependentResponseBodies(): void
    {
        $middleware = new JsonApiExceptionHandlerMiddleware(new ResponseFactory());
        $first = $middleware->process($this->createRequest(), $this->createHandler());
        $second = $middleware->process($this->createRequest(), $this->createHandler());

        self::assertNotSame($first->getBody(), $second->getBody());
        self::assertSame($this->getBody($first), $this->getBody($second));
    }

    private function createRequest(): JsonApiRequestInterface
    {
        return new JsonApiRequest(new ServerRequest(), new DefaultExceptionFactory());
    }

    private function createHandler(): RequestHandlerInterface
    {
        return new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw new DummyException();
            }
        };
    }

    /**
     * @return array<mixed, mixed>
     */
    private function getBody(ResponseInterface $response): array
    {
        return json_decode($response->getBody()->__toString(), true);
    }
}
