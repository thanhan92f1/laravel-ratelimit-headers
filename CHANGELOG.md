# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - 2026-12-27

### Added

- `ThrottleRequestsWithRateLimitHeaders` middleware that emits the
  `RateLimit-Policy` and `RateLimit` fields of
  draft-ietf-httpapi-ratelimit-headers-12 for named limiters, multiple
  limits per limiter, `Limit::none()`, `Limit::response()` and unnamed
  `throttle:60,1` limits.
- Configuration to keep or drop Laravel's `X-RateLimit-*` headers and
  `Retry-After`, skip redirects, and add opaque `pk` partition keys.
- RFC 9651 Structured Field serializer (Lists, Dictionaries, Inner Lists,
  Parameters, Integer, Decimal, String, Token, Byte Sequence, Boolean).

[Unreleased]: https://github.com/thanhan92f1/laravel-ratelimit-headers/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/thanhan92f1/laravel-ratelimit-headers/releases/tag/v0.1.0
