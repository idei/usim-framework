# Changelog — USIM Framework (Monorepo)

All notable changes to the `usim-framework` workspace and showcase application are documented here.
The format is based on Keep a Changelog, and this project follows Semantic Versioning.

For detailed package-level history (`idei/usim`), see [packages/idei/usim/CHANGELOG.md](packages/idei/usim/CHANGELOG.md).

## [5.0.0] - 2026-12-29

### Breaking Changes
- **Relicensed to GNU AGPLv3 + Dual Commercial Licensing (`AGPL-3.0-or-later`)**:
  - Replaced `MIT` with `AGPL-3.0-or-later` in both root and package `composer.json` and `LICENSE.md`, under the institutional ownership of **Instituto de Informática (IDEI), Facultad de Ciencias Exactas, Físicas y Naturales (FCEFyN) — Universidad Nacional de San Juan (UNSJ)**.
  - Added bilingual governance documents in root and `packages/idei/usim/`: `COMMERCIAL_LICENSE.md`, `TRADEMARK.md`, and `CLA.md`.
- **Platform Requirements Raised**:
  - Requires **PHP `~8.5.0`** (8.5.x; 8.6.x not targeted yet) and **Laravel `13+`** (`illuminate/*: ^13.0` in `packages/idei/usim/composer.json`).

### Added
- **Modernized Bilingual Landing Page (`resources/views/landing.blade.php`, `lang/{es,en}/landing.php`)**:
  - Complete responsive, theme-aware redesign (Dark default + *Muted Daylight Slate* Light theme) scoped strictly under `.wf`.
  - Interactive Hero code preview (`OrderOverview.php`, `order-overview.layout.yaml`, `Terminal`), 5-layer architecture SVG diagram, filterable 11-command Artisan CLI grid, 5-tab practical examples (pure declarative screens without `buildBaseUI()`), 4-step Getting Started (`composer create-project idei/usim-project Project`), 5 application profiles matrix, and IDEI / Gamification Lab / AGPLv3 institutional section (`Idei-circular.png`).
  - Interactive **Screen Design Tools** showcase (`#design-tools`: Layout Studio, In-App Overlay, Architecture Map, Web Modeler) with all direct links (`/design`, `/_usim/design`, `/?usim_design=1`, `/_usim/install?mode=day2`) strictly gated to local localhost requests via `DesignOverlayConfig::enabled()` and `DesignSessionManager::isLoopbackRequest()`.
- **Updated Bilingual Terms & Conditions**:
  - Updated `resources/legal/terms.{es,en}.md`, `packages/idei/usim/stubs/resources/legal/terms.{es,en}.md`, and `packages/idei/usim/lang/{es,en}/screens/auth/legal_terms.php` (December 2026) with UNSJ ownership, `@username`/OTP registration details, AGPLv3 + commercial dual licensing, `TRADEMARK.md`, and `CLA.md`.
  - Added feature test verifying `LegalTerms` modal and `GET /terms` in `es`/`en` expose AGPLv3, UNSJ, `TRADEMARK.md`, and `CLA.md` with no `MIT` references.

### Changed
- **Unified Landing View & Retired `welcome-usim`**:
  - Pointed `App\UI\Screens\Home` and `GET /welcome` (`routes/web.php`) to `resources/views/landing.blade.php`.
  - Removed obsolete `resources/views/welcome-usim.blade.php` and `lang/{es,en}/welcome/`.
- **Guest Top Menu UX (`App\UI\Screens\Menu`, `stubs/screens/MenuStub.php.stub`)**:
  - Moved guest **Login** and **Register** actions out of `user_menu` into direct right-bar buttons (`btn_login`, `btn_register`), aligned `menu_right_section` with `justifyContent(JustifyContent::END)` (`theme_toggle`, `unit_menu`, `lang_menu`, `btn_login`, `btn_register`, `user_menu`, `btn_reset`), and hid `user_menu` while unauthenticated.
  - Updated affected feature tests (`HomeMenuScreenTest`, `LoginMenuSpaTest`, `AuthMenuF5WorkflowTest`, `LayoutMenuF5AuthenticationTest`, `MenuRegisterDialogTest`, `RegistrationSpaNavigationTest`, `EmailVerificationOtpFlowTest`).
