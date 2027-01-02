# DMS Images and Videos in a Project

**Status:** `[CURRENT]`
**Last updated:** 2026-12-31

Consumer guide for client projects: how to define **image sizes and video sizes** for DMS uploads,
which folder takes what, how a form chooses an element, and how to **display** DMS-managed images and
videos in frontend templates. Framework internals live in `docs/topics/documents.md`; this page is
what a project needs day-to-day.

The workflow:

```text
1  define the types        imageProfilesConfig, videoTypesConfig, passTypesConfig   once, developer
2  say where they apply    folderTypesConfig (folder path → types)      once, developer
3  upload or choose        in the Drive, or in the form's media field   editor
4  render                  mediaSrcset() / mediaVideo() / mediaFile()   developer
```

| File, all in `<project>/override/z77/module/dms/src/App/Config/` | Says |
|---|---|
| `imageProfilesConfig.inc.php` | what an image type **is**: sizes, format, quality, sharpening |
| `videoTypesConfig.inc.php` | what a video type **is**: one finished MP4 per size, `media`, `fit` |
| `passTypesConfig.inc.php` | what a pass-through type **is**: the file kinds it takes unchanged, a size limit |
| `folderTypesConfig.inc.php` | **where** which types are allowed, by folder path |

The framework ships none of the four; the one image type and folder built into it are those of the
[preview pictures](#preview-pictures-of-the-metadata-ogimage). Without `folderTypesConfig` every folder takes every file, as
always. A project from before image types can keep its profiles without `format`; they are assigned
in the Drive (below) and behave as they always did.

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
- `preserveOriginal`, `sharpen`, `format`, `quality` and `label` are profile keys, not variant names.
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

### Video types (`videoTypesConfig`)

A **display video** is part of the page (a slider, a tile): one finished MP4 per configured size, with
a poster each. The server converts nothing, it checks. The file has the same two levels:

```php
<?php
namespace Z77\Module\Dms\App;

return [
    'front' => [                              // partition, as in imageProfilesConfig
        'kachel-video' => [
            'label'   => 'Kachel Video',      // optional: the name on the screen
            'fit'     => 'cover',             // optional: cover | contain
            'mobile'  => ['w' => 550,  'h' => 800,  'media' => '(max-width: 768px)'],
            'desktop' => ['w' => 1100, 'h' => 1600],   // the base: exactly one size without 'media'
        ],
    ],
];
```

| Key | Where | Meaning |
|---|---|---|
| `w`, `h` | size | the slot on the page, both required |
| `media` | size | the CSS media condition this size is for, in lower case, e.g. `(max-width: 768px)`, `(min-resolution: 1.5dppx)`; exactly ONE size has none and serves every other screen |
| `fit` | type | how the page fills the slot (`object-fit`), and with it what a file must bring: |
| | not set | the size's aspect within 1 % and at least its dimensions |
| | `cover` | any aspect, width AND height at least the size's |
| | `contain` | any aspect, at least one side reaches the size's |
| `label` | type | the name on the screen |

- MP4 with **H.264** only. HEVC (many phones) is refused with the hint to export as H.264. Larger than
  the size is welcome (dense screens), there is no upper limit.
- Not every size needs a file; the website then plays another one (see `mediaVideo()`).
- A size name becomes part of the address: lower-case letters, digits, hyphens, a letter first; not
  `s`, `m`, `l`, `xl`, `orig…`, `poster…`.
- A type name must not also be an image profile of the same partition.

### Pass-through types (`passTypesConfig`)

A **pass-through type** takes a file unchanged: no crop, no sizes, nothing computed. For what the other two
families refuse and a page uses all the same: an animated GIF, a film without configured sizes, a Lottie animation.

```php
<?php
// passTypesConfig.inc.php
namespace Z77\Module\Dms\App;

return [
    'content' => [                            // partition, as in the other two files
        'animation' => ['label' => 'Animation', 'ext' => ['gif', 'webp'], 'maxBytes' => 3 * 1024 * 1024],
        'film'      => ['label' => 'Film',      'ext' => ['mp4'],         'maxBytes' => 40 * 1024 * 1024],
    ],
];
```

```php
// folderTypesConfig.inc.php
return [
    'content' => [
        'home/teasers' => ['teaser-bild', 'teaser-video', 'animation'], // pictures and films checked, animations pass
        'kontakt/film' => ['film'],                                     // the film comes in unchecked
    ],
];
```

| Key | Meaning |
|---|---|
| `ext` | required: the file kinds, from a fixed set: `gif`, `webp`, `jpg` (= `jpeg`), `png`, `mp4`, `json` (a Lottie animation, nothing else) |
| `label` | optional: the name on the screen, else the name as words |
| `maxBytes` | optional: the largest file in bytes; absent = the server's upload limit |

**Which file goes where.** The server decides by the content, a person cannot choose:

| File | The folder's list has … | Result |
|---|---|---|
| MP4 | a video type | the video type judges it; what fits no size is refused, it never passes as something else |
| MP4 | no video type, a pass-through type with `mp4` | passes, also in HEVC |
| JPG, PNG, still WebP | an image type | becomes that image type |
| JPG, PNG, still WebP | no image type, a pass-through type of its kind | passes |
| animated GIF or WebP | a pass-through type of its kind | passes |
| still GIF | an image type | refused; upload it as JPG, PNG or WebP |
| still GIF | no image type, a pass-through type with `gif` | passes |
| JSON | a pass-through type with `json` | passes when it is a Lottie animation without script and addresses (below) |

- **A list that claims otherwise is a config error** at the first request: a type with `mp4` beside a video type, one with
  `jpg` or `png` beside an image type, two pass-through types of one list with the same kind. That is why the example has two types.
- **The upload rules stay in force.** The set of kinds is the framework's; `svg`, `html`, `js`, `pdf` and every other extension in `ext`
  is a config error. The file must be what its extension says: text named `.mp4` is refused.
- «Unchanged» means the stored file. The public copy of a picture is without metadata (EXIF, comments), as for every picture; frames and loop stay.
- Moving, replacing: the file must be one the folder takes, as with an upload. In a folder without types an entry that was passed through keeps its type, and a new file must be one of it.
- Give a new pass-through type a name that no image profile had before: stored files are recognised by the name.
- «Neu rechnen» and the command below skip these files.
- Taken out of the list later: the file stays and the page still shows it; the Drive marks it «Typ passt nicht zum Ordner».

**A Lottie animation (`json`)** is a description that a player script draws. It can carry JavaScript and addresses, so the
server reads the whole file before it stores it. At most 2 MB, whatever `maxBytes` says. Refused, never cleaned:

| In the file | Why |
|---|---|
| an expression (`x` with text) | the full player runs it as JavaScript |
| an address: a font's `fPath`, an asset's `u`, a picture that is not embedded, `segments`, a data source, any other text that is an address or holds `url(` | the player would load it. Pictures must be embedded (PNG, JPG, WebP), fonts converted to shapes («glyphs») |
| an HTML element (`tg`) or markup in any text | the HTML renderer creates it |
| a tree deeper than 64 levels, sides above 16384, no Lottie document | |

Sources: the [specification](https://lottie.github.io/lottie-spec/latest/), the [format as exporters write it](https://lottiefiles.github.io/lottie-docs/),
the source of [lottie-web](https://github.com/airbnb/lottie-web), read 2026-12-31. The framework ships **no player** and vouches for none. The project:

- brings one from its own origin, in a build **without expressions** (lottie-web: a `light` build);
- keeps `unsafe-eval` out of the page's CSP;
- gives the form field **no `accept`**: with `image` or `video` a JSON is neither offered nor taken;
- shows it from `mediaFile()` (section b) with its own script.

### Which folder takes which types (`folderTypesConfig`)

Types are assigned in the config only, by the folder's path:

```php
<?php
namespace Z77\Module\Dms\App;

return [
    'front' => [                              // partition => folder path below it => allowed types
        'projekte/*/kachel' => ['kachel-hoch', 'kachel-quer', 'kachel-video'],
        'projekte/*/bilder' => ['projektbild', 'projektvideo'],
        'inhalte/*'         => ['inhaltsbild'],
        'inhalte/shop'      => ['shopbild', 'shopvideo'],
    ],
];
```

Each project has a folder below `projekte`. Its tile is ONE element, a picture (upright or landscape)
or a video, in `projekte/<project>/kachel`; its further pictures and videos lie in
`projekte/<project>/bilder`. The types behind the first line:

```php
// imageProfilesConfig.inc.php
'front' => [
    'kachel-hoch' => ['label' => 'Kachel hochformat', 'format' => 'webp',
        't550'  => ['w' => 550,  'h' => 800],  't1100' => ['w' => 1100, 'h' => 1600]],
    'kachel-quer' => ['label' => 'Kachel querformat', 'format' => 'webp',
        't800'  => ['w' => 800,  'h' => 550],  't1600' => ['w' => 1600, 'h' => 1100]],
],
// videoTypesConfig.inc.php: 'kachel-video' as above
```

What the folders get:

| Folder | Entry that decides | Takes |
|---|---|---|
| `projekte/haus-am-see/kachel` | `projekte/*/kachel` | kachel-hoch, kachel-quer, kachel-video |
| `projekte/haus-am-see/bilder/aussen` | inherits from `…/bilder` | projektbild, projektvideo |
| `projekte/haus-am-see`, `projekte` | none | every file, as always |
| `inhalte/news` | `inhalte/*` | inhaltsbild |
| `inhalte/shop`, `inhalte/shop/taschen` | `inhalte/shop` (beats `inhalte/*`) | shopbild, shopvideo |

**Path rules**

- The path is the folders' **slugs** below the partition, joined by `/`: the same spelling as in
  `mediaSrcset('front/projekte/…')`. `*` stands for exactly one folder; no `**`, no `haus-*`.
- A written-out name beats `*`, compared from the left. Subfolders inherit; an entry of their own
  replaces the list, it does not add to it.
- Only image types (profiles WITH `format`), video types and pass-through types of the same partition may be listed, not
  `default`, `admin` or a profile without `format`. Every mistake stops with an error naming the path.

**What a list does**

- **What is not in it is refused**, on every way in, also a PDF, an SVG, and without a pass-through type a GIF
  or a plain video; also for an importer. The sentence names what the folder takes. Plain files go into a folder without a list.
- **The server picks the type**: a picture by its shape (upright, landscape, square, then the nearest
  aspect), a film by its orientation and the sizes it passes. A person can change the image type in
  «Bild anpassen» and, where several fit equally well, the video type in «Video zuordnen».
- A name is unique in the folder whatever the extension: `see.jpg` and `see.mp4` cannot both be `see`.
- **The path is the key.** A folder that holds files is not renamed or moved when it would get another
  list by that: `projekte/haus-am-see` can be renamed, its `kachel` cannot. An empty folder is free.
- Changing the list later is allowed. Entries whose type is gone carry «Typ passt nicht zum Ordner»;
  pictures follow with the command below, a video stays as it is until someone replaces it.

### A form field for an element with its own folder (`slot`)

The controller knows the element's folder and hands its id to the media field. The person chooses no
folder and no type.

```php
// controller: 'front' is a constant of the project, the names come from the record
$drive = DocumentService::create()->forModule('front');
$slot  = (int) $drive->folder('Projekte', $project->getName(), 'Kachel')->getId();
```

`folder()` finds the subfolders by NAME and creates what is missing. Two things to know:

- `forModule('front')` finds the partition by its **key**. For a partition created by hand, a super user
  first enters the key in the Drive's folder dialog; otherwise a second partition is created.
- A project renamed later would get a second folder. Rename the folder with it, or keep the folder's id on the record.

```php
<?= $this->partial('partials/mediaField', [
    'name'  => 'tile_id',
    'value' => $project->getTileId(),    // the stored document id, or null
    'label' => 'Kachel',
    'slot'  => $slot,                    // resolved by the controller, never read from the request
    'error' => $errors['tile_id'] ?? null,
], 'Z77\\Module\\Dms') ?>
```

The page loads the script `documents/media-field` from `Z77\Module\Dms`.

**The save MUST judge a changed id again.** The browser sends only a number; the picker is the
convenience, this is the gate:

```php
use Z77\Module\Dms\Ui\MediaField;

if ($tileId !== null && $tileId !== $project->getTileId()) {
    $why = MediaField::refusal($tileId, ['slot' => $slot]);   // null = fits
    if ($why !== null) {
        $errors['tile_id'] = 'Kachel: ' . $why;
    }
}
```

It checks that the document exists and the person may read it, that it lies in this folder, has one
of its types (when it has a list) and is delivered publicly (`'public' => false` in field AND check for an internal form).

The folder must deliver publicly (mode `public`, inherited). An entry in `folderTypesConfig` gives it
types; without one it is plain storage: every allowed file is taken as it is, a picture gets the standard
sizes, «Aus dem Drive» offers every still picture. **A missing type line in the window is the sign of a path
that does not match the config** — the picker no longer refuses to open. Without `slot` the field works as
before: `root` and `accept` (`image`, `video` or empty) limit the choice.

### What the picker offers

| Tab | Shows | A choice |
|---|---|---|
| «Hochladen» | the upload zone and what lies in the element's folder | one click puts it into the field; a single fresh upload is chosen at once, and so is a picture that was already there |
| «Aus dem Drive» | pictures from every folder the person may read, only those large enough for a type of this folder (all of them when it has no types) | «Übernehmen» puts a COPY into the element's folder and into the field |

- A field or a folder that takes videos only has no «Aus dem Drive»: the picker shows «Hochladen» alone, without tabs.
- **A field holds one file.** Once one is uploaded or taken from the Drive it is in the field and the picker closes. Several files
  dropped at once are stored; a click then chooses one.
- The switch «Bilder einzeln anpassen» stands on both tabs and is one switch. On: «Bild anpassen» (crop, sharpening) opens first, its
  «Übernehmen» fills the field. Off: the type follows from the shape, the crop is the centre. A picture of the Drive is copied by
  that «Übernehmen» only: closed without it there is no copy. It is not shown where the folder has no image type.
- The original stays where and how it is; the copy brings its alt text and caption. The same picture
  taken twice into one folder is one entry; adjusting it changes it wherever it is used, and the dialog says so.
- A picture uploaded again (same name, same bytes) is not stored twice: the one in the folder goes into the
  field. With «Bilder einzeln anpassen» on, «Bild anpassen» opens for it first. **Its new crop shows wherever
  this picture is used**; the dialog says so. Adjusting takes «verwalten», which the uploader has; without
  it, or when the picture does not fit the field, nothing is chosen and the row says why.
- A folder with a pass-through type shows a third line, «Unverändert: Animation · GIF, WEBP · bis 3 MB». Such a file is stored and
  chosen like any other, without «Bild anpassen» or «Video zuordnen»; it comes by upload only. A field with `accept: image` takes the
  animations, one with `accept: video` the films.
- Videos come by upload only. Several MP4 files dropped together are ONE video; «Video zuordnen» opens.
  If the field already holds a video of this folder, new files add to it.
- Who may write in the element's folder may change any video there that the field holds: add a missing size,
  change the poster, replace or remove a stored size. A replaced or removed file is deleted for good; the
  leading file can be replaced, not removed. Overwriting another video by giving a new one its name takes
  «verwalten» on that video, which its uploader has. In the Drive every change of a stored video takes «verwalten».

### What the Drive shows

- «Dateien hochladen» names the types of the target folder («Bildtyp», «Videotyp», «Unverändert»); «Ordner bearbeiten» shows
  them read-only with the config path. The Drive and the picker follow the same config: it makes no
  difference where a file comes in.
- **«Bild anpassen»**: crop, sharpening, quality, and with several image types the select «Bildtyp».
- **«Video zuordnen» / «Video anpassen …»**: one file per size, checked; the missing sizes named; the
  posters. The browser takes each poster from its file; «Poster ändern» shows every file whole, with one
  slider for all of them. How the page shows the video is your CSS, the backend does not know it.
- Marks at the row: «Ausschnitt automatisch», «Kleiner als Bildtyp», «Grösse Mobile fehlt», «Poster
  fehlt», «Typ passt nicht zum Ordner».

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
- Not recomputed: videos and their posters, a passed-through file, a picture in a folder that lists video types only, and an image too large for the memory limit of
  the PHP that runs the command (listed as `skipped`; its variants stay as they are).
- A picture taken over as it is (section «Taking over the pictures of an existing site») is listed as `kept` and never
  computed, also with `--reencode` and `--id`.
- Run it once after the framework update that introduced progressive JPEG, and after every change
  of `imageVariantQuality`, of a profile's sizes, `q` or `sharpen`, of `folderTypesConfig`, or of a folder's profile.
- Image types are decided by the stored record, not by bytes; `--reencode` recomputes them anyway.
- The trial run also lists folders whose stored profile names a type the config does not give them,
  with the line to write into `folderTypesConfig.inc.php`. Settle those before `--apply`: without the
  line their pictures are recomputed without the type's sizes.

### Keeping old variants in the Drive (`recomputeWaitingImages`)

A picture that does not follow the types of its folder waits: its row carries a mark, and the Drive
recomputes it on a click on «Neu rechnen» or after a folder change. That drops the old variants. A project
whose templates still read the OLD variant names for a stock of pictures switches it off in its
`dmsConfig.inc.php`:

```php
'recomputeWaitingImages' => false,   // default true; a file without the key = on
```

The override replaces the package file as a whole (no merge): add the line to your complete copy.

| With `false` | |
|---|---|
| the bar «… Bilder warten auf neue Fassungen» with «Neu rechnen» | not shown |
| moving a folder, changing a folder's «Bildprofil» | nothing is recomputed, the pictures keep their marks |
| moving one picture | still recomputed when its type does not fit the target folder |
| moving several pictures | each moved one that waits in the target folder is still recomputed, also one that waited before |
| the command above | recomputes as always; do not run it with `--apply` before the templates are switched |

So the old stock is safe as long as nobody moves its pictures one by one or as a selection. An edit with
«Bild anpassen» and a replaced file compute that one picture new, too.

### Migrating an existing project

A folder with mixed content (pictures, PDF, videos of several uses) is not given a list as it is: the
list would refuse the next PDF. Move one use at a time:

1. **Define the types** and list them for NEW subfolders per element (`projekte/*/kachel`,
   `projekte/*/bilder`). The mixed folder keeps no list and goes on as today.
2. **Bring the pictures in**, one of two ways:
   - by hand: open the element's form, «Aus dem Drive», «Übernehmen». The original stays, the copy is
     cropped for its slot («Bilder einzeln anpassen» on: by hand);
   - by a one-off script of the project, for many: `ModuleDrive::saveGenerated()` with the stored
     original's bytes into the new folder (centre crop, marked «Ausschnitt automatisch»), then the new id
     on the record. Videos: `VideoTypeService::store()` with one finished MP4 per size and optional JPEG frames.
3. **Switch the form** to `slot` and `MediaField::refusal()`. An id stored earlier outside the slot may stay:
   it is judged only when it changes. **Switch the template** to `mediaSrcset()` / `mediaVideo()` when the
   pictures are in, with the stored id or with the path in the new folder.
4. **A folder that already holds only pictures of one use** can get its list directly. Then run the
   rebuild as a **trial run first** and read its list; only then `--apply`. Do it on a copy of the
   installation when the site is live: the addresses of the variants change with the format
   (`.jpg` → `.webp`), and there is no redirect for the old ones.
5. Clear away the old files when no record and no page names them.

### Taking over the pictures of an existing site (`ContentAreas::adopt()`)

The media fields of a content page have a fixed folder: `<content partition>/<page slug>/<slot key>`. The framework makes
it with the first file somebody stores there; opening the form or the picker makes nothing. The pictures of
an existing site lie somewhere else. A one-off script of the project moves them there **as they are**:

```php
use Z77\Module\Dms\Content\AreaRefused;
use Z77\Module\Dms\Content\ContentAreas;

$areas = ContentAreas::create();
$areas->adopt(42, 'home', 'slider');    // document 42 → the folder home/slider, unchanged
$areas->adopt(43, 'impressum');         // a content document without a blueprint: no slot
```

```php
// $uses: what the project's script collected from its content documents (all languages, open variants),
// one row per media field: [document id, page slug, slot key]
foreach ($uses as [$id, $slug, $slot]) {
    try {
        $areas->adopt($id, $slug, $slot);
    } catch (AreaRefused $e) {
        echo "{$slug}/{$slot}: {$e->getMessage()}\n";    // nothing was changed for this one; go on
    }
}
```

The call makes the missing folders and asks for no signed-in person. It can run again: what lies there already is
not touched. Take a backup of `data/` first; there is no way back by itself.

| Stays | Changes |
|---|---|
| the id, so the stored blocks stay valid | the public address: `/media/<partition>/home/slider/…`, without a redirect |
| the file, every computed size, the crop, the `?v=` token | the slug, when it is taken in the folder: `foto` → `foto-2` |
| alt text, caption, profile or type | the row in the Drive shows «Alter Stand» |

A page that renders by id (`mediaSrcset($id)`, `mediaVideo($id)`) follows by itself. A path or a `/media/…` address
written into a text or a template (`mediaUrl()` takes a path) must be replaced by the script.

**The mark «Alter Stand».** While it stands, nothing computes the picture: no «Neu rechnen», no move, no changed type
of the folder, no rebuild command. It falls when a person

- chooses the picture in the media field of that folder: it is computed to the folder's type at the click (centre
  crop), and «Bild anpassen» opens for whoever may adjust it. The live page shows the new crop at once wherever this
  picture is used, also when the form is then closed without saving;
- takes over a change in «Bild anpassen», or replaces the file.

In a folder without types the click only chooses the picture; the mark stays. A film is never computed by the server.

**What is refused**, each with the reason and with nothing changed: a page or slot no blueprint declares; a document
that does not exist, lies in the trash, is sealed or under retention; a document that already belongs to another area;
and a picture or film **with a type** the content partition does not know with the same sizes. For the last one,
define the type under the content partition's key too, and leave it in the config as long as pictures «Alter Stand» use
it: the templates read the sizes there. The same holds for a file that passed through: its type must exist under the content
partition's key and take its kind.

**One picture on two pages.** A document belongs to one area. Take it over into the first one; the second one then
gets its own copy, computed new:

```php
use Z77\Module\Dms\Services\SaveRequest;

$drive  = $areas->partition();
$source = $documents->get($id);                    // DocumentService::create()
$copy   = $drive->saveGenerated($drive->read($id), new SaveRequest(
    originalName: $source->getOriginalName(),
    mimeType:     $source->getMimeType(),
    folderId:     $areas->folder('kontakt', 'kopf')->getId(),
));
// then write $copy->getId() into the block of the second page
```

### Preview pictures of the metadata (`og:image`)

The picture a shared link shows is chosen in the backend, per page and language: **Webseiten ›
Metadaten › a page › «Vorschaubild»**. All of them lie in one folder, `SEO › vorschaubilder`
(`/media/seo/vorschaubilder/…`), made with the first picture. Folder and image type (JPG, 1200 × 630)
are built in; neither is defined in the files above, and both names are taken: an image type `preview`
or a folder path `vorschaubilder` of your own in the partition `seo` throws when the config is read.

The first of these that has a picture wins:

1. the page's own, passed by its controller (below),
2. the page's metadata entry, in the page's language, else in the default language,
3. the metadata entry of the start page,
4. `site.image` of the module config.

**Another size** is the one thing a project sets, in its `dmsConfig.inc.php`:

```php
'previewImageSize' => ['w' => 1600, 'h' => 900],
```

Pictures already stored keep their size, and are shown in it, until `dms-rebuild-variants.php` has run.

**A detail page** (one product, one project) has no metadata entry. Its controller passes the picture:

```php
return $this->html([
    'product'      => $product,
    'previewImage' => ['url' => $image['src'], 'width' => $image['width'], 'height' => $image['height'], 'alt' => $image['alt']],
]);
```

`url` is site-relative or absolute, the rest may be missing. `$image` can come from `mediaSrcset($id)`
(`null` when there is none: then leave the key out). Use a JPG or PNG; not every platform reads WebP.

### Upgrade notes

- **Preview pictures (`og:image`) in the metadata need no setup.** Look only when the project
  - overrides `dmsConfig.inc.php` as a whole: add `'seoPreviewImages' => \Z77\Module\Dms\Seo\PreviewImages::class`,
    otherwise the window has no field and the config picture stays;
  - overrides `partials/head/social`: print `$pagePreview->image()` in place of `$site->image*`, as the shipped
    partial does; until then it shows the config picture only;
  - uses `pagePreview` as a context key of its own: rename it, `html()` overwrites it;
  - lets editors edit metadata: give the role `write` on the partition «SEO» in the Drive.
  `site.image` stays as the last fallback.
- **A stock of old pictures whose templates still read the old variant names:** set
  `'recomputeWaitingImages' => false` before an editor finds «Neu rechnen» (section above). Without the
  key nothing changes.
- **Types stand on the path, not on the folder.** The name of a profile with `format` stored in the Drive
  as «Bildprofil» no longer has an effect; the rebuild's trial run and the health check `dms.imaging` list such
  folders with the line to write. Profiles without `format` stay as they are.
- **Pass-through types change nothing until a project defines one.** To use one: write `passTypesConfig.inc.php`, name the type in the
  folder's list, and let the template ask `mediaFile()` after the other two helpers. A film through the picker is limited by the server's
  upload limit (`upload_max_filesize`, `post_max_size`); a larger one is uploaded in the Drive.
- **`label` is a reserved key** of a profile and a video type: a size of that name must be renamed.
- **A project with its own role list for the Drive** (an overridden `backendConfig`) adds, all
  `AuthRole::EDITOR`: `pickCopyAction`, `pickChunkBeginAction`, `pickChunkAppendAction`,
  `pickChunkStatusAction`, `pickChunkStageAction`, `pickChunkAbortAction`, `pickVideoAction`,
  `pickVideoFrameAction`, `pickVideoApplyAction`, `pickVideoDiscardAction` and the six `adjust*` actions
  (`adjustAction`, `adjustApplyAction`, `adjustPreviewAction`, `adjustStageAction`, `adjustFileAction`,
  `adjustDiscardAction`); and `AuthRole::ADMIN`: `chunkStageAction`, `videoAction`, `videoFrameAction`,
  `videoApplyAction`, `videoDiscardAction`.
- **Importers** that write into a listed folder get the same refusals as a person.

**After editing the config:** in dev with `debug: true` it applies immediately; otherwise clear
the cache (any DMS write does it, or the backend cache tool).

---

## b) Displaying DMS images and videos in the frontend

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

- Signature: `mediaSrcset(int|string $document): ?array` — a string is the path as for `mediaUrl()` (names the
  original), an `int` the document's id (see «An element from a form field»).
- Returns `{src, srcset, width, height, alt, caption}`. `srcset` is the `<url> <w>w` list, `src`
  the largest candidate, `width`/`height` its own. `sizes` is yours — the template knows its layout.
- **Image type** (a profile with `format`, recorded on the image): the srcset is the type's sizes, cropped
  to the slot, in the type's output format (`.webp`); the Drive previews are left out.
- **Profile without `format`**: the variants with the original's proportions, as the content block
  — so a template can move to `mediaSrcset()` before its folder becomes an image type.
- Returns **`null`** when the path or id names no image that `/media` hands out (not uploaded, wrong slug,
  not public, inactive, deleted), and for an image-type document whose sizes are missing
  («Fassungen fehlen») — never the original instead. An SVG: `src` = the original, `srcset` = `''`.
- Values are raw: **`e()`-escape every one.** One format per image: no `<picture>`.

### An element from a form field: the helpers take its id

A form field stores the document's **id**. `mediaSrcset()` and `mediaVideo()` take it as it is (an `int`),
with the rules and the answer of the path form. The controller hands `$tileId = $project->getTileId()`:

```php
<?php if ($tileId !== null && ($v = mediaVideo($tileId))): ?>
<video width="<?= e((string) $v['width']) ?>" height="<?= e((string) $v['height']) ?>"
       <?php if ($v['poster']): ?>poster="<?= e($v['poster']) ?>"<?php endif; ?>
       <?php if ($v['fit']): ?>style="object-fit: <?= e($v['fit']) ?>"<?php endif; ?>
       muted autoplay loop playsinline>
    <?php foreach ($v['sources'] as $s): ?>
    <source src="<?= e($s['src']) ?>" type="<?= e($s['type']) ?>"<?php if ($s['media']): ?> media="<?= e($s['media']) ?>"<?php endif; ?>>
    <?php endforeach; ?>
</video>
<?php elseif ($tileId !== null && ($img = mediaSrcset($tileId))): ?>
<img src="<?= e($img['src']) ?>"
     <?php if ($img['srcset'] !== ''): ?>srcset="<?= e($img['srcset']) ?>" sizes="(max-width: 600px) 100vw, 33vw"<?php endif; ?>
     <?php if ($img['width']): ?>width="<?= e((string) $img['width']) ?>" height="<?= e((string) $img['height']) ?>"<?php endif; ?>
     alt="<?= e($img['alt']) ?>" loading="lazy">
<?php endif; ?>
```

- The tile may be either: each helper answers `null` for the other kind, and for a document that is not public.
- The id survives a rename and a move of the file; a path written in a template does not. Use the path
  for a fixed picture of the page (`'front/kacheln/see.jpg'`), the id for what a person chose.
- An `int` is an id, a string always a path: cast an id that comes as text.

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
configured size, see «Video types»). A video in a folder without a list is a plain file: use `mediaUrl()`.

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

- Signature: `mediaVideo(int|string $document): ?array` — a string is the path as for `mediaUrl()` (names
  the original, not a size), an `int` the document's id.
- Returns `{sources: [{src, type, media, width, height, poster}], poster, width, height, fit}`.
- **`sources`** — one per configured size, `media` = its condition from the config. Print them in the
  order given: the browser takes the FIRST that matches, and the size without a condition comes last.
  Among the others the order of the config counts, so write the narrower screen first.
- **`width` / `height`** — the configured size (the slot), not the file's; the top-level values are
  those of the size without a condition. The box itself is your CSS: where the phone's slot has another
  shape, give the `<video>` that shape in a media query (e.g. `width: 100%; aspect-ratio: 9 / 16`).
- **`fit`** — `cover`, `contain` or `null`, for `object-fit`. It is the type's, with one exception: a
  size without a file is handed a stored one, and when that one has another shape in a type without
  `fit`, `fit` is `cover`: the slot stays filled, the sides are cut. A `contain` type stays `contain`,
  the film is shown whole, with bars. So always print it, also for a type without `fit`.
- **`poster`** — a `<video>` takes one address: the top-level one. Each source carries the poster of its
  own file (or `null`); a template that needs the upright one on the phone lays a `<picture>` over
  the video, built from `sources[].poster`.
- `muted`, `autoplay`, `loop`, `controls` are the template's.
- Returns **`null`** when the path or id names no display video that `/media` hands out (not uploaded, not
  public, inactive, deleted, a plain video, an image).
- The browser picks the source once, when the element loads: turning the phone does not swap the file.
- Values are raw: **`e()`-escape every one.**

### `mediaFile()` — a file that passed through

For a document that a **pass-through type** took (`passTypesConfig.inc.php`). A field that may hold any of the three
families asks the three helpers in this order; each answers `null` for what is not its own:

```php
<?php if ($img = mediaSrcset($id)): ?>          <img …>
<?php elseif ($v = mediaVideo($id)): ?>         <video …><source …></video>
<?php elseif ($f = mediaFile($id)): ?>
    <?php if (str_starts_with($f['mime'], 'image/')): ?>
    <img src="<?= e($f['url']) ?>" alt="<?= e($f['alt']) ?>"
         <?php if ($f['width']): ?>width="<?= e((string) $f['width']) ?>" height="<?= e((string) $f['height']) ?>"<?php endif; ?>>
    <?php elseif ($f['mime'] === 'video/mp4'): ?>
    <video src="<?= e($f['url']) ?>" muted autoplay loop playsinline></video>
    <?php elseif ($f['mime'] === 'application/json'): ?>
    <div data-lottie="<?= e($f['url']) ?>" role="img" aria-label="<?= e($f['alt']) ?>"></div> <!-- drawn by the project's player -->
    <?php endif; ?>
<?php endif; ?>
```

- Signature: `mediaFile(int|string $document): ?array` — the id or the path, as for the other two.
- Returns `{url, type, mime, ext, width, height, bytes, alt, caption}`: `type` = the name from `passTypesConfig`, `width` / `height`
  `null` where the file states none. How the file is shown is the template's matter.
- Returns **`null`** for a computed picture, a display video, a plain file in a folder without a list, and everything `/media` does not hand out.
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
- `docs/03-development/folder-key-bauplan.md`, `docs/03-development/video-type-bauplan.md` — build plans of the folder types and video types
- `docs/02-decisions/adr-020-…` (rev. 2026-07-13) — why profiles are partition-namespaced project config
- `docs/03-development/dms-folder-image-profiles-bauplan.md` — build plan + as-built details
