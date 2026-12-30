<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Debug;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Select;
use Idei\Usim\Contracts\Repositories\LanguageRepositoryInterface;
use Idei\Usim\DTOs\ClientContext;
use Idei\Usim\Enums\AlignItems;
use Idei\Usim\Enums\InputMode;
use Idei\Usim\Enums\JustifyContent;
use Idei\Usim\Enums\LayoutType;
use Idei\Usim\Enums\Orientation;
use Idei\Usim\Enums\ViewportSizeClass;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Screen;
use Idei\Usim\UI;
use Idei\Usim\ValueObjects\Size;
use Idei\Usim\ValueObjects\Spacing;

/**
 * Vendor-first modal Screen for simulating frontend ClientContext profiles and
 * inspecting active protocol context & storage variables (tab-scoped in sessionStorage).
 *
 * Access is strictly gated by the `debug` permission (or `root` role).
 * Visibility is set to PUBLIC so `usim:discover` does not register a redundant
 * screen-access permission; `authorize()` enforces `self::requirePermission('debug')`.
 */
class ClientSimulatorDialog extends Screen
{
    public static Visibility $visibility = Visibility::PUBLIC;

    public static ?string $layout = null;

    public static bool $showInMenu = false;

    /** @var list<string> */
    private const array HARDWARE_KEYS = [
        'camera',
        'microphone',
        'code_scanner',
        'geolocation',
        'motion',
        'passkeys',
        'nfc',
        'push_notifications',
        'haptics',
        'share',
    ];

    protected NewLabel $lbl_title;

    protected NewLabel $lbl_status_meta;

    protected Button $btn_close_modal;

    protected Button $btn_preset_real;

    protected Button $btn_preset_phone_portrait;

    protected Button $btn_preset_phone_landscape;

    protected Button $btn_preset_tablet;

    protected Button $btn_preset_desktop;

    protected Button $btn_preset_kiosk;

    protected Select $sel_platform;

    protected Select $sel_width_class;

    protected Select $sel_height_class;

    protected Select $sel_orientation;

    protected Select $sel_input_mode;

    protected Select $sel_timezone;

    protected Select $sel_theme;

    protected Select $sel_language;

    protected Select $sel_dir;

    protected Checkbox $chk_reduced_motion;

    protected Checkbox $chk_high_contrast;

    protected Checkbox $chk_hw_camera;

    protected Checkbox $chk_hw_microphone;

    protected Checkbox $chk_hw_code_scanner;

    protected Checkbox $chk_hw_geolocation;

    protected Checkbox $chk_hw_motion;

    protected Checkbox $chk_hw_passkeys;

    protected Checkbox $chk_hw_nfc;

    protected Checkbox $chk_hw_push_notifications;

    protected Checkbox $chk_hw_haptics;

    protected Checkbox $chk_hw_share;

    protected NewLabel $lbl_css_note;

    protected NewLabel $lbl_inspector;

    protected Button $btn_reset_real;

    protected Button $btn_apply;

    protected Button $btn_apply_close;

    protected string $state_platform = 'web';

    protected string $state_width_class = 'expanded';

    protected string $state_height_class = 'medium';

    protected string $state_orientation = 'landscape';

    protected string $state_input_mode = 'pointer';

    protected string $state_timezone = '';

    protected string $state_theme = 'dark';

    protected string $state_language = 'en';

    protected string $state_dir = 'ltr';

    protected bool $state_reduced_motion = false;

    protected bool $state_high_contrast = false;

    /** @var array<string, bool> */
    protected array $state_hardware = [];

    protected string $state_active_preset = 'custom';

    public static function authorize(): bool
    {
        return self::requirePermission('debug');
    }

    protected function buildBaseUI(Container $container, ...$params): void
    {
        $container
            ->card()
            ->customClass('usim-client-sim-modal')
            ->width(Size::from('min(880px, 94vw)'))
            ->maxWidth(Size::px(880))
            ->layout(LayoutType::VERTICAL)
            ->gap(Spacing::px(10))
            ->padding(Spacing::px(16));

        // Header
        $header = UI::container('cnt_sim_header')
            ->plain()
            ->customClass('usim-client-sim-header')
            ->layout(LayoutType::HORIZONTAL)
            ->justifyContent(JustifyContent::SPACE_BETWEEN)
            ->alignItems(AlignItems::CENTER)
            ->gap(Spacing::px(12))
            ->padding(Spacing::px(0))
            ->marginBottom(Spacing::px(0));

        $titleGroup = UI::container('cnt_sim_title_group')
            ->plain()
            ->layout(LayoutType::VERTICAL)
            ->gap(Spacing::px(2))
            ->padding(Spacing::px(0))
            ->marginBottom(Spacing::px(0));

        $this->lbl_title = UI::newLabel('lbl_title')
            ->text($this->tr('title', 'Client Context Simulator'))
            ->large()
            ->bold();

        $this->lbl_status_meta = UI::newLabel('lbl_status_meta')
            ->text('')
            ->small()
            ->muted();

        $titleGroup->add($this->lbl_title);
        $titleGroup->add($this->lbl_status_meta);

        $this->btn_close_modal = UI::button('btn_close_modal')
            ->label('✕')
            ->style('secondary')
            ->variant('ghost')
            ->size('small')
            ->tooltip($this->tr('close', 'Close'))
            ->action('close_modal');

        $header->add($titleGroup);
        $header->add($this->btn_close_modal);
        $container->add($header);

        // Presets bar
        $presetsRow = UI::container('cnt_sim_presets')
            ->plain()
            ->customClass('usim-client-sim-presets')
            ->layout(LayoutType::HORIZONTAL)
            ->justifyContent(JustifyContent::START)
            ->alignItems(AlignItems::CENTER)
            ->gap(Spacing::px(6))
            ->padding(Spacing::px(0))
            ->marginBottom(Spacing::px(0));

        $this->btn_preset_real = UI::button('btn_preset_real')
            ->label($this->tr('presets.real', 'Real Device'))
            ->icon('refresh')
            ->style('secondary')
            ->size('xs')
            ->action('reset_simulation');

        $this->btn_preset_phone_portrait = UI::button('btn_preset_phone_portrait')
            ->label($this->tr('presets.phone_portrait', 'Phone Portrait'))
            ->icon('smartphone')
            ->style('secondary')
            ->size('xs')
            ->action('apply_preset', ['preset' => 'phone_portrait']);

        $this->btn_preset_phone_landscape = UI::button('btn_preset_phone_landscape')
            ->label($this->tr('presets.phone_landscape', 'Phone Landscape'))
            ->icon('smartphone')
            ->style('secondary')
            ->size('xs')
            ->action('apply_preset', ['preset' => 'phone_landscape']);

        $this->btn_preset_tablet = UI::button('btn_preset_tablet')
            ->label($this->tr('presets.tablet', 'Tablet'))
            ->icon('columns')
            ->style('secondary')
            ->size('xs')
            ->action('apply_preset', ['preset' => 'tablet']);

        $this->btn_preset_desktop = UI::button('btn_preset_desktop')
            ->label($this->tr('presets.desktop', 'Desktop'))
            ->icon('monitor')
            ->style('secondary')
            ->size('xs')
            ->action('apply_preset', ['preset' => 'desktop']);

        $this->btn_preset_kiosk = UI::button('btn_preset_kiosk')
            ->label($this->tr('presets.kiosk', 'Kiosk / TV'))
            ->icon('monitor')
            ->style('secondary')
            ->size('xs')
            ->action('apply_preset', ['preset' => 'kiosk']);

        $presetsRow->add($this->btn_preset_real);
        $presetsRow->add($this->btn_preset_phone_portrait);
        $presetsRow->add($this->btn_preset_phone_landscape);
        $presetsRow->add($this->btn_preset_tablet);
        $presetsRow->add($this->btn_preset_desktop);
        $presetsRow->add($this->btn_preset_kiosk);
        $container->add($presetsRow);

        // Protocol ClientContext Controls
        $contextGrid = UI::container('cnt_sim_context_grid')
            ->plain()
            ->customClass('usim-client-sim-grid')
            ->layout(LayoutType::HORIZONTAL)
            ->justifyContent(JustifyContent::START)
            ->alignItems(AlignItems::END)
            ->gap(Spacing::px(8))
            ->padding(Spacing::px(0))
            ->marginBottom(Spacing::px(0));

        $this->sel_platform = UI::select('sel_platform')
            ->label($this->tr('labels.platform', 'Platform'))
            ->clearable(false)
            ->options($this->platformOptions())
            ->value('web')
            ->size('small')
            ->customClass('usim-sim-ctrl')
            ->onChange('change_platform');

        $this->sel_width_class = UI::select('sel_width_class')
            ->label($this->tr('labels.width_class', 'Width class'))
            ->clearable(false)
            ->options($this->viewportWidthOptions())
            ->value('expanded')
            ->size('small')
            ->customClass('usim-sim-ctrl')
            ->onChange('change_width_class');

        $this->sel_height_class = UI::select('sel_height_class')
            ->label($this->tr('labels.height_class', 'Height class'))
            ->clearable(false)
            ->options($this->viewportHeightOptions())
            ->value('medium')
            ->size('small')
            ->customClass('usim-sim-ctrl')
            ->onChange('change_height_class');

        $this->sel_orientation = UI::select('sel_orientation')
            ->label($this->tr('labels.orientation', 'Orientation'))
            ->clearable(false)
            ->options($this->orientationOptions())
            ->value('landscape')
            ->size('small')
            ->customClass('usim-sim-ctrl')
            ->onChange('change_orientation');

        $this->sel_input_mode = UI::select('sel_input_mode')
            ->label($this->tr('labels.input_mode', 'Input mode'))
            ->clearable(false)
            ->options($this->inputModeOptions())
            ->value('pointer')
            ->size('small')
            ->customClass('usim-sim-ctrl')
            ->onChange('change_input_mode');

        $this->sel_timezone = UI::select('sel_timezone')
            ->label($this->tr('labels.timezone', 'Timezone'))
            ->clearable(false)
            ->options($this->timezoneOptions(''))
            ->value('')
            ->size('small')
            ->customClass('usim-sim-ctrl usim-sim-ctrl-wide')
            ->onChange('change_timezone');

        $contextGrid->add($this->sel_platform);
        $contextGrid->add($this->sel_width_class);
        $contextGrid->add($this->sel_height_class);
        $contextGrid->add($this->sel_orientation);
        $contextGrid->add($this->sel_input_mode);
        $contextGrid->add($this->sel_timezone);
        $container->add($contextGrid);

        // Presentation controls (Theme, Language, Direction, Accessibility)
        $presentationRow = UI::container('cnt_sim_presentation')
            ->plain()
            ->customClass('usim-client-sim-grid')
            ->layout(LayoutType::HORIZONTAL)
            ->justifyContent(JustifyContent::START)
            ->alignItems(AlignItems::END)
            ->gap(Spacing::px(8))
            ->padding(Spacing::px(0))
            ->marginBottom(Spacing::px(0));

        $this->sel_theme = UI::select('sel_theme')
            ->label($this->tr('labels.theme', 'Theme'))
            ->clearable(false)
            ->options($this->themeOptions())
            ->value('dark')
            ->size('small')
            ->customClass('usim-sim-ctrl')
            ->onChange('change_theme');

        $this->sel_language = UI::select('sel_language')
            ->label($this->tr('labels.language', 'Language'))
            ->clearable(false)
            ->options($this->languageOptions())
            ->value(app()->getLocale())
            ->size('small')
            ->customClass('usim-sim-ctrl')
            ->onChange('change_language');

        $this->sel_dir = UI::select('sel_dir')
            ->label($this->tr('labels.direction', 'Direction'))
            ->clearable(false)
            ->options([
                ['value' => 'ltr', 'label' => 'LTR'],
                ['value' => 'rtl', 'label' => 'RTL'],
            ])
            ->value('ltr')
            ->size('small')
            ->customClass('usim-sim-ctrl')
            ->onChange('change_dir');

        $this->chk_reduced_motion = UI::checkbox('chk_reduced_motion')
            ->label($this->tr('labels.reduced_motion', 'Reduced motion'))
            ->checked(false)
            ->size('small')
            ->customClass('usim-sim-check')
            ->onChange('toggle_reduced_motion');

        $this->chk_high_contrast = UI::checkbox('chk_high_contrast')
            ->label($this->tr('labels.high_contrast', 'High contrast'))
            ->checked(false)
            ->size('small')
            ->customClass('usim-sim-check')
            ->onChange('toggle_high_contrast');

        $presentationRow->add($this->sel_theme);
        $presentationRow->add($this->sel_language);
        $presentationRow->add($this->sel_dir);
        $presentationRow->add($this->chk_reduced_motion);
        $presentationRow->add($this->chk_high_contrast);
        $container->add($presentationRow);

        // Hardware capabilities checklist
        $hwSection = UI::container('cnt_sim_hardware_section')
            ->plain()
            ->customClass('usim-client-sim-hw-box')
            ->layout(LayoutType::VERTICAL)
            ->gap(Spacing::px(6))
            ->padding(Spacing::px(10))
            ->marginBottom(Spacing::px(0));

        $hwSection->add(
            UI::newLabel('lbl_hw_heading')
                ->text($this->tr('labels.hardware', 'Simulated hardware capabilities'))
                ->small()
                ->bold()
        );

        $hwGrid = UI::container('cnt_sim_hardware_grid')
            ->plain()
            ->customClass('usim-client-sim-hw-grid')
            ->layout(LayoutType::HORIZONTAL)
            ->justifyContent(JustifyContent::START)
            ->alignItems(AlignItems::CENTER)
            ->gap(Spacing::px(10))
            ->padding(Spacing::px(0))
            ->marginBottom(Spacing::px(0));

        $this->chk_hw_camera = $this->makeHardwareCheckbox('chk_hw_camera', 'camera', 'Camera');
        $this->chk_hw_microphone = $this->makeHardwareCheckbox('chk_hw_microphone', 'microphone', 'Microphone');
        $this->chk_hw_code_scanner = $this->makeHardwareCheckbox('chk_hw_code_scanner', 'code_scanner', 'QR / Barcode');
        $this->chk_hw_geolocation = $this->makeHardwareCheckbox('chk_hw_geolocation', 'geolocation', 'Geolocation');
        $this->chk_hw_motion = $this->makeHardwareCheckbox('chk_hw_motion', 'motion', 'Accelerometer');
        $this->chk_hw_passkeys = $this->makeHardwareCheckbox('chk_hw_passkeys', 'passkeys', 'Passkeys / Bio');
        $this->chk_hw_nfc = $this->makeHardwareCheckbox('chk_hw_nfc', 'nfc', 'NFC');
        $this->chk_hw_push_notifications = $this->makeHardwareCheckbox('chk_hw_push_notifications', 'push_notifications', 'Push');
        $this->chk_hw_haptics = $this->makeHardwareCheckbox('chk_hw_haptics', 'haptics', 'Haptics');
        $this->chk_hw_share = $this->makeHardwareCheckbox('chk_hw_share', 'share', 'Native Share');

        foreach ($this->hardwareCheckboxes() as $checkbox) {
            $hwGrid->add($checkbox);
        }

        $hwSection->add($hwGrid);
        $container->add($hwSection);

        // Honest UX note regarding protocol vs CSS @media
        $this->lbl_css_note = UI::newLabel('lbl_css_note')
            ->text($this->tr(
                'css_note',
                'Overrides X-USIM-Client-Context (plus theme, language, and dir) in this tab only (sessionStorage) and frames compact/medium profiles to their simulated device viewport.'
            ))
            ->small()
            ->muted();
        $container->add($this->lbl_css_note);

        // Read-only diagnostic inspector
        $inspectorBox = UI::container('cnt_sim_inspector')
            ->plain()
            ->customClass('usim-client-sim-inspector')
            ->layout(LayoutType::VERTICAL)
            ->padding(Spacing::px(0))
            ->marginBottom(Spacing::px(0));

        $this->lbl_inspector = UI::newLabel('lbl_inspector')
            ->html('')
            ->width(Size::full());
        $inspectorBox->add($this->lbl_inspector);
        $container->add($inspectorBox);

        // Footer actions
        $footer = UI::container('cnt_sim_footer')
            ->plain()
            ->customClass('usim-client-sim-footer')
            ->layout(LayoutType::HORIZONTAL)
            ->justifyContent(JustifyContent::SPACE_BETWEEN)
            ->alignItems(AlignItems::CENTER)
            ->gap(Spacing::px(8))
            ->padding(Spacing::px(0))
            ->marginBottom(Spacing::px(0));

        $this->btn_reset_real = UI::button('btn_reset_real')
            ->label($this->tr('actions.reset', 'Reset to Real Device'))
            ->icon('refresh')
            ->style('danger')
            ->variant('outline')
            ->size('small')
            ->action('reset_simulation');

        $rightActions = UI::container('cnt_sim_footer_right')
            ->plain()
            ->layout(LayoutType::HORIZONTAL)
            ->alignItems(AlignItems::CENTER)
            ->gap(Spacing::px(8))
            ->padding(Spacing::px(0))
            ->marginBottom(Spacing::px(0));

        $this->btn_apply = UI::button('btn_apply')
            ->label($this->tr('actions.apply', 'Apply'))
            ->icon('check')
            ->style('secondary')
            ->size('small')
            ->action('apply_simulation');

        $this->btn_apply_close = UI::button('btn_apply_close')
            ->label($this->tr('actions.apply_close', 'Apply & Close'))
            ->icon('check-circle')
            ->style('primary')
            ->size('small')
            ->action('apply_and_close');

        $rightActions->add($this->btn_apply);
        $rightActions->add($this->btn_apply_close);

        $footer->add($this->btn_reset_real);
        $footer->add($rightActions);
        $container->add($footer);
    }

    protected function postLoadUI(): void
    {
        $this->hydrateFromCurrentContext();
        $this->syncControlsFromState();
        $this->refreshInspector();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onCloseModal(array $params = []): void
    {
        $this->closeModal();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onApplyPreset(array $params = []): void
    {
        $preset = strtolower(trim($this->stringParam($params, 'preset', '')));
        $profiles = $this->presetDefinitions();
        if (! isset($profiles[$preset])) {
            return;
        }

        $profile = $profiles[$preset];
        $this->state_active_preset = $preset;
        $this->state_platform = $profile['platform'];
        $this->state_width_class = $profile['width_class'];
        $this->state_height_class = $profile['height_class'];
        $this->state_orientation = $profile['orientation'];
        $this->state_input_mode = $profile['input_mode'];
        $this->state_hardware = $profile['hardware'];

        $this->syncControlsFromState();
        $this->emitSimulationOverride(closeAfter: false);
    }

    /** @param array<string, mixed> $params */
    public function onChangePlatform(array $params = []): void
    {
        $this->applyFieldChange('platform', $this->stringParam($params, 'value', ''));
    }

    /** @param array<string, mixed> $params */
    public function onChangeWidthClass(array $params = []): void
    {
        $this->applyFieldChange('width_class', $this->stringParam($params, 'value', ''));
    }

    /** @param array<string, mixed> $params */
    public function onChangeHeightClass(array $params = []): void
    {
        $this->applyFieldChange('height_class', $this->stringParam($params, 'value', ''));
    }

    /** @param array<string, mixed> $params */
    public function onChangeOrientation(array $params = []): void
    {
        $this->applyFieldChange('orientation', $this->stringParam($params, 'value', ''));
    }

    /** @param array<string, mixed> $params */
    public function onChangeInputMode(array $params = []): void
    {
        $this->applyFieldChange('input_mode', $this->stringParam($params, 'value', ''));
    }

    /** @param array<string, mixed> $params */
    public function onChangeTimezone(array $params = []): void
    {
        $this->applyFieldChange('timezone', $this->stringParam($params, 'value', ''));
    }

    /** @param array<string, mixed> $params */
    public function onChangeTheme(array $params = []): void
    {
        $this->applyFieldChange('theme', $this->stringParam($params, 'value', ''));
    }

    /** @param array<string, mixed> $params */
    public function onChangeLanguage(array $params = []): void
    {
        $this->applyFieldChange('language', $this->stringParam($params, 'value', ''));
    }

    /** @param array<string, mixed> $params */
    public function onChangeDir(array $params = []): void
    {
        $this->applyFieldChange('dir', $this->stringParam($params, 'value', ''));
    }

    /** @param array<string, mixed> $params */
    public function onToggleReducedMotion(array $params = []): void
    {
        $this->state_reduced_motion = $this->boolParam($params, 'checked');
        $this->syncControlsFromState();
        $this->refreshInspector();
    }

    /** @param array<string, mixed> $params */
    public function onToggleHighContrast(array $params = []): void
    {
        $this->state_high_contrast = $this->boolParam($params, 'checked');
        $this->syncControlsFromState();
        $this->refreshInspector();
    }

    /** @param array<string, mixed> $params */
    public function onToggleHwCamera(array $params = []): void
    {
        $this->applyHardwareToggle('camera', $this->boolParam($params, 'checked'));
    }

    /** @param array<string, mixed> $params */
    public function onToggleHwMicrophone(array $params = []): void
    {
        $this->applyHardwareToggle('microphone', $this->boolParam($params, 'checked'));
    }

    /** @param array<string, mixed> $params */
    public function onToggleHwCodeScanner(array $params = []): void
    {
        $this->applyHardwareToggle('code_scanner', $this->boolParam($params, 'checked'));
    }

    /** @param array<string, mixed> $params */
    public function onToggleHwGeolocation(array $params = []): void
    {
        $this->applyHardwareToggle('geolocation', $this->boolParam($params, 'checked'));
    }

    /** @param array<string, mixed> $params */
    public function onToggleHwMotion(array $params = []): void
    {
        $this->applyHardwareToggle('motion', $this->boolParam($params, 'checked'));
    }

    /** @param array<string, mixed> $params */
    public function onToggleHwPasskeys(array $params = []): void
    {
        $this->applyHardwareToggle('passkeys', $this->boolParam($params, 'checked'));
    }

    /** @param array<string, mixed> $params */
    public function onToggleHwNfc(array $params = []): void
    {
        $this->applyHardwareToggle('nfc', $this->boolParam($params, 'checked'));
    }

    /** @param array<string, mixed> $params */
    public function onToggleHwPushNotifications(array $params = []): void
    {
        $this->applyHardwareToggle('push_notifications', $this->boolParam($params, 'checked'));
    }

    /** @param array<string, mixed> $params */
    public function onToggleHwHaptics(array $params = []): void
    {
        $this->applyHardwareToggle('haptics', $this->boolParam($params, 'checked'));
    }

    /** @param array<string, mixed> $params */
    public function onToggleHwShare(array $params = []): void
    {
        $this->applyHardwareToggle('share', $this->boolParam($params, 'checked'));
    }

    private function applyFieldChange(string $field, string $rawValue): void
    {
        $value = trim($rawValue);

        match ($field) {
            'platform' => $this->state_platform = $value !== '' ? strtolower($value) : 'web',
            'width_class' => $this->state_width_class = (ViewportSizeClass::tryFrom(strtolower($value)) ?? ViewportSizeClass::EXPANDED)->value,
            'height_class' => $this->state_height_class = (ViewportSizeClass::tryFrom(strtolower($value)) ?? ViewportSizeClass::MEDIUM)->value,
            'orientation' => $this->state_orientation = (Orientation::tryFrom(strtolower($value)) ?? Orientation::LANDSCAPE)->value,
            'input_mode' => $this->state_input_mode = (InputMode::tryFrom(strtolower($value)) ?? InputMode::POINTER)->value,
            'timezone' => $this->state_timezone = $value,
            'theme' => $this->state_theme = in_array(strtolower($value), ['dark', 'light', 'system'], true) ? strtolower($value) : 'dark',
            'language' => $this->state_language = $value !== '' ? $value : app()->getLocale(),
            'dir' => $this->state_dir = strtolower($value) === 'rtl' ? 'rtl' : 'ltr',
            default => null,
        };

        $this->state_active_preset = 'custom';
        $this->syncControlsFromState();
        $this->refreshInspector();
    }

    private function applyHardwareToggle(string $key, bool $checked): void
    {
        if (! in_array($key, self::HARDWARE_KEYS, true)) {
            return;
        }

        $this->state_hardware[$key] = $checked;
        $this->state_active_preset = 'custom';
        $this->syncControlsFromState();
        $this->refreshInspector();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onApplySimulation(array $params = []): void
    {
        $this->emitSimulationOverride(closeAfter: false);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onApplyAndClose(array $params = []): void
    {
        $this->emitSimulationOverride(closeAfter: true);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onResetSimulation(array $params = []): void
    {
        $this->state_active_preset = 'real';
        $this->state_dir = 'ltr';

        $this->uiChanges()->add([
            'debug_client_context' => [
                'mode' => 'clear',
                'notify_backend' => true,
            ],
        ]);

        $this->hydrateFromCurrentContext(resetToDefault: true);
        $this->syncControlsFromState();
        $this->refreshInspector(overridePreview: null);
        $this->toast($this->tr('messages.reset', 'Restored real device ClientContext.'), 'info');
    }

    private function emitSimulationOverride(bool $closeAfter): void
    {
        $override = $this->buildOverridePayload();

        $this->uiChanges()->add([
            'debug_client_context' => [
                'mode' => 'set',
                'override' => $override,
                'notify_backend' => true,
            ],
        ]);

        $storage = self::getCurrentIncomingStorage();
        $currentTheme = $this->resolveCurrentThemePreference($storage);
        if ($this->state_theme !== '' && $this->state_theme !== $currentTheme) {
            $this->changeTheme($this->state_theme);
        }

        if ($this->state_language !== '' && $this->state_language !== app()->getLocale()) {
            $this->changeLanguage($this->state_language);
        }

        $this->refreshInspector(overridePreview: $override);
        $this->toast(
            $this->tr('messages.applied', 'Simulation applied: :summary', [
                'summary' => sprintf(
                    '%s · %s×%s · %s · %s',
                    $this->state_platform,
                    $this->state_width_class,
                    $this->state_height_class,
                    $this->state_orientation,
                    $this->state_input_mode
                ),
            ]),
            'success'
        );

        if ($closeAfter) {
            $this->closeModal();
        }
    }

    private function hydrateFromCurrentContext(bool $resetToDefault = false): void
    {
        $ctx = $resetToDefault ? ClientContext::default() : $this->clientContext();
        $storage = self::getCurrentIncomingStorage();

        $this->state_platform = $ctx->platform;
        $this->state_width_class = $ctx->widthClass->value;
        $this->state_height_class = $ctx->heightClass->value;
        $this->state_orientation = $ctx->orientation->value;
        $this->state_input_mode = $ctx->inputMode->value;
        $this->state_timezone = $ctx->timezone ?? '';
        $this->state_theme = $this->resolveCurrentThemePreference($storage);
        $this->state_language = app()->getLocale();
        $this->state_reduced_motion = $ctx->prefersReducedMotion();
        $this->state_high_contrast = $ctx->prefersHighContrast();

        $hardware = [];
        foreach (self::HARDWARE_KEYS as $key) {
            $hardware[$key] = $ctx->hasHardware($key);
        }
        $this->state_hardware = $hardware;
    }

    private function syncControlsFromState(): void
    {
        $this->sel_platform->value($this->state_platform);
        $this->sel_width_class->value($this->state_width_class);
        $this->sel_height_class->value($this->state_height_class);
        $this->sel_orientation->value($this->state_orientation);
        $this->sel_input_mode->value($this->state_input_mode);
        $this->sel_timezone
            ->options($this->timezoneOptions($this->state_timezone))
            ->value($this->state_timezone);
        $this->sel_theme->value($this->state_theme);
        $this->sel_language
            ->options($this->languageOptions())
            ->value($this->state_language);
        $this->sel_dir->value($this->state_dir);
        $this->chk_reduced_motion->checked($this->state_reduced_motion);
        $this->chk_high_contrast->checked($this->state_high_contrast);

        foreach ($this->hardwareCheckboxes() as $key => $checkbox) {
            $checkbox->checked((bool) ($this->state_hardware[$key] ?? false));
        }

        $this->lbl_status_meta->text(sprintf(
            '%s · %s×%s · %s · %s · %s',
            $this->state_platform,
            $this->state_width_class,
            $this->state_height_class,
            $this->state_orientation,
            $this->state_input_mode,
            strtoupper($this->state_dir)
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildOverridePayload(): array
    {
        $hardware = [];
        foreach (self::HARDWARE_KEYS as $key) {
            $hardware[$key] = (bool) ($this->state_hardware[$key] ?? false);
        }

        $payload = [
            'preset' => $this->state_active_preset,
            'platform' => $this->state_platform,
            'width_class' => $this->state_width_class,
            'height_class' => $this->state_height_class,
            'orientation' => $this->state_orientation,
            'input_mode' => $this->state_input_mode,
            'dir' => $this->state_dir,
            'capabilities' => [
                'color_scheme' => $this->state_theme === 'light' ? 'light' : 'dark',
                'reduced_motion' => $this->state_reduced_motion,
                'high_contrast' => $this->state_high_contrast,
                'hover' => $this->state_input_mode === InputMode::POINTER->value,
                'dynamic_orientation' => $this->state_input_mode === InputMode::TOUCH->value,
                'hardware' => $hardware,
            ],
        ];

        if ($this->state_timezone !== '') {
            $payload['timezone'] = $this->state_timezone;
        }

        if ($this->state_language !== '') {
            $payload['locale'] = $this->state_language;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>|null  $overridePreview
     */
    private function refreshInspector(?array $overridePreview = null): void
    {
        $effectiveContext = $overridePreview !== null
            ? ClientContext::fromArray($overridePreview)->toArray()
            : $this->clientContext()->toArray();

        $storageSummary = $this->buildRedactedStorageSummary(self::getCurrentIncomingStorage());

        $contextJson = json_encode($effectiveContext, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $storageJson = json_encode($storageSummary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $ctxHeading = htmlspecialchars($this->tr('inspector.context_title', 'Effective X-USIM-Client-Context'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $storeHeading = htmlspecialchars($this->tr('inspector.storage_title', 'Incoming Storage (local_* vs store_*, redacted)'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $escapedContext = htmlspecialchars(is_string($contextJson) ? $contextJson : '{}', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $escapedStorage = htmlspecialchars(is_string($storageJson) ? $storageJson : '{}', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $html = '<div class="usim-sim-inspector-grid">'
            .'<div class="usim-sim-inspector-pane">'
            .'<div class="usim-sim-inspector-title">'.$ctxHeading.'</div>'
            .'<pre class="usim-sim-inspector-pre">'.$escapedContext.'</pre>'
            .'</div>'
            .'<div class="usim-sim-inspector-pane">'
            .'<div class="usim-sim-inspector-title">'.$storeHeading.'</div>'
            .'<pre class="usim-sim-inspector-pre">'.$escapedStorage.'</pre>'
            .'</div>'
            .'</div>';

        $this->lbl_inspector->html($html);
    }

    /**
     * Split and redact sensitive keys (`store_token`, `*_crypt`) before showing in the inspector.
     *
     * @param  array<string, mixed>  $storage
     * @return array{local: array<string, mixed>, session: array<string, mixed>}
     */
    private function buildRedactedStorageSummary(array $storage): array
    {
        $local = [];
        $session = [];

        foreach ($storage as $key => $value) {
            if (! is_string($key)) {
                continue;
            }

            $isSensitive = $key === 'store_token'
                || $key === 'local_token'
                || str_ends_with($key, '_crypt')
                || str_contains(strtolower($key), 'secret')
                || str_contains(strtolower($key), 'password');

            $displayValue = $isSensitive ? '•••redacted•••' : $value;

            if (str_starts_with($key, 'local_')) {
                $local[$key] = $displayValue;
            } else {
                $session[$key] = $displayValue;
            }
        }

        ksort($local);
        ksort($session);

        return [
            'local' => $local,
            'session' => $session,
        ];
    }

    /**
     * @param  array<string, mixed>  $storage
     */
    private function resolveCurrentThemePreference(array $storage): string
    {
        $raw = $storage['local_theme'] ?? $storage['store_theme'] ?? 'dark';
        if (! is_scalar($raw)) {
            return 'dark';
        }
        $normalized = strtolower(trim((string) $raw));

        return in_array($normalized, ['dark', 'light', 'system'], true) ? $normalized : 'dark';
    }

    private function makeHardwareCheckbox(string $name, string $hwKey, string $fallbackLabel): Checkbox
    {
        return UI::checkbox($name)
            ->label($this->tr('hardware.'.$hwKey, $fallbackLabel))
            ->checked(false)
            ->size('small')
            ->customClass('usim-sim-hw-check')
            ->onChange('toggle_hw_'.$hwKey);
    }

    /**
     * @return array<string, Checkbox>
     */
    private function hardwareCheckboxes(): array
    {
        return [
            'camera' => $this->chk_hw_camera,
            'microphone' => $this->chk_hw_microphone,
            'code_scanner' => $this->chk_hw_code_scanner,
            'geolocation' => $this->chk_hw_geolocation,
            'motion' => $this->chk_hw_motion,
            'passkeys' => $this->chk_hw_passkeys,
            'nfc' => $this->chk_hw_nfc,
            'push_notifications' => $this->chk_hw_push_notifications,
            'haptics' => $this->chk_hw_haptics,
            'share' => $this->chk_hw_share,
        ];
    }

    /**
     * @return array<string, array{
     *     platform: string,
     *     width_class: string,
     *     height_class: string,
     *     orientation: string,
     *     input_mode: string,
     *     hardware: array<string, bool>
     * }>
     */
    private function presetDefinitions(): array
    {
        $mobileHw = [
            'camera' => true,
            'microphone' => true,
            'code_scanner' => true,
            'geolocation' => true,
            'motion' => true,
            'passkeys' => true,
            'nfc' => true,
            'push_notifications' => true,
            'haptics' => true,
            'share' => true,
        ];

        $desktopHw = [
            'camera' => true,
            'microphone' => true,
            'code_scanner' => false,
            'geolocation' => true,
            'motion' => false,
            'passkeys' => true,
            'nfc' => false,
            'push_notifications' => true,
            'haptics' => false,
            'share' => false,
        ];

        $kioskHw = [
            'camera' => false,
            'microphone' => false,
            'code_scanner' => true,
            'geolocation' => false,
            'motion' => false,
            'passkeys' => false,
            'nfc' => true,
            'push_notifications' => false,
            'haptics' => false,
            'share' => false,
        ];

        return [
            'phone_portrait' => [
                'platform' => 'android',
                'width_class' => ViewportSizeClass::COMPACT->value,
                'height_class' => ViewportSizeClass::MEDIUM->value,
                'orientation' => Orientation::PORTRAIT->value,
                'input_mode' => InputMode::TOUCH->value,
                'hardware' => $mobileHw,
            ],
            'phone_landscape' => [
                'platform' => 'android',
                'width_class' => ViewportSizeClass::COMPACT->value,
                'height_class' => ViewportSizeClass::COMPACT->value,
                'orientation' => Orientation::LANDSCAPE->value,
                'input_mode' => InputMode::TOUCH->value,
                'hardware' => $mobileHw,
            ],
            'tablet' => [
                'platform' => 'ios',
                'width_class' => ViewportSizeClass::MEDIUM->value,
                'height_class' => ViewportSizeClass::EXPANDED->value,
                'orientation' => Orientation::PORTRAIT->value,
                'input_mode' => InputMode::TOUCH->value,
                'hardware' => $mobileHw,
            ],
            'desktop' => [
                'platform' => 'web',
                'width_class' => ViewportSizeClass::EXPANDED->value,
                'height_class' => ViewportSizeClass::EXPANDED->value,
                'orientation' => Orientation::LANDSCAPE->value,
                'input_mode' => InputMode::POINTER->value,
                'hardware' => $desktopHw,
            ],
            'kiosk' => [
                'platform' => 'kiosk',
                'width_class' => ViewportSizeClass::EXPANDED->value,
                'height_class' => ViewportSizeClass::EXPANDED->value,
                'orientation' => Orientation::LANDSCAPE->value,
                'input_mode' => InputMode::GAMEPAD->value,
                'hardware' => $kioskHw,
            ],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function platformOptions(): array
    {
        return [
            ['value' => 'web', 'label' => 'Web'],
            ['value' => 'android', 'label' => 'Android'],
            ['value' => 'ios', 'label' => 'iOS'],
            ['value' => 'desktop', 'label' => 'Desktop'],
            ['value' => 'flutter', 'label' => 'Flutter'],
            ['value' => 'kiosk', 'label' => 'Kiosk / TV'],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function viewportWidthOptions(): array
    {
        return [
            ['value' => 'compact', 'label' => 'Compact (<600)'],
            ['value' => 'medium', 'label' => 'Medium (600-840)'],
            ['value' => 'expanded', 'label' => 'Expanded (>840)'],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function viewportHeightOptions(): array
    {
        return [
            ['value' => 'compact', 'label' => 'Compact (<480)'],
            ['value' => 'medium', 'label' => 'Medium (480-900)'],
            ['value' => 'expanded', 'label' => 'Expanded (>900)'],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function orientationOptions(): array
    {
        return [
            ['value' => 'portrait', 'label' => $this->tr('orientation.portrait', 'Portrait')],
            ['value' => 'landscape', 'label' => $this->tr('orientation.landscape', 'Landscape')],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function inputModeOptions(): array
    {
        return [
            ['value' => 'pointer', 'label' => 'Pointer'],
            ['value' => 'touch', 'label' => 'Touch'],
            ['value' => 'gamepad', 'label' => 'Gamepad'],
            ['value' => 'xr_controller', 'label' => 'XR Controller'],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function themeOptions(): array
    {
        return [
            ['value' => 'dark', 'label' => $this->tr('theme.dark', 'Dark')],
            ['value' => 'light', 'label' => $this->tr('theme.light', 'Light')],
            ['value' => 'system', 'label' => $this->tr('theme.system', 'System')],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function timezoneOptions(string $current): array
    {
        $zones = [
            '' => $this->tr('timezone.browser', 'Browser default'),
            'UTC' => 'UTC',
            'America/Argentina/San_Juan' => 'America/Argentina/San_Juan',
            'America/Argentina/Buenos_Aires' => 'America/Argentina/Buenos_Aires',
            'America/New_York' => 'America/New_York',
            'Europe/Madrid' => 'Europe/Madrid',
            'Asia/Tokyo' => 'Asia/Tokyo',
        ];

        if ($current !== '' && ! isset($zones[$current])) {
            $zones[$current] = $current;
        }

        $options = [];
        foreach ($zones as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }

        return $options;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function languageOptions(): array
    {
        $options = [];

        try {
            if (app()->bound(LanguageRepositoryInterface::class)) {
                /** @var LanguageRepositoryInterface $repo */
                $repo = app(LanguageRepositoryInterface::class);
                foreach ($repo->all(activeOnly: true) as $lang) {
                    $options[] = [
                        'value' => $lang->code,
                        'label' => $lang->displayLabel().' ('.$lang->code.')',
                    ];
                }
            }
        } catch (\Throwable) {
            // Fall back to default locales if repository is unavailable
        }

        if ($options === []) {
            $options = [
                ['value' => 'es', 'label' => 'Español (es)'],
                ['value' => 'en', 'label' => 'English (en)'],
            ];
        }

        $current = app()->getLocale();
        $hasCurrent = false;
        foreach ($options as $opt) {
            if ($opt['value'] === $current) {
                $hasCurrent = true;
                break;
            }
        }
        if (! $hasCurrent && $current !== '') {
            $options[] = ['value' => $current, 'label' => strtoupper($current)];
        }

        return $options;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function stringParam(array $params, string $key, string $default): string
    {
        $value = $params[$key] ?? null;

        return is_scalar($value) ? (string) $value : $default;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function boolParam(array $params, string $key): bool
    {
        $value = $params[$key] ?? ($params['value'] ?? false);
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value !== 0;
        }
        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
        }

        return false;
    }

    /**
     * Resolve translation from app/DB lang files, falling back to package `usim::` lang files and literal default.
     *
     * @param  array<string, string>  $replace
     */
    private function tr(string $subKey, string $fallback, array $replace = []): string
    {
        $appKey = 'screens.debug.client_simulator_dialog.'.$subKey;
        $translated = t($appKey, $replace);
        if ($translated !== '' && $translated !== $appKey) {
            return $translated;
        }

        $pkgKey = 'usim::screens/debug/client_simulator_dialog.'.$subKey;
        $pkgTranslated = __($pkgKey, $replace);
        if (is_string($pkgTranslated) && $pkgTranslated !== '' && $pkgTranslated !== $pkgKey) {
            return $pkgTranslated;
        }

        $result = $fallback;
        foreach ($replace as $name => $value) {
            $result = str_replace(':'.$name, $value, $result);
        }

        return $result;
    }
}
