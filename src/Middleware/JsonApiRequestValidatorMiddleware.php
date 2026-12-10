<?php

declare(strict_types=1);

namespace WoohooLabs\YinMiddleware\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use WoohooLabs\Yin\JsonApi\Exception\ExceptionFactoryInterface;
use WoohooLabs\Yin\JsonApi\Negotiation\RequestValidator;
use WoohooLabs\Yin\JsonApi\Request\JsonApiRequestInterface;
use WoohooLabs\YinMiddleware\Exception\JsonApiRequestException;
use WoohooLabs\YinMiddleware\Utils\JsonApiMessageValidator;

class JsonApiRequestValidatorMiddleware extends JsonApiMessageValidator implements MiddlewareInterface
{
    protected bool $negotiate;
    protected bool $validateQueryParams;
    protected RequestValidator $validator;

    public function __construct(
        ?ExceptionFactoryInterface $exceptionFactory = null,
        bool $includeOriginalMessageInResponse = true,
        bool $negotiate = true,
        bool $validateQueryParams = true,
        bool $validateJsonBody = true,
        ?StreamFactoryInterface $streamFactory = null
    ) {
        parent::__construct($includeOriginalMessageInResponse, $validateJsonBody, false, $exceptionFactory, $streamFactory);
        $this->negotiate = $negotiate;
        $this->validateQueryParams = $validateQueryParams;
        $this->validator = new RequestValidator($this->exceptionFactory, $this->includeOriginalMessageInResponse);
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $jsonApiRequest = $this->getJsonApiRequest($request);

        if ($this->negotiate) {
            $this->validator->negotiate($jsonApiRequest);
        }

        if ($this->validateQueryParams) {
            $this->validator->validateQueryParams($jsonApiRequest);
        }

        if ($this->validateJsonBody) {
            $body = $jsonApiRequest->getBody();
            if ($body->isSeekable() === false) {
                $jsonApiRequest = $this->getJsonApiRequest($jsonApiRequest->withBody($this->bufferBody($body)));
            }
            $this->validator->validateJsonBody($jsonApiRequest);
        }

        return $handler->handle($jsonApiRequest);
    }

    protected function getJsonApiRequest(ServerRequestInterface $request): JsonApiRequestInterface
    {
        if ($request instanceof JsonApiRequestInterface) {
            return $request;
        }

        throw new JsonApiRequestException();
    }
}
