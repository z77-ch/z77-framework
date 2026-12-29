# DMS Images in a Project

**Status:** `[CURRENT]`
**Last updated:** 2026-12-29

Consumer guide for client projects: how to define **image sizes** for DMS uploads and how to
**display** DMS-managed images in frontend templates. Framework internals live in
`docs/topics/documents.md`; this page is what a project needs day-to-day.

The workflow in one line:

```text
define profiles (config, once)  →  give them to folders (types: config; old profiles: Drive)
  →  upload images (Drive)      →  render them (mediaUrl / mediaImage / mediaSrcset in templates)
```

---

## a) Image-size config (`imageProfilesConfig`)

### Where

ONE file, in the **project's override tree** (the framework ships none):

```text
<project>/override/z77/module/dms/src/App/Config/imageProfilesConfig.inc.php
```

### Why there

- Image sizes are **project-specific content decisions**, not framework code — they belong to
  the project, and the override tree is the project's place to provide module config
  (FileFinder resolves `override/...` BEFORE `vendor/...`, first match wins, no merge).
- It lives under `module/dms` because the DMS consumes it (upload → resize), across all
  partitions — not under `module/frontend` or any other single module.

### Structure

Two levels: **partition → profile → sizes**. The partition key is the top-level Drive folder's
`key` — or its **slug** when the folder was created by hand in the Drive (no key needed).

```php
<?php
namespace Z77\Module\Dms\App;

return [
    'front' => [                              // partition (top folder under the Drive root)
        'default' => [                        // fallback for folders WITHOUT an assignment
            'w1600' => ['w' => 1600],
            'w800'  => ['w' => 800],
        ],
        'slider' => [                         // a named profile — assign it to a folder
            'sharpen' => false,               // optional: no sharpening for this profile (see below)
            'mobile'  => ['w' => 768],
            'tablet'  => ['w' => 1280],
            'desktop' => ['w' => 1920],
        ],
    ],
];
```

Variant spec fields:

| Key | Required | Meaning |
|---|---|---|
| `w` | yes | target width in px (also the `srcset` width) |
| `h` | no | target height; without it the image scales proportionally |
| `fit` | no | `contain` (letterbox, default) or `cover` (crop to fill) — only meaningful with `w` + `h` |
| `q` | no | quality of THIS variant, an integer from 1 to 100, for JPEG and WebP; without it the installation's value applies (see «Quality» below) |

Rules:

- Profile name **`default`** is reserved as the per-partition fallback.
- Profile name **`admin`** is forbidden — it is the framework-fixed tool profile.
- `preserveOriginal`, `sharpen`, `format` and `quality` are profile keys, not variant names.
- Variant names: `[a-z0-9_-]`. Avoid `s` and `m` (used by the framework tool sizes).
- Generation is **downscale-only** (never upscales) and keeps the source format. JPEG variants are
  written progressive.

### Quality

One value for the installation, one optional deviation per variant:

| Level | Where | Example |
|---|---|---|
| installation | `imageVariantQuality` in the project's `dmsConfig.inc.php` (default 90) | `'imageVariantQuality' => 82,` |
| one variant | `q` on the variant in `imageProfilesConfig.inc.php` | `'w1400' => ['w' => 1400, 'q' => 78],` |

- Applies to JPEG and WebP. PNG and GIF are lossless and ignore it.
- An integer from 1 to 100. Anything else (`'78'`, `0.78`, `0`, `120`) stops the upload with an
  error naming the key — it is never silently corrected.
- Without either setting the quality is 90, as before.
- `dmsConfig.inc.php` is overridden as a whole file (the first one found wins, nothing is merged):
  a project that has its own copy adds the key there.
- A lower quality applies to new uploads. For the images already stored, see «Recomputing the
  variants of stored images».

### Sharpening

After the downscale every variant is sharpened slightly. That keeps detail crisp, and it costs
weight: about 40 % of a variant's bytes. A profile switches it off for all its variants:

```php
'slider' => [
    'sharpen' => false,
    'w1400'   => ['w' => 1400, 'q' => 78],
],
```

- A switch of the PROFILE, `true` or `false` (default `true`). On a single variant it is an error.
- Worth trying for large photos; keep it on for small images, text and line art.
- Like the quality it applies to new uploads; stored images follow with the command below.

### Image types (`format`)

A profile that names an output `format` is an **image type**: its sizes are written in that format
(JPG, WebP or PNG), cropped to the type's aspect and sharpened in one of four steps. Everything
above about quality and sharpening applies to profiles WITHOUT `format` only; they stay exactly as
they are.

Quality and sharpening come from three levels — the lower wins:

| Level | Where | Example |
|---|---|---|
| 1 installation | `imageTypeDefaults` in the project's `dmsConfig.inc.php` | `'imageTypeDefaults' => ['quality' => ['jpg' => 60, 'webp' => 75], 'sharpen' => 'medium'],` |
| 2 image type | `quality` per format and `sharpen` on the profile | `'quality' => ['jpg' => 80], 'sharpen' => 'strong',` |
| 3 one image | chosen by a person with «Bilder einzeln anpassen» in the Drive, stored on the document | — |

```php
'front' => [
    'tile' => [                               // an image type: 'format' makes it one
        'format'  => 'webp',                  // jpg | webp | png
        'quality' => ['jpg' => 80],           // optional, per lossy format; omitted = level 1
        'sharpen' => 'strong',                // optional: none | light | medium | strong; omitted = level 1
        't550'    => ['w' => 550,  'h' => 800],
        't1100'   => ['w' => 1100, 'h' => 1600],
    ],
    'gallery' => [                            // width only = free aspect
        'format' => 'webp',
        'g1300'  => ['w' => 1300],
        'g3300'  => ['w' => 3300],
    ],
],
```

- Without `imageTypeDefaults` in the project's `dmsConfig.inc.php` the base is JPG 60, WebP 75,
  sharpening `medium`. If the key is there, it names both `jpg` and `webp` and the step.
- `quality` on a type may name a format that is not its `format` (`['jpg' => 80]` on a WebP type):
  it applies when a person switches one image to that format. PNG is lossless and takes none.
- All sizes with `h` must share one aspect (within 1 %) — that is the type's aspect; sizes
  without `h` follow it. They are cropped to it, so `fit` may be left out or `cover`.
- Checked strictly when the config is read; each of these stops with an error naming the key:
  a format other than `jpg` / `webp` / `png`, a quality that is no integer from 1 to 100, a
  quality for `png`, `sharpen` as `true` / `false` or an unknown step, two aspects, `fit` `contain`
  with `h`, `q` or `format` on a size (the type sets them once), `preserveOriginal`.
- There is no automatic quality by image size. Pick it per type:

> **Guidance (lab measurements):** small image types (long edge up to about 1600 px) should set
> `'quality' => ['jpg' => 80]` — at the base 60 a 1100 × 1600 tile showed fringes around small
> text. WebP 75 sufficed at every measured size. JPG without mozjpeg (as on the usual hosting) is
> 13–47 % heavier than a commercial optimiser at the same level, WebP is on par — so `webp` is the
> usual `format`.

### Assigning image types and video types to folders (`folderTypesConfig`)

A type is assigned in the config, by the folder's path. The file lies beside the other two:

```text
<project>/override/z77/module/dms/src/App/Config/folderTypesConfig.inc.php
```

```php
return [
    'front' => [                              // the partition, as in imageProfilesConfig
        'projekte/*/kachel' => ['kachel-hoch', 'kachel-quer', 'kachel-video'],
        'projekte/*/bilder' => ['projektbild'],
        'inhalte/*'         => ['inhaltsbild'],
        'inhalte/shop'      => ['shopbild'],  // the written-out name beats the *
    ],
];
```

- The path is the folders' slugs below the partition; `*` stands for exactly one folder. Subfolders
  inherit the list, an entry of their own replaces it.
- The names are image types (`imageProfilesConfig`, with `format`) and video types
  (`videoTypesConfig`) of the same partition. A profile without `format`, `default` and `admin`
  cannot be listed; every mistake stops with an error naming the path.
- **What is not in the list is refused** in that folder, also a PDF, an SVG or a GIF. The type of a
  file is chosen by the server: a picture by its shape (upright, landscape, square, then the nearest
  aspect), a film by its orientation and the sizes it passes.
- **The path is the key.** A folder that holds files is not renamed or moved when it would get another
  list by that; `projekte/haus-am-see` can be renamed, its `kachel` cannot. An empty folder is free.
- Changing the list later is allowed: entries whose type is gone carry «Typ passt nicht zum Ordner»,
  pictures follow with the command below.
- A folder without a list takes every file, as always.
- **A readable name:** a type may carry `'label' => 'Kachel hochformat'` in `imageProfilesConfig` or
  `videoTypesConfig`. The screens and the refusals then show it instead of the type's name; the key in the lists stays the name.

### A form field for an element with its own folder

The controller knows the element's folder and hands its id to the media field. The picker then opens
on that folder with two tabs, «In diesem Ordner» (upload) and «Aus dem Drive» (a copy of a stored
picture that fits):

```php
<?= $this->partial('partials/mediaField', [
    'name'  => 'image_id',
    'value' => $tile->getImageId(),
    'label' => 'Kachel',
    'slot'  => $tileFolderId,        // resolved by the controller, never read from the request
    'error' => $errors['image_id'] ?? null,
], 'Z77\\Module\\Dms') ?>
```

The save judges a changed id again. The browser sends only a number:

```php
if ($imageId !== null && $imageId !== $tile->getImageId()) {
    $why = MediaField::refusal($imageId, ['slot' => $tileFolderId]);   // null = fits
    if ($why !== null) {
        $errors['image_id'] = 'Kachel: ' . $why;
    }
}
```

The page loads the script `documents/media-field` from `Z77\Module\Dms`. A folder without an entry in
`folderTypesConfig` is refused in the picker with its path. Without `slot` the field works as before.

### Assigning a profile without `format` to a folder

In the Drive (backend → Dokumente): edit the folder → field **"Bildprofil"** → pick the profile
→ save. The assignment **inherits to all subfolders** (like the delivery mode), so one
assignment on `front/slider` covers `slider/home/main` etc. Folders without an assignment fall
back to the partition's `default` profile; a partition without a config block yields only the
framework tool sizes.

### What an upload produces

For an image uploaded into a profiled folder:

```text
original  +  your profile variants (e.g. mobile/tablet/desktop)  +  s (160) + m (480)
```

`s`/`m` are the Drive's own list-thumbnail and preview sizes — always generated, framework-fixed.
Without any project profile the full framework ladder `s/m/l/xl` (160/480/1024/2048) is generated
instead.

**Not retroactive by itself:** changing sizes, quality or assignments affects FUTURE uploads only.
The images already stored follow with the command below — no new upload needed.

### Recomputing the variants of stored images

From the project root:

```text
php vendor/z77/module-dms/bin/dms-rebuild-variants.php            trial run: lists what would change, writes nothing
php vendor/z77/module-dms/bin/dms-rebuild-variants.php --apply    writes the changed variants
php vendor/z77/module-dms/bin/dms-rebuild-variants.php --id=42    one document only (with or without --apply)
```

- Every live image is recomputed from its stored original by the rules as they stand now: the
  folder's types or profile, the quality, progressive JPEG. Originals, addresses and access stay.
- It compares bytes: a second `--apply` reports every image as `unchanged` and writes nothing.
- The public address of a variant keeps its path; its `?v=` token changes when — and only when —
  the variant's bytes changed, so a browser that cached the old file for a year fetches the new one.
- Not recomputed: the poster variants of a video, and an image too large for the memory limit of
  the PHP that runs the command (listed as `skipped`; its variants stay as they are).
- Run it once after the framework update that introduced progressive JPEG, and after every change
  of `imageVariantQuality`, of a profile's sizes, `q` or `sharpen`, of `folderTypesConfig`, or of a folder's profile.
- The trial run also lists folders whose stored profile names a type the config does not give them,
  with the line to write into `folderTypesConfig.inc.php`. Settle those before `--apply`: without the
  line their pictures are recomputed without the type's sizes.

**After editing the config:** in dev with `debug: true` it applies immediately; otherwise clear
the cache (any DMS write does it, or the backend cache tool).

---

## b) Displaying DMS images in the frontend

### Prerequisite: the document must be public

Only documents whose **effective delivery mode is `public`** are served under `/media` (set the
mode on the folder once — e.g. `front` → `public` — and it inherits). `mediaUrl()` and
`mediaImage()` build URLs blindly: a non-public document yields a URL that 404s. `mediaSrcset()`
checks it and returns `null` instead.

### `mediaUrl()` — just the URL

```php
<img src="<?= e(mediaUrl('front/imgs/logo.png')) ?>" alt="Logo">
<img src="<?= e(mediaUrl('front/slider/home/main/hero.jpg', 'desktop')) ?>" alt="">
```

- Signature: `mediaUrl(string $path, ?string $variant = null): ?string`
- `$path` = the structural **slug path**: `partition/folder…/file.ext` — slugs as shown in the
  Drive, NOT the raw upload filename (umlauts etc. are slugified).
- `$variant` = a variant name of the document (`desktop`, `mobile`, `s`, …); `null` = original.
- Returns the public URL **with content-version token** (`/media/…?v=abc12345` — safe for
  long-lived browser caching; the token changes when the bytes of THIS file change: the original's
  with a replaced upload, a variant's also when the variants are recomputed), or **`null`** when the
  path does not resolve. **Always null-guard and `e()`-escape.**

### `mediaImage()` — URL + alt/caption/dimensions

For real content images use `mediaImage()` — it also delivers the localized image texts
maintained in the Drive (edit modal → "Bildtexte", per language):

```php
<?php $img = mediaImage('front/slider/home/main/hero.jpg', 'desktop'); ?>
<?php if ($img): ?>
<figure>
    <img src="<?= e($img['url']) ?>"
         alt="<?= e($img['alt']) ?>"
         width="<?= e($img['width']) ?>" height="<?= e($img['height']) ?>"
         loading="lazy">
    <?php if ($img['caption'] !== ''): ?>
    <figcaption><?= e($img['caption']) ?></figcaption>
    <?php endif; ?>
</figure>
<?php endif; ?>
```

- Signature: `mediaImage(string $path, ?string $variant = null): ?array`
- Returns `{url, alt, caption, width, height}` or `null`. `alt`/`caption` are already resolved
  to the current request language (with default-language fallback). `width`/`height` match the
  **requested variant** — the variant's own pixel size (e.g. `desktop` → the desktop variant's
  `w`/`h`); for the original (`$variant === null`) they are the original dimensions. So the
  `<img width height>` always matches the delivered image (correct aspect ratio, no CLS).

### `mediaSrcset()` — a responsive `<img>` (srcset)

The template twin of the `media-image` content block: the same srcset candidates, the localized
texts, the size of `src`. Use it for content images in project templates.

```php
<?php if ($img = mediaSrcset('front/kacheln/see.jpg')): ?>
<figure>
    <img src="<?= e($img['src']) ?>"
         <?php if ($img['srcset'] !== ''): ?>srcset="<?= e($img['srcset']) ?>" sizes="(max-width: 600px) 100vw, 33vw"<?php endif; ?>
         <?php if ($img['width']): ?>width="<?= e((string) $img['width']) ?>" height="<?= e((string) $img['height']) ?>"<?php endif; ?>
         alt="<?= e($img['alt']) ?>" loading="lazy" decoding="async">
    <?php if ($img['caption'] !== ''): ?>
    <figcaption><?= e($img['caption']) ?></figcaption>
    <?php endif; ?>
</figure>
<?php endif; ?>
```

- Signature: `mediaSrcset(string $path): ?array` — `$path` as for `mediaUrl()` (names the original).
- Returns `{src, srcset, width, height, alt, caption}`. `srcset` is the `<url> <w>w` list, `src`
  the largest candidate, `width`/`height` its own. `sizes` is yours — the template knows its layout.
- **Image type** (a profile with `format`, recorded on the image): the srcset is the type's sizes, cropped
  to the slot, in the type's output format (`.webp`); the Drive previews are left out.
- **Profile without `format`**: the variants with the original's proportions, as the content block
  — so a template can move to `mediaSrcset()` before its folder becomes an image type.
- Returns **`null`** when the path names no image that `/media` hands out (not uploaded, wrong slug,
  not public, inactive, deleted), and for an image-type document whose sizes are missing
  («Fassungen fehlen») — never the original instead. An SVG: `src` = the original, `srcset` = `''`.
- Values are raw: **`e()`-escape every one.** One format per image: no `<picture>`.

### Responsive slider example (srcset by hand)

```php
<?php $img = mediaImage('front/slider/home/main/hero.jpg'); ?>
<?php if ($img): ?>
<img src="<?= e(mediaUrl('front/slider/home/main/hero.jpg', 'desktop')) ?>"
     srcset="<?= e(mediaUrl('front/slider/home/main/hero.jpg', 'mobile')) ?> 768w,
             <?= e(mediaUrl('front/slider/home/main/hero.jpg', 'tablet')) ?> 1280w,
             <?= e(mediaUrl('front/slider/home/main/hero.jpg', 'desktop')) ?> 1920w"
     sizes="100vw"
     alt="<?= e($img['alt']) ?>"
     width="<?= e($img['width']) ?>" height="<?= e($img['height']) ?>">
<?php endif; ?>
```

To render a whole folder as a slider (all images of `front/slider/home/main`), list the folder's
documents via the DMS API in the controller — `DocumentService::create()->listByFolder($id)`, which
returns them in the editor's order (`sortKey`, arranged by drag & drop in the Drive) — and hand the
slug paths to the template AS IS (no re-sort by name); the template stays on `mediaUrl`/`mediaImage`.

### `mediaVideo()` — a display video

For a video in a folder that lists a **video type** (`videoTypesConfig.inc.php`, one finished MP4 per
configured size; assigned as above). A video in a folder without a list is a plain file: use `mediaUrl()`.

```php
<?php if ($v = mediaVideo('front/slider/see.mp4')): ?>
<video width="<?= e((string) $v['width']) ?>" height="<?= e((string) $v['height']) ?>"
       <?php if ($v['poster']): ?>poster="<?= e($v['poster']) ?>"<?php endif; ?>
       <?php if ($v['fit']): ?>style="object-fit: <?= e($v['fit']) ?>"<?php endif; ?>
       muted autoplay loop playsinline>
    <?php foreach ($v['sources'] as $s): ?>
    <source src="<?= e($s['src']) ?>" type="<?= e($s['type']) ?>"<?php if ($s['media']): ?> media="<?= e($s['media']) ?>"<?php endif; ?>>
    <?php endforeach; ?>
</video>
<?php endif; ?>
```

- Signature: `mediaVideo(string $path): ?array` — `$path` as for `mediaUrl()` (names the original,
  not a size).
- Returns `{sources: [{src, type, media, width, height, poster}], poster, width, height, fit}`.
- **`sources`** — one per configured size, `media` = its condition from the config. Print them in the
  order given: the browser takes the FIRST that matches, and the size without a condition comes last.
  Among the others the order of the config counts, so write the narrower screen first.
- **`width` / `height`** — the configured size (the slot), not the file's; the top-level values are
  those of the size without a condition. The box itself is your CSS: where the phone's slot has another
  shape, give the `<video>` that shape in a media query (e.g. `width: 100%; aspect-ratio: 9 / 16`).
- **`fit`** — `cover`, `contain` or `null`, for `object-fit`. It is the type's, with one exception: in a type
  without `fit`, when
  a size has no file, a stored one is handed out for it, and if that one has another shape, `fit` is
  `cover` — the slot stays filled, the sides are cut. A `contain` type stays `contain`: the stand-in is shown whole, with bars.
  So always print it, also for a type without `fit`.
- **`poster`** — a `<video>` takes one address: the top-level one. Each source carries the poster of its
  own file (or `null`); a template that needs the upright one on the phone lays a `<picture>` over
  the video, built from `sources[].poster`.
- `muted`, `autoplay`, `loop`, `controls` are the template's.
- Returns **`null`** when the path names no display video that `/media` hands out (not uploaded, not
  public, inactive, deleted, a plain video, an image).
- The browser picks the source once, when the element loads: turning the phone does not swap the file.
- Values are raw: **`e()`-escape every one.**

### Do NOT

- Do not assemble `/media/...` URLs by hand (no `?v=` token → stale browser caches after a
  file replace).
- Do not read `alt` maps or resolve languages in the template — `mediaImage()` / `mediaSrcset()` do it.
- Do not build a srcset of an image type by hand from `mediaUrl()` variant names — `mediaSrcset()`
  knows which sizes belong to the type and returns `null` when one is missing.
- Do not call `DocumentService::resolve()`/`publicUrl()` directly in a template.
- Do not point `<img>` at the original of a huge photo — use a variant.

---

## See also (framework internals)

- `docs/topics/documents.md` — full DMS topic: rules, delivery model, ACL, profiles engine
- `docs/02-decisions/adr-020-…` (rev. 2026-07-13) — why profiles are partition-namespaced project config
- `docs/03-development/dms-folder-image-profiles-bauplan.md` — build plan + as-built details
