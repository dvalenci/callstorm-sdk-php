# Changelog

All notable changes to `voxcore/sdk` are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project adheres to
[Semantic Versioning](https://semver.org/).

## [0.2.1] - 2026-10-18

### Fixed

- `Exports::waitUntilDone()` waited for statuses the API never emits (`READY` / `ERROR`) and always timed out. It now
  follows the API's `PENDING → RUNNING → DONE | FAILED`; the old constants remain as deprecated aliases.

### Changed

- Default base URL is `https://api.callstorm.ai/v1/ext` (the product's brand since decision #63); `api.voxcore.io`
  keeps working as an alias. README and examples point at callstorm.ai and at the repository `dvalenci/voxcore`.

## [0.2.0] - 2026-10-06

### Added

- `Agents` resource (`$client->agents()`): list, get, create, update, delete, `setStatus()` (supervisor),
  `sipCredentials()` and **`sessionToken()`** — the short-lived token that runs the VoxCore agent console embedded
  in your CRM (`POST /agents/{id}/session-token`, scope `settings:telephony`), plus `Agents::loaderUrl()` for the
  widget script. See "Consola de agente en tu CRM" in the README and `examples/crm-agent-widget.php`.

## [0.1.0] - 2026-10-03

### Added

- `VoxCore\Client` with `X-Api-Key` / Bearer authentication, JSON encoding, cursor pagination (`Paginator`),
  rate-limit introspection (`rateLimit()`), `Idempotency-Key` support and automatic retries
  (429 honouring `resetAt`, network errors and 502/503/504 with exponential backoff).
- Resources mapping every route of the external API: `Campaigns`, `Templates`, `LeadLists`, `Files`, `Dnc`,
  `Calls`, `Exports`, `Account`, `Credits`, `Webhooks`, `ApiKeys`, plus `me()` and `dashboard()`.
- Conveniences: `LeadLists::uploadFile()`, `LeadLists::createFromFile()`, `LeadLists::waitUntilReady()`,
  `Exports::waitUntilDone()`, `Campaigns::launch()` with optional `startAt`.
- Typed exceptions mapped from the API error codes (`ValidationException`, `UnauthorizedException`,
  `ForbiddenException`, `NotFoundException`, `ConflictException`, `InsufficientCreditsException`,
  `PayloadTooLargeException`, `RateLimitedException`, `TransportException`).
- Webhook helpers: `Webhook\Signature` (constant-time HMAC-SHA256 verification) and `Webhook\Event`
  (`fromRequest()`, `fromGlobals()`, type helpers).
- PHPUnit 10 test suite with an in-memory transport, examples and Spanish README.
