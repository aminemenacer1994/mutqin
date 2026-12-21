const fs = require('fs');
const path = require('path');
const crypto = require('crypto');
const mix = require('laravel-mix');
const webpack = require('webpack');
const MiniCssExtractPlugin = require('mini-css-extract-plugin');

function readEnvValue(name) {
    if (process.env[name]) return process.env[name];
    try {
        const text = fs.readFileSync(path.join(__dirname, '.env'), 'utf8');
        const match = text.match(new RegExp(`^${name}=(.*)$`, 'm'));
        if (!match) return '';
        let value = match[1].trim();
        if ((value.startsWith('"') && value.endsWith('"')) || (value.startsWith("'") && value.endsWith("'"))) {
            value = value.slice(1, -1);
        }
        return value;
    } catch {
        return '';
    }
}

const manifestPath = path.join(__dirname, 'public/mix-manifest.json');
const publicDir = path.join(__dirname, 'public');
const jsDir = path.join(publicDir, 'js');

// Drop manifest entries whose files are gone. Otherwise mix.version() ENOENTs
// on stale contenthashed chunk names left over from a previous watch cycle.
function dropMissingManifestEntries() {
    if (!fs.existsSync(manifestPath)) return;
    let manifest;
    try {
        manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8'));
    } catch {
        return;
    }

    let changed = false;
    const next = {};
    for (const [key, value] of Object.entries(manifest)) {
        const rel = key.replace(/^\//, '').split('?')[0];
        if (fs.existsSync(path.join(publicDir, rel))) {
            next[key] = value;
        } else {
            changed = true;
        }
    }
    if (changed) {
        fs.writeFileSync(manifestPath, `${JSON.stringify(next, null, 4)}\n`);
    }
}

dropMissingManifestEntries();

function pruneMissingManifestEntries(manifest) {
    if (!manifest) return false;
    let changed = false;
    for (const key of Object.keys(manifest)) {
        const rel = key.replace(/^\//, '').split('?')[0];
        if (!fs.existsSync(path.join(publicDir, rel))) {
            delete manifest[key];
            changed = true;
        }
    }
    return changed;
}

// Resolve every lazy chunk filename referenced by the freshly emitted app.js
// runtime. Production builds map numeric ids -> chunk names in a minified
// template, so naive "131.hash.js" parsing deletes homepage.hash.js by mistake.
function collectReferencedChunkFiles(appJs) {
    const keep = new Set();

    for (const match of appJs.matchAll(/([a-z][a-z0-9_-]*)\.([a-f0-9]{8})\.js/gi)) {
        keep.add(`${match[1]}.${match[2]}.js`);
    }

    // Watch/dev runtime: __webpack_require__.e(/*! import() | dashboard */ "dashboard")
    // → public/js/dashboard.js. Without these, a production prune + watch restart
    // leaves app.js requesting stable names that no longer exist on disk.
    for (const match of appJs.matchAll(
        /__webpack_require__\.e\(\s*(?:\/\*[\s\S]*?\*\/\s*)?["']([a-z][a-z0-9_-]*)["']/gi
    )) {
        keep.add(`${match[1]}.js`);
    }

    // Locale JSON chunks are requested only after a language switch. Keep the
    // stable family names so Mix prune cannot drop a pack the switcher needs.
    // Do not use locale-[a-z]{2} — that also matches "locale-ch" in locale-change.
    for (const match of appJs.matchAll(/locale-(?:fr|es|ar|id|tr|ur)/gi)) {
        keep.add(`${match[0]}.js`);
    }

    // Webpack 5 / Mix production templates look like:
    //   "js/"+{131:"homepage",...}[e]+"."+{131:"20283d40",...}[e]+".js"
    // Older builds used an extra paren: "js/"+({...}[e]||e)+"."+{...}
    const chunkLoaderAnchors = ['js/"+({', 'js/"+{'];
    for (const chunkLoaderAnchor of chunkLoaderAnchors) {
        const chunkLoaderStart = appJs.indexOf(chunkLoaderAnchor);
        if (chunkLoaderStart === -1) continue;

        const namesOpen = appJs.indexOf('{', chunkLoaderStart);
        const namesClose = appJs.indexOf('}[e]', namesOpen);
        if (namesOpen === -1 || namesClose === -1) continue;

        const hashesOpenMarker = appJs.indexOf('+{', namesClose);
        if (hashesOpenMarker === -1) continue;
        const hashesOpen = appJs.indexOf('{', hashesOpenMarker);
        const hashesClose = appJs.indexOf('}[e]+".js"', hashesOpen);
        if (hashesOpen === -1 || hashesClose === -1) continue;

        const namesBody = appJs.slice(namesOpen + 1, namesClose);
        const hashesBody = appJs.slice(hashesOpen + 1, hashesClose);
        const parseMap = (body) => {
            const map = {};
            for (const part of body.split(',')) {
                const entry = part.match(/(\d+):"([^"]+)"/);
                if (entry) map[entry[1]] = entry[2];
            }
            return map;
        };
        const names = parseMap(namesBody);
        const hashes = parseMap(hashesBody);
        for (const [id, hash] of Object.entries(hashes)) {
            keep.add(`${names[id] || id}.${hash}.js`);
        }
        return keep;
    }

    return keep;
}

/** @returns {string[]} webpack JSONP chunk ids from the file header (e.g. "madani-page", "807") */
function readStableChunkWebpackIds(filePath) {
    try {
        const head = fs.readFileSync(filePath, 'utf8').slice(0, 8192);
        const match = head.match(/\.push\(\[(\[[^\]]+\])\s*,/);
        if (!match) return [];
        const inner = match[1].slice(1, -1);
        if (!inner.trim()) return [];
        return inner
            .split(',')
            .map((part) => part.trim().replace(/^["']|["']$/g, ''))
            .filter(Boolean);
    } catch {
        return [];
    }
}

/**
 * Dev/watch chunks must declare the same string id app.js loads (e.g. "madani-page").
 * Stale numeric-only ids (e.g. [807]) load with HTTP 200 but webpack reports ChunkLoadError "missing".
 */
function stableChunkMatchesRuntime(filePath, expectedFamilyName) {
    const ids = readStableChunkWebpackIds(filePath);
    if (ids.length === 0) return true;
    return ids.includes(expectedFamilyName);
}

function isStableNamedChunkFile(name) {
    return /^[a-z][a-z0-9_-]+\.js$/i.test(name) && name !== 'app.js';
}

function isProductionChunkRuntime(appJs) {
    return typeof appJs === 'string' && appJs.includes('}[e]+".js"');
}

/** @param {string} [appJsPath] */
function listMissingDevStableChunks(appJsPath) {
    const abs = appJsPath || path.join(jsDir, 'app.js');
    try {
        const entry = fs.readFileSync(abs, 'utf8');
        if (isProductionChunkRuntime(entry)) return [];

        // Child chunks (ayah-notes-modal, etc.) are referenced from memorisation.js,
        // not from app.js. Walk every stable chunk that is already on disk.
        const referenced = new Set();
        const queue = [abs];
        const seen = new Set();
        while (queue.length > 0) {
            const file = queue.shift();
            if (!file || seen.has(file)) continue;
            seen.add(file);

            let content = '';
            try {
                content = file === abs ? entry : fs.readFileSync(file, 'utf8');
            } catch {
                continue;
            }

            for (const name of collectReferencedChunkFiles(content)) {
                referenced.add(name);
                if (!isStableNamedChunkFile(name)) continue;
                const child = path.join(jsDir, name);
                if (fs.existsSync(child)) queue.push(child);
            }
        }

        return [...referenced].filter(
            (name) => isStableNamedChunkFile(name) && !fs.existsSync(path.join(jsDir, name))
        );
    } catch {
        return [];
    }
}

function warnMissingDevStableChunks(contextLabel) {
    const missing = listMissingDevStableChunks();
    if (missing.length === 0) return;
    console.warn(
        `[mix] ${contextLabel}: watch/dev runtime references lazy chunks that are not on disk:\n`,
        missing.map((name) => `  - ${name}`).join('\n'),
        '\n[mix] RewriteMissingWatchChunksPlugin should have restored these during emit.',
        '\n[mix] If they are still missing, stop `npm run watch` and start it again.'
    );
}

/**
 * Watch keeps a memory of files it already wrote and will not write them again.
 * `npm run prod` (and the production prune) deletes the stable dev names
 * (`madani-page.js`, `ayah-notes-modal.js`, …) while that memory still says
 * they exist, so the next rebuild 404s every chunk that did not itself change.
 *
 * Before emit, write any missing chunk whose source is still available, and
 * drop webpack's "already emitted" set so a missing file is stat'd and rewritten
 * instead of skipped. Existing files are left untouched.
 */
class RewriteMissingWatchChunksPlugin {
    apply(compiler) {
        compiler.hooks.emit.tap('RewriteMissingWatchChunksPlugin', (compilation) => {
            const outputPath = compilation.outputOptions.path || compiler.outputPath;
            if (outputPath) {
                for (const asset of compilation.getAssets()) {
                    const name = String(asset.name || '').split('?')[0];
                    if (!/^js\/.+\.js$/i.test(name)) continue;
                    const abs = path.join(outputPath, name);
                    if (fs.existsSync(abs)) continue;

                    let raw;
                    try {
                        raw = asset.source && typeof asset.source.source === 'function'
                            ? asset.source.source()
                            : null;
                    } catch {
                        raw = null;
                    }
                    if (raw == null || raw === '') continue;

                    try {
                        fs.mkdirSync(path.dirname(abs), { recursive: true });
                        fs.writeFileSync(abs, raw);
                        console.warn(`[mix] Restored missing watch chunk ${name}`);
                    } catch (error) {
                        console.warn(
                            `[mix] Could not restore ${name}:`,
                            error && error.message ? error.message : error
                        );
                    }
                }
            }

            const previous = compiler._assetEmittingPreviousFiles;
            if (previous && typeof previous.clear === 'function') {
                previous.clear();
            }
        });
    }
}

function addVueStylesManifestEntry(manifest) {
    const vueStylesKey = '/css/vue-styles.css';
    const vueStylesPath = path.join(publicDir, 'css/vue-styles.css');
    if (!fs.existsSync(vueStylesPath)) return;

    try {
        const version = crypto
            .createHash('md5')
            .update(fs.readFileSync(vueStylesPath))
            .digest('hex');
        manifest[vueStylesKey] = `${vueStylesKey}?id=${version}`;
    } catch {
        manifest[vueStylesKey] = vueStylesKey;
    }
}

// Mix keeps prior contenthashed keys in memory across watch rebuilds. Our
// mix.then() prune deletes the old files from disk, then mix.version() tries
// to hash those ghost keys and ENOENTs. Strip missing entries before Mix's
// CustomTasksPlugin runs applyVersioning.
class PruneMissingManifestEntriesPlugin {
    apply(compiler) {
        const prune = () => {
            pruneMissingManifestEntries(
                global.Mix && global.Mix.manifest && global.Mix.manifest.manifest
            );
        };

        // A watch compiler runs watchRun instead of beforeRun. Install the
        // final ENOENT guard while plugins are applied, then retry from both
        // run hooks in case Mix has not initialised its manifest yet.
        let patchedHash = false;
        const patchManifestHash = () => {
            if (patchedHash || !global.Mix || !global.Mix.manifest) return;
            patchedHash = true;
            const manifestApi = global.Mix.manifest;
            const hash = manifestApi.hash.bind(manifestApi);
            manifestApi.hash = function hashIfPresent(file) {
                const rel = file.replace(/^\//, '').split('?')[0];
                if (!fs.existsSync(path.join(publicDir, rel))) {
                    delete this.manifest[file];
                    return this;
                }

                try {
                    return hash(file);
                } catch (error) {
                    // A second watcher or cleanup task can remove an asset
                    // between existsSync() and File.version(). Treat that the
                    // same as any other stale manifest entry.
                    if (error && error.code === 'ENOENT') {
                        delete this.manifest[file];
                        return this;
                    }
                    throw error;
                }
            };
        };

        patchManifestHash();

        // Drop ghost keys before a watch rebuild accumulates another stale hash.
        compiler.hooks.watchRun.tap('PruneMissingManifestEntriesPlugin', () => {
            patchManifestHash();
            prune();
        });
        compiler.hooks.beforeRun.tap('PruneMissingManifestEntriesPlugin', () => {
            patchManifestHash();
            prune();
        });
        // Assets are on disk; manifest.transform() may have re-added stale keys.
        compiler.hooks.afterEmit.tap('PruneMissingManifestEntriesPlugin', prune);
        // stage -100 guarantees this runs before CustomTasksPlugin.applyVersioning.
        compiler.hooks.done.tap(
            { name: 'PruneMissingManifestEntriesPlugin', stage: -100 },
            prune
        );
    }
}

// Hidden production source maps (no sourceMappingURL in public JS).
// mix.then() moves *.map out of public/ so browsers cannot fetch them.
if (mix.inProduction()) {
    mix.sourceMaps(false, 'hidden-source-map');
}

mix.js('resources/js/app.js', 'public/js')
   // Memorisation is loaded as an async route. Extract its large component
   // styles instead of injecting them into the route's JavaScript bundle so
   // the browser can fetch CSS in parallel and reach an interactive workspace
   // sooner.
   .vue({ extractStyles: 'css/vue-styles.css', runtimeOnly: true })
   .sass('resources/sass/app.scss', 'public/css')
   .sass('resources/sass/teacher-dashboard.scss', 'public/css')
   .sass('resources/sass/student-dashboard.scss', 'public/css')
   .sass('resources/sass/mobile-system.scss', 'public/css')
   .options({
       progress: false
   })
   .webpackConfig({
       output: {
           // Production: contenthash so browsers cannot keep a stale memorisation
           // chunk forever. Watch/dev: stable names — contenthash in watch mode
           // updates app.js's chunk map before (or without) re-emitting unchanged
           // async chunks, which causes ChunkLoadError 404s (e.g. homepage.*.js).
           chunkFilename: mix.inProduction()
               ? 'js/[name].[contenthash:8].js'
               : 'js/[name].js'
       },
       plugins: [
           new webpack.DefinePlugin({
               'process.env.VITE_POSTHOG_KEY': JSON.stringify(String(readEnvValue('VITE_POSTHOG_KEY') || readEnvValue('POSTHOG_KEY') || '').trim()),
               'process.env.VITE_POSTHOG_HOST': JSON.stringify(String(readEnvValue('VITE_POSTHOG_HOST') || readEnvValue('POSTHOG_HOST') || 'https://eu.i.posthog.com').trim()),
               'process.env.POSTHOG_KEY': JSON.stringify(String(readEnvValue('POSTHOG_KEY') || readEnvValue('VITE_POSTHOG_KEY') || '').trim()),
               'process.env.POSTHOG_HOST': JSON.stringify(String(readEnvValue('POSTHOG_HOST') || readEnvValue('VITE_POSTHOG_HOST') || 'https://eu.i.posthog.com').trim()),
           }),
           new PruneMissingManifestEntriesPlugin(),
           new RewriteMissingWatchChunksPlugin(),
       ]
   })
   .override((webpackConfig) => {
       webpackConfig.resolve = webpackConfig.resolve || {};
       webpackConfig.resolve.alias = {
           ...(webpackConfig.resolve.alias || {}),
           '@': path.join(__dirname, 'resources/js'),
       };
       if (mix.inProduction()) {
           webpackConfig.bail = true;
       } else {
           // Default Mix devtool uses eval-* wrappers; that breaks our CSP in local dev.
           webpackConfig.devtool = 'cheap-module-source-map';
       }
       // Keep Vue/axios in the app entry runtime map. A named vendor split (vendor-core)
       // was emitted at public/vendor-core.js while app.js looked up chunk id 324 as
       // js/undefined.undefined.js, so defer app.js never finished booting (blank workspace).
       webpackConfig.stats = {
           ...(webpackConfig.stats || {}),
           errors: true,
           errorDetails: true,
       };
       // Ensure our done-hook runs before CustomTasksPlugin.applyVersioning.
       const pruneIdx = webpackConfig.plugins.findIndex(
           (p) => p && p.constructor && p.constructor.name === 'PruneMissingManifestEntriesPlugin'
       );
       if (pruneIdx > 0) {
           const [plugin] = webpackConfig.plugins.splice(pruneIdx, 1);
           webpackConfig.plugins.unshift(plugin);
       }
       // Shared marketing CSS (Homepage.css, preview-motion.css) is pulled in via
       // several async vue routes with different surrounding styles; the desired
       // cascade is still satisfiable but mini-css-extract cannot prove it.
       for (const plugin of webpackConfig.plugins) {
           if (plugin instanceof MiniCssExtractPlugin) {
               plugin.options.ignoreOrder = true;
           }
       }
   })
   .version();

// Contenthash builds otherwise accumulate multi-GB orphans under public/js.
// Keep app/css plus the newest N files per hashed chunk family so an in-place
// deploy does not delete chunks still referenced by tabs on the previous HTML.
const KEEP_CHUNK_GENERATIONS = 2;

mix.then(() => {
    if (!fs.existsSync(manifestPath) || !fs.existsSync(jsDir)) return;

    let manifest;
    try {
        manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8'));
    } catch {
        return;
    }

    // Watch/dev builds use stable lazy-chunk names. Do not run the production
    // generation/manifest cleanup against them: it only retains hashed files,
    // so it can delete freshly emitted files such as ai-audio-consent.js while
    // app.js still points at them. That leaves a seemingly successful Mix
    // build serving ChunkLoadError 404s until every lazy feature is rebuilt.
    if (!mix.inProduction()) {
        addVueStylesManifestEntry(manifest);
        try {
            fs.writeFileSync(manifestPath, `${JSON.stringify(manifest, null, 4)}\n`);
        } catch {
            /* ignore */
        }
        warnMissingDevStableChunks('Dev build incomplete');
        return;
    }

    const alwaysKeepKeys = new Set();
    for (const key of Object.keys(manifest)) {
        const base = path.basename(key.split('?')[0]);
        if (base === 'app.js' || base === 'app.css' || base === 'teacher-dashboard.css' || base === 'student-dashboard.css' || base === 'mobile-system.css') {
            alwaysKeepKeys.add(key);
        }
    }

    /** @type {Map<string, Array<{ name: string, mtime: number }>>} */
    const generationsByFamily = new Map();
    try {
        for (const entry of fs.readdirSync(jsDir, { withFileTypes: true })) {
            if (!entry.isFile()) continue;
            if (!/\.[a-f0-9]{8}\.js$/i.test(entry.name)) continue;
            const family = entry.name.replace(/\.[a-f0-9]{8}\.js$/i, '');
            let mtime = 0;
            try {
                mtime = fs.statSync(path.join(jsDir, entry.name)).mtimeMs;
            } catch {
                continue;
            }
            const list = generationsByFamily.get(family) || [];
            list.push({ name: entry.name, mtime });
            generationsByFamily.set(family, list);
        }
    } catch {
        /* ignore */
    }

    const keepNames = new Set(['app.js', 'app.css']);
    for (const list of generationsByFamily.values()) {
        list.sort((a, b) => b.mtime - a.mtime);
        for (const entry of list.slice(0, KEEP_CHUNK_GENERATIONS)) {
            keepNames.add(entry.name);
        }
    }

    // Never preserve watch-mode aliases in a production build. A long-lived
    // watch runtime must receive a 404 for /js/<family>.js so the installed
    // ChunkLoadError recovery reloads the current app shell. Returning 200 with
    // an old string-id JSONP chunk silently leaves that tab on stale UI.

    // Always keep every lazy chunk the current app.js runtime can request.
    let skipPrune = false;
    try {
        const appContent = fs.readFileSync(path.join(jsDir, 'app.js'), 'utf8');
        if (!isProductionChunkRuntime(appContent)) {
            skipPrune = true;
            console.warn(
                '[mix] Skipping production chunk prune because public/js/app.js is a watch/dev runtime.',
                'Stop `npm run watch` before `npm run prod`, or run `npm run dev` after prod to restore lazy chunks.'
            );
        }
    } catch {
        /* ignore */
    }

    const referenced = new Set();
    try {
        const scanChunkReferences = (filePath) => {
            try {
                const content = fs.readFileSync(filePath, 'utf8');
                for (const name of collectReferencedChunkFiles(content)) {
                    referenced.add(name);
                }
            } catch {
                /* ignore unreadable chunk */
            }
        };

        scanChunkReferences(path.join(jsDir, 'app.js'));
        for (const name of [...referenced]) {
            scanChunkReferences(path.join(jsDir, name));
        }

        for (const name of referenced) {
            keepNames.add(name);
        }

        for (const name of referenced) {
            if (!isStableNamedChunkFile(name)) continue;
            const abs = path.join(jsDir, name);
            if (!fs.existsSync(abs)) continue;
            const family = name.replace(/\.js$/i, '');
            if (stableChunkMatchesRuntime(abs, family)) continue;
            try {
                fs.unlinkSync(abs);
                console.warn(
                    `[mix] Removed stale ${name} (JSONP chunk id mismatch). Rebuilding that chunk — refresh the browser after watch finishes.`
                );
            } catch {
                /* ignore locked files during watch */
            }
            keepNames.delete(name);
        }

        const missingReferenced = [...referenced].filter(
            (name) => !fs.existsSync(path.join(jsDir, name))
        );
        if (missingReferenced.length > 0) {
            skipPrune = true;
            console.warn(
                '[mix] Skipping chunk prune; runtime references missing files:',
                missingReferenced.join(', ')
            );
        }
    } catch {
        /* ignore */
    }

    // Rewrite manifest: entry points Mix versioned + live hashed chunks we keep.
    const pruned = {};
    for (const key of alwaysKeepKeys) {
        pruned[key] = manifest[key];
    }

    // Vue's extracted style chunk is emitted by webpack rather than Mix's
    // normal asset task. Include it in the manifest for a cache-busted,
    // deployment-safe stylesheet URL.
    addVueStylesManifestEntry(pruned);

    for (const name of [...keepNames].sort()) {
        if (name === 'app.js' || name === 'app.css') continue;
        if (!/\.js$/i.test(name)) continue;
        if (isStableNamedChunkFile(name)) continue;
        const key = `/js/${name}`;
        pruned[key] = key;
    }

    try {
        fs.writeFileSync(manifestPath, `${JSON.stringify(pruned, null, 4)}\n`);
    } catch {
        /* ignore */
    }

    if (!skipPrune) {
        for (const entry of fs.readdirSync(jsDir, { withFileTypes: true })) {
            if (!entry.isFile()) continue;
            const name = entry.name;
            // Remove stale JS, maps, and webpack LICENSE sidecars.
            const isJs = /\.js$/i.test(name);
            const isMap = /\.js\.map$/i.test(name);
            const isLicense = /\.js\.LICENSE\.txt$/i.test(name);
            if (!isJs && !isMap && !isLicense) continue;

            const bare = name
                .replace(/\.LICENSE\.txt$/i, '')
                .replace(/\.map$/i, '');
            if (keepNames.has(bare) || keepNames.has(name)) continue;
            // Dev/watch stable names that are not contenthashed.
            if (/^[a-z0-9_-]+\.js$/i.test(bare) && bare !== 'app.js') {
                // Drop leftover watch-mode chunks in production builds only.
                if (!mix.inProduction()) continue;
            }

            try {
                fs.unlinkSync(path.join(jsDir, name));
            } catch {
                /* ignore busy/locked files during watch */
            }
        }
    }

    if (mix.inProduction()) {
        relocateSourceMaps(publicDir, path.join(__dirname, 'storage/app/sourcemaps'));
    }
});

function relocateSourceMaps(fromDir, destDir) {
    try {
        fs.mkdirSync(destDir, { recursive: true });
    } catch {
        return;
    }

    const walk = (dir) => {
        let entries = [];
        try {
            entries = fs.readdirSync(dir, { withFileTypes: true });
        } catch {
            return;
        }
        for (const entry of entries) {
            const abs = path.join(dir, entry.name);
            if (entry.isDirectory()) {
                walk(abs);
                continue;
            }
            if (!entry.isFile() || !entry.name.endsWith('.map')) continue;
            const rel = path.relative(fromDir, abs);
            const target = path.join(destDir, rel);
            try {
                fs.mkdirSync(path.dirname(target), { recursive: true });
                fs.renameSync(abs, target);
            } catch {
                /* ignore locked maps during watch */
            }
        }
    };

    walk(path.join(fromDir, 'js'));
    walk(path.join(fromDir, 'css'));
}
