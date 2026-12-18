# Changelog

All notable changes to `callstorm/sdk` are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project adheres to
[Semantic Versioning](https://semver.org/).

## [0.4.0] - 2026-12-18

### Added

- `Actions` resource (`$client->actions()`) for the HTTP actions of the designs (platform decision #107): `get()`,
  `setHosts($hosts)`, `setSecret($name, $value)` and `deleteSecret($name)` manage the allowed domains and the write-only
  secrets the templates read as `{{secret:NAME}}`; `Actions::TRIGGER_*` constants name the four triggers (`on_dial`,
  `on_answer`, `agent_tool`, `on_end`). `Calls::get()` now documents `actionRuns` and `actionVariables`.
- `Calls::create($to, $templateId, $variables, ...)`: one call now with a template (`POST /calls`, platform decision #106)
  → `{callId, status: "queued"}`; `Calls::get()` answers while the call is queued, ringing or in progress (`state`). New
  webhook events `call.ringing` and `call.answered` (single calls only; `Event::isCallLive()`) and `call.transferred` (alias
  of `call.completed` for transferred calls, accepted by `Event::isCallCompleted()`); `Webhooks::EVENT_CALL_RINGING`,
  `EVENT_CALL_ANSWERED`, `EVENT_CALL_TRANSFERRED` and the matching `Event::` constants.
- `LeadLists::addLead($id, $lead)`: inject one lead into a READY list (`POST /lead-lists/{id}/leads`); the lead is seeded
  into the active campaigns dialing the list (`campaignIds` in the answer).

## [0.3.0] - 2026-10-18

First public release, on Packagist as `callstorm/sdk`.

### Changed (breaking)

- Package renamed from `voxcore/sdk` to `callstorm/sdk`, namespace from `VoxCore\` to `Callstorm\` and the base
  exception from `VoxCoreException` to `CallstormException`. Migration: replace the package in `composer.json` and
  the namespace prefix in your `use` statements; nothing else changes. The webhook headers (`X-Voxcore-*`) and the
  agent widget loader (`voxcore-agent.js`) are API contract and keep their names.
- User agent is now `callstorm-php/<version>`.

Earlier entries below use the new names for readability.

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
  `sipCredentials()` and **`sessionToken()`** — the short-lived token that runs the Callstorm agent console embedded
  in your CRM (`POST /agents/{id}/session-token`, scope `settings:telephony`), plus `Agents::loaderUrl()` for the
  widget script. See "Consola de agente en tu CRM" in the README and `examples/crm-agent-widget.php`.

## [0.1.0] - 2026-10-03

### Added

- `Callstorm\Client` with `X-Api-Key` / Bearer authentication, JSON encoding, cursor pagination (`Paginator`),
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
