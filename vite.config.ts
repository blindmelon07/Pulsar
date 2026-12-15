import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import type { Plugin } from 'vite';
import { loadEnv } from 'vite';
import { defineConfig, lazyPlugins } from 'vite-plus';

/**
 * Wayfinder writes the central site's routes (sign-up, /admin) with the build machine's CENTRAL_DOMAINS baked
 * in, e.g. '//localhost/sign-up'. Those pages are only ever served on a central domain, so drop the domain and
 * keep the paths relative: the same build then works on any server's domain.
 */
function relativeCentralRoutes(): Plugin {
    const domains = (
        loadEnv('', process.cwd(), '').CENTRAL_DOMAINS ?? 'localhost'
    )
        .split(',')
        .map((domain) => domain.trim())
        .filter(Boolean);

    return {
        name: 'pulsar:relative-central-routes',
        enforce: 'pre',
        transform(code, id) {
            if (!/resources[\\/]js[\\/](routes|actions)[\\/]/.test(id)) {
                return null;
            }

            let result = code;

            for (const domain of domains) {
                const host = domain.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                result = result
                    .replace(
                        new RegExp(`(['"\`])//${host}(['"\`])`, 'g'),
                        '$1/$2',
                    )
                    .replace(new RegExp(`(['"\`])//${host}/`, 'g'), '$1/');
            }

            return result === code ? null : { code: result, map: null };
        },
    };
}

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        inertia(),
        react({ compiler: true }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
        relativeCentralRoutes(),
    ]),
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
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});
