<?php

namespace App\Support;

/**
 * Redacts credentials and obvious PII from structured log context and
 * messages (STORY-025 AC-04, STORY-027 AC-04). Logs should already avoid raw
 * message bodies; this is defence in depth.
 */
class LogRedactor
{
    private const REDACTED = '[redacted]';

    private const SENSITIVE_KEY = '/authorization|password|passwd|secret|token|api[_-]?key|credential|cookie|set-cookie/i';

    private const PII_KEY = '/customer_ref|phone|msisdn|email|body|message_text|prompt/i';

    /** @var list<string> */
    private const SENSITIVE_PATTERNS = [
        '/Bearer\s+[A-Za-z0-9\-._~+\/]+=*/i',
        '/\bsk-[A-Za-z0-9_\-]{8,}\b/',
        '/sha256=[a-f0-9]{16,}/i',
    ];

    public static function context(array $context): array
    {
        return self::walk($context);
    }

    public static function message(string $message): string
    {
        foreach (self::SENSITIVE_PATTERNS as $pattern) {
            $message = preg_replace($pattern, self::REDACTED, $message) ?? $message;
        }

        return $message;
    }

    private static function walk(mixed $value): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $key => $item) {
                if (is_string($key) && (preg_match(self::SENSITIVE_KEY, $key) === 1 || preg_match(self::PII_KEY, $key) === 1)) {
                    $out[$key] = self::REDACTED;

                    continue;
                }
                $out[$key] = self::walk($item);
            }

            return $out;
        }

        if (is_string($value)) {
            return self::message($value);
        }

        return $value;
    }
}
