<?php

declare(strict_types=1);

namespace Idei\Usim\Events;

use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Lightweight Signal-then-Sync broadcast event notifying subscribed clients
 * that a domain topic changed, without carrying sensitive UI state over WebSockets.
 */
class UsimTopicChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly string $topic,
        public readonly ?string $version = null,
    ) {}

    public static function channelPattern(): string
    {
        $rawPrefix = config('usim.broadcasting.channel_prefix', 'usim.topics');
        $prefix = is_string($rawPrefix) && trim($rawPrefix) !== '' ? trim($rawPrefix, " .\t\n\r\0\x0B") : 'usim.topics';

        if ($prefix === '') {
            $prefix = 'usim.topics';
        }

        return $prefix.'.{topic}';
    }

    public static function registerDefaultChannel(): void
    {
        try {
            /** @var BroadcastManager $manager */
            $manager = app(BroadcastManager::class);
            $broadcaster = $manager->connection();
        } catch (Throwable) {
            return;
        }

        if (! $broadcaster instanceof Broadcaster) {
            return;
        }

        $pattern = self::channelPattern();
        if (array_key_exists($pattern, $broadcaster->getChannels()->all())) {
            return;
        }

        $broadcaster->channel($pattern, static function (mixed $actor, string $topic): bool {
            if ($actor === null) {
                return false;
            }

            if (preg_match('/^user_([A-Za-z0-9-]+)_/', trim($topic), $matches) === 1) {
                if (! is_object($actor) || ! method_exists($actor, 'getAuthIdentifier')) {
                    return false;
                }

                return (string) $actor->getAuthIdentifier() === $matches[1];
            }

            return true;
        }, ['guards' => ['web', 'device']]);
    }

    public static function channelNameFor(string $topic): string
    {
        $rawPrefix = config('usim.broadcasting.channel_prefix', 'usim.topics');
        $prefix = is_string($rawPrefix) && trim($rawPrefix) !== '' ? trim($rawPrefix, " .\t\n\r\0\x0B") : 'usim.topics';

        $sanitizedTopic = preg_replace('/[^A-Za-z0-9_-]+/', '_', trim($topic)) ?? '';
        $sanitizedTopic = preg_replace('/_+/', '_', $sanitizedTopic) ?? '';
        $sanitizedTopic = trim($sanitizedTopic, '_');

        if ($sanitizedTopic === '') {
            $sanitizedTopic = 'default';
        }

        return $prefix.'.'.$sanitizedTopic;
    }

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        $channelName = self::channelNameFor($this->topic);
        $rawType = config('usim.broadcasting.channel_type', 'private');
        $channelType = is_string($rawType) ? strtolower(trim($rawType)) : 'private';

        if ($channelType === 'public') {
            return [new Channel($channelName)];
        }

        return [new PrivateChannel($channelName)];
    }

    public function broadcastAs(): string
    {
        return 'usim.topic.changed';
    }

    /**
     * @return array{topic: string, version: ?string}
     */
    public function broadcastWith(): array
    {
        return [
            'topic' => $this->topic,
            'version' => $this->version,
        ];
    }
}
