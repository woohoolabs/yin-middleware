<?php

declare(strict_types=1);

namespace WoohooLabs\YinMiddleware\Tests\Utils;

use Psr\Http\Message\ResponseInterface;
use WoohooLabs\Yin\JsonApi\JsonApi;

class FakeController
{
    public function __invoke(JsonApi $jsonApi): ResponseInterface
    {
        return $jsonApi->respond()->genericSuccess(201);
    }
}
