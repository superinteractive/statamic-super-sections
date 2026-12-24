<?php

declare(strict_types=1);

namespace SuperInteractive\StatamicSuperSections\Support;

use Illuminate\Support\Facades\Lang;
use Statamic\Facades\Fieldset;
use Throwable;

class CmsMetadata
{
    private const array LABEL_KEYS = ['title', 'display', 'instructions', 'placeholder', 'label', 'instructions_append', 'instructions_prepend', 'add_row', 'input_label'];

    private const array CONTENT_KEYS = ['default', 'validate', 'if', 'unless', 'hide', 'show'];

    public function issues(array $schema, string $path, array $imports = [], bool $checkTranslations = true): array
    {
        $issues = [];

        foreach ($schema as $key => $value) {
            $location = "{$path}.{$key}";

            // These are maps of handles, not field settings. A group or set
            // called "default", "show" or "hide" must still be inspected.
            if (in_array($key, ['sets', 'sections', 'groups'], true) && is_array($value)) {
                foreach ($value as $handle => $definition) {
                    if (is_array($definition)) {
                        $issues = [...$issues, ...$this->issues($definition, "{$location}.{$handle}", $imports, $checkTranslations)];
                    }
                }

                continue;
            }

            if (in_array($key, self::CONTENT_KEYS, true)) {
                continue;
            }

            if ($key === 'import' && is_string($value)) {
                if (in_array($value, $imports, true)) {
                    $issues[] = "{$location}: circular fieldset import {$value}";

                    continue;
                }

                try {
                    $fieldset = Fieldset::find($value);
                    if (! $fieldset) {
                        $issues[] = "{$location}: missing fieldset {$value}";

                        continue;
                    }
                    $contents = $fieldset->contents();
                    if (empty($contents['fields']) && empty($contents['sections'])) {
                        $issues[] = "{$location}: empty fieldset {$value}";

                        continue;
                    }
                    $issues = [...$issues, ...$this->issues($contents, "{$path}.import({$value})", [...$imports, $value], $checkTranslations)];
                } catch (Throwable) {
                    $issues[] = "{$location}: invalid fieldset {$value}";
                }
            } elseif ($checkTranslations && in_array($key, self::LABEL_KEYS, true) && is_string($value) && mb_trim($value) !== '') {
                $issues = [...$issues, ...$this->translationIssues($value, $location)];
            } elseif ($key === 'options' && is_array($value)) {
                if (! $checkTranslations) {
                    continue;
                }
                foreach ($value as $option => $label) {
                    $label = is_array($label) ? ($label['value'] ?? null) : $label;
                    if (is_string($label)) {
                        $issues = [...$issues, ...$this->translationIssues($label, "{$location}.{$option}")];
                    }
                }
            } elseif (is_array($value)) {
                $issues = [...$issues, ...$this->issues($value, $location, $imports, $checkTranslations)];
            }
        }

        return array_values(array_unique($issues));
    }

    private function translationIssues(string $label, string $location): array
    {
        $issues = [];

        // Statamic passes the literal label to Laravel's translator. Do not
        // manufacture a cms. key or treat an unrelated prefixed key as a match.
        // Plain English labels are valid English fallbacks; explicit cms. keys
        // must resolve in English as well as Dutch.
        foreach (['en', 'nl'] as $locale) {
            if ($locale === 'en' && ! str_starts_with($label, 'cms.')) {
                continue;
            }
            $translated = Lang::get($label, [], $locale, false);
            if (! Lang::hasForLocale($label, $locale) || ! is_string($translated) || mb_trim($translated) === '') {
                $issues[] = "{$location}: missing {$locale} translation for {$label}";
            }
        }

        return $issues;
    }
}
