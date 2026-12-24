---
name: statamic-super-sections
description: Scaffold, attach previews, or audit Statamic page sections using the Super Sections package commands.
---

# Statamic Super Sections

Read existing section components, fieldsets and project conventions first. Confirm the package commands with `php artisan list --raw`; for an approved new page section use `php artisan make:page-section QuotePanel --group=<existing-group> --display="Quote Panel" --display-nl="Citaat" --field="quote:textarea:Quote" --field-nl="quote:Citaattekst" --test --no-interaction`. Use `--field=simple_content:simple_content` for the shared fieldset, without labels. Do not use `--force` unless replacing existing generated files is specifically intended. Unsupported fields and article sections need manual implementation.

Complete the Blade layout and behavior tests. Retain the kebab-case `page-section` attribute on the section wrapper. After reviewing the cropped screenshot, attach it with `php artisan sections:attach-preview quote_panel /path/to/preview.png`. Use `--name=folder/name.jpg` only if a different relative image path is needed.

Run `php artisan sections:audit`, fix findings in scope, and rerun. Use `--skip-previews` and `--skip-translations` only when intentionally excluding those checks; report any skipped checks. Do not replace project translations, content, field handles or unrelated sections.
