<?php

declare(strict_types=1);

namespace WoohooLabs\YinMiddleware\Utils;

use LogicException;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use WoohooLabs\Yin\JsonApi\Exception\DefaultExceptionFactory;
use WoohooLabs\Yin\JsonApi\Exception\ExceptionFactoryInterface;

abstract class JsonApiMessageValidator
{
    protected ExceptionFactoryInterface $exceptionFactory;
    protected bool $includeOriginalMessageInResponse;
    protected bool $validateJsonBody;
    protected bool $validateJsonApiBody;

    public function __construct(
        bool $includeOriginalMessageInResponse,
        bool $validateJsonBody,
        bool $validateJsonApiBody,
        ?ExceptionFactoryInterface $exceptionFactory = null,
        private readonly ?StreamFactoryInterface $streamFactory = null
    ) {
        $this->exceptionFactory = $exceptionFactory ?? new DefaultExceptionFactory();
        $this->includeOriginalMessageInResponse = $includeOriginalMessageInResponse;
        $this->validateJsonBody = $validateJsonBody;
        $this->validateJsonApiBody = $validateJsonApiBody;
    }

    protected function bufferBody(StreamInterface $body): StreamInterface
    {
        $buffer = $this->streamFactory?->createStream();
        if ($buffer === null || $buffer->isSeekable() === false || $buffer->isWritable() === false) {
            throw new LogicException("Validating a non-seekable body requires a stream factory that creates a writable, seekable stream.");
        }

        $buffer->write($body->getContents());
        $buffer->rewind();

        return $buffer;
    }
}
