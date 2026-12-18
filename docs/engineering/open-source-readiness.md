# Open-source readiness verification

The checks below were run on December 18, 2026, for the open-source preparation branch based on `e7c9c5c`. The project owner approved [AGPL-3.0-only](../../LICENSE) and authorized redistribution of the studio hero, generated food and coffee artwork, project logo artwork, and their derivatives under that license. Third-party media permissions and the publication status are described in the [third-party notices](../../THIRD_PARTY_NOTICES.md) and [draft release notes](../releases/v1.0.0.md).

## Repository history and privacy

- Fetched every advertised branch and tag from `origin`, and scanned the advertised pull request heads and available merge refs. The initial review covered 97 reachable commits, including local-only refs. A second fetch included five remote branches, eight pull request refs, and 102 reachable commits. No tags were advertised at those checks. The release-branch recheck also includes the preparation commits.
- Verified Gitleaks 8.30.1 against the published SHA-256 checksum. The original history scan reported 86 generic API key matches. The initial tracked-source scan reported 43. Each matched one of five synthetic authentication fixture passwords. The checked-in rule exceptions require the same value, test path, and generic rule. A different synthetic credential in an allowed fixture path still triggered the scanner. The configured scans returned zero findings. [Gitleaks release](https://github.com/gitleaks/gitleaks/releases/tag/v8.30.1), [exception rules](../../.gitleaks.toml).
- Reviewed filenames and text blobs from reachable commit trees, including paths removed from the current checkout, for environment files, keys, logs, database dumps, credentials, and personal data. Reviewed 137 historical image and video blobs using OCR on still images and sampled video frames, plus image EXIF/IPTC inspection. All 175 OCR frames were readable by the scanner. Detected addresses in the media were reserved demo addresses. No live credential or customer data was found in the reviewed content. A hardcoded workstation path in the showcase capture script was replaced with a module override.
- The target history contains two Git author or committer email addresses also present in the remote default branch, including one from a personal mail provider. These are commit metadata and remain part of that history. The audit did not inspect local environment files, production data, or inaccessible server objects. Scanners and sampled OCR have limited coverage of uncommon formats and short-lived frames.

To repeat the configured checks after refreshing refs, use the checksum-verified binary on a clean checkout. Create the tracked snapshot outside the checkout so local files stay outside the scan.

```sh
gitleaks git --config=.gitleaks.toml --redact=100 \
  --max-decode-depth=2 --max-archive-depth=2 --log-opts='--all --full-history -m'
snapshot="$(mktemp -d)"
git checkout-index --all --prefix="$snapshot/"
gitleaks dir --config=.gitleaks.toml --redact=100 \
  --max-decode-depth=2 --max-archive-depth=2 "$snapshot"
```

## Dependencies and CI

- `composer validate --strict`, `composer check-platform-reqs`, `composer audit --locked`, and `npm audit --package-lock-only --audit-level=low` passed. The initial npm audit found three advisories in Vite Plus 1.4.0. Vite Plus and the Vite alias now use 1.5.1. The final audits reported zero advisories. Laravel 13.47.0, Carbon 3.15.2, and ws 8.23.3 already meet the patched versions for the alerts reviewed on the remote default branch.
- The PR and main workflows use lockfile-keyed download caches and run dependency audits, secret scanning, linting, type checks, tests, and the production build. The browser step installs the Chromium build matched to locked Playwright 1.65.1 and uses a separate disposable database. The workflow passed local `actionlint` validation. Dependabot schedules weekly updates for Composer, npm, GitHub Actions, and Docker.

## Local setup and tests

| Verification | Result |
| --- | --- |
| `composer install --no-interaction --prefer-dist` and `npm ci --allow-remote=all` | Passed in the new worktree with locked dependencies. |
| `php artisan migrate`, `php artisan menuvilla:demo` | 20 migrations on isolated PostgreSQL. The demo contained one tenant, three categories, six products, and zero owners. The seeded public menu returned HTTP 200. |
| `php artisan test --filter='Redis\|CachedRoutes\|Phase02Adversarial'` | 13 tests and 182 assertions passed. |
| `php artisan test` | 819 tests and 17,883 assertions passed against a dedicated test database and Redis instance. |
| `composer lint:check`, `composer types:check`, `npm run check`, `npm run types:check`, `npm run build` | Passed. PHPStan reported zero errors. The build generated the bundled package license document. |
| `npm run test:browser` | The underlying Playwright scenario passed 35 checks, including ten themes at three viewport sizes, owner management, live preview, and the JavaScript-disabled fallback. |
| Production image and self-host Compose | Built the source with Podman and ran Compose through its Docker-compatible API on fresh isolated volumes. Init exited 0, app/PostgreSQL/Redis became healthy, the scheduler ran, and `/up`, `/ready`, and the seeded tenant menu returned HTTP 200. Runtime was non-root. The secrets directory and key file had modes `0700` and `0600` respectively. No key value was recorded. |

These checks used local HTTP and synthetic data. Live wildcard HTTPS, origin certificates, real-phone PNG and SVG scanning, and a live deployment remain unverified.
