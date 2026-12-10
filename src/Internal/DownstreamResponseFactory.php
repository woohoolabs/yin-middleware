<?php

declare(strict_types=1);

namespace WoohooLabs\YinMiddleware\Internal;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/** @internal */
final readonly class DownstreamResponseFactory implements ResponseFactoryInterface
{
    public function __construct(
        private ResponseInterface $response,
        private StreamFactoryInterface $streamFactory
    ) {
    }

    public function createResponse(int $code = 200, string $reasonPhrase = ""): ResponseInterface
    {
        return $this->response
            ->withStatus($code, $reasonPhrase)
            ->withBody($this->streamFactory->createStream());
    }
}
