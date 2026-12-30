import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')
const themeJs = readFileSync(join(root, 'resources/js/utils/theme.js'), 'utf8')
const themePhp = readFileSync(join(root, 'app/Support/Theme.php'), 'utf8')
const appBlade = readFileSync(join(root, 'resources/views/layouts/app.blade.php'), 'utf8')
const errorBlade = readFileSync(join(root, 'resources/views/layouts/error.blade.php'), 'utf8')
const appScss = readFileSync(join(root, 'resources/sass/app.scss'), 'utf8')
const memorisationCss = readFileSync(join(root, 'resources/js/views/Memorisation.css'), 'utf8')
const articlesCss = readFileSync(join(root, 'resources/js/styles/articles-page.css'), 'utf8')
const manifest = JSON.parse(readFileSync(join(root, 'public/manifest.webmanifest'), 'utf8'))

assert.match(themeJs, /export const DEFAULT_THEME = 'light'/)
assert.match(themePhp, /public const DEFAULT = 'light'/)
assert.match(themePhp, /public const DEFAULT_PREFERENCE = 'light'/)
assert.match(themeJs, /export const THEME_MODES/)
assert.match(themeJs, /id: 'light'/)
assert.match(themeJs, /id: 'dark'/)
assert.match(themeJs, /id: 'sepia'/)
assert.match(themeJs, /THEME_CHOSEN_COOKIE_KEY/)
assert.match(themeJs, /mutqin_theme_set/)
assert.match(appBlade, /mutqin_theme_set=1/)
assert.match(appBlade, /resolveThemeForLoad/)
assert.match(appBlade, /schedulePersistThemeToServer/)
assert.match(appBlade, /mutqin:theme/)
assert.match(themeJs, /mutqin:theme/)
assert.match(themeJs, /safeSet\(/)
assert.match(themeJs, /initThemeStorageSync/)
assert.match(themeJs, /resolveThemeForLoad/)
assert.match(themeJs, /X-XSRF-TOKEN/)
assert.match(themeJs, /clearThemeDeviceCache/)

const bootstrapApp = readFileSync(join(root, 'bootstrap/app.php'), 'utf8')
assert.match(bootstrapApp, /Theme::COOKIE/)
assert.match(bootstrapApp, /Theme::CHOSEN_COOKIE/)
assert.match(bootstrapApp, /encryptCookies\(except:/)
assert.match(themeJs, /\/api\/profile\/theme/)
assert.match(themeJs, /window\.mutqinAuthCheck/)
assert.match(themeJs, /themeStorageKeyForOwner/)
assert.match(themeJs, /isCurrentOwnerThemeStorageKey/)
assert.match(themeJs, /themeColor:\s*'#16382f'/)
assert.match(themeJs, /themeColor:\s*'#10241f'/)
assert.match(themeJs, /backgroundColor:\s*'#f6f7f6'/)
assert.match(themeJs, /backgroundColor:\s*'#10241f'/)
assert.match(themeJs, /applyThemeChrome\(normalizedTheme\)/)
assert.match(themeJs, /meta\[name="theme-color"\]/)

assert.match(appBlade, /window\.mutqinAccountTheme/)
assert.match(appBlade, /@include\('partials\.theme-fouc-script'\)/)
assert.match(appBlade, /\/api\/profile\/theme/)
assert.match(appBlade, /window\.mutqinAuthCheck/)
assert.match(appBlade, /users\.theme/)
assert.match(appBlade, /window\.mutqinThemeModes/)
assert.match(appBlade, /globalThemeMenu/)
assert.match(appBlade, /data-theme-id/)
assert.match(appBlade, /\$appThemeColor = \$appThemeChrome\['theme_color'\]/)
assert.match(appBlade, /<meta name="theme-color" content="\{\{ \$appThemeColor \}\}">/)
assert.match(appBlade, /<meta name="color-scheme" content="\{\{ \$appColorScheme \}\}">/)
assert.doesNotMatch(appBlade, /theme-color" content="#16382f" media="\(prefers-color-scheme/)
assert.doesNotMatch(appBlade, /function cycleTheme\(/)
assert.match(appBlade, /mode\.themeColor/)
assert.match(appBlade, /Profile \/ marketing shell layout tokens/)
assert.doesNotMatch(appBlade, /Theme Variables - NO SHADOWS/)
assert.doesNotMatch(appBlade, /--accent:\s*#a0784c/)
assert.doesNotMatch(appBlade, /--text:\s*#1a2e24/)
assert.doesNotMatch(appBlade, /--zone-chrome-cream:\s*#f0e9de/)
assert.doesNotMatch(appBlade, /mutqin-button-colour-semantics[\s\S]*--danger:\s*#dc2626/)
assert.match(appBlade, /routeIs\('memorisation', 'memorisation\.demo'\) \? 'memorisation-page/)

assert.match(errorBlade, /@include\('partials\.theme-fouc-script'\)/)
assert.match(errorBlade, /\$appThemeColor = \$appThemeChrome\['theme_color'\]/)
assert.match(errorBlade, /<meta name="theme-color" content="\{\{ \$appThemeColor \}\}">/)
assert.doesNotMatch(errorBlade, /prefers-color-scheme/)

assert.match(appScss, /:root \{[\s\S]*?color-scheme:\s*light/)
assert.match(appScss, /html\[data-theme="light"\] \{[\s\S]*?color-scheme:\s*light/)
assert.match(appScss, /html\[data-theme="dark"\] \{[\s\S]*?color-scheme:\s*dark/)
assert.match(appScss, /html\[data-theme="dark"\] \{[\s\S]*?--bg:\s*#10241f/)
assert.match(appScss, /html\.mutqin-pwa-standalone[\s\S]*?background:\s*var\(--bg\)/)

assert.match(memorisationCss, /html\[data-theme="dark"\] body\.memorisation-page[\s\S]*?--workspace-card-surface:\s*var\(--workspace-card-surface-dark\)/)
assert.match(
  memorisationCss,
  /html\[data-theme="dark"\] body\.memorisation-page[\s\S]*?--zone-chrome-cream:\s*var\(--zone-chrome\)/,
)
assert.match(
  memorisationCss,
  /html\[data-theme="sepia"\] body\.memorisation-page[\s\S]*?--mushaf-reading-surface:\s*var\(--surface-strong\)/,
)
assert.match(
  memorisationCss,
  /html\[data-theme="sepia"\] body\.memorisation-page[\s\S]*?--toolbar-control-fg:\s*var\(--text\)/,
)
assert.match(
  memorisationCss,
  /html\[data-theme="light"\] body\.memorisation-page[\s\S]*?--mushaf-reading-surface:\s*var\(--surface-strong\)/,
)
assert.doesNotMatch(memorisationCss, /^:root \{[\s\S]*?--accent-strong:\s*#a86a3f/m)
assert.doesNotMatch(memorisationCss, /html\[data-theme="dark"\] \{[\s\S]*?--bg:\s*#10241f/)
assert.match(
  memorisationCss,
  /\.main\.mushaf-mode-active \.mushaf-page--madani \{[\s\S]*?color:\s*var\(--mushaf-reading-ink\)/,
)
assert.doesNotMatch(
  memorisationCss,
  /\.main\.mushaf-mode-active \.madani-surah-name \{[\s\S]*?color:\s*#18181b/,
)
assert.match(appScss, /\.app-navbar \{[\s\S]*?background:\s*var\(--bg\)/)
assert.match(appScss, /html\[data-theme="sepia"\] \.app-navbar[\s\S]*?background:\s*var\(--bg\)/)
assert.doesNotMatch(appBlade, /body\.marketing-home \.app-navbar[\s\S]*?background:\s*var\(--surface-strong\)/)
assert.match(appBlade, /html\[data-theme="light"\] body\.memorisation-page[\s\S]*?--zone-chrome-cream:\s*var\(--bg\)/)
assert.match(appBlade, /html\[data-theme="sepia"\] body\.memorisation-page[\s\S]*?--zone-chrome-cream:\s*var\(--bg\)/)
assert.match(
  memorisationCss,
  /html\[data-theme="sepia"\] body\.memorisation-page[\s\S]*?--zone-chrome-cream:\s*var\(--bg\)/,
)
assert.doesNotMatch(articlesCss, /html\[data-theme="light"\] \.articles-page[\s\S]*?#fffdf9/)
assert.match(
  memorisationCss,
  /html\[data-theme="dark"\] body\.memorisation-page nav\.navbar\.app-navbar[\s\S]*?var\(--bg/,
)
assert.doesNotMatch(
  memorisationCss,
  /html\[data-theme="dark"\] body\.memorisation-page[\s\S]*?--zone-chrome:\s*#221d19/,
)
assert.match(
  memorisationCss,
  /html\[data-theme="dark"\] body\.memorisation-page[\s\S]*?--zone-chrome:\s*var\(--bg\)/,
)
assert.match(
  memorisationCss,
  /html\[data-theme="light"\] body\.memorisation-page,\s*html\[data-theme="sepia"\] body\.memorisation-page[\s\S]*?--text-secondary:\s*#5a5048/,
)
assert.match(
  memorisationCss,
  /html\[data-theme="dark"\] body\.memorisation-page[\s\S]*?--text-secondary:\s*var\(--text-muted\)/,
)
assert.doesNotMatch(appBlade, /background-color:\s*#171411/)
assert.doesNotMatch(appBlade, /html\[data-theme="dark"\] body nav\.navbar\.app-navbar[\s\S]*?#e7b77e/)
assert.match(appBlade, /\.app-navbar \.navbar-toggler \{[\s\S]*?appearance:\s*none/)
assert.match(appBlade, /\.app-navbar \.navbar-toggler \{[\s\S]*?background:\s*transparent/)
assert.match(
  appBlade,
  /@media \(min-width: 992px\) \{[\s\S]*?\.app-navbar \.navbar-toggler \{[\s\S]*?display:\s*none !important/,
)
assert.match(appBlade, /class="navbar-toggler d-lg-none"/)
assert.doesNotMatch(appBlade, /\.app-navbar\s+\.navbar-toggler\s*\{[^}]*\bisolation\s*:\s*isolate/)
assert.doesNotMatch(appBlade, /html\[data-theme="dark"\] \.app-navbar,\s*\[data-theme="dark"\] \.app-navbar \{\s*background:\s*#000000/)
assert.doesNotMatch(appScss, /--bs-offcanvas-bg:\s*#000000/)

assert.match(
  appBlade,
  /\.profile-choice\[aria-checked="true"\][\s\S]*?background:\s*var\(--accent\)/,
)
assert.match(
  appBlade,
  /\.profile-choice\.is-selected[\s\S]*?color:\s*var\(--text-on-accent\)/,
)
assert.doesNotMatch(appBlade, /\.profile-choice-grid--pair/)
assert.doesNotMatch(
  appBlade,
  /\.profile-card--password \.profile-signin-methods \{\s*margin-top:\s*auto/,
)

assert.equal(manifest.theme_color, '#16382f')
assert.equal(manifest.background_color, '#f6f7f6')
