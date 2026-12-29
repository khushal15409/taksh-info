<?php

namespace App\Helpers;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * The emails Taksh sends, worded by admin on Settings > Email Templates.
 *
 * A template is found by its key, the {curly} placeholders in it are swapped
 * for whatever the sending code passes in, and it goes out in the Taksh design
 * (emails.template). Sending never throws: an email that will not go out must
 * not take a login or an order down with it.
 *
 * The same file is in taksh-admin, taksh-vendor, taksh-logistic and taksh-info -
 * only ADMIN_DB differs. For order, vendor or wallet emails use AppMail.
 */
class EmailTemplate
{
    /** Connection of the admin database in this app (null = the default connection). */
    private const ADMIN_DB = null;

    /** The logo, wherever this app keeps it. */
    private const LOGOS = ['assets/admin/img/taksh-logo.png', 'images/logo.png', 'assets/img/logo.png'];

    public static function find(string $key): ?object
    {
        return self::table('email_templates')->where('key', $key)->first();
    }

    /**
     * Send one template to one address, unless admin switched it off.
     * With a $reference ("order:15") the same template goes out only once for it.
     */
    public static function send(string $key, ?string $to, array $values = [], ?string $reference = null): bool
    {
        $logId = null;

        try {
            $template = self::find($key);
            if (! $template || ! $template->is_active || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
                return false;
            }

            $logId = self::startLog($key, $to, $reference);
            if ($reference && ! $logId) {
                return false;   // already sent for this order, vendor...
            }

            self::deliver($template, $to, $values);
            self::finishLog($logId, ['status' => 'sent']);

            return true;
        } catch (\Throwable $e) {
            Log::error('Email template failed to send', ['key' => $key, 'to' => $to, 'error' => $e->getMessage()]);
            // Giving the reference back lets the next event try again.
            self::finishLog($logId, ['status' => 'failed', 'reference' => null, 'error' => Str::limit($e->getMessage(), 490)]);

            return false;
        }
    }

    /** Send a template even when it is switched off, e.g. admin's test email. Throws when it can't. */
    public static function deliver(object $template, string $to, array $values): void
    {
        $mail = self::fill($template, $values);

        Mail::send('emails.template', $mail + ['logoPath' => self::logoPath()], function ($message) use ($to, $mail) {
            $message->to($to)->subject($mail['subject']);
        });
    }

    /** The finished email as a page, for the preview in admin. */
    public static function preview(object $template, array $values): string
    {
        $path = self::logoPath();

        return view('emails.template', self::fill($template, $values) + [
            'logoSrc' => $path ? 'data:image/png;base64,'.base64_encode(file_get_contents($path)) : null,
        ])->render();
    }

    /** Subject, body and button with the placeholders filled in. Values are escaped unless they are HTML on purpose. */
    private static function fill(object $template, array $values): array
    {
        $html = $plain = [];
        foreach ($values as $name => $value) {
            $html['{'.$name.'}'] = $value instanceof Htmlable ? $value->toHtml() : nl2br(e((string) $value));
            $plain['{'.$name.'}'] = $value instanceof Htmlable ? '' : (string) $value;
        }

        return [
            'subject' => Str::squish(strtr($template->subject, $plain)),
            'body' => strtr($template->body, $html),
            'buttonText' => strtr((string) ($template->button_text ?? ''), $plain),
            'buttonUrl' => strtr((string) ($template->button_url ?? ''), $plain),
        ];
    }

    private static function logoPath(): ?string
    {
        foreach (self::LOGOS as $logo) {
            if (is_file(public_path($logo))) {
                return public_path($logo);
            }
        }

        return null;
    }

    /** One row per email. Returns null when this reference was already used, or the log can't be written. */
    private static function startLog(string $key, string $to, ?string $reference): ?int
    {
        try {
            return self::table('email_logs')->insertGetId([
                'template_key' => $key, 'reference' => $reference, 'to_email' => $to,
                'status' => 'sending', 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (\Illuminate\Database\QueryException) {
            return null;
        }
    }

    private static function finishLog(?int $logId, array $values): void
    {
        if (! $logId) {
            return;
        }

        try {
            self::table('email_logs')->where('id', $logId)->update($values + ['updated_at' => now()]);
        } catch (\Throwable $e) {
            Log::warning('Email log could not be saved', ['id' => $logId, 'error' => $e->getMessage()]);
        }
    }

    /** The templates and the log live in the admin database. */
    private static function table(string $name)
    {
        return DB::connection(self::ADMIN_DB)->table($name);
    }
}
