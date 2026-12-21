<?php

declare(strict_types=1);

namespace SuperInteractive\StatamicSuperSections\Support;

use Illuminate\Support\Facades\File;
use Statamic\Facades\Form;
use Statamic\Facades\GlobalSet;
use Symfony\Component\Yaml\Yaml;

class CmsMetadata
{
    private const array LABEL_KEYS = ['title', 'display', 'instructions', 'placeholder', 'label', 'instructions_append', 'instructions_prepend', 'add_row', 'input_label'];

    private const array CONTENT_KEYS = ['default', 'validate', 'if', 'unless', 'hide', 'show'];

    public function __construct(private CmsTranslations $translations) {}

    public function strings(array $schema, string $path): array
    {
        $strings = [];

        foreach ($schema as $key => $value) {
            $location = "{$path}.{$key}";

            if (in_array($key, self::CONTENT_KEYS, true)) {
                continue;
            }

            if (in_array($key, self::LABEL_KEYS, true) && is_string($value) && mb_trim($value) !== '') {
                $strings[$location] = $value;
            } elseif ($key === 'options' && is_array($value)) {
                foreach ($value as $option => $label) {
                    if (is_string($label)) {
                        $strings["{$location}.{$option}"] = $label;
                    } elseif (is_array($label)) {
                        if (isset($label['key'], $label['value']) && is_string($label['value'])) {
                            $strings["{$location}.{$option}.value"] = $label['value'];
                        }

                        $strings += $this->strings($label, "{$location}.{$option}");
                    }
                }
            } elseif (is_array($value)) {
                $strings += $this->strings($value, $location);
            }
        }

        return $strings;
    }

    public function withTranslationKeys(array $schema): array
    {
        foreach ($schema as $key => $value) {
            if (in_array($key, self::CONTENT_KEYS, true)) {
                continue;
            }

            if (in_array($key, self::LABEL_KEYS, true) && is_string($value) && mb_trim($value) !== '') {
                $schema[$key] = $this->translations->metadataKey($value);
            } elseif ($key === 'options' && is_array($value)) {
                foreach ($value as $option => $label) {
                    if (is_array($label) && isset($label['key'], $label['value']) && is_string($label['value'])) {
                        $label['value'] = $this->translations->metadataKey($label['value']);
                    }

                    $schema[$key][$option] = is_string($label)
                        ? $this->translations->metadataKey($label)
                        : (is_array($label) ? $this->withTranslationKeys($label) : $label);
                }
            } elseif (is_array($value)) {
                $schema[$key] = $this->withTranslationKeys($value);
            }
        }

        return $schema;
    }

    public function issues(array $schema, string $path, array $imports = []): array
    {
        $issues = [];

        foreach ($this->strings($schema, $path) as $location => $label) {
            $source = 'cms.'.$this->translations->source($label);

            foreach (['en', 'nl'] as $locale) {
                $catalog = $this->translations->catalog($locale);

                if (! isset($catalog[$source]) || ! is_string($catalog[$source]) || mb_trim($catalog[$source]) === '') {
                    $issues[] = "{$location}: missing {$locale} translation for {$label}";
                }
            }
        }

        foreach ($schema as $key => $value) {
            if (in_array($key, self::CONTENT_KEYS, true)) {
                continue;
            }

            if ($key === 'import' && is_string($value)) {
                if (in_array($value, $imports, true)) {
                    $issues[] = "{$path}.import: circular fieldset import {$value}";

                    continue;
                }

                $file = resource_path("fieldsets/{$value}.yaml");

                if (! File::exists($file)) {
                    $issues[] = "{$path}.import: missing fieldset {$value}";

                    continue;
                }

                $issues = [...$issues, ...$this->issues(Yaml::parseFile($file), "{$path}.import({$value})", [...$imports, $value])];
            } elseif (is_array($value)) {
                $issues = [...$issues, ...$this->issues($value, "{$path}.{$key}", $imports)];
            }
        }

        return array_values(array_unique($issues));
    }

    public function audit(): array
    {
        $issues = [];

        foreach (['blueprints', 'fieldsets', '_statamic'] as $directory) {
            if (! is_dir(resource_path($directory))) {
                continue;
            }

            foreach (File::allFiles(resource_path($directory)) as $file) {
                if ($file->getExtension() === 'yaml') {
                    $issues = [...$issues, ...$this->issues(Yaml::parseFile($file->getPathname()) ?? [], str_replace(base_path().'/', '', $file->getPathname()))];
                }
            }
        }

        if (is_file(resource_path('preferences.yaml'))) {
            $issues = [...$issues, ...$this->issues(Yaml::parseFile(resource_path('preferences.yaml')) ?? [], 'preferences.yaml')];
        }

        foreach (Form::all() as $form) {
            $issues = [...$issues, ...$this->issues([
                'title' => $form->title(),
                'blueprint' => $form->blueprint()->contents(),
            ], 'forms.'.$form->handle())];
        }

        foreach (GlobalSet::all() as $set) {
            $issues = [...$issues, ...$this->issues(['title' => $set->title()], 'globals.'.$set->handle())];
        }

        return array_values(array_unique($issues));
    }
}
