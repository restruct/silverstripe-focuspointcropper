// Builds client/dist with Vite (replaces laravel-mix, 2026-12). Run it through package.json:
//   yarn build   minified, no source maps (what gets committed)
//   yarn dev     unminified, with inline source maps
//   yarn watch   as dev, rebuilding on change
//
// Why a script and not a vite.config file: a classic (non-module) script must be built as an IIFE,
// and Rolldown builds an IIFE from ONE entry only ("multiple inputs are not supported when
// output.codeSplitting is false"). So every classic script is its own build, and the styles are
// another. Vite's JS API runs them one after another from one shared config; `vite build` on the
// command line can only run one. Same shape as the other restruct modules (cookiebar, admintweaks).
//
// Output names and paths are the ones laravel-mix produced, because _config/config.yml loads them by
// plain path (LeftAndMain extra_requirements_css / extra_requirements_javascript:
// client/dist/styles/sscropper.css, client/dist/js/sscropper.js). So: no hashes, explicit file
// names, no manifest, and client/dist is never emptied.
import { build } from 'vite';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('.', import.meta.url));
const args = process.argv.slice(2);
const watch = args.includes('--watch');
const dev = watch || args.includes('--dev');

// Admin globals an import may resolve to, instead of being bundled. Same list as the webpack
// externals in the old webpack.mix.js (names as in @silverstripe/webpack-config js/externals.js).
// sscropper.js imports none of them today (it reads the global jQuery directly), so this only
// keeps a future `import $ from 'jquery'` from bundling a second jQuery into the admin.
const globals = {
    'jquery': 'jQuery',
    'react': 'React',
    'lib/Injector': 'Injector',
};

// One entry per output file; the key is the output file name (without extension)
const parts = [
    {
        // Styles: one CSS file per .scss entry (Vite drops the empty JS chunk of a CSS-only entry).
        // sscropper.scss pulls in cropperjs's own CSS (its package.json "style" field), as mix did
        input: { 'sscropper': 'client/src/styles/sscropper.scss' },
    },
    {
        // sscropper.js is loaded with extra_requirements_javascript, a classic <script>: an IIFE
        // keeps its top-level code out of the global scope, as the webpack bundle did.
        // cropperjs is bundled in (the admin does not provide it)
        input: { 'sscropper': 'client/src/js/sscropper.js' },
        format: 'iife',
        // Take cropperjs's ES-module build (package.json "module") over its "browser" UMD build,
        // which Vite would pick first: the UMD wrapper's `define.amd` branch would call a page's
        // AMD loader from the bundle, and it carries an extra CommonJS interop layer. Same library
        // code, same version; the ESM file also keeps its licence banner in the output.
        mainFields: ['module', 'jsnext:main', 'jsnext'],
    },
];

// Where each emitted asset goes, by type. CSS keeps mix's styles/ dir (the module's name for it).
// The CSS has no url() to a file today (cropperjs's background is a data: URI); anything such a
// url() would copy goes to images/, mix's dir for it.
const assetFileNames = (asset) => {
    const name = asset.names?.[0] ?? asset.name ?? '';
    if (name.endsWith('.css')) {
        return 'styles/[name][extname]';
    }
    return 'images/[name][extname]';
};

const config = (part) => ({
    // Everything is configured here; do not pick up a vite.config file
    configFile: false,
    root,
    mode: dev ? 'development' : 'production',
    // Relative URLs in the CSS, should one ever be added (mix had setResourceRoot off, see the
    // old webpack.mix.js; there are no relative url()s today)
    base: './',
    // No public/ dir: nothing besides the build output is copied into client/dist
    publicDir: false,
    // Package entry fields a part prefers (see the JS part); Vite's default list otherwise
    resolve: part.mainFields ? { mainFields: part.mainFields } : {},
    css: {
        preprocessorOptions: {
            scss: {
                // Only what fires is listed: `import`, sscropper.scss pulls cropperjs's CSS in with
                // @import (removed in Dart Sass 3; the CSS is unaffected today)
                silenceDeprecations: ['import'],
                quietDeps: true,
            },
        },
    },
    build: {
        outDir: 'client/dist',
        // client/dist holds every part's output; a part must never wipe another's files
        emptyOutDir: false,
        // `build` is minified without source maps (as `mix --production` was); `dev` is not
        // minified and inlines its source maps, so no stray .map files land in client/dist
        minify: !dev,
        cssMinify: !dev,
        sourcemap: dev ? 'inline' : false,
        // Keep one CSS file per entry, never inlined into JS
        cssCodeSplit: true,
        // Copy any url() target as a file, never inline it as a data: URI (mix did not inline either)
        assetsInlineLimit: 0,
        // Browser floor for the JS and (through cssTarget, which follows target) the CSS minifier.
        // Vite 8's default (chrome111/safari16.4) would rewrite media queries to range syntax,
        // which Safari before 16.4 ignores. This list is Vite 6's default ("modules").
        target: ['es2020', 'edge88', 'firefox78', 'chrome87', 'safari14'],
        watch: watch ? {} : null,
        rolldownOptions: {
            input: part.input,
            // Imports of admin globals stay external and are read from window (see globals above)
            external: Object.keys(globals),
            output: {
                format: part.format ?? 'es',
                globals,
                entryFileNames: 'js/[name].js',
                assetFileNames,
                // Vite drops licence comments when it minifies; keep them (the bundled Cropper.js
                // MIT notice). webpack moved them to *.LICENSE.txt, this keeps them in the file itself
                comments: { legal: true },
            },
        },
    },
});

for (const part of parts) {
    await build(config(part));
}
