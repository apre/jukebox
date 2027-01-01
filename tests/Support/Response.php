<?php

namespace Jukebox\Tests\Support;

final class Response
{
    public function __construct(
        public readonly int $status,
        public readonly string $location,
        public readonly string $body
    ) {
    }

    public function json(): array
    {
        return json_decode($this->body, true, 512, JSON_THROW_ON_ERROR);
    }
}
