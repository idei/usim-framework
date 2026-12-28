<?php

declare(strict_types=1);

namespace Idei\Usim\Screens;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Screen;
use Idei\Usim\Screens\Auth\Profile;
use Idei\Usim\Support\ScreenRootRegistry;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Support\Facades\Auth;

/**
 * Vendor-first declarative waiting screen for self-registered users pending
 * manual approval (unit assignment in multi-unit lobby mode, or role assignment
 * in single-unit approval mode).
 *
 * Automatically gated via isFeatureEnabled(): hidden from menus and returns
 * HTTP 404 when registration approval is disabled.
 */
class Registered extends Screen
{
    public static bool $showInMenu = false;

    protected NewLabel $lbl_registered_icon;

    protected NewLabel $lbl_registered_title;

    protected NewLabel $lbl_registered_greeting;

    protected Container $cnt_registered_card;

    protected NewLabel $lbl_registered_card_title;

    protected NewLabel $lbl_registered_message;

    protected NewLabel $lbl_registered_notice;

    protected Container $cnt_registered_actions;

    protected Button $btn_registered_profile;

    public static function isFeatureEnabled(): bool
    {
        return UsimConfig::unitsPolicy()->usesLobby()
            || config('usim.default_registering_role') === 'registered'
            || is_array(config('usim.roles.registered'));
    }

    protected function startingUI(): Container
    {
        $this->hydrateContent();

        return $this->layoutContainer();
    }

    protected function postLoadUI(): void
    {
        $this->hydrateContent();
    }

    protected function hydrateContent(): void
    {
        $user = Auth::user();
        $userName = is_object($user) && isset($user->name) && is_string($user->name)
            ? $user->name
            : '';

        $appNameConfig = config('usim.app_name') ?? config('app.name') ?? 'USIM Framework';
        $appName = is_string($appNameConfig) && $appNameConfig !== '' ? $appNameConfig : 'USIM Framework';

        $unitsEnabled = UsimConfig::unitsPolicy()->enabled;
        $messageKey = $unitsEnabled ? 'screens.registered.message' : 'screens.registered.message_single_unit';
        $noticeKey = $unitsEnabled ? 'screens.registered.notice' : 'screens.registered.notice_single_unit';

        if (isset($this->lbl_registered_greeting)) {
            $this->lbl_registered_greeting->text(t('screens.registered.greeting', ['name' => $userName]));
        }

        if (isset($this->lbl_registered_message)) {
            $this->lbl_registered_message->text(t($messageKey, ['app_name' => $appName]));
        }

        if (isset($this->lbl_registered_notice)) {
            $this->lbl_registered_notice->text(t($noticeKey));
        }
    }

    public function onGoToProfile(): void
    {
        $profileClass = ScreenRootRegistry::resolveScreenClass('auth/profile') ?? Profile::class;
        $this->openModal($profileClass);
    }
}
