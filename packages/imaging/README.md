# z77/imaging — image computing core

Crops a picture, converts its colours to sRGB, scales it down, sharpens it in four steps and writes
WebP, JPEG or PNG without metadata — with **vips**, **Imagick** or **GD**, whichever the machine
has, best first. Plain PHP 8.2+, no framework dependency, no config (namespace `Z77\Imaging`).
Developed in the [z77-ch/z77-framework](https://github.com/z77-ch/z77-framework) monorepo
(`packages/imaging`); in z77 the DMS module (`z77/module-dms`) is its caller. Build plan and
decisions: `docs/03-development/image-tool-bauplan.md`, ADR-016 addendum «image tool».

## Use

```php
use Z77\Imaging\{Format, Imaging, Job, Output, Rect, Sharpen};

$result = Imaging::render(new Job(
    source:      '/abs/path/original.jpg',          // read only
    orientation: 6,                                   // EXIF 1..8, read by YOU (the package never reads it)
    crop:        new Rect(x: 0, y: 125, w: 5504, h: 8006), // display orientation; null = whole picture
    outputs: [
        new Output('t1100', width: 1100, height: 1600, format: Format::Webp, quality: 85, sharpen: Sharpen::Strong),
        new Output('t550',  width: 550,  height: 800,  format: Format::Webp, quality: 85, sharpen: Sharpen::Strong),
    ],
    workDir:     '/abs/tmp/dir',                      // must exist; outputs land here as <name>.<ext>
));

$result->engine;          // 'vips' | 'imagick' | 'gd'
$result->engineVersion;   // e.g. '8.16.1'
$result->colourConverted; // false only when GD met a non-sRGB profile
$result->outputs['t1100']->path;   // read it, store it, remove it
```

Before building a job, `Probe::inspect($path)` reads the container (format, stored size, animated,
alpha channel, ICC profile and whether it is sRGB) without decoding and without any image
extension; `Probe::isTransparent($path)` decodes and tells whether a pixel really is transparent
(call it only for an alpha source going into JPEG). `Engines::best(Format ...)` names the engine a
job without `engine` will use.

## Rules the package keeps

| Rule | |
|---|---|
| Sources | Still JPEG, PNG, WebP — by content. GIF, SVG, animated WebP / APNG: `UnsupportedSource`. |
| Limits | Above 150 MP or a side above 65 535 px: refused from the header, before any decode. A WebP output side above 16 383 px: `InvalidJob`. GD estimates its bitmaps against `memory_limit` first. |
| Geometry | `width` only = the crop's aspect. `width` + `height` must show the crop's aspect within 1 px. Never enlarged: larger than the crop = the crop's size. |
| Values | The caller gives quality (1–100, JPEG and WebP; none for PNG) and sharpening — no defaults, no curves. |
| Pipeline | load → orient → crop → 16 to 8 bit → sRGB (embedded profile → bundled `res/srgb.icc`, relative intent; untagged = sRGB) → per output: resize (Lanczos 3, colours weighted by opacity) → sharpen (opacity untouched, pixels beside transparent ones skipped) → encode → work dir. One decoded master per job. |
| Encoders | JPEG progressive 4:4:4; WebP effort 5 with smart subsampling (vips: one retry at effort 2 without it, noted); PNG level 6, 8 bit. |
| Metadata | Every engine is told to write none; JPEG outputs are cleaned of COM / APPn (GD always writes a comment). Outputs are untagged sRGB. The GUARANTEE belongs to the caller's strip pass (module-dms `ImageMetadataStripper`). |
| Orientation | Only the job's value is applied — no autorotate, no `autoOrient`. |
| Determinism | Same engine, same version, same job → same bytes. `Imaging::PIPELINE` rises when the package's own change alters bytes. |
| Failure | `ImagingException` subclasses: `UnsupportedSource`, `FormatNotSupported`, `InsufficientMemory`, `EncodeFailed`, `InvalidJob`. No half set: on failure the outputs already written are removed. |

## Sharpening

| Step | vips and Imagick: unsharp mask over all colour channels, `out = in + amount · (in − blur)`, threshold 0 | GD: 3 × 3 kernel centre |
|---|---|---|
| `none` | — | — |
| `light` | sigma 0.5, amount 0.5 | 32 |
| `medium` | sigma 0.7, amount 0.9 | 20 |
| `strong` | sigma 0.7, amount 1.5 | 14 |

vips builds the mask from `gaussblur` with `min_ampl 0.0001` and `precision float` (its defaults cut
the mask to one pixel at sigma 0.5); libvips' own `sharpen` is not used — it changes the lightness
only and leaves colours dull. The rule «sharpen only when really scaled down» is the caller's.

## Engines

| Engine | Counts when | Notes |
|---|---|---|
| vips | the `vips` extension's function API is loaded and libvips has `icc_transform` (lcms) | intermediate `.v` files in the work dir (about 3–4 bytes per pixel of the crop); no mozjpeg options are sent |
| Imagick | `imagick` is loaded and ImageMagick lists the `lcms` delegate | resource limits per job; from 24 MP the pixel cache goes to disk (`temporary-path` = work dir); a progressive JPEG that runs out of memory is written baseline (noted) |
| GD | always as the last resort | no colour conversion (`colourConverted` false for a non-sRGB profile), its own resampling (not Lanczos 3), JPEG chroma 4:2:0 |

No `exec`, no `proc_open` — extensions only.

**Verified where:** the GD engine, job validation, geometry, the container reader and engine
selection run on a GD-only machine (`tests/imaging.php` in the monorepo). **The vips and Imagick
paths were written without either library at hand** and are verified only by the host run of
`tests/engines.php`:

```
php84 engines.php            # every available engine, small fixtures
php84 engines.php --big      # plus 45 MP JPEG / WebP and three outputs from one master, time and memory per engine
```

`tests/` is not part of the Composer dist (`export-ignore`).

## `res/srgb.icc`

LittleCMS's built-in sRGB profile, generated locally (Pillow `ImageCms.createProfile('sRGB')`,
LittleCMS), not downloaded; the profile carries «No copyright, use freely». The same file as in the
image lab it was measured with.

## Licence

MIT — see `LICENSE`.
