<?php

namespace App\Services\SmartLink;

use App\Models\SmartLink;
use Illuminate\Support\Str;

class SmartLinkResolver
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const PLATFORM_HOSTS = [
        'instagram' => ['instagram.com', 'instagr.am'],
        'facebook' => ['facebook.com', 'fb.com', 'fb.me', 'm.facebook.com'],
        'linkedin' => ['linkedin.com', 'lnkd.in'],
        'youtube' => ['youtube.com', 'youtu.be', 'm.youtube.com'],
        'x' => ['x.com', 'twitter.com', 'mobile.twitter.com'],
        'github' => ['github.com'],
        'telegram' => ['t.me', 'telegram.me', 'telegram.org'],
        'whatsapp' => ['wa.me', 'api.whatsapp.com', 'chat.whatsapp.com'],
        'google_maps' => ['maps.google.com', 'goo.gl', 'maps.app.goo.gl', 'google.com', 'www.google.com'],
        'google_review' => ['g.page', 'search.google.com', 'google.com', 'www.google.com', 'goo.gl', 'maps.app.goo.gl'],
    ];

    public function generateUniqueCode(int $length = 8): string
    {
        $max = strlen(self::ALPHABET) - 1;
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $code = '';
            for ($i = 0; $i < $length; $i++) {
                $code .= self::ALPHABET[random_int(0, $max)];
            }
            if (!SmartLink::withTrashed()->where('code', $code)->exists()) {
                return $code;
            }
        }

        return strtoupper(Str::random(10));
    }

    public function validateSafeUrl(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }
        $trimmed = trim($url);
        if ($trimmed === '') {
            return null;
        }

        // Disallow control characters, backslashes, or protocol-relative URLs
        if (preg_match('/[\x00-\x1F\x7F\\\\]/', $trimmed) || str_starts_with($trimmed, '//')) {
            return null;
        }

        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        $host = parse_url($trimmed, PHP_URL_HOST);
        if (!$host || !filter_var($trimmed, FILTER_VALIDATE_URL)) {
            return null;
        }

        return $trimmed;
    }

    /**
     * Validate a social/link URL and ensure its host matches the selected platform
     * (so e.g. an Instagram field rejects a github.com URL).
     *
     * @return array{ok:bool,url:?string,error:?string}
     */
    public function validatePlatformUrl(string $platform, ?string $rawUrl): array
    {
        $raw = trim((string) $rawUrl);
        if ($raw === '') {
            return ['ok' => false, 'url' => null, 'error' => 'Please enter a URL for the ' . ucfirst(str_replace('_', ' ', $platform)) . ' link.'];
        }

        if ($platform === 'whatsapp') {
            $wa = $this->resolveWhatsAppUrl($raw);
            return $wa
                ? ['ok' => true, 'url' => $wa, 'error' => null]
                : ['ok' => false, 'url' => null, 'error' => 'WhatsApp must be a valid wa.me link or phone number with country code.'];
        }

        $safe = $this->validateSafeUrl($raw);
        if (!$safe) {
            return ['ok' => false, 'url' => null, 'error' => ucfirst(str_replace('_', ' ', $platform)) . ' URL must start with https:// or http://.'];
        }

        if (!isset(self::PLATFORM_HOSTS[$platform])) {
            return ['ok' => true, 'url' => $safe, 'error' => null];
        }

        $host = strtolower((string) parse_url($safe, PHP_URL_HOST));
        $hostNoWww = preg_replace('/^www\./', '', $host);

        foreach (self::PLATFORM_HOSTS[$platform] as $allowed) {
            if ($host === $allowed || $hostNoWww === $allowed || str_ends_with($hostNoWww, '.' . $allowed)) {
                return ['ok' => true, 'url' => $safe, 'error' => null];
            }
        }

        $pretty = ucfirst(str_replace('_', ' ', $platform));
        $expected = implode(' or ', array_slice(self::PLATFORM_HOSTS[$platform], 0, 2));
        return [
            'ok' => false,
            'url' => null,
            'error' => "The {$pretty} link must point to {$expected} (received host: {$hostNoWww}). Use Custom Link or the matching platform instead.",
        ];
    }

    public function buildDestinationUrl(SmartLink $link): ?string
    {
        $value = trim((string) $link->destination_value);

        return match ($link->destination_type) {
            'DIGITAL_CARD' => $this->resolveDigitalCardUrl($link),
            'WHATSAPP' => $this->resolveWhatsAppUrl($value),
            'GOOGLE_REVIEW', 'INSTAGRAM', 'FACEBOOK', 'LINKEDIN', 'WEBSITE', 'CUSTOM_URL' => $this->validateSafeUrl($value),
            default => null,
        };
    }

    /**
     * Normalize a WhatsApp phone number to E.164 digits (without leading +) for https://wa.me/{digits}.
     *
     * Indian formats -> 91XXXXXXXXXX (never duplicates 91):
     *   - 10-digit mobile starting with 6-9 (e.g. 9820123456)
     *   - Leading domestic 0 + 10 digits (e.g. 09820123456)
     *   - +91 / 91 / 0091 + 10 digits (with or without spaces, hyphens, brackets, dots)
     *   - Accidental 910 + 10 digits
     *
     * Explicit international numbers (+CC... or 00CC... or 11-15 digits) are preserved.
     * Invalid or incomplete numbers return null.
     */
    public static function normalizeWhatsAppNumber(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        // Reject letters or unexpected symbols other than digits, leading +, spaces, hyphens, brackets, dots
        if (!preg_match('/^\+?[\d\s\-\(\)\.]+$/', $trimmed)) {
            return null;
        }

        $hasPlus = str_starts_with($trimmed, '+');
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';
        if ($digits === '') {
            return null;
        }

        // International 00 prefix (e.g. 0091..., 0044...)
        $isExplicitIntl = $hasPlus;
        if (!$hasPlus && str_starts_with($digits, '00') && strlen($digits) > 4) {
            $digits = substr($digits, 2);
            $isExplicitIntl = true;
        }

        // Indian numbers explicitly prefixed with +91 or 0091
        if (str_starts_with($digits, '91')) {
            // Strip accidental domestic trunk 0 immediately after 91 (e.g. +91 09820123456)
            if (strlen($digits) === 13 && $digits[2] === '0' && preg_match('/^[6-9]/', $digits[3])) {
                return '91' . substr($digits, 3);
            }
            if (strlen($digits) === 12 && preg_match('/^91[6-9]\d{9}$/', $digits)) {
                return $digits;
            }
            // Reject malformed Indian numbers (wrong length or invalid mobile prefix or doubled 91)
            return null;
        }

        // Explicit international number from another country (+CC... or 00CC...)
        if ($isExplicitIntl) {
            if (strlen($digits) >= 8 && strlen($digits) <= 15 && $digits[0] !== '0') {
                return $digits;
            }
            return null;
        }

        // Domestic Indian 11-digit number with leading 0 (e.g. 09820123456)
        if (strlen($digits) === 11 && $digits[0] === '0' && preg_match('/^0[6-9]\d{9}$/', $digits)) {
            return '91' . substr($digits, 1);
        }

        // Domestic Indian 10-digit mobile number (e.g. 8080808080, 98201 23456)
        if (strlen($digits) === 10) {
            return preg_match('/^[6-9]\d{9}$/', $digits) ? '91' . $digits : null;
        }

        // Other 11-15 digit international numbers entered without + (e.g. 447911123456, 14155550199)
        if (strlen($digits) >= 11 && strlen($digits) <= 15 && $digits[0] !== '0') {
            return $digits;
        }

        return null;
    }

    /**
     * Build a direct WhatsApp chat URL with properly RFC-3986 encoded pre-filled text.
     */
    public static function buildWhatsAppUrl(?string $raw, ?string $message = null): ?string
    {
        $normalized = self::normalizeWhatsAppNumber($raw);
        if (!$normalized) {
            return null;
        }

        $url = 'https://wa.me/' . $normalized;
        if ($message !== null && $message !== '') {
            $url .= '?text=' . rawurlencode($message);
        }

        return $url;
    }

    public function resolveWhatsAppUrl(string $raw): ?string
    {
        $trimmed = trim($raw);
        $lower = strtolower($trimmed);

        if (str_starts_with($lower, 'https://wa.me/') || str_starts_with($lower, 'https://api.whatsapp.com/')) {
            $safe = $this->validateSafeUrl($trimmed);
            if (!$safe) {
                return null;
            }
            $parts = parse_url($safe);
            $host = strtolower((string) ($parts['host'] ?? ''));
            $queryParams = [];
            if (!empty($parts['query'])) {
                parse_str($parts['query'], $queryParams);
            }
            $text = isset($queryParams['text']) && is_string($queryParams['text']) ? $queryParams['text'] : null;

            if ($host === 'wa.me') {
                $pathDigits = ltrim((string) ($parts['path'] ?? ''), '/');
                if ($pathDigits !== '') {
                    return self::buildWhatsAppUrl($pathDigits, $text);
                }
            } elseif ($host === 'api.whatsapp.com' && !empty($queryParams['phone']) && is_string($queryParams['phone'])) {
                return self::buildWhatsAppUrl($queryParams['phone'], $text);
            }

            return null;
        }

        return self::buildWhatsAppUrl($trimmed);
    }

    private function resolveDigitalCardUrl(SmartLink $link): ?string
    {
        $card = $link->digitalCard;
        if (!$card || $card->status !== 'PUBLISHED') {
            return null;
        }
        return $card->publicUrl();
    }

    public function analyticsEventFor(SmartLink $link): string
    {
        return match ($link->destination_type) {
            'GOOGLE_REVIEW' => 'google_review',
            'INSTAGRAM' => 'instagram',
            'WHATSAPP' => 'whatsapp',
            'LINKEDIN' => 'linkedin',
            'WEBSITE' => 'website',
            default => $link->source_channel === 'QR' ? 'qr_scan' : 'tap',
        };
    }
}
