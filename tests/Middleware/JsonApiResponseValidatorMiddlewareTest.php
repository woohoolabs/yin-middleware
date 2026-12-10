<?php

declare(strict_types=1);

namespace WoohooLabs\YinMiddleware\Tests\Middleware;

use Laminas\Diactoros\Response;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\StreamFactory;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Server\RequestHandlerInterface;
use WoohooLabs\Yin\JsonApi\Exception\DefaultExceptionFactory;
use WoohooLabs\Yin\JsonApi\Exception\ResponseBodyInvalidJson;
use WoohooLabs\Yin\JsonApi\Exception\ResponseBodyInvalidJsonApi;
use WoohooLabs\Yin\JsonApi\Request\JsonApiRequest;
use WoohooLabs\Yin\JsonApi\Request\JsonApiRequestInterface;
use WoohooLabs\YinMiddleware\Middleware\JsonApiResponseValidatorMiddleware;

class JsonApiResponseValidatorMiddlewareTest extends TestCase
{
    public function testSuccessOnEmptyResponseBody(): void
    {
        $middleware = new JsonApiResponseValidatorMiddleware();
        $response = new Response();

        $result = $middleware->process($this->getRequest(), $this->createHandler($response));

        $this->assertSame($response, $result);
    }

    public function testSuccessOnValidResponseBody(): void
    {
        $middleware = new JsonApiResponseValidatorMiddleware();
        $response = new Response();
        $response->getBody()->write($this->getValidResponseBody());

        $result = $middleware->process($this->getRequest(), $this->createHandler($response));

        $this->assertSame($response, $result);
    }

    public function testExceptionOnInvalidJsonResponseBody(): void
    {
        $middleware = new JsonApiResponseValidatorMiddleware();
        $response = new Response();
        $response->getBody()->write($this->getInvalidJsonResponseBody());

        $this->expectException(ResponseBodyInvalidJson::class);

        $middleware->process($this->getRequest(), $this->createHandler($response));
    }

    public function testExceptionOnInvalidJsonApiResponseBody(): void
    {
        $middleware = new JsonApiResponseValidatorMiddleware();
        $response = new Response();
        $response->getBody()->write($this->getInvalidJsonApiResponseBody());

        $this->expectException(ResponseBodyInvalidJsonApi::class);

        $middleware->process($this->getRequest(), $this->createHandler($response));
    }

    public function testValidatesAndReturnsTheContentOfANonSeekableStream(): void
    {
        $json = '{"data":null}';
        $body = self::createStub(StreamInterface::class);
        $body->method("isSeekable")->willReturn(false);
        $body->method("getContents")->willReturn($json);
        $response = (new Response())->withBody($body);
        $middleware = new JsonApiResponseValidatorMiddleware(streamFactory: new StreamFactory());

        $result = $middleware->process($this->getRequest(), $this->createHandler($response));

        self::assertSame($json, $result->getBody()->getContents());
    }

    public function testSchemaValidationReadsTheSameNonSeekableBodyAsTheJsonLinter(): void
    {
        $body = self::createStub(StreamInterface::class);
        $body->method("isSeekable")->willReturn(false);
        $body->method("getContents")->willReturn('{"data":false}');
        $response = (new Response())->withBody($body);
        $middleware = new JsonApiResponseValidatorMiddleware(streamFactory: new StreamFactory());

        $this->expectException(ResponseBodyInvalidJsonApi::class);
        $middleware->process($this->getRequest(), $this->createHandler($response));
    }

    public function testRequiresAStreamFactoryBeforeReadingANonSeekableBody(): void
    {
        $body = $this->createMock(StreamInterface::class);
        $body->method("isSeekable")->willReturn(false);
        $body->expects($this->never())->method("getContents");
        $response = (new Response())->withBody($body);

        $this->expectException(LogicException::class);
        (new JsonApiResponseValidatorMiddleware())->process($this->getRequest(), $this->createHandler($response));
    }

    public function testDisabledValidationPassesThroughANonSeekableBody(): void
    {
        $body = self::createStub(StreamInterface::class);
        $response = (new Response())->withBody($body);
        $middleware = new JsonApiResponseValidatorMiddleware(lintBody: false, validateBody: false);

        self::assertSame($response, $middleware->process($this->getRequest(), $this->createHandler($response)));
    }

    public function testValidationPreservesThePositionOfASeekableBody(): void
    {
        $response = new Response();
        $response->getBody()->write('{"data":null}');
        $response->getBody()->seek(2);

        (new JsonApiResponseValidatorMiddleware())->process($this->getRequest(), $this->createHandler($response));

        self::assertSame(2, $response->getBody()->tell());
    }

    private function getValidResponseBody(): string
    {
        return <<<EOF
{
  "links": {
    "self": "https://example.com/articles",
    "next": "https://example.com/articles?page[offset]=2",
    "last": "https://example.com/articles?page[offset]=10"
  },
  "data": [{
    "type": "articles",
    "id": "1",
    "attributes": {
      "title": "JSON API paints my bikeshed!"
    },
    "relationships": {
      "author": {
        "links": {
          "self": "https://example.com/articles/1/relationships/author",
          "related": "https://example.com/articles/1/author"
        },
        "data": { "type": "people", "id": "9" }
      },
      "comments": {
        "links": {
          "self": "https://example.com/articles/1/relationships/comments",
          "related": "https://example.com/articles/1/comments"
        },
        "data": [
          { "type": "comments", "id": "5" },
          { "type": "comments", "id": "12" }
        ]
      }
    },
    "links": {
      "self": "https://example.com/articles/1"
    }
  }],
  "included": [{
    "type": "people",
    "id": "9",
    "attributes": {
      "first-name": "Dan",
      "last-name": "Gebhardt",
      "twitter": "dgeb"
    },
    "links": {
      "self": "https://example.com/people/9"
    }
  }, {
    "type": "comments",
    "id": "5",
    "attributes": {
      "body": "First!"
    },
    "relationships": {
      "author": {
        "data": { "type": "people", "id": "2" }
      }
    },
    "links": {
      "self": "https://example.com/comments/5"
    }
  }, {
    "type": "comments",
    "id": "12",
    "attributes": {
      "body": "I like XML better"
    },
    "relationships": {
      "author": {
        "data": { "type": "people", "id": "9" }
      }
    },
    "links": {
      "self": "https://example.com/comments/12"
    }
  }]
}
EOF;
    }

    private function getInvalidJsonResponseBody(): string
    {
        return <<<EOF
{
  "links": {
    "self": "https://example.com/articles",
    "next": "https://example.com/articles?page[offset]=2",
    "last": "https://example.com/articles?page[offset]=10"
  },
}
EOF;
    }

    private function getInvalidJsonApiResponseBody(): string
    {
        return <<<EOF
{
    "links": {
        "self": "https://example.com/articles",
        "next": "https://example.com/articles?page[offset]=2",
        "last": "https://example.com/articles?page[offset]=10"
    },
    "data": [
        {
            "type": "articles",
            "id": "1",
            "key": "1",
            "attributes": {
                "title": "JSON API paints my bikeshed!"
            }
        }
    ]
}
EOF;
    }

    private function getRequest(): JsonApiRequestInterface
    {
        return new JsonApiRequest(new ServerRequest(), new DefaultExceptionFactory());
    }

    private function createHandler(ResponseInterface $response): RequestHandlerInterface
    {
        return new class ($response) implements RequestHandlerInterface {
            private ResponseInterface $response;

            public function __construct(ResponseInterface $response)
            {
                $this->response = $response;
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };
    }
}
