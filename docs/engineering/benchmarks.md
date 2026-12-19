# Benchmarks

The repository has no maintained HTTP load-test harness or recorded HTTP throughput and latency benchmark. This documentation phase did not produce a benchmark result. The query-growth tests below are reproducible regression checks, and the backup rehearsal measures a different workload.

| Repository evidence | What it verifies |
| --- | --- |
| [Public menu query-count test](../../tests/Feature/Menu/PublicMenuTest.php) | Categories and products do not cause per-row SQL queries in the covered public read. |
| [Public page query-count test](../../tests/Feature/Hardening/PageQueryCountTest.php) | Page and navigation query counts remain bounded as content grows in the fixture. |
| [Subscription query tests](../../tests/Feature/Subscriptions/SubscriptionQueryMemoizationTest.php) | Repeated equivalent subscription reads are reused in one request scope. |
| [Backup and restore rehearsal](../../scripts/backup-restore-rehearsal.sh) | Logical dump and restore, sample row counts, and local media checksums. |

## Repeatable local HTTP measurement

1. Use a disposable local stack and a synthetic tenant. Prefer the [self-host image](../deployment/docker.md) for production-like PHP and asset handling. A result from `php artisan serve` characterizes the development server. Record CPU, RAM, OS, storage, container limits, application commit or image digest, PHP/PostgreSQL/Redis versions, and load tool version.
2. Prepare a repeatable dataset and record tenant count, visible categories/products, page blocks, image count and bytes, theme, plan, and media backend. `php artisan menuvilla:demo` provides a small public seed. For media or CMS tests, select fixtures and verify they are actually served by the target route.
3. Keep scenarios separate. Measure tenant menu HTML, a published CMS page, an original image, and an image rendition as separate requests. For media, report whether each trial used a cold rendition, a warmed rendition, or a conditional request returning 304. Use isolated cache state for cold runs. Warm explicitly and record the warm-up before a warm run. No application-level menu HTML cache exists to warm.
4. Check response status and representative content first. Repeat with the same dataset for serial and moderate concurrent requests. Keep the request budget within the app's configured per-tenant/IP throttles to measure successful renders. Allow the rate window to expire between runs and report every 429 separately. [Throttle definitions](../../app/Providers/AppServiceProvider.php).

For example, if ApacheBench is already available, this command is a small HTTP-only run against a local self-host demo. It adds no dependency to the repository.

```sh
curl --fail -H 'Host: demo-bistro.qrmenu.localhost' http://127.0.0.1:8000/
ab -l -n 200 -c 4 -e latency-percentiles.csv \
    -H 'Host: demo-bistro.qrmenu.localhost' http://127.0.0.1:8000/
```

Use `-l` here so differences in rendered body length do not count as transfer errors. Capture the CLI summary and percentile CSV. The HTTP test excludes browser layout, asset waterfalls, and visitor-to-edge latency. Local runs also share resources with the load generator and do not estimate a production capacity ceiling. Run load tests only on disposable environments where they are authorized.

## Results template

| Field | Record |
| --- | --- |
| Hardware and runtime | CPU, RAM, OS, container limits, versions, media backend, load tool |
| Version and fixture | Git commit or image digest, configuration profile, dataset counts, theme and plan |
| Scenario and command | Host, path, expected status, full command, warm-up, cache state |
| Requested and completed | Request count and concurrency, successful responses, failed transfers and status counts |
| Throughput and latency | Requests per second and response-time p50/p95/p99 with units |
| Error rate | Unique requests with unexpected status or failed transfer divided by attempted requests. Use per-request evidence if tool summary categories overlap. |
| Conditions and limitations | Run order, repetitions, connection behavior, locality, competing processes and fixture gaps |

Report measurements only for completed runs. Use more observations before drawing conclusions about tail latency, and keep failure cases separate from successful latency comparisons.
