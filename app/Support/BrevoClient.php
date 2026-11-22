<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Brevo (Sendinblue) transactional email.
 * OTP / password mail uses smtp/email — not EmailCampaignsApi.
 */
class BrevoClient
{
    public static function apiKey(): string
    {
        return trim((string) config('services.brevo.key'));
    }

    public static function senderEmail(): string
    {
        $from = trim((string) config('services.brevo.sender_email'));
        if ($from !== '') {
            return $from;
        }

        return trim((string) config('mail.from.address', 'hello@amoshwz.com'));
    }

    public static function senderName(): string
    {
        $name = trim((string) config('services.brevo.sender_name'));
        if ($name !== '') {
            return $name;
        }

        return trim((string) config('mail.from.name', 'AMShow'));
    }

    public static function isConfigured(): bool
    {
        return self::apiKey() !== '';
    }

    public static function sendTransactional(
        string $toEmail,
        string $toName,
        string $subject,
        string $html
    ): void {
        if (! self::isConfigured()) {
            throw new RuntimeException('Brevo is not configured. Set BREVO_API_KEY in .env.');
        }

        $response = Http::timeout(20)
            ->acceptJson()
            ->withHeaders([
                'api-key' => self::apiKey(),
            ])
            ->post('https://api.brevo.com/v3/smtp/email', [
                'sender' => [
                    'name' => self::senderName(),
                    'email' => self::senderEmail(),
                ],
                'to' => [[
                    'email' => $toEmail,
                    'name' => $toName !== '' ? $toName : $toEmail,
                ]],
                'subject' => $subject,
                'htmlContent' => $html,
            ]);

        if ($response->failed()) {
            $body = $response->json();
            $message = is_array($body)
                ? (string) ($body['message'] ?? $response->body())
                : $response->body();

            throw new RuntimeException('Brevo email failed: '.$message);
        }
    }
}
