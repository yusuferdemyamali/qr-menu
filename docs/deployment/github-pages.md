# GitHub Pages project site

The project site publishes the Menuvilla landing and its synthetic Avlu Mutfak demo. The root serves Turkish, with English under `/en/`. The export reuses the Laravel Blade views and Vite assets. Project navigation links to GitHub and the installation guides. The gallery, product details, and price and stock demo run in the browser.

## Build and preview

Install the locked Composer and npm dependencies as described in the [development guide](../README.md#local-development). From the repository root, build and export to a new directory. The export uses synthetic data and can run without a database.

```sh
npm run build
preview_dir=$(mktemp -d)
php scripts/export-project-site.php "$preview_dir/qr-menuvilla"
php -S 127.0.0.1:8100 -t "$preview_dir"
```

Open [the local preview](http://127.0.0.1:8100/qr-menuvilla/) and use the language switcher. The [sample menu](http://127.0.0.1:8100/qr-menuvilla/demo/) has its own URL. Use the `/qr-menuvilla/` path because the site and compiled assets are served under the GitHub repository name.

## Publish

GitHub Pages serves the root of the `gh-pages` branch through **Settings → Pages → Deploy from a branch**. After regenerating, update that branch with the contents of the export, including `.nojekyll` and the bundled license notices. Commit and push the generated site on that branch. The source, Blade views, and export script live on `main`.

Verify [the published site](https://yusuferdemyamali.github.io/qr-menuvilla/) after the Pages deployment completes.
