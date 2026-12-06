# Compatibility

What the SDK needs from the application it is installed into, and what that has been tested
against. The aim is that adding the SDK to an existing site never forces an avoidable upgrade or
downgrade of the site's other dependencies.

## Supported ranges

| Dependency | Range | Notes |
|---|---|---|
| PHP | `^8.2` | tested on 8.2, 8.3, 8.4 and 8.5 |
| `guzzlehttp/guzzle` | `^7.15.2 \|\| ^8.0.1` | both majors are first-class, and CI tests both. Composer's security-advisory policy blocks 8.0.0. |
| `guzzlehttp/promises`, `guzzlehttp/psr7` | whatever the chosen Guzzle requires | promises 2.x / psr7 2.x with Guzzle 7; promises 3.x / psr7 3.x with Guzzle 8 |
| `psr/http-message` | whatever the chosen Guzzle requires | 1.1 or 2.0 |
| `psr/log` | `^1.0.2 \|\| ^2.0 \|\| ^3.0` | 1.0.0 and 1.0.1 are excluded only for a docblock conflict (see the changelog) |
| `psr/simple-cache` | `^1.0 \|\| ^2.0 \|\| ^3.0` | |
| `ext-json` | required | |
| `ext-curl` | recommended | connection reuse and truly concurrent requests; everything is tested with it (see below) |

The SDK does not require Laravel, Symfony or any framework. It declares no `replace`, `provide` or
`conflict` entries.

## Tested combinations

Every combination below runs the whole offline suite and PHPStan (max), in
CI and in the Docker matrix used for each change. That includes the real-HTTP transport tests
against local servers:
- success and decoding;
- refused connections and timeouts, with their diagnostics;
- sub-millisecond timeouts;
- retries within a deadline;
- redirects to another origin, which are not followed and leak no credentials;
- concurrency and queued-request expiry;
- coalescing;
- fail-fast cleanup.

| Leg | PHP | Guzzle | promises | psr7 | psr/http-message | psr/log | psr/simple-cache |
|---|---|---|---|---|---|---|---|
| `lowest` | 8.2.33 | 7.15.2 | 2.5.1 | 2.13.0 | 1.1 | 1.0.2 | 1.0.0 |
| `guzzle-7` | 8.2.33 | 7.15.5 | 2.5.3 | 2.13.1 | 2.0 | 3.0.2 | 3.0.0 |
| `guzzle-7` | 8.5.10 | 7.15.5 | 2.5.3 | 2.13.1 | 2.0 | 3.0.2 | 3.0.0 |
| `guzzle-8-lowest` | 8.2.33 | 8.0.1 | 3.0.0 | 3.0.0 | 2.0 | 1.0.2 | 1.0.0 |
| `highest` | 8.2.33 | 8.2.0 | 3.0.2 | 3.1.0 | 2.0 | 3.0.2 | 3.0.0 |
| `highest` | 8.3.32 | 8.2.0 | 3.0.2 | 3.1.0 | 2.0 | 3.0.2 | 3.0.0 |
| `highest` | 8.4.26 | 8.2.0 | 3.0.2 | 3.1.0 | 2.0 | 3.0.2 | 3.0.0 |
| `highest` | 8.5.10 | 8.2.0 | 3.0.2 | 3.1.0 | 2.0 | 3.0.2 | 3.0.0 |
| `psr-log-2` | 8.3.32 | 8.2.0 | 3.0.2 | 3.1.0 | 2.0 | 2.0.0 | 3.0.0 |

Each leg passed all 862 tests (5,984 assertions, no skips) and PHPStan, on 2026-09-25.

`guzzle-7` legs force Guzzle 7 at its newest; without them, "highest" would test only Guzzle 8. CI
checks that every leg resolved the Guzzle major it is meant to test.

## Laravel

`tools/verify-laravel-recipe.sh` creates a fresh Laravel application and adds the SDK with a
plain `composer require furni/furni-php`, with no `--with-all-dependencies`. It fails if that
changes any of the application's HTTP or PSR dependencies. It then runs the recipe's 14 checks
(guide 11).

| Laravel | PHP | Application's stack before and after adding the SDK | Recipe checks |
|---|---|---|---|
| 13.33.0 | 8.5.10 | Guzzle 8.2.0, promises 3.0.2, psr7 3.1.0, psr/http-message 2.0, psr/log 3.0.2, psr/simple-cache 3.0.0: **unchanged** | 14 of 14 |
| 12.69.2 | 8.5.10 | Guzzle 7.15.5, promises 2.5.3, psr7 2.13.1, psr/http-message 2.0, psr/log 3.0.2, psr/simple-cache 3.0.0: **unchanged** | 14 of 14 |

None of those packages was upgraded or downgraded. The verifier compares that stack, not every
package in the lock file.

## What is not covered here

- **Other packages alongside the SDK**, such as `gerbenjacobs/habbo-api`, and **existing lock
  files.** A separate compatibility effort is testing these. They are not claimed here. (That
  package uses native cURL and has no Guzzle dependency of its own.)
- **Custom transports.** A transport you implement yourself does not use Guzzle at runtime, although
  Guzzle is still installed as a dependency. It runs in batch mode unless it implements
  `Furni\Http\AsyncTransport` (guide 10).
- **Guzzle's stream handler** (no `ext-curl`). Without curl, Guzzle falls back to it, and the SDK
  has no completion-driven concurrent path. This combination is not tested: CI always has curl.
