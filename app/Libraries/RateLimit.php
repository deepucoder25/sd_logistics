<?php

namespace App\Libraries;

/** Counts requests per visitor in fixed time windows, using one small file for each. */
final class RateLimit
{
    public static function hit(string $key, int $limit, int $seconds): void
    {
        $limit *= (int) Vp::config('rateLimitScale');
        $dir = rtrim(Vp::path('limitsDir'), '/\\');
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $handle = fopen($dir . '/' . hash('sha256', $key), 'c+');
        flock($handle, LOCK_EX);
        [$until, $count] = array_map('intval', explode(' ', stream_get_contents($handle) ?: '0 0'));
        if ($until <= time()) {
            [$until, $count] = [time() + $seconds, 0];
        }
        $count++;
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, "{$until} {$count}");
        flock($handle, LOCK_UN);
        fclose($handle);

        if (random_int(1, 200) === 1) {
            foreach (glob($dir . '/*') as $file) {
                if (filemtime($file) < time() - 86400) {
                    @unlink($file);
                }
            }
        }
        if ($count > $limit) {
            throw new ApiError(429, 'Too many requests. Please wait a few minutes and try again.');
        }
    }
}
