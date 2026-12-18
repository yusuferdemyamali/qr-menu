import { globSync, readFileSync } from 'node:fs';
import { basename } from 'node:path';
import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import babel from '@rolldown/plugin-babel';
import tailwindcss from '@tailwindcss/vite';
import react, { reactCompilerPreset } from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig, lazyPlugins } from 'vite-plus';

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.tsx',
                'resources/js/landing-motion.ts',
                'resources/js/public/product-details-init.ts',
                'resources/css/themes/menu.css',
                'resources/css/themes/canvas.css',
                'resources/css/themes/espresso.css',
                'resources/css/themes/noir.css',
                'resources/css/themes/riviera.css',
                'resources/css/themes/botanica.css',
                'resources/css/themes/street.css',
                'resources/css/themes/sakura.css',
                'resources/css/themes/patisserie.css',
                'resources/css/themes/azure.css',
                'resources/css/themes/bistro.css',
                'resources/css/theme-fonts/manrope.css',
                'resources/css/theme-fonts/inter.css',
                'resources/css/theme-fonts/fraunces.css',
                'resources/css/theme-fonts/dm-sans.css',
                'resources/css/theme-fonts/playfair-display.css',
                'resources/css/theme-fonts/lora.css',
                'resources/css/theme-fonts/barlow-condensed.css',
                'resources/css/theme-fonts/noto-serif.css',
                'resources/css/theme-fonts/noto-sans.css',
                'resources/css/theme-fonts/cormorant-garamond.css',
                'resources/css/theme-fonts/outfit.css',
                'resources/css/theme-fonts/bodoni-moda.css',
            ],
            refresh: true,
        }),
        inertia(),
        react(),
        babel({
            presets: [reactCompilerPreset()],
        }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
        {
            name: 'menuvilla:license-notices',
            apply: 'build',
            generateBundle() {
                const notices = globSync([
                    'public/licenses/*.txt',
                    'public/landing/fonts/*-OFL.txt',
                    'resources/fonts/theme-collection/*-OFL.txt',
                ]);
                for (const notice of notices) {
                    this.emitFile({
                        type: 'asset',
                        fileName: `licenses/${basename(notice)}`,
                        source: readFileSync(notice),
                    });
                }
            },
        },
    ]),
    build: {
        license: { fileName: 'third-party-licenses.md' },
    },
    server: {
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
            // Formatter/linter must never rewrite product docs or agent files.
            'docs/**',
            'AGENTS.md',
            'README.md',
            '.slim/**',
            // Hidden runtime files (env, editor, local caches).
            '.*',
            '.*/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            '.github/**',
            'composer.json',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
            // Formatter must never rewrite product docs or agent files.
            'docs/**',
            'AGENTS.md',
            'README.md',
            '.slim/**',
            // Hidden runtime files (env, editor, local caches).
            '.*',
            '.*/**',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});
