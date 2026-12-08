<?php
// php tests/inbox-test.php — Standard Webhooks spec vector and the failure reasons.
require __DIR__ . '/../src/ToSendException.php';
require __DIR__ . '/../src/Webhook.php';

$fails = 0;
function check($label, $ok) { global $fails; echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n"; if (!$ok) $fails++; }
function reason(callable $f) { try { $f(); } catch (\ToSend\ToSendException $e) { return $e->getErrors()['reason'] ?? 'no-reason'; } return 'no-throw'; }

$secret = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';
$id = 'msg_p5jXN8AQM9LWM0D4loKWxJek';
$ts = 1614265330;
$body = '{"test": 2432232314}';
$sig = 'v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=';
$h = ['Webhook-Id' => $id, 'webhook-timestamp' => (string) $ts, 'webhook-signature' => $sig];

check('spec vector verifies', \ToSend\Webhook::verify($body, $h, $secret, $ts) === ['test' => 2432232314]);
check('one changed byte → invalid_signature', reason(fn() => \ToSend\Webhook::verify('{"test": 2432232315}', $h, $secret, $ts)) === 'invalid_signature');
check('6 minutes old → timestamp_too_old', reason(fn() => \ToSend\Webhook::verify($body, $h, $secret, $ts + 360)) === 'timestamp_too_old');
check('rotation: either signature passes', \ToSend\Webhook::verify($body, array_merge($h, ['webhook-signature' => 'v1,AAAA ' . $sig]), $secret, $ts) !== []);
check('missing header → missing_headers', reason(fn() => \ToSend\Webhook::verify($body, ['webhook-id' => $id], $secret, $ts)) === 'missing_headers');
check('bad secret → invalid_secret', reason(fn() => \ToSend\Webhook::verify($body, $h, 'whsec_###', $ts)) === 'invalid_secret');
check('v2 prefix ignored', reason(fn() => \ToSend\Webhook::verify($body, array_merge($h, ['webhook-signature' => str_replace('v1,', 'v2,', $sig)]), $secret, $ts)) === 'invalid_signature');

echo ($fails === 0 ? "\nall passed\n" : "\n$fails failed\n");
exit($fails === 0 ? 0 : 1);
