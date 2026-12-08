# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.1.0] - 2026-12-08

### Added

- `Cloudflare::fake()` with `assertSent()`, `assertNotSent()`, `assertSentCount()`, `assertNothingSent()`,
  `assertCachePurged()` and `assertDnsRecordCreated()` for application tests.
- Retries of read requests after connection errors, HTTP 429 and 5xx responses with an exponential delay
  (`cloudflare.retry`); writes are never retried.
- Optional request logging to a log channel without bodies or credentials (`cloudflare.log.channel`).
- `cloudflare:ping` command and a Cloudflare section in `php artisan about`.

## [1.0.0] - 2026-11-04

### Added

- Initial release.
