# Contributing

Thanks for taking the time to help.

* Open an issue before large changes so the direction can be agreed first.
* Every behaviour change needs a test. Middleware changes need a feature
  test that sends real requests through a route; serializer changes need a
  unit test, ideally with an example taken from RFC 9651.
* Follow draft-ietf-httpapi-ratelimit-headers as closely as possible. If the
  draft is revised, say which version a change targets and update the
  version cited in the README.

## Local checks

```bash
composer install
composer test      # PHPUnit with Orchestra Testbench
composer analyse   # PHPStan level 8 with Larastan
composer lint      # Laravel Pint (composer format to fix)
```

CI runs the same commands on PHP 8.2, 8.3 and 8.4 against Laravel 11 and
12, plus a gitleaks secret scan.
