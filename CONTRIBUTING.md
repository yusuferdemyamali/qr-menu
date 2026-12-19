# Contributing to Menuvilla

Bug reports, documentation fixes, accessibility improvements, and patches are welcome. Please follow the [Code of Conduct](CODE_OF_CONDUCT.md).

## Before opening a pull request

- Check existing [issues](https://github.com/yusuferdemyamali/qr-menu/issues) for related work. For a substantial change, open an issue to discuss the behavior and scope before investing time in an implementation.
- Use the [security policy](SECURITY.md) for a suspected vulnerability.
- Set up a local copy with the [local development guide](docs/README.md#local-development). Use the disposable PostgreSQL test database documented in the [testing guide](docs/engineering/testing.md).
- Use the lockfiles and existing formatter. Keep unrelated changes out of the patch.

## Verify your change

Run the smallest relevant test first. Add or update regression coverage for changed behavior. For tenant-sensitive work, check authorization and isolation using two tenants. For UI changes, check mobile and desktop, and include screenshots with synthetic data when they help the review. See the [testing guide](docs/engineering/testing.md).

```sh
php artisan test --filter=TenantIsolationTest
npm run build
composer ci:check
```

Substitute the test that covers your change for the example filter. Use fixture data in reports and screenshots. Redact credentials, tenant information, and private URLs before sharing output.

## Submit your change

Push a topic branch to your fork and open a pull request against the default branch. Describe the behavior and rationale, link the related issue, and include the commands you ran and their results. Call out configuration, migration, deployment, and compatibility changes when they apply. Add a user-facing entry under **Unreleased** in the [changelog](CHANGELOG.md) for a notable change.

When adding or changing an asset or vendored source, include its upstream source, author, license, and any modifications. Keep the upstream notices with the material and update the [third-party notices](THIRD_PARTY_NOTICES.md).
