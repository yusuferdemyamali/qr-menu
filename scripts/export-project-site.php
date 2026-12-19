<?php

declare(strict_types=1);

use App\Modules\Showcase\DemoShowcase;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\URL;

$destination = $argv[1] ?? '';
$parent = realpath(dirname($destination));
if (count($argv) !== 2 || $destination === '' || $parent === false || file_exists($destination) || is_link($destination)) {
    fwrite(STDERR, "Usage: php scripts/export-project-site.php <new-output-directory>\n");
    exit(1);
}

$destination = $parent.'/'.basename($destination);
$repositoryRoot = dirname(__DIR__);
$owner = 'yusuferdemyamali';
$repositoryName = 'qr-menuvilla';
$repository = "https://github.com/{$owner}/{$repositoryName}";
$origin = "https://{$owner}.github.io";
$basePath = '/'.$repositoryName;

require $repositoryRoot.'/vendor/autoload.php';
$app = require $repositoryRoot.'/bootstrap/app.php';

// Bootstrap Blade from repository configuration without loading local environment files or a cached app config.
$app->useEnvironmentPath($destination);
$_ENV['APP_CONFIG_CACHE'] = $_SERVER['APP_CONFIG_CACHE'] = $destination.'/unused-config.php';
$app->make(Kernel::class)->bootstrap();
URL::useAssetOrigin($basePath);

$bundle = [];
$app->make(Vite::class)->useHotFile($destination.'/unused-vite-hot')->createAssetPathsUsing(
    static function (string $path) use (&$bundle, $basePath): string {
        $bundle[$path] = true;

        return $basePath.'/'.$path;
    }
);

$homeLinks = ['tr' => $basePath.'/', 'en' => $basePath.'/en/'];
$demoLinks = ['tr' => $basePath.'/demo/', 'en' => $basePath.'/en/demo/'];
$alternates = array_map(static fn (string $url): string => $origin.$url, $homeLinks);
$pages = [];

foreach ($homeLinks as $locale => $home) {
    $app->setLocale($locale);
    $readme = $repository.'/blob/main/'.($locale === 'tr' ? 'README.tr.md' : 'README.md');
    $pages[$home.'index.html'] = view('platform.landing', ['projectSite' => [
        'home' => $home,
        'heroImage' => $origin.$basePath.'/landing/approved/hero.webp',
        'canonical' => $alternates[$locale],
        'alternates' => $alternates,
        'localeLinks' => $homeLinks,
        'quickStart' => $readme.($locale === 'tr' ? '#hızlı-başlangıç' : '#quick-start'),
        'documentation' => $repository.'/blob/main/docs/'.($locale === 'tr' ? 'README.tr.md' : 'README.md'),
        'repository' => $repository,
    ]])->render();

    $demo = DemoShowcase::view(null);
    $menu = $demo->getData()['menu'];
    $menu['business']['cover_url'] = asset(ltrim($menu['business']['cover_url'], '/'));
    $menu['business']['description'] = __('project-site.demo_description');

    foreach ($menu['categories'] as $categoryIndex => $category) {
        foreach ($category['products'] as $productIndex => $product) {
            if ($product['image_url'] !== null) {
                $menu['categories'][$categoryIndex]['products'][$productIndex]['image_url'] = asset(ltrim($product['image_url'], '/'));
            }
        }
    }

    $pages[$demoLinks[$locale].'index.html'] = $demo->with([
        'menu' => $menu,
        'projectSite' => ['home' => $home, 'localeLinks' => $demoLinks],
    ])->render();
}

$write = static function (string $path, string $content) use ($destination): void {
    $filename = $destination.'/'.$path;
    $directory = dirname($filename);
    if (! is_dir($directory) && ! mkdir($directory, 0755, true)) {
        throw new RuntimeException('Could not create '.$directory);
    }
    if (file_put_contents($filename, $content) === false) {
        throw new RuntimeException('Could not write '.$filename);
    }
};

$read = static function (string $filename): string {
    $content = file_get_contents($filename);
    if ($content === false) {
        throw new RuntimeException('Could not read '.$filename);
    }

    return $content;
};

// Only export static media referenced by the rendered pages, including gallery previews and lazy images.
$publicPathPattern = preg_quote($basePath, '~').'/(?:landing|logo|demo-assets)/[a-zA-Z0-9_./-]+';
$media = [];
foreach ($pages as $path => $html) {
    preg_match_all('~'.$publicPathPattern.'~', $html, $matches);
    foreach ($matches[0] as $url) {
        $media[substr($url, strlen($basePath) + 1)] = true;
    }
    $write(substr($path, strlen($basePath) + 1), $html);
}

foreach (array_keys($media) as $path) {
    $source = $path === 'landing/real/step-install.webp'
        ? $repositoryRoot.'/docs/assets/readme/owner-dashboard.webp'
        : public_path($path);
    $write($path, $read($source));
}

foreach (array_keys($bundle) as $path) {
    $content = $read(public_path($path));
    // The regular Laravel build preserves root-relative URLs for public fonts.
    if (str_ends_with($path, '.css')) {
        $content = str_replace('/landing/fonts/', $basePath.'/landing/fonts/', $content);
    }
    $write($path, $content);
}

foreach (['landing/fonts/*', 'build/licenses/*.txt', 'build/third-party-licenses.md', 'demo-assets/provenance.json', 'landing/themes/provenance.json'] as $pattern) {
    foreach (glob(public_path($pattern)) as $source) {
        $write(substr($source, strlen(public_path()) + 1), $read($source));
    }
}

$write('LICENSE', $read($repositoryRoot.'/LICENSE'));
$write('.nojekyll', '');
fwrite(STDOUT, "Project site exported to {$destination}\n");
