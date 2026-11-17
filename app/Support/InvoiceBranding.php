<?php

namespace App\Support;

/**
 * Branding used on manual invoice documents.
 *
 * The configured site logo is a white-on-transparent mark intended for dark
 * headers, so it disappears on a white invoice. This class swaps in the bundled
 * dark variant when that exact logo is configured, while still honouring any
 * custom logo an administrator uploads. It also fills in contact details when
 * the corresponding settings rows exist but are empty (Setting::get() returns
 * null rather than the supplied default in that case).
 */
class InvoiceBranding
{
    public const DARK_LOGO = 'assets/landing/images/FCCEILOGOr.png';

    public const LIGHT_LOGO = 'assets/landing/images/FCCEILOGO.png';

    public static function logoDataUri(): ?string
    {
        $path = self::resolveLogoPath();

        if (! $path) {
            return null;
        }

        $mime = @mime_content_type($path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($path));
    }

    /**
     * URL for the HTML invoice page. Reuses the same dark-variant rule as the
     * PDF so the customer sees the same branding in both documents.
     */
    public static function logoUrl(): ?string
    {
        if (! self::usingConfiguredLogo()) {
            return is_file(public_path(self::DARK_LOGO)) ? asset(self::DARK_LOGO) : null;
        }

        return site_logo();
    }

    public static function companyDetails(): array
    {
        return [
            'name' => self::firstSetting(['app_name'], config('app.name', 'FoodChain Marketplace')),
            'address' => self::firstSetting(['company_address', 'address'], 'Nigeria'),
            'phone' => self::firstSetting(['company_phone', 'contact_phone', 'phone'], '+234 816 801 8123'),
            'email' => self::firstSetting(['company_email', 'contact_email', 'email'], 'foodempower@gmail.com'),
            'website' => self::firstSetting(['company_website', 'website'], config('app.url')),
            'rc_number' => self::firstSetting(['company_rc_number', 'rc_number'], ''),
        ];
    }

    /**
     * True when a usable custom site logo is configured and it is NOT just the
     * bundled white-on-transparent mark.
     */
    private static function usingConfiguredLogo(): bool
    {
        $logo = setting('site_logo');

        if (! $logo || str_starts_with((string) $logo, 'http')) {
            return false;
        }

        $path = self::configuredLogoPath((string) $logo);

        if (! $path) {
            return false;
        }

        $light = public_path(self::LIGHT_LOGO);

        // The uploaded logo is byte-identical to the bundled light mark.
        if (is_file($light) && md5_file($path) === md5_file($light)) {
            return false;
        }

        // Any other configured file is an intentional brand choice: use it as-is.
        return true;
    }

    private static function resolveLogoPath(): ?string
    {
        if (self::usingConfiguredLogo()) {
            return self::configuredLogoPath((string) setting('site_logo'));
        }

        return is_file(public_path(self::DARK_LOGO))
            ? public_path(self::DARK_LOGO)
            : (is_file(public_path(self::LIGHT_LOGO)) ? public_path(self::LIGHT_LOGO) : null);
    }

    private static function configuredLogoPath(string $logo): ?string
    {
        $logo = ltrim($logo, '/');

        foreach ([
            public_path('uploads/'.$logo),
            storage_path('app/public/'.$logo),
            public_path($logo),
        ] as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Return the first setting with a non-empty value. Null/empty rows are
     * common in older databases and must not mask the seeded contact details.
     */
    private static function firstSetting(array $keys, string $default): string
    {
        foreach ($keys as $key) {
            $value = setting($key);

            if (is_scalar($value) && trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }

        return $default;
    }
}
