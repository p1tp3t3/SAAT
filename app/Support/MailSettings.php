<?php

namespace App\Support;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The email (SMTP) settings an administrator sets on Settings: the server (host, port; the encryption follows the port:
 * 465 is SSL, else TLS), the account (username, password: kept encrypted) and the from address (its name: the app's). Once saved they
 * replace the MAIL_* values of .env for every email the system sends (applied when the app starts: apply()); until
 * then .env is used.
 */
class MailSettings
{
    public const KEY = 'mail';

    public const ENCRYPTIONS = ['tls' => 'TLS (STARTTLS)', 'ssl' => 'SSL', 'none' => 'None'];

    /** The saved settings, or null (.env is used). */
    public static function saved(): ?array
    {
        $saved = SystemSetting::get(self::KEY);

        return is_array($saved) && filled($saved['host'] ?? null) ? $saved : null;
    }

    /** The saved settings replace the mail configuration (.env) for this request / process. */
    public static function apply(): void
    {
        $saved = self::saved();
        if (! $saved) {
            return;
        }

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.scheme' => ($saved['encryption'] ?? 'tls') === 'ssl' ? 'smtps' : 'smtp',
            'mail.mailers.smtp.url' => null,
            'mail.mailers.smtp.host' => $saved['host'],
            'mail.mailers.smtp.port' => (int) $saved['port'],
            'mail.mailers.smtp.username' => $saved['username'] ?? null,
            'mail.mailers.smtp.password' => self::password($saved),
            'mail.from.address' => $saved['from_address'],
            'mail.from.name' => $saved['from_name'] ?: config('app.name'),
        ]);
        if (filled($saved['reply_to'] ?? null)) {
            config(['mail.reply_to' => ['address' => $saved['reply_to'], 'name' => $saved['from_name'] ?: config('app.name')]]);
        }

        // a mailer made before (e.g. earlier in this request) is made again with these
        try {
            Mail::purge('smtp');
        } catch (Throwable) {
            // the mail manager is not there yet: nothing to redo
        }
    }

    /** What the Settings form shows: the saved settings, else what .env holds (never the password itself). */
    public static function form(): array
    {
        $saved = self::saved();
        $scheme = config('mail.mailers.smtp.scheme');

        return [
            'host' => $saved['host'] ?? config('mail.mailers.smtp.host'),
            'port' => (string) ($saved['port'] ?? config('mail.mailers.smtp.port')),
            'encryption' => $saved['encryption'] ?? (in_array($scheme, ['smtps', 'ssl'], true) || (int) config('mail.mailers.smtp.port') === 465 ? 'ssl' : 'tls'),
            'username' => $saved['username'] ?? config('mail.mailers.smtp.username'),
            'from_address' => $saved['from_address'] ?? config('mail.from.address'),
            'from_name' => $saved['from_name'] ?? config('mail.from.name'),
            'reply_to' => $saved['reply_to'] ?? null,
            'has_password' => $saved ? filled($saved['password'] ?? null) : filled(config('mail.mailers.smtp.password')),
            'source' => $saved ? 'settings' : 'env',
        ];
    }

    /** Saves them (an empty password keeps the one there is: saved, else .env's) and applies them at once. */
    public static function save(array $values, ?User $by = null): void
    {
        $saved = self::saved();
        $password = filled($values['password'] ?? null)
            ? Crypt::encryptString($values['password'])
            : ($saved['password'] ?? (filled(config('mail.mailers.smtp.password')) ? Crypt::encryptString((string) config('mail.mailers.smtp.password')) : null));

        // the server: given, else the one in use (saved, else .env's)
        $host = (string) ($values['host'] ?? $saved['host'] ?? config('mail.mailers.smtp.host') ?: '127.0.0.1');
        // the port: given, else the one in use (saved, else .env's), else 587
        $port = (int) ($values['port'] ?? $saved['port'] ?? config('mail.mailers.smtp.port') ?: 587);

        SystemSetting::put(self::KEY, [
            'host' => $host,
            'port' => $port,
            'encryption' => $values['encryption'] ?? ($port === 465 ? 'ssl' : 'tls'),
            'username' => $values['username'] ?: null,
            'password' => $password,
            'from_address' => $values['from_address'],
            'from_name' => $values['from_name'] ?? null,
            'reply_to' => $values['reply_to'] ?? null,
        ], $by);

        self::apply();
    }

    private static function password(array $saved): ?string
    {
        if (blank($saved['password'] ?? null)) {
            return null;
        }

        try {
            return Crypt::decryptString($saved['password']);
        } catch (Throwable) {
            // encrypted with another APP_KEY
            return null;
        }
    }
}
