<?php

namespace App\Support;

use App\Models\PasswordOtp;
use App\Models\User;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class PasswordOtpService
{
    public const TTL_MINUTES = 10;

    public static function send(string $email): void
    {
        PasswordOtp::ensureTable();
        $email = strtolower(trim($email));

        $recent = PasswordOtp::query()
            ->where('email', $email)
            ->where('created_at', '>', now()->subMinute())
            ->exists();
        if ($recent) {
            throw new RuntimeException('Please wait a minute before requesting another code.');
        }

        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        if (! $user) {
            return;
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        PasswordOtp::query()
            ->where('email', $email)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        PasswordOtp::query()->create([
            'email' => $email,
            'otp_hash' => Hash::make($otp),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);

        self::mailOtp($user, $otp);
    }

    public static function verify(string $email, string $otp): bool
    {
        return self::match($email, $otp) !== null;
    }

    public static function reset(string $email, string $otp, string $password): void
    {
        $row = self::match($email, $otp);
        if (! $row) {
            throw new RuntimeException('Invalid or expired code.');
        }

        $user = User::query()->whereRaw('LOWER(email) = ?', [strtolower(trim($email))])->first();
        if (! $user) {
            throw new RuntimeException('Invalid or expired code.');
        }

        $user->update(['password' => $password]);
        $row->update(['used_at' => now()]);

        PasswordOtp::query()
            ->where('email', strtolower(trim($email)))
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        try {
            $user->tokens()->delete();
        } catch (\Throwable) {
        }
    }

    private static function match(string $email, string $otp): ?PasswordOtp
    {
        PasswordOtp::ensureTable();
        $email = strtolower(trim($email));
        $otp = trim($otp);

        $rows = PasswordOtp::query()
            ->where('email', $email)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->limit(5)
            ->get();

        foreach ($rows as $row) {
            if (Hash::check($otp, $row->otp_hash)) {
                return $row;
            }
        }

        return null;
    }

    private static function mailOtp(User $user, string $otp): void
    {
        $subject = 'Your AMShow password reset code';
        $html = self::html($user->name ?: 'there', $otp);

        if (BrevoClient::isConfigured()) {
            BrevoClient::sendTransactional(
                (string) $user->email,
                (string) $user->name,
                $subject,
                $html
            );

            return;
        }

        Mail::send([], [], function (Message $message) use ($user, $subject, $html) {
            $message->to($user->email, $user->name)
                ->subject($subject)
                ->html($html);
        });
    }

    private static function html(string $name, string $otp): string
    {
        $minutes = self::TTL_MINUTES;
        $safeName = e($name);
        $safeOtp = e($otp);

        return <<<HTML
<!DOCTYPE html>
<html><body style="font-family:Arial,sans-serif;background:#111;color:#fff;padding:24px;">
  <div style="max-width:480px;margin:0 auto;background:#1c1c1c;border-radius:12px;padding:28px;">
    <p style="color:#e50914;font-weight:700;letter-spacing:1px;margin:0 0 16px;">AMSHOW</p>
    <h1 style="font-size:22px;margin:0 0 12px;">Reset your password</h1>
    <p style="color:#bbb;line-height:1.5;">Hi {$safeName}, use this one-time code to reset your AMShow password. It expires in {$minutes} minutes.</p>
    <p style="font-size:32px;letter-spacing:8px;font-weight:700;margin:24px 0;color:#fff;">{$safeOtp}</p>
    <p style="color:#888;font-size:13px;">If you did not request this, you can ignore this email.</p>
  </div>
</body></html>
HTML;
    }
}
