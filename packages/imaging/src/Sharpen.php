<?php

declare(strict_types=1);

namespace Z77\Imaging;

/**
 * The four sharpening steps. The numbers are the package's, taken from the image lab
 * («bildwerkzeug», `render.php` SHARPEN_SETTINGS) — a change that alters output bytes raises
 * {@see Imaging::PIPELINE}.
 *
 * vips and Imagick compute the same unsharp mask over every colour channel, as Photoshop does:
 * `out = in + amount · (in − blur(sigma))`, threshold 0. `strong` was measured with Imagick on the
 * host against a designer's own Photoshop version (1100 × 1600 tile, 32.1 dB); `light` and `medium`
 * are chosen, not measured. GD has no Gaussian blur: it convolves with a 3 × 3 kernel whose centre
 * weight is {@see gdCentre()} (smaller centre = stronger).
 */
enum Sharpen: string
{
    case None   = 'none';
    case Light  = 'light';
    case Medium = 'medium';
    case Strong = 'strong';

    /** @return array{sigma: float, amount: float}|null the unsharp mask of vips and Imagick; null for None */
    public function unsharp(): ?array
    {
        return match ($this) {
            self::None   => null,
            self::Light  => ['sigma' => 0.5, 'amount' => 0.5],
            self::Medium => ['sigma' => 0.7, 'amount' => 0.9],
            self::Strong => ['sigma' => 0.7, 'amount' => 1.5],
        };
    }

    /** The centre weight of GD's kernel `[[-1,-1,-1],[-1,c,-1],[-1,-1,-1]] / (c − 8)`; null for None. */
    public function gdCentre(): ?int
    {
        return match ($this) {
            self::None   => null,
            self::Light  => 32,
            self::Medium => 20,
            self::Strong => 14,
        };
    }
}
