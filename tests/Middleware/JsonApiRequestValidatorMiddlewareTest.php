<?php

declare(strict_types=1);

namespace WoohooLabs\YinMiddleware\Tests\Middleware;

use Laminas\Diactoros\Response;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Stream;
use Laminas\Diactoros\StreamFactory;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Server\RequestHandlerInterface;
use WoohooLabs\Yin\JsonApi\Exception\DefaultExceptionFactory;
use WoohooLabs\Yin\JsonApi\Exception\MediaTypeUnacceptable;
use WoohooLabs\Yin\JsonApi\Exception\MediaTypeUnsupported;
use WoohooLabs\Yin\JsonApi\Exception\QueryParamUnrecognized;
use WoohooLabs\Yin\JsonApi\Exception\RequestBodyInvalidJson;
use WoohooLabs\Yin\JsonApi\Exception\RequestBodyInvalidJsonApi;
use WoohooLabs\Yin\JsonApi\Exception\TopLevelMembersIncompatible;
use WoohooLabs\Yin\JsonApi\Request\JsonApiRequest;
use WoohooLabs\Yin\JsonApi\Request\JsonApiRequestInterface;
use WoohooLabs\YinMiddleware\Exception\JsonApiRequestException;
use WoohooLabs\YinMiddleware\Middleware\JsonApiRequestValidatorMiddleware;

class JsonApiRequestValidatorMiddlewareTest extends TestCase
{
    public function testSuccessOnValidHeaders(): void
    {
        $middleware = new JsonApiRequestValidatorMiddleware(
            null,
            true,
            true,
            false,
            false
        );

        $request = $this->createRequest(
            [],
            "",
            ["content-type" => "application/vnd.api+json", "accept" => "application/vnd.api+json"]
        );

        $response = $middleware->process($request, $this->createHandler());

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testSuccessOnMissingHeaders(): void
    {
        $middleware = new JsonApiRequestValidatorMiddleware(
            null,
            true,
            true,
            false,
            false
        );

        $request = $this->createRequest();

        $response = $middleware->process($request, $this->createHandler());

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testExceptionOnInvalidContentTypeHeader(): void
    {
        $middleware = new JsonApiRequestValidatorMiddleware(
            null,
            true,
            true,
            false,
            false
        );
        $request = $this->createRequest([], "", ["content-type" => "application/vnd.api+json; version=1", "accept" => "application/vnd.api+json"]);

        $this->expectException(MediaTypeUnsupported::class);

        $middleware->process($request, $this->createHandler());
    }

    public function testExceptionOnInvalidAcceptHeader(): void
    {
        $middleware = new JsonApiRequestValidatorMiddleware(
            null,
            true,
            true,
            false,
            false
        );

        $request = $this->createRequest([], "", ["content-type" => "application/vnd.api+json", "accept" => "application/vnd.api+json; version=1"]);

        $this->expectException(MediaTypeUnacceptable::class);
        $middleware->process($request, $this->createHandler());
    }

    public function testSuccessOnValidQueryParams(): void
    {
        $middleware = new JsonApiRequestValidatorMiddleware(
            null,
            true,
            false,
            true,
            false
        );
        $request = $this->createRequest(["page" => ["number" => "1", "size" => "10"]]);

        $response = $middleware->process($request, $this->createHandler());

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testExceptionOnInvalidQueryParams(): void
    {
        $middleware = new JsonApiRequestValidatorMiddleware(
            null,
            true,
            false,
            true,
            false
        );
        $request = $this->createRequest(["foo" => "bar"]);

        $this->expectException(QueryParamUnrecognized::class);

        $middleware->process($request, $this->createHandler());
    }

    public function testSuccessOnEmptyRequestBody(): void
    {
        $middleware = new JsonApiRequestValidatorMiddleware(
            null,
            true,
            false,
            false,
            true
        );

        $request = $this->createRequest();

        $response = $middleware->process($request, $this->createHandler());

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testSuccessOnValidRequestBody(): void
    {
        $middleware = new JsonApiRequestValidatorMiddleware(
            null,
            true,
            false,
            false,
            true
        );

        $request = $this->createRequest([], $this->getValidRequestBody());

        $response = $middleware->process($request, $this->createHandler());

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testRejectsIncompatibleTopLevelMembersWithoutLinting(): void
    {
        $middleware = new JsonApiRequestValidatorMiddleware(validateJsonBody: false, validateTopLevelMembers: true);
        $request = $this->createRequest([], '{"data":[],"errors":[]}');
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method("handle");

        $this->expectException(TopLevelMembersIncompatible::class);
        $middleware->process($request, $handler);
    }

    #[TestWith(['{"meta":null}', "/meta"])]
    #[TestWith(['{"errors":null}', "/errors"])]
    public function testReportsTheInvalidTopLevelMember(string $document, string $pointer): void
    {
        $middleware = new JsonApiRequestValidatorMiddleware(validateTopLevelMembers: true);

        try {
            $middleware->process($this->createRequest([], $document), $this->createHandler());
            self::fail("Expected the request validator to reject the document.");
        } catch (RequestBodyInvalidJsonApi $exception) {
            self::assertSame(400, $exception->getCode());
            self::assertSame($pointer, $exception->getValidationErrors()[0]["property"] ?? null);
        }
    }

    public function testTopLevelValidationIsOptional(): void
    {
        $request = $this->createRequest([], '{"data":[],"errors":[]}');

        $response = (new JsonApiRequestValidatorMiddleware())->process($request, $this->createHandler());

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testPreservesStreamPositionAfterCheckingTopLevelMembers(): void
    {
        $request = $this->createRequest([], '{"meta":{}}');
        $request->getBody()->seek(2);
        $middleware = new JsonApiRequestValidatorMiddleware(validateJsonBody: false, validateTopLevelMembers: true);

        $middleware->process($request, $this->createHandler());

        $this->assertSame(2, $request->getBody()->tell());
    }

    public function testExceptionOnServerRequest(): void
    {
        $middleware = new JsonApiRequestValidatorMiddleware();

        $this->expectException(JsonApiRequestException::class);

        $middleware->process(new ServerRequest(), $this->createHandler());
    }

    public function testExceptionOnInvalidJsonRequestBody(): void
    {
        $middleware = new JsonApiRequestValidatorMiddleware(
            null,
            true,
            false,
            false,
            true
        );
        $request = $this->createRequest([], $this->getInvalidJsonRequestBody());

        $this->expectException(RequestBodyInvalidJson::class);

        $middleware->process($request, $this->createHandler());
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testControllerCanReadAValidatedNonSeekableRequestBody(bool $lint): void
    {
        $json = '{"data":null}';
        $body = self::createStub(StreamInterface::class);
        $body->method("isSeekable")->willReturn(false);
        $body->method("getContents")->willReturn($json);
        $request = new JsonApiRequest((new ServerRequest())->withBody($body), new DefaultExceptionFactory());
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())
            ->method("handle")
            ->willReturnCallback(static function (ServerRequestInterface $request) use ($json): ResponseInterface {
                self::assertInstanceOf(JsonApiRequestInterface::class, $request);
                self::assertSame($json, $request->getBody()->getContents());

                return new Response();
            });

        $middleware = new JsonApiRequestValidatorMiddleware(
            validateJsonBody: $lint,
            streamFactory: new StreamFactory(),
            validateTopLevelMembers: true
        );
        $middleware->process($request, $handler);
    }

    private function getValidRequestBody(): string
    {
        return <<<EOF
{
  "data": {
    "type": "photos",
    "attributes": {
      "title": "Ember Hamster",
      "src": "https://example.com/images/productivity.png"
    },
    "relationships": {
      "photographer": {
        "data": { "type": "people", "id": "9" }
      }
    }
  }
}
EOF;
    }

    private function getInvalidJsonRequestBody(): string
    {
        return <<<EOF
{
  "data": {
    "type": "photos"
    "attributes": {
      "title": "Ember Hamster",
      "src": "https://example.com/images/productivity.png"
    },
  }
}
EOF;
    }

    /**
     * @param array<mixed, mixed> $queryParams
     * @param array<string, string|string[]> $headers
     */
    private function createRequest(array $queryParams = [], string $body = "", array $headers = []): JsonApiRequestInterface
    {
        $request = new ServerRequest([], [], "", "POST", new Stream("php://memory", "rw"));
        $request = $request->withQueryParams($queryParams);
        $request->getBody()->write($body);
        foreach ($headers as $header => $value) {
            $request = $request->withHeader($header, $value);
        }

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
