# Statamic Super Sections

Reusable Laravel Blade component primitives for rendering Statamic section rows from pages, articles, Bard sets, replicators, and similar structured content.

## Installation

```bash
composer require superinteractive/statamic-super-sections
```

The addon is discovered automatically by Laravel and Statamic.

## Rendering Sections

Render page and article section rows with the package-provided collection components:

```blade
<x-super::page-sections :sections="$sections" />
<x-super::article-sections :sections="$sections" />
```

Attributes passed to the collection component are applied to the wrapper `<div>`:

```blade
<x-super::page-sections :sections="$sections" class="space-y-12" />
```

The `super::` namespace applies only to the package-owned collection wrappers. Individual section components remain app-owned, class-backed Blade components:

```text
App\View\Components\PageSections\Hero
App\View\Components\ArticleSections\Text
```

Child component names stay un-namespaced:

```text
page-sections.hero
article-sections.text
```

## Scaffold and audit page sections

The generator creates app-owned classes, Blade views and Statamic fieldsets, and registers the set under an **existing group** in `resources/fieldsets/page_sections.yaml`. Article sections are intentionally manual because their Bard fieldset and insertion rules vary by project.

```bash
php artisan make:page-section QuotePanel \
  --group=storytelling --display="Quote Panel" --display-nl="Citaat" \
  --field="quote:textarea:Quote" --field-nl="quote:Citaattekst" --test

php artisan sections:attach-preview quote_panel /path/to/preview.png
php artisan sections:audit
```

- Use a class name or snake-case handle. Interactive mode requests missing inputs; automation should pass all options and `--no-interaction`.
- Supported field types: `text`, `textarea`, `toggle`, `super_link`, `assets`, and `simple_content`. Use `--field=simple_content:simple_content` to import the existing fieldset without redundant labels. Install Super Link and define the assets container before generating fields that use them.
- Use `--test` to scaffold a Pest behavior test. Finish the actual component layout and extend its tests before use. `--force` replaces generated files only when explicitly selected; do not use it to move a registered set between groups. Failed scaffolds roll back file changes.
- Labels are stored as collision-safe `cms.*` JSON translation keys. This keeps generic application and Statamic controls independent. Provide English and Dutch labels. The package supplies these CMS labels to regional Dutch and other locale catalogs without changing the locale or core translations.
- Every page-section wrapper uses `page-section="quote-panel"` (kebab case). This lets the preview workflow select the rendered section. A `container` CSS class is not required by the audit.
- Register direct-use, non-CMS section components in `config/super-sections.php` as `['template_sections' => ['footer_panel']]` so the audit does not require CMS sets for them.
- `sections:attach-preview` accepts a local screenshot, compresses it to JPEG, and stores the registered relative path (optionally specify `--name=folder/quote-panel.jpg`). Replacing the same section's registered preview clears its Glide cache; another section's preview cannot be overwritten.
- `sections:audit --skip-previews` skips image registration and storage checks; `--skip-translations` skips translation checks but still resolves imported fieldsets and performs structural checks. The audit is page-section-specific, not a global CMS audit.

For Laravel Boost, opt into `superinteractive/statamic-super-sections` in the project's `boost.json` package list and run the project's normal Boost update so agents can discover the package skill.

## Set Preview Images

Statamic 6+ only. On Statamic 5 the package does not change set previews.

Put the preview images in `resources/set-previews/`. Refer to them by filename in the set's `image:` key:

```yaml
sets:
  hero:
    image: hero-page-section.jpg
```

The package registers a `set_previews` disk with root `resources/set-previews`, unless the project already defines that disk. The commands support a project-defined root and relative subfolders on this disk. It also sets `statamic.assets.set_preview_images` to the `set_previews` container. Keep that setting package-owned; define the disk in the project only when a custom root is needed.

The project keeps the container. With the file container driver, put this in the asset containers directory, for example `resources/_statamic/asset-containers/set_previews.yaml`:

```yaml
title: "Set Previews"
disk: set_previews
allow_uploads: false
allow_downloading: false
allow_renaming: false
allow_moving: false
create_folders: false
sort_by: basename
sort_dir: asc
```

### Eloquent asset driver

When `statamic.eloquent-driver.assets.driver` is `eloquent`, the package replaces the Eloquent driver's asset repository. Preview images then load from the disk and never need database rows, so do not run `statamic:eloquent:sync-assets` for them. All other containers still use the Eloquent driver.

The package replaces only the driver's own repository. If the project or another addon binds its own asset repository, the package leaves it in place. Make that repository extend `SuperInteractive\StatamicSuperSections\Assets\AssetRepository`, so preview images still load without database rows:

```php
use SuperInteractive\StatamicSuperSections\Assets\AssetRepository as SectionsAssetRepository;

class AssetRepository extends SectionsAssetRepository
{
    // Project overrides.
}
```

A repository that does not extend it serves preview images only when they have database rows.

### File asset driver

Statamic writes metadata files next to the images the first time a preview loads. Add this to `.gitignore`:

```gitignore
/resources/set-previews/.meta
```

### Permissions

Every Control Panel user has the `view` ability on files in the preview container, so roles need no `view set_previews assets` permission. `view` also allows viewing a file's details and downloading it, even with `allow_downloading: false`. Users still need `access cp`. All other abilities and containers keep their normal permissions.

## Local Development

When developing this package with the Super Statamic Starter Kit source app, work from the package repository:

```bash
cd Packages/statamic-super-sections
```

## Field Resolver Conventions

`SectionFieldResolver` keeps Statamic values close to their native form until a section component asks for a specific normalized value.

Field handles are passed to Blade section components as Laravel-compatible attributes:

- `button_text` becomes `button-text`, which maps to `$buttonText`.
- `column_1` becomes `column1`, which maps to `$column1`.
- `hero_image_2` becomes `hero-image2`, which maps to `$heroImage2`.

Repeatable rows are filtered only when every value is blank. `null`, `false`, empty strings, whitespace-only strings, and empty arrays are blank. `0` and `"0"` are filled values and are preserved.

## Link Href Policy

Link URLs are trimmed before output. Relative paths, anchors, and the schemes http, https, mailto, and tel are allowed.

The resolver rejects blank hrefs, protocol-relative URLs, control characters, and schemes outside the allowlist such as `javascript:`, `data:`, and `sms:`.

This is an allowlist for safe editorial href output, not a full URL validator. Projects that need additional schemes should extend the addon with an explicit configuration surface before allowing those schemes.
