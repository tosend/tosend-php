# toSend PHP SDK

Official PHP SDK for [toSend](https://tosend.com), a transactional email service for apps, websites and agencies.

## What is toSend?

toSend is a transactional email service, in the same category as Postmark, Mailgun, SendGrid and Resend. It delivers the email your app sends, such as password resets, receipts and notifications. It also sends marketing email, such as newsletters, to people who opted in. You can send through the REST API, an SMTP relay, or the free FluentSMTP plugin on WordPress. toSend is built by WPManageNinja, the team behind FluentSMTP, FluentCRM and Fluent Forms.

- One plan with every feature included: verified domains, 14-day searchable logs, automatic suppressions and signed webhooks
- A workspace for each project or client, with its own domains, API keys and sending reputation (the API calls a workspace a team)
- Official SDKs for [Node.js](https://github.com/tosend/tosend-node), [Python](https://github.com/tosend/tosend-python), [Go](https://github.com/tosend/tosend-go), [PHP](https://github.com/tosend/tosend-php) and [Laravel](https://github.com/tosend/tosend-laravel)
- A hosted [MCP server](https://tosend.com/docs/guide/mcp/) to manage your account from Claude, ChatGPT or any MCP client
- Data [stored in the EU](https://tosend.com/eu/)

To send email you need an API key from the [dashboard](https://dash.tosend.com) and a verified sending domain.

[Website](https://tosend.com) · [Docs](https://tosend.com/docs/) · [API reference](https://tosend.com/docs/api/introduction/) · [Pricing](https://tosend.com/pricing/)

## Features

- Send one email, or up to 100 in one batch request
- To, CC and BCC with up to 50 recipients per email, plus reply-to and custom headers
- File attachments and inline images, up to 10 MB per email
- A plain-text version is generated for you when you send only HTML
- Account info: status, credit balance, send rate and the verification status of each domain
- An Admin API client (`AdminApi`) for agencies and platforms: create a workspace for each client, add domains and read their DNS records, create sending keys, manage webhooks and suppressions, and read email logs
- `ToSendException` with the HTTP status code, the API's message and field errors
- No dependencies beyond the `curl` and `json` extensions, and it works without Composer
- PHP 7.4 or higher

## Requirements

- PHP 7.4 or higher
- cURL extension

## Installation

### With Composer

```bash
composer require tosend/tosend-php
```

### Without Composer

The SDK has no external dependencies, so you can use it without Composer:

1. Download [`src/Api.php`](https://github.com/tosend/tosend-php/blob/master/src/Api.php) and [`src/ToSendException.php`](https://github.com/tosend/tosend-php/blob/master/src/ToSendException.php) (plus [`src/AdminApi.php`](https://github.com/tosend/tosend-php/blob/master/src/AdminApi.php) for the Admin API)
2. Place them anywhere in your project
3. Include them in your code:

```php
require_once 'path/to/ToSendException.php';
require_once 'path/to/Api.php';

$tosend = new ToSend\Api('tsend_your_api_key');
```

That's it! The SDK only requires PHP 7.4+ with the `curl` and `json` extensions, which are included in most PHP installations.

## Quick Start

```php
use ToSend\Api;

$tosend = new Api('tsend_your_api_key');

$response = $tosend->send([
    'from' => [
        'email' => 'hello@yourdomain.com',
        'name' => 'Your App'
    ],
    'to' => [
        ['email' => 'user@example.com']
    ],
    'subject' => 'Hello from ToSend!',
    'html' => '<h1>Welcome!</h1><p>Thanks for signing up.</p>'
]);

echo $response['message_id'];
```

## Usage

### Send an Email

```php
$response = $tosend->send([
    'from' => [
        'email' => 'hello@yourdomain.com',
        'name' => 'Your App'  // optional
    ],
    'to' => [
        ['email' => 'user@example.com'],
        ['email' => 'another@example.com', 'name' => 'John Doe']
    ],
    'subject' => 'Welcome!',
    'html' => '<h1>Hello</h1>',
    'text' => 'Hello'  // optional, auto-generated from HTML if not provided
]);
```

### With CC, BCC, and Reply-To

```php
$response = $tosend->send([
    'from' => ['email' => 'hello@yourdomain.com'],
    'to' => [['email' => 'user@example.com']],
    'cc' => [['email' => 'cc@example.com']],
    'bcc' => [['email' => 'bcc@example.com']],
    'reply_to' => ['email' => 'support@yourdomain.com', 'name' => 'Support'],
    'subject' => 'Hello',
    'html' => '<p>Hello World</p>'
]);
```

### With Attachments

```php
$response = $tosend->send([
    'from' => ['email' => 'hello@yourdomain.com'],
    'to' => [['email' => 'user@example.com']],
    'subject' => 'Your Invoice',
    'html' => '<p>Please find your invoice attached.</p>',
    'attachments' => [
        [
            'type' => 'application/pdf',
            'name' => 'invoice.pdf',
            'content' => base64_encode(file_get_contents('invoice.pdf'))
        ]
    ]
]);
```

### Inline Images

Give an attachment a `content_id` and reference it from the HTML with `cid:`:

```php
$response = $tosend->send([
    'from' => ['email' => 'hello@yourdomain.com'],
    'to' => [['email' => 'user@example.com']],
    'subject' => 'Welcome',
    'html' => '<img src="cid:logo@yourdomain.com" alt="Logo">',
    'attachments' => [
        [
            'type' => 'image/png',
            'name' => 'logo.png',
            'content' => base64_encode(file_get_contents('logo.png')),
            'content_id' => 'logo@yourdomain.com'
        ]
    ]
]);
```

### Batch Sending

Send multiple emails in a single request:

```php
$response = $tosend->batch([
    [
        'from' => ['email' => 'hello@yourdomain.com'],
        'to' => [['email' => 'user1@example.com']],
        'subject' => 'Hello User 1',
        'html' => '<p>Hello!</p>'
    ],
    [
        'from' => ['email' => 'hello@yourdomain.com'],
        'to' => [['email' => 'user2@example.com']],
        'subject' => 'Hello User 2',
        'html' => '<p>Hello!</p>'
    ]
]);

foreach ($response['results'] as $result) {
    if ($result['status'] === 'success') {
        echo "Sent: " . $result['message_id'] . "\n";
    } else {
        echo "Failed: " . $result['message'] . "\n";
    }
}
```

### Get Account Info

```php
$info = $tosend->getAccountInfo();

echo "Status: " . $info['account']['status'] . "\n";
echo "Credits: " . ($info['account']['credit_balance'] ?? 'unlimited') . "\n";

foreach ($info['domains'] as $domain) {
    echo $domain['domain_name'] . ": " . $domain['verification_status'] . "\n";
}
```

## Admin API

`ToSend\AdminApi` is a separate client for the [Admin API](https://tosend.com/docs/api/admin-api). It takes an admin key (`tsend_admin_...`) and refuses a sending key at construction. Each call needs the matching [scope](https://tosend.com/docs/api/admin-api#scopes) on the key.

```php
$admin = new \ToSend\AdminApi(getenv('TOSEND_ADMIN_KEY'));

// Act on one of your client teams (sends X-Account-Id)
$client = $admin->forAccount(4203);

$domain = $client->createDomain('client.example.com');
$detail = $client->getDomain($domain['id']);
print_r($detail['dns_records']['dkim']); // show these records to your client

// Needs api_keys:write and emails:send
$key = $client->createSendingKey('Client: Acme Corp');
echo $key['api_key']; // returned once, store it now

// Needs emails:send
$client->send([
    'from'    => ['email' => 'hello@client.example.com'],
    'to'      => [['email' => 'user@example.com']],
    'subject' => 'Hi',
    'html'    => '<p>Hello</p>',
]);
```

Also available: `getInfo` (checks the key and lists its scopes), `listDomains`, `deleteDomain`, `listEmails`, `getEmail`, `listSuppressions`, `deleteSuppression`, `listWebhooks`, `createWebhook`, `updateWebhook`, `deleteWebhook`, `listSendingKeys`, `deleteSendingKey`, `listTeams`, `createTeam` (pass `'eu-central-1'` as the second argument for an EU team; the region can't be changed later), `updateTeam` and `batch`. List methods take `page` and `per_page` and return `data`, `total`, `page` and `per_page`.

## Error Handling

```php
use ToSend\Api;
use ToSend\ToSendException;

try {
    $response = $tosend->send([
        'from' => ['email' => 'hello@yourdomain.com'],
        'to' => [['email' => 'user@example.com']],
        'subject' => 'Hello',
        'html' => '<p>Hello</p>'
    ]);
} catch (ToSendException $e) {
    echo "Error: " . $e->getMessage() . "\n";
    echo "Code: " . $e->getCode() . "\n";

    // Get detailed validation errors
    foreach ($e->getErrors() as $field => $errors) {
        foreach ($errors as $key => $message) {
            echo "$field: $message\n";
        }
    }
}
```

## API Reference

### `new Api(string $apiKey)`

Create a new Api instance with your API key.

### `send(array $params): array`

Send a single email. Returns `['message_id' => '...']` on success.

### `batch(array $emails): array`

Send multiple emails. Returns `['results' => [...]]` with status for each email.

### `getAccountInfo(): array`

Get account and domain information.

### `setBaseUrl(string $url): self`

Set a custom API base URL (useful for testing).

## MCP server

toSend has a hosted [MCP](https://modelcontextprotocol.io) server, so an AI assistant or coding agent can work with a toSend account directly. It can add a domain and list the DNS records that are missing, create a sending key, look up whether an email was delivered, and list bounces and suppressions. There is nothing to install.

| Setting | Value |
|---|---|
| Server URL | `https://mcp.tosend.com/mcp` |
| Transport | Streamable HTTP |
| Authentication | OAuth. You approve the connection in the toSend dashboard and choose the workspace and permissions |

Claude Code:

```bash
claude mcp add --transport http tosend https://mcp.tosend.com/mcp
```

Cursor (`~/.cursor/mcp.json`):

```json
{
  "mcpServers": {
    "tosend": { "url": "https://mcp.tosend.com/mcp" }
  }
}
```

Claude, ChatGPT and VS Code are covered in the [MCP guide](https://tosend.com/docs/guide/mcp/).

## API limits and behaviour

| | |
|---|---|
| Base URL | `https://api.tosend.com` |
| Sending key | Starts with `tsend_`. Create it in the [dashboard](https://dash.tosend.com/app/api-keys). It can be restricted to one sending domain |
| Admin key | Starts with `tsend_admin_`. Used only by the Admin API client |
| From address | Must use a domain you have verified in toSend |
| Recipients | Up to 50 per email across `to`, `cc` and `bcc` |
| Attachments | Up to 10 MB per email in total |
| Batch | Up to 100 emails per request |
| Rate limit | The API returns `429` with a `Retry-After` header. Wait that long, then send the same request again |
| SMTP | `smtp.tosend.com` on port 465 (SSL/TLS) or 587 (STARTTLS), if you prefer SMTP to the API |

Full details are in the [API reference](https://tosend.com/docs/api/introduction/).

## License

MIT
