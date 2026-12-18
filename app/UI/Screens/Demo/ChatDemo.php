<?php

declare(strict_types=1);

namespace App\UI\Screens\Demo;

use App\Models\User;
use Idei\Usim\Components\Button;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Timer;
use Idei\Usim\Enums\Style;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Events\UsimTopicChanged;
use Idei\Usim\Screen;
use Idei\Usim\Upload\UploadService;
use Idei\Usim\Support\UsimBroadcastClientConfig;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Real-Time Chat Demo Screen (Signal-then-Sync over Laravel Reverb + Echo).
 *
 * Renders user profile avatars with sent messages aligned right and received messages aligned left.
 * UI structure and passive topic subscription are defined in `chat-demo.layout.yaml`.
 */
class ChatDemo extends Screen
{
    public const TOPIC = 'demo.chat';

    public const CACHE_KEY = 'usim.demo.chat.messages';

    private const MAX_MESSAGES = 50;

    /**
     * @var list<string>
     */
    private const AVATAR_PALETTE = [
        '#2563eb',
        '#0891b2',
        '#059669',
        '#7c3aed',
        '#db2777',
        '#d97706',
        '#4f46e5',
        '#0d9488',
    ];

    public static Visibility $visibility = Visibility::AUTHENTICATED;

    public static ?string $layout = 'default';

    public static ?string $menuIcon = 'chat';

    /**
     * Allow any authenticated user while redirecting unauthenticated guests to the login screen.
     */
    public static function authorize(): bool
    {
        return self::requireAuth();
    }

    protected NewLabel $lbl_title;

    protected NewLabel $lbl_subtitle;

    protected NewLabel $lbl_status;

    protected NewLabel $lbl_chat_feed;

    protected Input $input_sender;

    protected Input $input_message;

    protected Button $btn_send;

    protected Button $btn_refresh;

    protected Button $btn_clear;

    protected Timer $tmr_auto_refresh;

    protected string $state_sender = '';

    /**
     * @return list<string>
     */
    protected function subscribedTopics(): array
    {
        return [self::TOPIC];
    }

    protected function updateUI(): void
    {
        if ($this->state_sender === '') {
            $this->state_sender = $this->resolveDefaultSender();
        }

        $this->input_sender->value($this->state_sender);
        $this->syncViewData(force: true, source: 'init');
    }

    protected function postLoadUI(): void
    {
        $this->syncViewData(force: false, source: 'lifecycle');
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onSenderChanged(array $params = []): void
    {
        $rawSender = $params['input_sender'] ?? $params['value'] ?? '';
        $sender = is_scalar($rawSender) ? trim((string) $rawSender) : '';

        $this->state_sender = $sender !== '' ? mb_substr($sender, 0, 40) : $this->resolveDefaultSender();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onSendMessage(array $params = []): void
    {
        $rawSender = $params['input_sender'] ?? null;
        if (is_scalar($rawSender) && trim((string) $rawSender) !== '') {
            $this->state_sender = mb_substr(trim((string) $rawSender), 0, 40);
        } elseif ($this->state_sender === '') {
            $this->state_sender = $this->resolveDefaultSender();
        }

        $rawMessage = $params['input_message'] ?? $params['value'] ?? '';
        $text = is_scalar($rawMessage) ? trim((string) $rawMessage) : '';

        if ($text === '') {
            $this->input_message->error($this->t('.validation.message_required'));

            return;
        }

        $text = mb_substr($text, 0, 500);
        $messageId = (string) Str::uuid();
        $user = Auth::user();
        $userId = Auth::id();

        $messages = $this->readMessages();
        $messages[] = [
            'id' => $messageId,
            'sender' => $this->state_sender,
            'user_id' => is_int($userId) || is_string($userId) ? (string) $userId : null,
            'avatar_url' => $this->resolveUserAvatarUrl($user),
            'text' => $text,
            'time' => now()->format('H:i:s'),
        ];

        if (count($messages) > self::MAX_MESSAGES) {
            $messages = array_slice($messages, -self::MAX_MESSAGES);
        }

        Cache::put(self::CACHE_KEY, $messages, now()->addHours(6));

        $this->input_message->error(null)->value('');
        $this->notifyTopicChanged(self::TOPIC, ['version' => $messageId]);
        $this->syncViewData(force: true, source: 'sent');
    }

    public function onClearChat(): void
    {
        Cache::forget(self::CACHE_KEY);

        $this->notifyTopicChanged(self::TOPIC, ['version' => 'cleared-'.now()->timestamp]);
        $this->syncViewData(force: true, source: 'cleared');
        $this->toast($this->t('.messages.cleared'), 'info');
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onRefresh(array $params = []): void
    {
        $source = is_string($params['source'] ?? null) ? $params['source'] : 'manual';

        $this->syncViewData(force: $source === 'manual', source: $source);
    }

    protected function syncViewData(bool $force = false, string $source = 'manual'): void
    {
        $messages = $this->readMessages();
        $userAvatars = $this->resolveUserAvatarMap($messages);
        $broadcastConfig = UsimBroadcastClientConfig::resolve();
        $isAuthenticated = Auth::check();
        $currentUserId = Auth::id();
        $currentUserIdStr = is_int($currentUserId) || is_string($currentUserId) ? (string) $currentUserId : null;

        $fingerprint = md5(json_encode([
            'messages' => $messages,
            'avatars' => $userAvatars,
            'sender' => $this->state_sender,
            'user_id' => $currentUserIdStr,
            'broadcast_enabled' => $broadcastConfig['enabled'] ?? false,
            'channel_type' => $broadcastConfig['channel_type'] ?? 'private',
            'auth' => $isAuthenticated,
        ]) ?: '');

        $changed = $this->hasDataChanged($fingerprint);
        if (! $force && ! $changed) {
            return;
        }

        $this->lbl_chat_feed->html($this->renderChatFeedHtml($messages, $userAvatars, $currentUserIdStr));

        $this->renderStatusBanner(
            broadcastEnabled: (bool) ($broadcastConfig['enabled'] ?? false),
            channelType: is_string($broadcastConfig['channel_type'] ?? null) ? $broadcastConfig['channel_type'] : 'private',
            isAuthenticated: $isAuthenticated,
            messageCount: count($messages),
            source: $source,
        );
    }

    /**
     * @param  list<array{id: string, sender: string, user_id: ?string, avatar_url: ?string, text: string, time: string}>  $messages
     * @param  array<string, string>  $userAvatars
     */
    private function renderChatFeedHtml(array $messages, array $userAvatars, ?string $currentUserId): string
    {
        $containerStyle = 'max-height:380px;min-height:220px;overflow-y:auto;padding:16px;'
            .'border:1px solid var(--ui-border, #dcdde1);border-radius:12px;'
            .'background:var(--ui-surface-muted, #f8f9fa);display:flex;flex-direction:column;gap:12px;';

        if ($messages === []) {
            $emptyText = e($this->t('.messages.empty'));

            return '<div id="usim-chat-feed-scroll" style="'.$containerStyle.'justify-content:center;align-items:center;">'
                .'<div style="color:var(--ui-text-muted, #6c757d);font-size:0.95rem;text-align:center;padding:24px;">'
                .$emptyText
                .'</div></div>';
        }

        $rows = [];
        foreach ($messages as $message) {
            $isOwn = ($currentUserId !== null && $message['user_id'] === $currentUserId)
                || ($currentUserId === null && $message['sender'] === $this->state_sender);

            $avatarUrl = null;
            if ($message['user_id'] !== null && isset($userAvatars[$message['user_id']])) {
                $avatarUrl = $userAvatars[$message['user_id']];
            } elseif ($message['avatar_url'] !== null && $message['avatar_url'] !== '') {
                $avatarUrl = $message['avatar_url'];
            }

            $avatarHtml = $this->renderAvatarHtml($message['sender'], $avatarUrl);
            $displayName = $isOwn
                ? $this->t('.messages.you', ['name' => $message['sender']])
                : $message['sender'];

            $escapedName = e($displayName);
            $escapedTime = e($message['time']);
            $escapedText = e($message['text']);

            if ($isOwn) {
                $bubbleHtml = '<div style="max-width:72%;padding:10px 14px;border-radius:16px 16px 4px 16px;'
                    .'background:var(--usim-color-primary, #3498db);color:#ffffff;'
                    .'box-shadow:0 1px 2px var(--ui-shadow-soft, rgba(0,0,0,0.1));">'
                    .'<div style="display:flex;justify-content:flex-end;align-items:baseline;gap:8px;margin-bottom:4px;">'
                    .'<span style="font-weight:600;font-size:0.78rem;opacity:0.95;">'.$escapedName.'</span>'
                    .'<span style="font-size:0.72rem;opacity:0.8;">'.$escapedTime.'</span>'
                    .'</div>'
                    .'<div style="white-space:pre-wrap;word-break:break-word;font-size:0.94rem;line-height:1.45;text-align:left;">'
                    .$escapedText
                    .'</div>'
                    .'</div>';

                $rows[] = '<div data-chat-align="right" style="display:flex;justify-content:flex-end;align-items:flex-end;gap:10px;">'
                    .$bubbleHtml
                    .$avatarHtml
                    .'</div>';
            } else {
                $bubbleHtml = '<div style="max-width:72%;padding:10px 14px;border-radius:16px 16px 16px 4px;'
                    .'background:var(--ui-surface, #ffffff);color:var(--ui-text-strong, #2c3e50);'
                    .'border:1px solid var(--ui-border, #dcdde1);'
                    .'box-shadow:0 1px 2px var(--ui-shadow-soft, rgba(0,0,0,0.1));">'
                    .'<div style="display:flex;justify-content:flex-start;align-items:baseline;gap:8px;margin-bottom:4px;">'
                    .'<span style="font-weight:600;font-size:0.78rem;color:var(--usim-color-primary, #3498db);">'.$escapedName.'</span>'
                    .'<span style="font-size:0.72rem;color:var(--ui-text-muted, #6c757d);">'.$escapedTime.'</span>'
                    .'</div>'
                    .'<div style="white-space:pre-wrap;word-break:break-word;font-size:0.94rem;line-height:1.45;text-align:left;">'
                    .$escapedText
                    .'</div>'
                    .'</div>';

                $rows[] = '<div data-chat-align="left" style="display:flex;justify-content:flex-start;align-items:flex-end;gap:10px;">'
                    .$avatarHtml
                    .$bubbleHtml
                    .'</div>';
            }
        }

        $autoScrollScript = '<script>(function(){var el=document.getElementById("usim-chat-feed-scroll");if(el){el.scrollTop=el.scrollHeight;}})();</script>';

        return '<div id="usim-chat-feed-scroll" style="'.$containerStyle.'">'
            .implode('', $rows)
            .'</div>'
            .$autoScrollScript;
    }

    private function renderAvatarHtml(string $sender, ?string $avatarUrl): string
    {
        $escapedAlt = e($sender);

        if ($avatarUrl !== null && $avatarUrl !== '') {
            $escapedUrl = e($avatarUrl);

            return '<img src="'.$escapedUrl.'" alt="'.$escapedAlt.'" title="'.$escapedAlt.'" '
                .'style="width:36px;height:36px;border-radius:9999px;object-fit:cover;flex-shrink:0;'
                .'border:2px solid var(--ui-border, #dcdde1);background:var(--ui-surface, #ffffff);" />';
        }

        $initials = e($this->extractInitials($sender));
        $bgColor = $this->resolveAvatarColor($sender);

        return '<div title="'.$escapedAlt.'" aria-label="'.$escapedAlt.'" '
            .'style="width:36px;height:36px;border-radius:9999px;flex-shrink:0;'
            .'display:flex;align-items:center;justify-content:center;'
            .'background:'.$bgColor.';color:#ffffff;font-weight:700;font-size:0.8rem;'
            .'letter-spacing:0.02em;user-select:none;">'
            .$initials
            .'</div>';
    }

    private function extractInitials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $parts = array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));

        if ($parts === []) {
            return '?';
        }

        if (count($parts) === 1) {
            return mb_strtoupper(mb_substr($parts[0], 0, 2));
        }

        return mb_strtoupper(mb_substr($parts[0], 0, 1).mb_substr($parts[1], 0, 1));
    }

    private function resolveAvatarColor(string $seed): string
    {
        $index = abs(crc32(mb_strtolower(trim($seed)))) % count(self::AVATAR_PALETTE);

        return self::AVATAR_PALETTE[$index];
    }

    private function resolveUserAvatarUrl(?Authenticatable $user): ?string
    {
        if ($user === null) {
            return null;
        }

        if (! isset($user->profile_image) || ! is_string($user->profile_image)) {
            return null;
        }

        return $this->formatProfileImageUrl($user->profile_image);
    }

    private function formatProfileImageUrl(?string $profileImage): ?string
    {
        if ($profileImage === null) {
            return null;
        }

        $trimmed = trim($profileImage);
        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://') || str_starts_with($trimmed, '/')) {
            return $trimmed;
        }

        return UploadService::fileUrl("uploads/images/{$trimmed}");
    }

    /**
     * Resolve latest profile image URLs for authenticated authors present in the feed.
     *
     * @param  list<array{id: string, sender: string, user_id: ?string, avatar_url: ?string, text: string, time: string}>  $messages
     * @return array<string, string>
     */
    private function resolveUserAvatarMap(array $messages): array
    {
        $userIds = [];
        foreach ($messages as $message) {
            if ($message['user_id'] !== null && $message['user_id'] !== '' && ctype_digit($message['user_id'])) {
                $userIds[] = (int) $message['user_id'];
            }
        }

        $userIds = array_values(array_unique($userIds));
        if ($userIds === []) {
            return [];
        }

        $profiles = User::query()
            ->whereIn('id', $userIds)
            ->pluck('profile_image', 'id');

        $avatars = [];
        foreach ($profiles as $id => $profileImage) {
            if (! is_string($profileImage)) {
                continue;
            }

            $url = $this->formatProfileImageUrl($profileImage);
            if ($url !== null) {
                $avatars[(string) $id] = $url;
            }
        }

        return $avatars;
    }

    private function renderStatusBanner(
        bool $broadcastEnabled,
        string $channelType,
        bool $isAuthenticated,
        int $messageCount,
        string $source,
    ): void {
        $channelName = UsimTopicChanged::channelNameFor(self::TOPIC);

        if ($broadcastEnabled && ($isAuthenticated || $channelType === 'public')) {
            $this->lbl_status
                ->text($this->t('.status.realtime_ready', [
                    'channel' => $channelName,
                    'count' => (string) $messageCount,
                    'source' => $source,
                ]))
                ->style(Style::SUCCESS);

            return;
        }

        if ($broadcastEnabled && ! $isAuthenticated) {
            $this->lbl_status
                ->text($this->t('.status.login_required', [
                    'channel' => $channelName,
                    'count' => (string) $messageCount,
                ]))
                ->style(Style::WARNING);

            return;
        }

        $this->lbl_status
            ->text($this->t('.status.local_only', [
                'count' => (string) $messageCount,
                'source' => $source,
            ]))
            ->style(Style::SECONDARY);
    }

    private function resolveDefaultSender(): string
    {
        $user = Auth::user();
        if ($user !== null) {
            $name = trim((string) ($user->name ?? ''));
            if ($name !== '') {
                return mb_substr($name, 0, 40);
            }

            $email = trim((string) ($user->email ?? ''));
            if ($email !== '') {
                return mb_substr($email, 0, 40);
            }
        }

        return $this->t('.defaults.guest_name');
    }

    /**
     * @return list<array{id: string, sender: string, user_id: ?string, avatar_url: ?string, text: string, time: string}>
     */
    private function readMessages(): array
    {
        $raw = Cache::get(self::CACHE_KEY, []);
        if (! is_array($raw)) {
            return [];
        }

        $messages = [];
        foreach ($raw as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $id = is_scalar($entry['id'] ?? null) ? (string) $entry['id'] : '';
            $sender = is_scalar($entry['sender'] ?? null) ? (string) $entry['sender'] : '';
            $text = is_scalar($entry['text'] ?? null) ? (string) $entry['text'] : '';
            $time = is_scalar($entry['time'] ?? null) ? (string) $entry['time'] : '';
            $userId = is_scalar($entry['user_id'] ?? null) ? (string) $entry['user_id'] : null;
            $avatarUrl = is_string($entry['avatar_url'] ?? null) && trim($entry['avatar_url']) !== ''
                ? trim($entry['avatar_url'])
                : null;

            if ($id === '' || $text === '') {
                continue;
            }

            $messages[] = [
                'id' => $id,
                'sender' => $sender !== '' ? $sender : $this->t('.defaults.guest_name'),
                'user_id' => $userId,
                'avatar_url' => $avatarUrl,
                'text' => $text,
                'time' => $time,
            ];
        }

        return $messages;
    }
}
