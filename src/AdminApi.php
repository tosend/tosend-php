<?php

/**
 * ToSend PHP SDK — Admin API
 *
 * Account-level management: sending domains, delivery logs, suppressions,
 * webhooks, sending keys, client teams and inboxes.
 *
 * @version 1.0.0
 * @license MIT
 */

namespace ToSend;

/**
 * Account-level API client.
 *
 * Deliberately a separate class from ToSend\Api: admin keys and sending keys
 * are different credentials and are not interchangeable. A sending key cannot
 * manage the account, and an admin key can only send when it holds the
 * emails:send scope. Keeping them on separate clients makes that mistake
 * obvious in your own code rather than a 401 in production.
 *
 * Example:
 *
 *     $admin = new \ToSend\AdminApi(getenv('TOSEND_ADMIN_KEY'));
 *
 *     $domain = $admin->createDomain('client.example.com');
 *     $detail = $admin->getDomain($domain['id']);
 *     print_r($detail['dns_records']['dkim']);
 *     // No verify call needed — toSend checks DNS every 10 minutes.
 */
class AdminApi
{
    /** Admin keys carry their own prefix so they cannot be confused with sending keys. */
    const KEY_PREFIX = 'tsend_admin_';

    private string $apiKey;
    private string $baseUrl = 'https://api.tosend.com';
    private ?int $accountId = null;
    private int $timeout = 30;

    /**
     * @param string $apiKey Your admin API key (tsend_admin_...)
     * @throws ToSendException
     */
    public function __construct(string $apiKey)
    {
        $apiKey = trim($apiKey);

        if ($apiKey === '') {
            throw new ToSendException('Admin API key is required', 401);
        }

        // Caught here rather than as a 401 from the server: pasting a sending
        // key is the likeliest mistake, and the message should say so.
        if (strpos($apiKey, self::KEY_PREFIX) !== 0) {
            throw new ToSendException(
                'This is not an admin API key. Admin keys start with "' . self::KEY_PREFIX
                . '" and are created in the dashboard under API Keys.',
                401
            );
        }

        $this->apiKey = $apiKey;
    }

    public function setBaseUrl(string $baseUrl): self
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        return $this;
    }

    public function setTimeout(int $seconds): self
    {
        $this->timeout = $seconds;
        return $this;
    }

    /**
     * Return a client scoped to one of your child teams.
     *
     * Requests then carry X-Account-Id, so they act on that team rather than
     * on your own account.
     */
    public function forAccount(int $accountId): self
    {
        $clone = clone $this;
        $clone->accountId = $accountId;
        return $clone;
    }

    /**
     * The team this key acts on, the key itself and its scopes. Needs no
     * scope, so it is the way to check a key works. The domain list is
     * included only for a key with domains:read.
     */
    public function getInfo(): array
    {
        return $this->request('GET', '/v2/info');
    }

    // -------------------------------------------------------------------------
    // Sending (requires the emails:send scope)
    // -------------------------------------------------------------------------

    /**
     * Send an email as the targeted team (the key's own, or one set with
     * forAccount()). The key must hold the `emails:send` scope.
     *
     * @param array $email Same shape as the sending API (from, to, subject, html...)
     */
    public function send(array $email): array
    {
        return $this->request('POST', '/v2/emails', $email);
    }

    /**
     * Send up to 100 emails in one request; same scope and targeting as send().
     */
    public function batch(array $emails): array
    {
        return $this->request('POST', '/v2/emails/batch', ['emails' => $emails]);
    }

    // -------------------------------------------------------------------------
    // Domains
    // -------------------------------------------------------------------------

    /**
     * List domains, paginated.
     *
     * @param  array $params page, per_page (1-100, default 25)
     * @return array {data, total, page, per_page, account_id}
     */
    public function listDomains(array $params = []): array
    {
        return $this->request('GET', '/v2/domains', [], $params);
    }

    /**
     * Add a sending domain.
     *
     * The domain starts in `draft`. There is NO verify call to make: toSend
     * checks public DNS every 10 minutes and provisions the domain as soon as
     * the records resolve.
     *
     * A duplicate throws a ToSendException with code 409. Treat that as
     * "already exists, go read it" — domain names are globally unique, so a
     * retry after a timeout hits this for a domain your first call created
     * successfully.
     *
     * @throws ToSendException
     */
    public function createDomain(string $name): array
    {
        $response = $this->request('POST', '/v2/domains', ['name' => $name]);
        return $response['data'] ?? [];
    }

    /**
     * Domain detail plus the DNS records your customer must publish.
     *
     * The DKIM key is unique to the team that owns the domain — do not cache
     * a value and reuse it for another domain or team, it will not verify.
     */
    public function getDomain(string $id): array
    {
        $response = $this->request('GET', '/v2/domains/' . rawurlencode($id));
        return $response['data'] ?? [];
    }

    /**
     * Remove a domain.
     *
     * Does NOT touch your customer's DNS zone. Records left published can let
     * the domain be re-verified elsewhere, so clean them up yourself.
     */
    public function deleteDomain(string $id): array
    {
        return $this->request('DELETE', '/v2/domains/' . rawurlencode($id));
    }

    // -------------------------------------------------------------------------
    // Email logs
    // -------------------------------------------------------------------------

    /**
     * @param array $params page, per_page (1-100), status, domain, from, to, search
     */
    public function listEmails(array $params = []): array
    {
        return $this->request('GET', '/v2/emails', [], $params);
    }

    /** Look up one message by the id POST /v2/emails returned. */
    public function getEmail(string $messageId): array
    {
        $response = $this->request('GET', '/v2/emails/' . rawurlencode($messageId));
        return $response['data'] ?? [];
    }

    // -------------------------------------------------------------------------
    // Suppressions
    // -------------------------------------------------------------------------

    /**
     * @param array $params page, per_page, search, status
     */
    public function listSuppressions(array $params = []): array
    {
        return $this->request('GET', '/v2/suppressions', [], $params);
    }

    /**
     * Reactivate an address.
     *
     * Limited to 500 per day per account, shared with the dashboard.
     */
    public function deleteSuppression(string $email): array
    {
        return $this->request('DELETE', '/v2/suppressions', [], ['email' => $email]);
    }

    // -------------------------------------------------------------------------
    // Webhooks
    // -------------------------------------------------------------------------

    /**
     * List webhooks, paginated.
     *
     * @param  array $params page, per_page
     * @return array {data, total, page, per_page}
     */
    public function listWebhooks(array $params = []): array
    {
        return $this->request('GET', '/v2/webhooks', [], $params);
    }

    /**
     * @param array $params url (required), events (required: 'bounced' and/or
     *                      'complaint'), title, include_message
     * @return array The webhook, including its signing `secret`. toSend
     *               generates the secret and returns it only in this
     *               response, so store it now.
     */
    public function createWebhook(array $params): array
    {
        $response = $this->request('POST', '/v2/webhooks', $params);
        return $response['data'] ?? [];
    }

    public function updateWebhook(int $id, array $params): array
    {
        $response = $this->request('PUT', '/v2/webhooks/' . $id, $params);
        return $response['data'] ?? [];
    }

    public function deleteWebhook(int $id): array
    {
        return $this->request('DELETE', '/v2/webhooks/' . $id);
    }

    // -------------------------------------------------------------------------
    // Sending API keys
    // -------------------------------------------------------------------------

    /**
     * List sending keys, paginated. Keys come back masked.
     *
     * @param  array $params page, per_page
     * @return array {data, total, page, per_page}
     */
    public function listSendingKeys(array $params = []): array
    {
        return $this->request('GET', '/v2/api-keys', [], $params);
    }

    /**
     * Mint a sending key for this team — how you give each client their own.
     *
     * The raw key is in the response and nowhere else, ever. Pass $domain (a
     * domain id) to restrict it to one domain; omit it for all domains on the
     * team. Needs the `api_keys:write` and `emails:send` scopes.
     */
    public function createSendingKey(string $name, ?string $domain = null): array
    {
        $payload = ['name' => $name];
        if ($domain !== null) {
            $payload['domain'] = $domain;
        }

        $response = $this->request('POST', '/v2/api-keys', $payload);
        return $response['data'] ?? [];
    }

    public function deleteSendingKey(int $id): array
    {
        return $this->request('DELETE', '/v2/api-keys/' . $id);
    }

    // -------------------------------------------------------------------------
    // Teams
    // -------------------------------------------------------------------------

    /**
     * Your account and its child teams.
     *
     * `credit_balance` on the account is the pooled figure for everything;
     * child teams draw on it and have no balance of their own.
     */
    public function listTeams(): array
    {
        $response = $this->request('GET', '/v2/teams');
        return $response['data'] ?? [];
    }

    /**
     * Only the parent account can create teams, so do not use forAccount().
     *
     * @param string|null $sesRegion 'us-east-1' (default) or 'eu-central-1'.
     *                               Fixed for the life of the team.
     */
    public function createTeam(string $name, ?string $sesRegion = null): array
    {
        $body = ['name' => $name];
        if ($sesRegion !== null) {
            $body['ses_region'] = $sesRegion;
        }

        $response = $this->request('POST', '/v2/teams', $body);
        return $response['data'] ?? [];
    }

    /**
     * @param array $params name and/or status ('active' | 'suspended')
     */
    public function updateTeam(int $id, array $params): array
    {
        $response = $this->request('PUT', '/v2/teams/' . $id, $params);
        return $response['data'] ?? [];
    }

    // -------------------------------------------------------------------------
    // Inbox (receiving and shared inboxes). Scopes: inbox:read, inbox:write;
    // sending needs inbox:send and emails:send. Inbox = ibx_ id or address.
    // -------------------------------------------------------------------------

    public function listInboxes(): array
    {
        return $this->request('GET', '/v2/inboxes')['data'] ?? [];
    }

    public function getInbox(string $inbox): array
    {
        return $this->request('GET', '/v2/inboxes/' . rawurlencode($inbox))['data'] ?? [];
    }

    /**
     * @param array $params bucket (open|waiting|done), view (spam|trash), status, assignee, label, contact, after, limit
     * @return array{data: array, next_cursor: ?string}
     */
    public function listThreads(string $inbox, array $params = []): array
    {
        return $this->request('GET', '/v2/inboxes/' . rawurlencode($inbox) . '/threads', [], $params);
    }

    public function searchThreads(string $inbox, string $q, ?int $limit = null): array
    {
        return $this->request('GET', '/v2/inboxes/' . rawurlencode($inbox) . '/search', [], ['q' => $q, 'limit' => $limit]);
    }

    public function getThread(string $inbox, string $thread): array
    {
        return $this->request('GET', $this->threadPath($inbox, $thread))['data'] ?? [];
    }

    /** @param array $change status, priority, assignee, labels, inbox, spam, trash */
    public function updateThread(string $inbox, string $thread, array $change): array
    {
        return $this->request('PUT', $this->threadPath($inbox, $thread), $change)['data'] ?? [];
    }

    /**
     * Reply in a thread from the inbox address.
     *
     * @param array $params text, html, to, cc, bcc, reply_all, status (e.g. 'solved')
     */
    public function replyToThread(string $inbox, string $thread, array $params, ?string $idempotencyKey = null): array
    {
        return $this->request('POST', $this->threadPath($inbox, $thread) . '/reply', $params, [], $idempotencyKey)['data'] ?? [];
    }

    public function forwardThread(string $inbox, string $thread, array $params, ?string $idempotencyKey = null): array
    {
        return $this->request('POST', $this->threadPath($inbox, $thread) . '/forward', $params, [], $idempotencyKey)['data'] ?? [];
    }

    /** A new thread. Workspaces on the watch tier can only reply: ToSendException 403 compose_not_allowed. */
    public function sendFromInbox(string $inbox, array $params, ?string $idempotencyKey = null): array
    {
        return $this->request('POST', '/v2/inboxes/' . rawurlencode($inbox) . '/send', $params, [], $idempotencyKey)['data'] ?? [];
    }

    public function addNote(string $inbox, string $thread, string $body, array $mentions = []): array
    {
        return $this->request('POST', $this->threadPath($inbox, $thread) . '/notes', ['body' => $body, 'mentions' => $mentions])['data'] ?? [];
    }

    public function createDraft(string $inbox, array $params): array
    {
        return $this->request('POST', '/v2/inboxes/' . rawurlencode($inbox) . '/drafts', $params)['data'] ?? [];
    }

    public function sendDraft(string $inbox, string $draftId): array
    {
        return $this->request('POST', '/v2/inboxes/' . rawurlencode($inbox) . '/drafts/' . rawurlencode($draftId) . '/send')['data'] ?? [];
    }

    public function getMessageAttachments(string $inbox, string $messageId): array
    {
        return $this->request('GET', '/v2/inboxes/' . rawurlencode($inbox) . '/messages/' . rawurlencode($messageId) . '/attachments')['data'] ?? [];
    }

    public function replayMessage(string $inbox, string $messageId): array
    {
        return $this->request('POST', '/v2/inboxes/' . rawurlencode($inbox) . '/messages/' . rawurlencode($messageId) . '/replay')['data'] ?? [];
    }

    private function threadPath(string $inbox, string $thread): string
    {
        return '/v2/inboxes/' . rawurlencode($inbox) . '/threads/' . rawurlencode($thread);
    }

    // -------------------------------------------------------------------------
    // Internals
    // -------------------------------------------------------------------------

    /**
     * @throws ToSendException
     */
    private function request(string $method, string $endpoint, array $data = [], array $query = [], ?string $idempotencyKey = null): array
    {
        $url = $this->baseUrl . $endpoint;

        $query = array_filter($query, static function ($value) {
            return $value !== null && $value !== '';
        });

        if ($query) {
            $url .= '?' . http_build_query($query);
        }

        $headers = [
            'Authorization: Bearer ' . $this->apiKey,
            'Content-Type: application/json',
            'Accept: application/json',
        ];

        if ($this->accountId !== null) {
            $headers[] = 'X-Account-Id: ' . $this->accountId;
        }

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);

        if ($data) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);

        // A no-op since PHP 8.0 and deprecated in 8.5; still frees the handle on 7.4.
        if (PHP_VERSION_ID < 80000) {
            curl_close($ch);
        }

        if ($error) {
            throw new ToSendException('cURL error: ' . $error);
        }

        $decoded = json_decode($response, true);

        if (!is_array($decoded)) {
            $decoded = [];
        }

        if ($httpCode >= 400) {
            throw new ToSendException(
                $decoded['message'] ?? 'Unknown error',
                $httpCode,
                $decoded['errors'] ?? []
            );
        }

        return $decoded;
    }
}
