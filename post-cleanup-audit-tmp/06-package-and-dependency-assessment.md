# 06 — Package & Dependency Assessment (frontend/tooling)

**Method:** static inspection + read-only lockfile consistency check (`lkcheck.js`, no install/update). Node 24.11.0, npm 11.17.0 present in environment (not used for installs).

## 1. Lockfile ↔ package.json consistency

| Check | Result |
|---|---|
| lockfileVersion | **3** (npm 7+ pedigree; current for npm 11) |
| Declared deps present in lockfile root | **94/94** (66 deps + 28 devDeps) |
| node_modules actually installed | **94/94** (364.96 MB on disk) |
| Version ranges | `package.json` ranges match locked versions (`^` ranges resolved, e.g. react wanted `^18.3.1` → locked 18.3.1) |
| `name` field | **MISMATCH (cosmetic):** `package.json` has no `name`; lockfile root named `synergy-multivendor-agents` |
| Conclusion | **The lockfile is consistent and reproducible. NPM audit fix one-liner none needed.** |

**Correction of a prior assumption:** the pre-audit cleanup report described "no React in project deps." That was **wrong** — `package.json` L92-95 declare `react ^18.3.1` + `react-dom ^18.3.1`, and `node_modules/react` is installed at 18.3.1 (verified by reading `node_modules/react/package.json`). The app-side manifests referenced in the deleted `assets\src` used this tree.

## 2. Classification of dependencies (KEEP/REMOVE/REPLACE/OPTIONAL/UNKNOWN)

### `dependencies` (runtime)

| Class | Packages | Verdict | Technical reason |
|---|---|---|---|
| Core UI framework | `react@18.3.1`, `react-dom@18.3.1` | **KEEP** | the new React admin frontend's foundation; already locked & installed; React 18 (not 19) matches MUI v7 + ECharts wrappers currently locked |
| UI kit | `@mui/material`, `@mui/icons-material`, `@mui/lab`, `@mui/x-data-grid`, `@mui/x-date-pickers`, `@emotion/react`, `@emotion/styled`, `@popperjs/core` (peer), `prop-types` | **KEEP** | MUI has RTL support (`theme.direction`), JSS/emotion RTL flipping, mature data-grid (needed for list-table replacement), zero-transpile cost |
| State | `@reduxjs/toolkit`, `react-redux` | **KEEP** | standard for API-slice-driven admin apps |
| State (duplicate) | `easy-peasy` | **REMOVE** | second state-management lib alongside RTK; redundant and its APIs overlap; one state system only |
| Routing | `react-router-dom@7.13` | **KEEP** | SPA routing inside wp-admin screen(s) |
| i18n/RTL | `i18next`, `react-i18next`, `i18next-browser-languagedetector`, `i18next-http-backend` | **KEEP** | Persian/first-class i18n requirement; http-backend can consume WP-generated translation JSON |
| Jalali/RTL dates | `date-fns-jalali@4`, `react-date-object`, `react-multi-date-picker` | **KEEP** | Persian (Jalali) calendar is a first-class requirement; react-multi-date-picker has native Jalali+Persian locale support |
| Data layer | `axios@1.13.4` | **KEEP** | WP REST + admin-ajax calls, interceptors for nonce |
| UX | `notistack`, `formik`, `yup`,`@emotion` covered, `react-transition-group` (peer of MUI) | **KEEP** (notistack/formik/yup) + keep transition-group | forms need yupschemas; notistack for toasts |
| Charts | `echarts@6`, `echarts-for-react` | **OPTIONAL → KEEP conditionally** | reporting capability needs charts sooner than d3/leaflet; if dashboards grow to maps/3D re-evaluate |
| Component libs NOT needed for admin | `@fullcalendar/*` (5 pkgs), `d3-array`, `d3-geo`, `leaflet`, `react-leaflet`, `@types/leaflet`, `@yahmat/dhtmlxgantt`, `masonry-layout`, `owl.carousel`, `kute.js`, `three@0.182` | **REMOVE** | inherited from the old Management/Freelance app domains; no admin-frontend requirement computed here uses calendars/maps/geo/3D/carousels/gantt; three.js alone is heavyweight |
| jQuery-era integrations | `jquery@4.0.0`, `jquery.easing`, `select2` | **REMOVE** | legacy HTML widgets; the React admin must not shell out to jQuery UI/select2; WP admin's own jQuery does not require bundling jquery 4 |
| Presentation remnants | `highlight.js`, `react-syntax-highlighter`, `react-table`, `react-modal`, `react-select-search`, `react-dropzone`, `react-draggable`, `react-chartjs-2`, `react-number-format` | **REMOVE** (chartjs/number-format: OPTIONAL — revisit when lists/docs branding defined) | duplicates of MUI/react-table Table, MUI Dialog; drag/drop & doc upload can be re-added selectively (OPTIONAL react-dropzone if KYC doc upload moves into React) |
| Odd/uncertain package | `@base-ui/react@1.1.0` | **UNKNOWN — investigate** | this is NOT the official `@mui/base-ui`/`@base-ui-components/react` org name; an installed lock entry exists but no import target can be verified since `assets\src` was deleted — treat as leftover until proven used |
| Hobby/unknowns | `prerender`, `react-on-rails`, `web-vitals` | **REMOVE** | react-on-rails is a Ruby integration adapter; web-vitals is website-vitals collection; prerender is SEO rendering — none apply to a WP admin SPA |
| Testing library (runtime-sideloading) | `@testing-library/react`, `@testing-library/jest-dom`, `@testing-library/user-event`, `axios-mock-adapter` | **KEEP** (move under devDeps recommended) | intended React Testing Library basis; but requires a test runner (Jest/Vitest) to be added in Phase C |

### `devDependencies` (build/tooling)

| Class | Packages | Verdict | Reason |
|---|---|---|---|
| Bundler chain | `webpack@5.104`, `webpack-cli`, `webpack-dev-server`, `webpack-notifier`, `babel-loader`, `@babel/core`, `@babel/preset-env`, `@babel/preset-react`, `@babel/plugin-syntax-jsx`, `sass`, `sass-loader`, `css-loader`, `postcss`, `postcss-loader`, `autoprefixer`, `mini-css-extract-plugin`, `html-webpack-plugin` | **KEEP (config to rewrite)** | current pipeline is sound for a WP plugin build chain; but current `webpack.config.js` points at deleted sources and has webpack-5-incompatible `resolve.extensions: [''…]` |
| CSS utility | `tailwindcss@3.4`, `@tailwindcss/forms`, `@tailwindcss/typography` | **KEEP** | RTL-capable, used by postcss chain; config content globs must be pruned (blocks/, assets/src gone) |
| Obsolete loaders | `url-loader`, `file-loader` | **REPLACE with webpack 5 asset modules** | webpack 5 ships built-in `type: 'asset'`; these loaders duplicate it |
| Style runtime | `regenerator-runtime` | **MOVE to dependencies (runtime)** or rely on `@babel/preset-env` transform excludes | it currently sits in devDeps while the runtime needs it |
| Types | `@types/react` | **KEEP** | even in JS-only workflow it powers editor/types; harmless |
| E2E test framework | `cypress@15.9` | **REMOVE/REPLACE (decision point)** | the entire cypress tree + specs were deleted; the config file is foreign (`advanced-role-manager`); component/E2E testing needs a **fresh choices**: either re-introduce cypress with a clean config or adopt Playwright + Vitest/Jest + RTL stack |

## 3. Scripts

| Script | Target state | Verdict |
|---|---|---|
| `dev` / `serve` / `build` / `watch` | webpack 5 against `assets/src/**` — **entries do not exist** (assets empty); `resolve.extensions: ['',…]` is **invalid in webpack 5** (breaking config error in current webpack) | **BROKEN until new frontend scaffold lands** |
| `test` / `test:component` / `test:e2e` | cypress CLI, `cypress\` empty, config foreign & requires deleted `cypress/webpack.cypress.config.js` | **BROKEN** |
| `test:php:static`, `test:php:unit`, `test:php`, `test:phpunit`, `test:phpunit:integration` | valid PHP commands; suites exist (static & unit currently FAILING for deletion-cascade reasons — report 05) | **VALID but red** |
| `exp` | placeholder | irrelevant |

## 4. Other build configs

- `webpack.config.js` — entries, Html template (`assets/index.html`) and `devServer.static.directory: build/static` all reference deleted content. **Not adaptible in place; rewrite alongside Phase C/D.**
- `postcss.config.js` — sound (tailwindcss + autoprefixer) — keep as-is.
- `.babelrc` — sound (`preset-env` + `preset-react`); keep, add WP target browserslists later.
- `tailwind.config.js` — content globs include nonexistent `./blocks/**/*.php` and deleted `assets/src`; IRANSans/Poppins font stack and the dark-mode variable present — keep with glob pruning.
- `cypress.config.js` — foreign project (`advanced-role-manager`, admin credentials left in file); recommended for removal/replacement.
- `phpunit.xml.dist` — sound, documented, fail-closed integration contract; keep.
- `composer.json` — sound; version field (1.0.0) lags plugin header (1.0.1) — align.

## 5. Summary answers

1. **Worth keeping the package.json?** Partially — it is a *usable foundation* for the React admin (React 18 + MUI 7 + RTK + i18next + Jalali date stack + axios), but ~2/3 of the runtime deps belong to the deleted project domains and should be pruned to keep the consumer bundle and install surface sane after Phase C.
2. **Does it support a clean reproducible build today?** Not as configured: lockfile IS reproducible (94/94 installed), but every JS build/e2e script and webpack entry is pointed at deleted paths; no production JS asset can currently be emitted.
3. **Frontend testing basis?** Testing-library packages exist; a runner (Vitest/Jest) does not; cypress is orphaned and foreign — selection required (Phase C).
