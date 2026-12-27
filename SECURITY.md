# Security policy

## Supported versions

Only the latest released minor version receives security fixes.

## Reporting a vulnerability

Please do **not** open a public issue for security problems.

Use GitHub's private vulnerability reporting instead: open the repository's
**Security** tab and choose **Report a vulnerability**
(<https://github.com/thanhan92f1/laravel-ratelimit-headers/security/advisories/new>).

Issues of particular interest: header values that leak user ids, IP
addresses or other limiter keys, invalid Structured Field output that could
break clients or intermediaries, and any change in how requests are counted
or rejected compared with Laravel's own throttle middleware.
