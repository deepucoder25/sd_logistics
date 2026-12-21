<?php

namespace App\Libraries;

/** Reads and checks the fields of a request. Fields that are not expected are refused. */
final class Input
{
    private array $errors = [];
    private array $seen = [];

    public function __construct(private array $data)
    {
    }

    /** Text. With $clean, control characters are removed and the ends trimmed. */
    public function text(string $key, int $min, int $max, bool $required = true, ?string $message = null, bool $clean = true): ?string
    {
        $value = $this->read($key);
        if ($value === null) {
            return $required ? $this->fail($message ?? "{$key} is required") : null;
        }
        if (! is_string($value)) {
            return $this->fail($message ?? "{$key} must be text");
        }
        if ($clean) {
            $value = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value));
        }
        $length = mb_strlen($value);
        if ($length < $min) {
            return $this->fail($message ?? "{$key} is too short");
        }
        if ($length > $max) {
            return $this->fail("{$key} is too long");
        }

        return $value;
    }

    public function match(string $key, string $pattern, bool $required, string $message, int $max = 200): ?string
    {
        $value = $this->text($key, 0, $max, $required, $message);
        // An empty optional field is allowed: forms send it for "not given".
        if ($value === null || ($value === '' && ! $required)) {
            return $value;
        }

        return preg_match($pattern, $value) ? $value : $this->fail($message);
    }

    public function choice(string $key, array $allowed, bool $required = true): ?string
    {
        $value = $this->read($key);
        if ($value === null && ! $required) {
            return null;
        }

        return in_array($value, $allowed, true) ? $value : $this->fail("{$key} must be one of: " . implode(', ', $allowed));
    }

    /** A whole number. With $fromText, "5" from a multipart form is accepted too. */
    public function number(string $key, int $min, int $max, bool $required = true, ?string $message = null, bool $fromText = false): ?int
    {
        $value = $this->read($key);
        if ($value === null) {
            return $required ? $this->fail($message ?? "{$key} is required") : null;
        }
        if ($fromText && is_string($value) && preg_match('/^-?\d{1,12}$/', $value)) {
            $value = (int) $value;
        }
        if (! is_int($value) || $value < $min || $value > $max) {
            return $this->fail($message ?? "{$key} must be a whole number between {$min} and {$max}");
        }

        return $value;
    }

    public function raw(string $key): mixed
    {
        return $this->read($key);
    }

    public function done(): void
    {
        foreach (array_diff(array_keys($this->data), $this->seen) as $extra) {
            $this->errors[] = "property {$extra} should not exist";
        }
        if ($this->errors !== []) {
            throw new ApiError(400, $this->errors);
        }
    }

    private function read(string $key): mixed
    {
        $this->seen[] = $key;

        return $this->data[$key] ?? null;
    }

    private function fail(string $message): null
    {
        $this->errors[] = $message;

        return null;
    }
}
