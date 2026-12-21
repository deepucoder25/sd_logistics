<?php

namespace App\Libraries;

/** An error whose message is safe to show to the person who sent the request. */
final class ApiError extends \RuntimeException
{
    /** @param string|list<string> $detail */
    public function __construct(public int $status, public string|array $detail, public array $extra = [])
    {
        parent::__construct(is_array($detail) ? implode(', ', $detail) : $detail);
    }

    public static function notFound(string $message): self
    {
        return new self(404, $message);
    }
}
