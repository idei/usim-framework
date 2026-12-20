<?php

declare(strict_types=1);

namespace Idei\Usim\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Queue\SerializesModels;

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
