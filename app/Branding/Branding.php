<?php

namespace App\Branding;

use App\Services\AuditService;
use App\Services\CentreSettingsService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Storage;

/**
 * A centre's logo (white label) and TTMed's own logo everywhere else.
 *
 * When a centre admin turns on "Use our own logo" and uploads an image, that centre's login
 * pages, side menu, browser tab and printed documents show it. Every other centre, and every
 * page outside a centre (platform login, error pages), shows TTMed.
 *
 * One upload makes three copies, so each place gets an image that fits:
 *   logo.png     trimmed of empty borders, for screens
 *   document.png flattened onto white and sized for a letterhead
 *   icon.png     square, for the browser tab
 * The upload itself is never kept. Re-encoding through GD also drops anything hidden in
 * the file, which is why SVG is not accepted.
 */
class Branding
{
    public const VARIANTS = ['logo' => 'logo.png', 'document' => 'document.png', 'icon' => 'icon.png'];
    public const MAX_UPLOAD_KB = 4096;

    /** TTMed's own files, in public/. */
    public const TTMED = [
        'logo' => 'images/brand/ttmed-logo.svg',          // full logo with tagline, light backgrounds
        'wordmark' => 'images/brand/ttmed-wordmark.svg',  // cross + name, light backgrounds
        'wordmark_dark' => 'images/brand/ttmed-wordmark-dark.svg',
        'mark' => 'images/brand/ttmed-mark.svg',
        'favicon' => 'favicon.svg',
    ];

    private ?bool $active = null;

    public function __construct(private CentreSettingsService $settings, private TenantContext $tenants) {}

    private function dir(): ?string
    {
        $code = $this->tenants->get()?->code;
        return $code ? "tenants/{$code}/branding" : null;
    }

    public function path(string $variant): ?string
    {
        $dir = $this->dir();
        return $dir && isset(self::VARIANTS[$variant]) ? $dir . '/' . self::VARIANTS[$variant] : null;
    }

    /** Has this centre uploaded a logo (whether or not it is switched on)? */
    public function hasUpload(): bool
    {
        $p = $this->path('logo');
        return $p && Storage::disk('local')->exists($p);
    }

    /** Is white label on for the current centre, with a logo to show? */
    public function active(): bool
    {
        if (!$this->tenants->resolved()) return false;
        if ($this->active !== null) return $this->active;
        $this->importLegacyUpload();
        return $this->active = (bool) $this->settings->get('branding.custom_logo', false) && $this->hasUpload();
    }

    public function centreName(): string
    {
        return $this->tenants->get()?->name ?? 'TTMed';
    }

    /** URL of the centre's logo copy, versioned so a new upload shows at once. Null when TTMed's logo applies. */
    public function centreUrl(string $variant = 'logo'): ?string
    {
        if (!$this->active()) return null;
        return route('tenant.branding.logo', ['type' => $variant]) . '?v=' . (int) $this->settings->get('branding.logo_version', 1);
    }

    /** Browser tab icon: the centre's when white label is on, TTMed's otherwise. */
    public function faviconUrl(): string
    {
        return $this->centreUrl('icon') ?? asset(self::TTMED['favicon']);
    }

    public function ttmed(string $which = 'logo'): string
    {
        return asset(self::TTMED[$which] ?? self::TTMED['logo']);
    }

    /**
     * The logo for a printed document, as an <img> with the image inline (PDFs can't fetch URLs).
     * Empty when white label is off, so documents stay exactly as they were.
     */
    public function documentImg(int $maxHeightPx = 60, int $maxWidthPx = 220): string
    {
        if (!$this->active()) return '';
        $p = $this->path('document');
        $disk = Storage::disk('local');
        if (!$p || !$disk->exists($p)) return '';
        // Wrapped in its own block: the PDF engine ignores display:block on an <img>.
        return '<div class="centre-logo" style="margin:0 0 6px 0;line-height:0;"><img src="data:image/png;base64,' . base64_encode($disk->get($p)) . '" alt="' . e($this->centreName()) . '"'
            . ' style="max-height:' . $maxHeightPx . 'px;max-width:' . $maxWidthPx . 'px;height:auto;width:auto;"></div>';
    }

    /**
     * Check and store a new logo for the current centre, making the three copies. Turns white label on.
     *
     * @throws BrandingException with a message for the person uploading
     */
    public function store(string $file, ?int $userId = null): void
    {
        $dir = $this->dir() ?? throw new BrandingException('No medical centre is selected.');
        if (!is_file($file) || filesize($file) > self::MAX_UPLOAD_KB * 1024) throw new BrandingException('The logo must be an image of 4 MB or less.');
        $info = @getimagesize($file);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            throw new BrandingException('Upload the logo as a PNG, JPG or WebP image.');
        }
        [$w, $h] = $info;
        if ($w < 32 || $h < 32) throw new BrandingException('The logo is too small. Use an image at least 200 pixels wide.');
        if ($w > 6000 || $h > 6000) throw new BrandingException('The logo is too large. Use an image under 6000 pixels on each side.');

        $src = match ($info[2]) {
            IMAGETYPE_PNG => @imagecreatefrompng($file),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
            IMAGETYPE_WEBP => @imagecreatefromwebp($file),
        };
        if (!$src) throw new BrandingException('That image could not be read. Try saving it again as a PNG.');

        $img = self::fit(self::truecolor($src), 1200, 1200);
        imagedestroy($src);
        $img = self::trim($img);

        $logo = self::clearBackground(self::fit($img, 800, 300));
        $document = self::flatten(self::fit($img, 600, 180));
        $icon = self::square(self::clearBackground(self::fit($img, 256, 256)), 64);

        $disk = Storage::disk('local');
        $disk->makeDirectory($dir);
        foreach (['logo' => $logo, 'document' => $document, 'icon' => $icon] as $variant => $gd) {
            ob_start();
            imagepng($gd, null, 9);
            $disk->put($this->path($variant), ob_get_clean());
            imagedestroy($gd);
        }
        imagedestroy($img);

        $this->settings->set('branding.logo_version', (string) time(), 'integer');
        $this->settings->set('branding.custom_logo', '1', 'boolean');
        $this->active = null;
        app(AuditService::class)->logTenant('settings.branding_logo_uploaded', null, null, null, ['width' => $w, 'height' => $h], 'Uploaded centre logo');
    }

    public function setEnabled(bool $on): void
    {
        if ($on && !$this->hasUpload()) throw new BrandingException('Upload your logo first.');
        $this->settings->set('branding.custom_logo', $on ? '1' : '0', 'boolean');
        $this->active = null;
        app(AuditService::class)->logTenant('settings.branding_' . ($on ? 'enabled' : 'disabled'), null, null, null, null, $on ? 'Centre logo turned on' : 'TTMed logo restored');
    }

    public function remove(): void
    {
        foreach (array_keys(self::VARIANTS) as $v) if ($p = $this->path($v)) Storage::disk('local')->delete($p);
        $this->settings->set('branding.custom_logo', '0', 'boolean');
        $this->active = null;
        app(AuditService::class)->logTenant('settings.branding_logo_removed', null, null, null, null, 'Removed centre logo');
    }

    /**
     * The earlier Branding tab saved uploads where nothing could read them. Bring a centre's
     * earlier upload across once, so a logo they already chose starts working.
     */
    private function importLegacyUpload(): void
    {
        if ($this->hasUpload()) return;
        foreach (['branding_sidebar_logo_path', 'branding_login_logo_path'] as $key) {
            $old = $this->settings->get($key);
            if (!$old) continue;
            $this->settings->set($key, '');
            $abs = Storage::disk('local')->path($old);
            if (!is_file($abs)) continue;
            try {
                $this->store($abs);
                return;
            } catch (BrandingException) {
                // Not usable; the admin can upload again.
            }
        }
    }

    // ── Image helpers (GD) ────────────────────────────────────────────────

    private static function truecolor(\GdImage $src): \GdImage
    {
        $w = imagesx($src);
        $h = imagesy($src);
        $out = self::canvas($w, $h);
        imagecopy($out, $src, 0, 0, 0, 0, $w, $h);
        return $out;
    }

    private static function canvas(int $w, int $h, bool $white = false): \GdImage
    {
        $img = imagecreatetruecolor(max(1, $w), max(1, $h));
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, $white ? imagecolorallocatealpha($img, 255, 255, 255, 0) : imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagealphablending($img, true);
        return $img;
    }

    /** Scale down (never up) to fit inside the box, keeping the shape. */
    private static function fit(\GdImage $img, int $maxW, int $maxH): \GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $r = min(1, $maxW / $w, $maxH / $h);
        $nw = max(1, (int) round($w * $r));
        $nh = max(1, (int) round($h * $r));
        $out = self::canvas($nw, $nh);
        imagealphablending($out, false);
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagesavealpha($out, true);
        return $out;
    }

    /** Cut away empty borders: transparent pixels, or near-white ones like a JPG's background. */
    private static function trim(\GdImage $img): \GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $step = max(1, (int) floor(max($w, $h) / 600));
        [$x0, $y0, $x1, $y1] = [$w, $h, -1, -1];
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                $c = imagecolorat($img, $x, $y);
                $a = ($c >> 24) & 0x7F;
                $r = ($c >> 16) & 0xFF;
                $g = ($c >> 8) & 0xFF;
                $b = $c & 0xFF;
                if ($a > 110 || ($r > 240 && $g > 240 && $b > 240)) continue;
                if ($x < $x0) $x0 = $x;
                if ($y < $y0) $y0 = $y;
                if ($x > $x1) $x1 = $x;
                if ($y > $y1) $y1 = $y;
            }
        }
        if ($x1 < 0) return $img; // nothing but background: leave as is
        $pad = (int) round(max($w, $h) * 0.02);
        $x0 = max(0, $x0 - $pad - $step);
        $y0 = max(0, $y0 - $pad - $step);
        $x1 = min($w - 1, $x1 + $pad + $step);
        $y1 = min($h - 1, $y1 + $pad + $step);
        $cw = $x1 - $x0 + 1;
        $ch = $y1 - $y0 + 1;
        if ($cw >= $w - 2 && $ch >= $h - 2) return $img;
        $out = self::canvas($cw, $ch);
        imagealphablending($out, false);
        imagecopy($out, $img, 0, 0, $x0, $y0, $cw, $ch);
        imagesavealpha($out, true);
        imagedestroy($img);
        return $out;
    }

    /**
     * Make a plain white background see-through, so the logo sits on any screen colour.
     * Only white that touches the edge is cleared (a flood fill from the border), so white
     * inside the logo, such as letters or a white circle, stays white.
     */
    private static function clearBackground(\GdImage $img): \GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $isBg = function (int $x, int $y) use ($img): bool {
            $c = imagecolorat($img, $x, $y);
            return (($c >> 24) & 0x7F) < 20 && (($c >> 16) & 0xFF) > 238 && (($c >> 8) & 0xFF) > 238 && ($c & 0xFF) > 238;
        };
        // Only when the corners are white: a logo on a coloured or transparent block is left alone.
        $white = 0;
        foreach ([[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1]] as [$x, $y]) $white += $isBg($x, $y) ? 1 : 0;
        if ($white < 3) return $img;

        imagealphablending($img, false);
        $clear = imagecolorallocatealpha($img, 255, 255, 255, 127);
        $seen = [];
        $stack = [];
        for ($x = 0; $x < $w; $x++) { $stack[] = [$x, 0]; $stack[] = [$x, $h - 1]; }
        for ($y = 0; $y < $h; $y++) { $stack[] = [0, $y]; $stack[] = [$w - 1, $y]; }
        while ($stack) {
            [$x, $y] = array_pop($stack);
            $k = $y * $w + $x;
            if (isset($seen[$k])) continue;
            $seen[$k] = true;
            if (!$isBg($x, $y)) continue;
            imagesetpixel($img, $x, $y, $clear);
            if ($x > 0) $stack[] = [$x - 1, $y];
            if ($x < $w - 1) $stack[] = [$x + 1, $y];
            if ($y > 0) $stack[] = [$x, $y - 1];
            if ($y < $h - 1) $stack[] = [$x, $y + 1];
        }
        imagesavealpha($img, true);
        return $img;
    }

    /** Put on white, for print: no transparency surprises in PDF viewers or on paper. */
    private static function flatten(\GdImage $img): \GdImage
    {
        $out = self::canvas(imagesx($img), imagesy($img), true);
        imagecopy($out, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));
        imagedestroy($img);
        return $out;
    }

    /** Centre the logo in a transparent square, for the browser tab. */
    private static function square(\GdImage $img, int $size): \GdImage
    {
        $fitted = self::fit($img, $size, $size);
        $out = self::canvas($size, $size);
        imagealphablending($out, false);
        imagecopy($out, $fitted, (int) (($size - imagesx($fitted)) / 2), (int) (($size - imagesy($fitted)) / 2), 0, 0, imagesx($fitted), imagesy($fitted));
        imagesavealpha($out, true);
        imagedestroy($fitted);
        return $out;
    }
}
