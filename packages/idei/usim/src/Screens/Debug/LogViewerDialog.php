<?php

declare(strict_types=1);

namespace Idei\Usim\Screens\Debug;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Select;
use Idei\Usim\Components\Timer;
use Idei\Usim\Enums\AlignItems;
use Idei\Usim\Enums\JustifyContent;
use Idei\Usim\Enums\LayoutType;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Screen;
use Idei\Usim\Services\Debug\ApplicationLogService;
use Idei\Usim\UI;
use Idei\Usim\ValueObjects\Size;
use Idei\Usim\ValueObjects\Spacing;

/**
 * Vendor-first modal Screen for inspecting and clearing application log files.
 *
 * Access is strictly gated by the `debug` permission (or `root` role).
 * Visibility is set to PUBLIC so `usim:discover` does not register a redundant
 * screen-access permission; `authorize()` enforces `self::requirePermission('debug')`.
 */
class LogViewerDialog extends Screen
{
    public static Visibility $visibility = Visibility::PUBLIC;

    public static ?string $layout = null;

    public static bool $showInMenu = false;

    protected NewLabel $lbl_title;

    protected NewLabel $lbl_log_meta;

    protected Button $btn_close_modal;

    protected Select $sel_log_file;

    protected Select $sel_log_level;

    protected Select $sel_log_lines;

    protected Checkbox $chk_auto_refresh;

    protected Select $sel_refresh_interval;

    protected Button $btn_refresh;

    protected Button $btn_clear_log;

    protected Container $cnt_clear_confirm;

    protected NewLabel $lbl_clear_confirm;

    protected Button $btn_confirm_clear;

    protected Button $btn_cancel_clear;

    protected NewLabel $lbl_level_summary;

    protected Container $cnt_log_output;

    protected NewLabel $lbl_log_content;

    protected Timer $tmr_auto_refresh;

    public static function authorize(): bool
    {
        return self::requirePermission('debug');
    }

    protected function buildBaseUI(Container $container, ...$params): void
    {
        $container
            ->card()
            ->customClass('usim-log-viewer-modal')
            ->width(Size::from('min(1120px, 94vw)'))
            ->maxWidth(Size::px(1120))
            ->layout(LayoutType::VERTICAL)
            ->gap(Spacing::px(10))
            ->padding(Spacing::px(16));

        // Header
        $header = UI::container('cnt_log_header')
            ->plain()
            ->customClass('usim-log-viewer-header')
            ->layout(LayoutType::HORIZONTAL)
            ->justifyContent(JustifyContent::SPACE_BETWEEN)
            ->alignItems(AlignItems::CENTER)
            ->gap(Spacing::px(12))
            ->padding(Spacing::px(0))
            ->marginBottom(Spacing::px(0));

        $titleGroup = UI::container('cnt_log_title_group')
            ->plain()
            ->layout(LayoutType::VERTICAL)
            ->gap(Spacing::px(2))
            ->padding(Spacing::px(0))
            ->marginBottom(Spacing::px(0));

        $this->lbl_title = UI::newLabel('lbl_title')
            ->text($this->tr('title', 'Application Logs'))
            ->large()
            ->bold();

        $this->lbl_log_meta = UI::newLabel('lbl_log_meta')
            ->text('')
            ->small()
            ->muted();

        $titleGroup->add($this->lbl_title);
        $titleGroup->add($this->lbl_log_meta);

        $this->btn_close_modal = UI::button('btn_close_modal')
            ->label('✕')
            ->style('secondary')
            ->variant('ghost')
            ->size('small')
            ->tooltip($this->tr('close', 'Close'))
            ->action('close_modal');

        $header->add($titleGroup);
        $header->add($this->btn_close_modal);

        // Controls toolbar
        $toolbar = UI::container('cnt_log_toolbar')
            ->plain()
            ->customClass('usim-log-viewer-toolbar')
            ->layout(LayoutType::HORIZONTAL)
            ->justifyContent(JustifyContent::START)
            ->alignItems(AlignItems::END)
            ->gap(Spacing::px(8))
            ->padding(Spacing::px(0))
            ->marginBottom(Spacing::px(0));

        $this->sel_log_file = UI::select('sel_log_file')
            ->label($this->tr('labels.file', 'Log file'))
            ->clearable(false)
            ->options([])
            ->value('')
            ->size('small')
            ->customClass('usim-log-ctrl-file')
            ->onChange('change_file');

        $this->sel_log_level = UI::select('sel_log_level')
            ->label($this->tr('labels.level', 'Level'))
            ->clearable(false)
            ->options($this->levelOptions())
            ->value('all')
            ->size('small')
            ->customClass('usim-log-ctrl-level')
            ->onChange('change_level');

        $this->sel_log_lines = UI::select('sel_log_lines')
            ->label($this->tr('labels.lines', 'Last lines'))
            ->clearable(false)
            ->options($this->lineLimitOptions())
            ->value('200')
            ->size('small')
            ->customClass('usim-log-ctrl-lines')
            ->onChange('change_lines');

        $this->chk_auto_refresh = UI::checkbox('chk_auto_refresh')
            ->label($this->tr('labels.auto_refresh', 'Auto'))
            ->asSwitch('left')
            ->checked(false)
            ->size('small')
            ->customClass('usim-log-ctrl-auto')
            ->onChange('toggle_auto_refresh');

        $this->sel_refresh_interval = UI::select('sel_refresh_interval')
            ->label($this->tr('labels.interval', 'Every'))
            ->clearable(false)
            ->options($this->refreshIntervalOptions())
            ->value('5')
            ->size('small')
            ->customClass('usim-log-ctrl-interval')
            ->onChange('change_interval');

        $this->btn_refresh = UI::button('btn_refresh')
            ->label($this->tr('actions.refresh', 'Refresh'))
            ->icon('refresh')
            ->style('secondary')
            ->size('small')
            ->customClass('usim-log-ctrl-btn')
            ->action('refresh_logs');

        $this->btn_clear_log = UI::button('btn_clear_log')
            ->label($this->tr('actions.clear', 'Clear log'))
            ->icon('trash')
            ->style('danger')
            ->size('small')
            ->customClass('usim-log-ctrl-btn')
            ->action('request_clear_log');

        $toolbar->add($this->sel_log_file);
        $toolbar->add($this->sel_log_level);
        $toolbar->add($this->sel_log_lines);
        $toolbar->add($this->chk_auto_refresh);
        $toolbar->add($this->sel_refresh_interval);
        $toolbar->add($this->btn_refresh);
        $toolbar->add($this->btn_clear_log);

        // Inline clear confirmation banner (never stacks a second modal over LogViewerDialog)
        $this->cnt_clear_confirm = UI::container('cnt_clear_confirm')
            ->plain()
            ->customClass('usim-log-viewer-confirm-bar')
            ->layout(LayoutType::HORIZONTAL)
            ->justifyContent(JustifyContent::SPACE_BETWEEN)
            ->alignItems(AlignItems::CENTER)
            ->gap(Spacing::px(12))
            ->padding(Spacing::px(10))
            ->marginBottom(Spacing::px(0))
            ->visible(false);

        $this->lbl_clear_confirm = UI::newLabel('lbl_clear_confirm')
            ->text('')
            ->small()
            ->warning();

        $confirmActions = UI::container('cnt_clear_confirm_actions')
            ->plain()
            ->layout(LayoutType::HORIZONTAL)
            ->alignItems(AlignItems::CENTER)
            ->gap(Spacing::px(8))
            ->padding(Spacing::px(0))
            ->marginBottom(Spacing::px(0));

        $this->btn_cancel_clear = UI::button('btn_cancel_clear')
            ->label($this->tr('actions.cancel_clear', 'Cancel'))
            ->style('secondary')
            ->size('small')
            ->action('cancel_clear_log');

        $this->btn_confirm_clear = UI::button('btn_confirm_clear')
            ->label($this->tr('actions.confirm_clear', 'Yes, clear log'))
            ->style('danger')
            ->size('small')
            ->action('confirm_clear_log');

        $confirmActions->add($this->btn_cancel_clear);
        $confirmActions->add($this->btn_confirm_clear);

        $this->cnt_clear_confirm->add($this->lbl_clear_confirm);
        $this->cnt_clear_confirm->add($confirmActions);

        // Level summary legend + counts
        $this->lbl_level_summary = UI::newLabel('lbl_level_summary')
            ->html('');

        // Scrollable colored console viewport
        $this->cnt_log_output = UI::container('cnt_log_output')
            ->plain()
            ->customClass('usim-log-viewer-viewport')
            ->padding(Spacing::px(0))
            ->marginBottom(Spacing::px(0));

        $this->lbl_log_content = UI::newLabel('lbl_log_content')
            ->html('');

        $this->cnt_log_output->add($this->lbl_log_content);

        // Auto-refresh polling timer
        $this->tmr_auto_refresh = UI::timer('tmr_auto_refresh')
            ->action('auto_refresh_tick')
            ->every(5000)
            ->enabled(false)
            ->pauseWhenHidden(true);

        $container->add($header);
        $container->add($toolbar);
        $container->add($this->cnt_clear_confirm);
        $container->add($this->lbl_level_summary);
        $container->add($this->cnt_log_output);
        $container->add($this->tmr_auto_refresh);

        $this->hydrateLogViewer();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onChangeFile(array $params = []): void
    {
        $selectedFile = $this->extractStringParam($params, 'value', '');
        $this->cnt_clear_confirm->visible(false);
        $this->sel_log_file->value($selectedFile);
        $this->hydrateLogViewer($selectedFile);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onChangeLevel(array $params = []): void
    {
        $level = strtolower($this->extractStringParam($params, 'value', 'all'));
        if (! in_array($level, ApplicationLogService::ALLOWED_LEVELS, true)) {
            $level = 'all';
        }

        $this->sel_log_level->value($level);
        $this->hydrateLogViewer();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onChangeLines(array $params = []): void
    {
        $rawLines = $this->extractStringParam($params, 'value', '200');
        $lines = ctype_digit($rawLines) ? (int) $rawLines : 200;
        if (! in_array($lines, ApplicationLogService::ALLOWED_LINE_LIMITS, true)) {
            $lines = 200;
        }

        $this->sel_log_lines->value((string) $lines);
        $this->hydrateLogViewer();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onToggleAutoRefresh(array $params = []): void
    {
        $enabled = (bool) ($params['checked'] ?? false);
        $intervalSeconds = $this->currentRefreshSeconds();

        $this->chk_auto_refresh->checked($enabled);
        $this->tmr_auto_refresh
            ->every($intervalSeconds * 1000)
            ->enabled($enabled);

        if ($enabled) {
            $this->hydrateLogViewer();
        }
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onChangeInterval(array $params = []): void
    {
        $rawInterval = $this->extractStringParam($params, 'value', '5');
        $seconds = ctype_digit($rawInterval) ? (int) $rawInterval : 5;
        if (! in_array($seconds, ApplicationLogService::ALLOWED_REFRESH_INTERVALS, true)) {
            $seconds = 5;
        }

        $this->sel_refresh_interval->value((string) $seconds);
        $this->tmr_auto_refresh
            ->every($seconds * 1000)
            ->enabled($this->chk_auto_refresh->isChecked());
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onRefreshLogs(array $params = []): void
    {
        $this->hydrateLogViewer();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onAutoRefreshTick(array $params = []): void
    {
        if (! $this->chk_auto_refresh->isChecked()) {
            return;
        }

        $this->hydrateLogViewer();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onRequestClearLog(array $params = []): void
    {
        $selectedFile = $this->currentSelectedFile();
        if ($selectedFile === '' || $this->logService()->resolveSafeLogPath($selectedFile) === null) {
            $this->toast($this->tr('messages.select_file', 'Select a log file first.'), 'warning');

            return;
        }

        $this->lbl_clear_confirm->text(
            $this->tr(
                'confirm.clear_message',
                'This will truncate the contents of ":file" without deleting the file. Continue?',
                ['file' => $selectedFile],
            )
        );
        $this->cnt_clear_confirm->visible(true);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onCancelClearLog(array $params = []): void
    {
        $this->cnt_clear_confirm->visible(false);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onConfirmClearLog(array $params = []): void
    {
        $this->cnt_clear_confirm->visible(false);

        $selectedFile = $this->currentSelectedFile();
        if ($selectedFile === '') {
            $this->toast($this->tr('messages.select_file', 'Select a log file first.'), 'warning');

            return;
        }

        $cleared = $this->logService()->clearLog($selectedFile);
        if ($cleared) {
            $this->toast(
                $this->tr('messages.cleared', 'Log file ":file" cleared successfully.', ['file' => $selectedFile]),
                'success',
            );
        } else {
            $this->toast(
                $this->tr('messages.clear_failed', 'Could not clear log file ":file".', ['file' => $selectedFile]),
                'error',
            );
        }

        $this->hydrateLogViewer($selectedFile);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onCloseModal(array $params = []): void
    {
        $this->tmr_auto_refresh->stop();
        $this->closeModal();
    }

    private function hydrateLogViewer(?string $preferredFile = null): void
    {
        $service = $this->logService();
        $files = $service->listLogFiles();

        if ($files === []) {
            $this->sel_log_file->options([])->value('');
            $this->btn_clear_log->enabled(false);
            $this->cnt_clear_confirm->visible(false);
            $this->lbl_log_meta->text($this->tr('messages.meta_empty', 'No log file selected'));
            $this->lbl_level_summary->html($service->renderLevelSummaryHtml([], $this->summaryLevelLabels()));
            $this->lbl_log_content->html(
                $service->renderColoredHtml(
                    ['lines' => []],
                    $this->tr('messages.no_files', 'No .log files found in storage/logs.'),
                )
            );

            return;
        }

        $options = [];
        $fileNames = [];
        foreach ($files as $file) {
            $fileNames[] = $file['name'];
            $options[] = [
                'value' => $file['name'],
                'label' => $file['label'],
            ];
        }

        $candidate = $preferredFile ?? $this->currentSelectedFile();
        $activeFile = in_array($candidate, $fileNames, true) ? $candidate : $fileNames[0];

        $this->sel_log_file->options($options)->value($activeFile);
        $this->btn_clear_log->enabled(true);

        $level = $this->currentSelectedLevel();
        $maxLines = $this->currentLineLimit();
        $logData = $service->readLog($activeFile, $maxLines, $level);

        $metaKey = $logData['truncated_by_size'] ? 'messages.meta_truncated' : 'messages.meta';
        $metaFallback = $logData['truncated_by_size']
            ? ':file · :size (last 2 MB) · :shown/:matched lines · updated :time'
            : ':file · :size · :shown/:matched lines · updated :time';

        $this->lbl_log_meta->text($this->tr($metaKey, $metaFallback, [
            'file' => $activeFile,
            'size' => $logData['size_formatted'],
            'shown' => (string) count($logData['lines']),
            'matched' => (string) $logData['matched_lines'],
            'time' => date('H:i:s'),
        ]));

        $this->lbl_level_summary->html(
            $service->renderLevelSummaryHtml($logData['counts'], $this->summaryLevelLabels())
        );

        $this->lbl_log_content->html(
            $service->renderColoredHtml(
                $logData,
                $this->tr('messages.empty', 'This log file has no entries matching the current filter.'),
            )
        );
    }

    private function logService(): ApplicationLogService
    {
        /** @var ApplicationLogService $service */
        $service = app(ApplicationLogService::class);

        return $service;
    }

    private function currentSelectedFile(): string
    {
        $raw = $this->sel_log_file->get('value');

        return is_string($raw) ? $raw : '';
    }

    private function currentSelectedLevel(): string
    {
        $raw = $this->sel_log_level->get('value');
        $level = is_string($raw) ? strtolower($raw) : 'all';

        return in_array($level, ApplicationLogService::ALLOWED_LEVELS, true) ? $level : 'all';
    }

    private function currentLineLimit(): int
    {
        $raw = $this->sel_log_lines->get('value');
        $limit = is_numeric($raw) ? (int) $raw : 200;

        return in_array($limit, ApplicationLogService::ALLOWED_LINE_LIMITS, true) ? $limit : 200;
    }

    private function currentRefreshSeconds(): int
    {
        $raw = $this->sel_refresh_interval->get('value');
        $seconds = is_numeric($raw) ? (int) $raw : 5;

        return in_array($seconds, ApplicationLogService::ALLOWED_REFRESH_INTERVALS, true) ? $seconds : 5;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function extractStringParam(array $params, string $key, string $default): string
    {
        $value = $params[$key] ?? null;

        return is_scalar($value) ? trim((string) $value) : $default;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function levelOptions(): array
    {
        return [
            ['value' => 'all', 'label' => $this->tr('levels.all', 'All levels')],
            ['value' => 'error', 'label' => $this->tr('levels.error', 'Error')],
            ['value' => 'warning', 'label' => $this->tr('levels.warning', 'Warning')],
            ['value' => 'notice', 'label' => $this->tr('levels.notice', 'Notice')],
            ['value' => 'info', 'label' => $this->tr('levels.info', 'Info')],
            ['value' => 'debug', 'label' => $this->tr('levels.debug', 'Debug')],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function lineLimitOptions(): array
    {
        $options = [];
        foreach (ApplicationLogService::ALLOWED_LINE_LIMITS as $limit) {
            $options[] = [
                'value' => (string) $limit,
                'label' => (string) $limit,
            ];
        }

        return $options;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function refreshIntervalOptions(): array
    {
        $options = [];
        foreach (ApplicationLogService::ALLOWED_REFRESH_INTERVALS as $seconds) {
            $options[] = [
                'value' => (string) $seconds,
                'label' => $this->tr("intervals.{$seconds}", "{$seconds}s"),
            ];
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private function summaryLevelLabels(): array
    {
        return [
            'error' => $this->tr('levels.error', 'Error'),
            'warning' => $this->tr('levels.warning', 'Warning'),
            'notice' => $this->tr('levels.notice', 'Notice'),
            'info' => $this->tr('levels.info', 'Info'),
            'debug' => $this->tr('levels.debug', 'Debug'),
        ];
    }

    /**
     * Resolve translation from app/DB lang files, falling back to package `usim::` lang files and literal default.
     *
     * @param  array<string, string>  $replace
     */
    private function tr(string $subKey, string $fallback, array $replace = []): string
    {
        $appKey = 'screens.debug.log_viewer_dialog.'.$subKey;
        $translated = t($appKey, $replace);
        if ($translated !== '' && $translated !== $appKey) {
            return $translated;
        }

        $pkgKey = 'usim::screens/debug/log_viewer_dialog.'.$subKey;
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
