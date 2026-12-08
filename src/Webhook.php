<?php

namespace ToSend;

/**
 * Verify inbox webhooks (Standard Webhooks).
 *
 *     $event = \ToSend\Webhook::verify(file_get_contents('php://input'), getallheaders(), getenv('TOSEND_INBOX_SECRET'));
 *     if ($event['type'] === 'inbox.message.received') { ... $event['data']['stripped_text'] ... }
 *
 * HMAC-SHA256 of "webhook-id.webhook-timestamp.body" with the inbox's secret,
 * constant-time compare, timestamp within 5 minutes either way. During a
 * secret rotation two signatures arrive; either one passing is enough.
 * Pass the body exactly as received.
 */
class Webhook
{
    const TOLERANCE_SECONDS = 300;

    /**
     * @param string $payload The raw request body
     * @param array $headers Request headers (any case)
     * @param string $secret The inbox webhook secret (whsec_...)
     * @param int|null $now Unix time (tests)
     * @return array The decoded payload
     * @throws ToSendException 401 with a reason in errors['reason']
     */
    public static function verify(string $payload, array $headers, string $secret, ?int $now = null): array
    {
        $lower = [];
        foreach ($headers as $k => $v) {
            $lower[strtolower((string) $k)] = trim(is_array($v) ? (string) reset($v) : (string) $v);
        }
        $id = $lower['webhook-id'] ?? '';
        $timestamp = $lower['webhook-timestamp'] ?? '';
        $signatures = $lower['webhook-signature'] ?? '';
        if ($id === '' || $timestamp === '' || $signatures === '') {
            self::fail('missing_headers', 'Missing webhook-id, webhook-timestamp or webhook-signature header');
        }

        $b64 = preg_replace('/^whsec_/', '', trim($secret));
        $key = (preg_match('/^[A-Za-z0-9+\/]+={0,2}$/', $b64) && strlen($b64) % 4 === 0) ? base64_decode($b64, true) : false;
        if ($key === false || $key === '') {
            self::fail('invalid_secret', 'The webhook secret is empty or not base64');
        }

        if (!preg_match('/^\d+$/', $timestamp)) {
            self::fail('invalid_timestamp', 'webhook-timestamp is not a Unix time in seconds');
        }
        $now = $now ?? time();
        if ($now - (int) $timestamp > self::TOLERANCE_SECONDS) {
            self::fail('timestamp_too_old', 'webhook-timestamp is more than 5 minutes old');
        }
        if ((int) $timestamp - $now > self::TOLERANCE_SECONDS) {
            self::fail('timestamp_too_new', 'webhook-timestamp is more than 5 minutes in the future');
        }

        $expected = base64_encode(hash_hmac('sha256', $id . '.' . $timestamp . '.' . $payload, $key, true));
        $matched = false;
        foreach (explode(' ', $signatures) as $part) {
            $comma = strpos($part, ',');
            if ($comma === false || substr($part, 0, $comma) !== 'v1') {
                continue;
            }
            if (hash_equals($expected, substr($part, $comma + 1))) {
                $matched = true;
            }
        }
        if (!$matched) {
            self::fail('invalid_signature', 'No webhook signature matches this secret');
        }

        $decoded = json_decode($payload, true);
        if (!is_array($decoded) || array_is_list_compat($decoded)) {
            self::fail('invalid_payload', 'The webhook body is not a JSON object');
        }
        return $decoded;
    }

    private static function fail(string $reason, string $message): void
    {
        throw new ToSendException($message, 401, ['reason' => $reason]);
    }
}

/** array_is_list() for PHP 7.4. */
function array_is_list_compat(array $a): bool
{
    return $a !== [] && array_keys($a) === range(0, count($a) - 1);
}
