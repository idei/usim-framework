<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support;

/**
 * Provides rich, copy-paste-ready `--help` usage examples for USIM scaffolding commands.
 */
final class ScaffoldHelpBuilder
{
    public static function forScreen(): string
    {
        return <<<'HELP'
<comment>Examples:</comment>
  <info>Default layout-driven Screen (generates PHP + sibling .layout.yaml + $layout = 'default'):</info>
    php artisan usim:screen Orders/OrderSummary

  <info>Full Workbench workspace with slots, auth visibility, i18n: auto, Pest test, and discover:</info>
    php artisan usim:screen Orders/OrderExplorer \
      --layout=workbench \
      --slots=top_bar,left_panel,right_panel,status_bar \
      --visibility=authenticated \
      --i18n --test --discover

  <info>Built-in declarative presets (workspace, modal, kiosk) & live refresh:</info>
    php artisan usim:screen Sales/SalesWorkspace --type=workspace --i18n
    php artisan usim:screen Orders/EditOrderDialog --type=modal --i18n
    php artisan usim:screen Displays/LobbyKiosk --type=kiosk
    php artisan usim:screen Metrics/LiveOverview --refresh --on-focus --topics=catalog.product --poll=15 --i18n

  <info>Custom page layout FQCN & matching UIRequest:</info>
    php artisan usim:screen Billing/InvoiceEditor --layout="App\UI\Layouts\BillingLayout" --request --i18n

  <info>Imperative opt-out (PHP startingUI() without .layout.yaml):</info>
    php artisan usim:screen Legacy/CustomWidget --imperative --layout=main

  <info>Interactive wizard (with equivalent non-interactive command output):</info>
    php artisan usim:screen --show-command
    php artisan usim:screen --show-command --dry-run

  <info>Vendor-first stub customization & safe LIFO undo:</info>
    php artisan vendor:publish --tag=usim-screen-stubs
    php artisan usim:screen Orders/OrderSummary --package-stubs --force
    php artisan usim:screen --undo --dry-run
    php artisan usim:screen --undo
    php artisan usim:screen --undo --force
HELP;
    }

    public static function forCrud(): string
    {
        return <<<'HELP'
<comment>Examples:</comment>
  <info>Full Clean-Architecture Eloquent stack from scratch (creates Model + Migration + Seeder + DTO + Repo + Service + UI):</info>
    php artisan usim:crud ProductManager \
      --domain=Catalog \
      --with-stack=eloquent \
      --fields="sku:string(50):unique,name:string,price:float,active:bool,notes:text?" \
      --discover

  <info>Full Clean-Architecture CRUD from an existing Eloquent Model (screen name auto-inferred):</info>
    php artisan usim:crud --model=Product --discover
    php artisan usim:crud Editorial/ArticleManager \
      --model=Article \
      --fields="body:richtext,statusBadge:badge" \
      --except="internal_score" \
      --discover

  <info>Master-Detail CRUD from an existing DTO-based Service:</info>
    php artisan usim:crud Catalog/ProductManager --service=Catalog/ProductService --discover

  <info>Rapid prototyping with mock stack (json, session, memory) & rich widgets (domain required via --domain or prefix):</info>
    php artisan usim:crud Catalog/ProductManager \
      --with-stack=json \
      --fields="cover:image,sku:string,name:string,price:float,active:bool,categoryId:one(Catalog/CategoryService)" \
      --discover

  <info>Master list presentation modes (panel, grid, table), column scoping & polling:</info>
    php artisan usim:crud Catalog/ProductManager --model=Product --list=grid --list-fields="cover,name,price"
    php artisan usim:crud Catalog/ProductManager --model=Product --list=table --list-fields="sku,name,price,active" --poll=30 --topics=catalog.category

  <info>Interactive wizard (with equivalent non-interactive command output):</info>
    php artisan usim:crud --show-command
    php artisan usim:crud --show-command --dry-run

  <info>Preview, vendor-first stub customization & safe LIFO undo:</info>
    php artisan usim:crud Catalog/ProductManager --model=Product --dry-run
    php artisan vendor:publish --tag=usim-crud-stubs
    php artisan usim:crud --undo --dry-run
    php artisan usim:crud --undo
    php artisan usim:crud --undo --force
HELP;
    }

    public static function forJobs(): string
    {
        return <<<'HELP'
<comment>Examples:</comment>
  <info>Instrument an existing Screen (Master-Detail CRUD or AI Chatbot) with inline job monitoring:</info>
    php artisan usim:jobs Editorial/BlogManager --job=GenerateBlogCoverJob --ai --no-interaction
    php artisan usim:jobs Support/AiChat --job=GenerateChatReplyJob --ai --test --no-interaction

  <info>Scaffold a standalone tracked Job class:</info>
    php artisan usim:jobs --job=RenderVideoJob --no-interaction
    php artisan usim:jobs --job=GenerateCoverJob --ai --no-interaction

  <info>Preview, custom subject slug, vendor-first stub customization & safe LIFO undo:</info>
    php artisan usim:jobs Editorial/BlogManager --subject=blog --dry-run
    php artisan vendor:publish --tag=usim-jobs-stubs
    php artisan usim:jobs --undo --dry-run
    php artisan usim:jobs --undo
    php artisan usim:jobs --undo --force
HELP;
    }

    public static function forField(): string
    {
        return <<<'HELP'
<comment>Examples:</comment>
  <info>Inspect currently detected fields across DTO, Screen, and Layout YAML:</info>
    php artisan usim:field list Catalog/ProductManager

  <info>Add new fields immediately after or before an existing field (with migration + i18n):</info>
    php artisan usim:field add Catalog/ProductManager "barcode:string?,weight:float?" --after=sku --migration
    php artisan usim:field add Account/PersonalData "phone:tel?" --before=birth_date --migration

  <info>Preview changes safely without touching disk:</info>
    php artisan usim:field add Catalog/ProductManager "featured:bool" --dry-run

  <info>Remove a field across YAML, Screen, DTO, UIRequest, Repository, Model & EN/ES lang:</info>
    php artisan usim:field remove Catalog/ProductManager legacy_code --dry-run
    php artisan usim:field remove Catalog/ProductManager legacy_code --migration

  <info>Revert the last usim:field invocation atomically (LIFO):</info>
    php artisan usim:field --undo
HELP;
    }

    public static function forExtend(): string
    {
        return <<<'HELP'
<comment>Examples:</comment>
  <info>Extend User with a decoupled 1:1 UserProfile table, model, DTO, service & Account/PersonalData screen:</info>
    php artisan usim:extend user --fields="cuil:string(13):unique,birth_date:date?,phone:tel?" --discover

  <info>Full lifecycle wiring in a single command (Register + UsersManager + UIRequest + Pest tests):</info>
    php artisan usim:extend user \
      --fields="cuil:string(13):unique,birth_date:date?" \
      --on-register="cuil" \
      --in-users-manager="cuil:readonly" \
      --with-request \
      --test \
      --discover

  <info>Day-2 wiring into Auth/Register or Admin/UsersManager:</info>
    php artisan usim:extend auth:register --profile-fields="cuil" --test --discover
    php artisan usim:extend admin:users-manager --profile-fields="cuil:readonly" --discover

  <info>Include admin Master-Detail CRUD, onboarding guard & Pest test:</info>
    php artisan usim:extend user --fields="document_number:string,marital_status:string?" --admin-crud --onboarding --test

  <info>Preview without writing to disk:</info>
    php artisan usim:extend user --fields="document_number:string,phone:tel?" --dry-run

  <info>Evolve fields later on Day 2:</info>
    php artisan usim:field add Account/PersonalData "nationality:string?" --after=birth_date --migration

  <info>Revert the last usim:extend invocation atomically (LIFO):</info>
    php artisan usim:extend --undo
HELP;
    }
}
