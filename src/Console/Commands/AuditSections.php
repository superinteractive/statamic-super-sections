<?php

declare(strict_types=1);

namespace SuperInteractive\StatamicSuperSections\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use SuperInteractive\StatamicSuperSections\Support\CmsMetadata;
use SuperInteractive\StatamicSuperSections\Support\PageSectionRegistry;
use SuperInteractive\StatamicSuperSections\Support\SectionPreviews;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

final class AuditSections extends Command
{
    protected $signature = 'sections:audit {--skip-previews : Skip preview registration and file checks} {--skip-translations : Skip translation checks}';

    protected $description = 'Check page-section registrations, files, and preview assets.';

    public function handle(PageSectionRegistry $registry, CmsMetadata $metadata, SectionPreviews $previews): int
    {
        $configuration = $registry->read();
        $issues = $metadata->issues($configuration, 'resources/fieldsets/page_sections.yaml', checkTranslations: ! $this->option('skip-translations'));
        $sets = $registry->sets($configuration);

        $templates = config('super-sections.template_sections', []);
        $classes = array_map(Str::studly(...), [...array_keys($sets), ...$templates]);
        $checkPreviews = ! $this->option('skip-previews') && $sets !== [];

        if ($checkPreviews && ($problem = $previews->problem())) {
            $issues[] = $problem;
            $checkPreviews = false;
        }

        foreach ($sets as $handle => $set) {
            $slug = Str::of($handle)->replace('_', '-')->toString();
            $class = Str::studly($handle);
            $import = $set['fields'][0]['import'] ?? null;

            if ($import !== "page_section_{$handle}") {
                $issues[] = "{$handle}: expected fieldset import page_section_{$handle}";
            }

            foreach ([
                "app/View/Components/PageSections/{$class}.php",
                "resources/views/components/page-sections/{$slug}.blade.php",
                "resources/fieldsets/page_section_{$handle}.yaml",
                File::exists(base_path("tests/Feature/PageSections/{$class}Test.php"))
                    ? "tests/Feature/PageSections/{$class}Test.php"
                    : "tests/Feature/View/Components/PageSections/{$class}Test.php",
            ] as $path) {
                if (! File::exists(base_path($path))) {
                    $issues[] = "{$handle}: missing {$path}";
                }
            }

            $view = base_path("resources/views/components/page-sections/{$slug}.blade.php");

            if (File::exists($view)) {
                $contents = File::get($view);

                if (! str_contains($contents, "page-section=\"{$slug}\"")) {
                    $issues[] = "{$handle}: missing page-section wrapper attribute";
                }
            }

            $fieldset = base_path("resources/fieldsets/page_section_{$handle}.yaml");

            if (File::exists($fieldset)) {
                try {
                    $fields = Yaml::parseFile($fieldset)['fields'] ?? null;

                    if (! is_array($fields) || $fields === []) {
                        $issues[] = "{$handle}: invalid or empty fieldset fields";
                    }
                } catch (ParseException) {
                    $issues[] = "{$handle}: invalid fieldset YAML";
                }
            }

            if ($checkPreviews) {
                if (empty($set['image'])) {
                    $issues[] = "{$handle}: missing preview image registration";
                } elseif (! $previews->exists($set['image'])) {
                    $issues[] = "{$handle}: preview file is missing ({$set['image']})";
                }
            }
        }

        foreach (File::glob(app_path('View/Components/PageSections/*.php')) as $classPath) {
            $class = pathinfo($classPath, PATHINFO_FILENAME);

            if (! in_array($class, $classes, true)) {
                $issues[] = "{$class}: class is not registered";
            }
        }

        if ($issues !== []) {
            foreach ($issues as $issue) {
                $this->warn($issue);
            }

            $this->error(__('Found :count page-section issue(s).', ['count' => count($issues)]));

            return self::FAILURE;
        }

        $this->info(__('All :count page sections passed the structural audit.', ['count' => count($sets)]));

        return self::SUCCESS;
    }
}
