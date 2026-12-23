<?php

declare(strict_types=1);

namespace Idei\Usim\Mail;

use Idei\Usim\Support\UsimConfig;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

/**
 * Vendor-first base Mailable shared across built-in USIM mail notifications.
 *
 * Serves default Blade templates directly from `usim::emails.*` while honoring
 * optional app-level overrides placed under `resources/views/emails/`.
 */
abstract class UsimMailable extends Mailable
{
    use Queueable;
    use SerializesModels;

    /**
     * Dispatch this mailable synchronously or via queue according to `config('usim.mail')`,
     * preserving the current active locale for background queue workers.
     */
    public function dispatchTo(string $email): void
    {
        $activeLocale = app()->getLocale();
        if (trim($activeLocale) !== '') {
            $this->locale(trim($activeLocale));
        }

        if (UsimConfig::mailQueueEnabled()) {
            $connection = UsimConfig::mailQueueConnection();
            if ($connection !== null) {
                $this->onConnection($connection);
            }

            $queueName = UsimConfig::mailQueueName();
            if ($queueName !== null) {
                $this->onQueue($queueName);
            }

            Mail::to($email)->queue($this);

            return;
        }

        Mail::to($email)->send($this);
    }

    /**
     * Resolve a vendor-first Blade email template honoring optional app overrides.
     *
     * @param  view-string  $packageView
     * @return view-string
     */
    public static function resolveEmailView(string $templateSlug, string $packageView): string
    {
        $overrideView = "emails.{$templateSlug}";

        return view()->exists($overrideView) ? $overrideView : $packageView;
    }

    protected function resolveAppName(): string
    {
        $raw = config('app.name', 'USIM');

        return is_string($raw) && $raw !== '' ? $raw : 'USIM';
    }

    /**
     * Build a vendor-first Content instance honoring optional app view overrides.
     *
     * @param  view-string  $packageView
     * @param  array<string, mixed>  $data
     */
    protected function vendorFirstContent(string $templateSlug, string $packageView, array $data = []): Content
    {
        return new Content(
            view: self::resolveEmailView($templateSlug, $packageView),
            with: array_merge($data, [
                'appName' => $this->resolveAppName(),
            ]),
        );
    }
}
