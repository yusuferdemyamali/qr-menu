<?php

namespace App\Console\Commands;

use App\Modules\Tenancy\TenantUrl;
use Database\Seeders\MenuvillaDemoSeeder;
use Illuminate\Console\Command;

/**
 * Opt-in demo dataset (Phase 02.8).
 *
 * Usage: php artisan menuvilla:demo [--force]
 *
 * - OFF by default: nothing auto-runs this; DatabaseSeeder stays a no-op.
 * - Production guard: refuses when APP_ENV=production unless --force is
 *   given with an explicit warning. Never auto-runs in production.
 * - Creates NO users and NO passwords: the demo business ships without an
 *   owner. Create a platform admin only via the existing secure mechanism
 *   `php artisan platform:admin:create`.
 */
class MenuvillaDemo extends Command
{
    protected $signature = 'menuvilla:demo
        {--force : Allow running when APP_ENV=production (explicit opt-in only)}';

    protected $description = 'Seed the opt-in demo bistro (categories, products, pages). Never runs automatically.';

    public function handle(): int
    {
        if (app()->environment('production') && ! (bool) $this->option('force')) {
            $this->error('Refusing to seed demo data with APP_ENV=production.');
            $this->line('Re-run with --force only if you really want demo content in production.');

            return self::FAILURE;
        }

        if (app()->environment('production')) {
            $this->warn('WARNING: seeding demo data in PRODUCTION (--force given).');
        }

        $exit = $this->call('db:seed', [
            '--class' => MenuvillaDemoSeeder::class,
            '--force' => (bool) $this->option('force'),
        ]);

        if ($exit !== 0) {
            $this->error('Demo seeding failed.');

            return self::FAILURE;
        }

        $slug = MenuvillaDemoSeeder::DEMO_SLUG;
        $base = TenantUrl::baseDomain();

        $this->info('Demo business ready: '.$slug);
        $this->line('  Public menu:       https://'.$slug.'.'.$base.'/');
        $this->line('  Management panel:  https://'.$slug.'.'.$base.'/yonetim');
        $this->line('  (Local QR codes encode the https URL above with NO port — see docs/deployment/troubleshooting.md for the LAN/HTTPS note.)');
        $this->line('  The demo has NO owner account by design. To administrate the platform, run: php artisan platform:admin:create admin@example.com');

        return self::SUCCESS;
    }
}
