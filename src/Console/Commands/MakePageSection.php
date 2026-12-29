<?php

declare(strict_types=1);

namespace SuperInteractive\StatamicSuperSections\Console\Commands;

use Illuminate\Console\GeneratorCommand;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\Component;
use InvalidArgumentException;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Fieldset;
use SuperInteractive\StatamicSuperSections\Support\CmsTranslations;
use SuperInteractive\StatamicSuperSections\Support\PageSectionRegistry;
use Symfony\Component\Yaml\Yaml;
use Throwable;

final class MakePageSection extends GeneratorCommand
{
    protected $signature = 'make:page-section
    {name : Section class name or snake-case handle}
    {--group= : Existing page-section group handle}
    {--display= : English section label}
    {--display-nl= : Dutch section label}
    {--field=* : Approved field as handle:type:English label}
    {--field-nl=* : Dutch field label as handle:Dutch label}
    {--force : Replace files for an existing section in the selected group}
    {--test : Generate a Pest component test}';

    protected $description = 'Scaffold a registered page section from an approved field list.';

    protected $type = 'Page section';

    protected function getStub(): string
    {
        return __DIR__.'/stubs/page-section.stub';
    }

    protected function getDefaultNamespace($rootNamespace): string
    {
        return $rootNamespace.'\\View\\Components\\PageSections';
    }

    public function handle(): int
    {
        $registry = app(PageSectionRegistry::class);
        $catalogs = app(CmsTranslations::class);
        try {
            return $this->scaffold($registry, $catalogs);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    private function scaffold(PageSectionRegistry $registry, CmsTranslations $catalogs): int
    {
        $input = (string) $this->argument('name');
        $handle = Str::snake($input);
        $group = (string) $this->option('group');
        $display = mb_trim((string) $this->option('display'));
        $displayNl = mb_trim((string) $this->option('display-nl'));

        if (! preg_match('/^[A-Za-z][A-Za-z0-9]*(?:_[A-Za-z0-9]+)*$/', $input) || ! preg_match('/^[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/', $handle)) {
            $this->error(__('Provide a class name or snake_case handle.'));

            return self::FAILURE;
        }

        $configuration = $registry->read();
        $groups = $configuration['fields'][0]['field']['sets'] ?? [];

        if ($this->input->isInteractive() && $groups !== []) {
            if ($group === '') {
                $group = $this->choice('Which group?', array_keys($groups));
            }
            if ($display === '') {
                $display = (string) $this->ask('English section label', Str::headline($handle));
            }
            if ($displayNl === '') {
                $displayNl = (string) $this->ask('Dutch section label');
            }
        }

        if (! isset($groups[$group]['sets']) || $display === '' || $displayNl === '') {
            $this->error(__('Choose an existing group with --group and provide --display and --display-nl labels.'));

            return self::FAILURE;
        }

        $existing = $registry->sets($configuration)[$handle] ?? null;
        if ($existing && (! $this->option('force') || $existing['group'] !== $group)) {
            $this->error(__('This page-section handle is already registered.'));

            return self::FAILURE;
        }

        $specifications = $this->option('field');
        $dutchLabels = $this->option('field-nl');
        if ($specifications === [] && $this->input->isInteractive()) {
            while ($specification = $this->ask('Field (handle:type:English label, or simple_content:simple_content; empty when done)')) {
                $specifications[] = $specification;
                [$fieldHandle, $type] = array_pad(explode(':', $specification, 3), 2, null);
                if ($type !== 'simple_content') {
                    $dutchLabels[] = $fieldHandle.':'.$this->ask('Dutch field label');
                }
            }
        }
        $fields = $this->parseFields($specifications, $dutchLabels);

        if ($fields === null || $fields === []) {
            $this->error(__('Provide --field=handle:type:English label and --field-nl=handle:Dutch label for each editable field. Use simple_content:simple_content without a label. Supported types: text, textarea, toggle, super_link, assets, simple_content.'));

            return self::FAILURE;
        }

        $translations = [$display => $displayNl];

        foreach ($fields as $field) {
            if ($field['type'] === 'simple_content') {
                continue;
            }

            if (isset($translations[$field['display']]) && $translations[$field['display']] !== $field['display_nl']) {
                $this->error('Conflicting Dutch labels for '.$field['display'].'.');

                return self::FAILURE;
            }

            $translations[$field['display']] = $field['display_nl'];
        }

        try {
            $mergedCatalogs = $catalogs->merged($translations);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $class = Str::studly($handle);
        try {
            token_get_all("<?php class {$class} {}", TOKEN_PARSE);
        } catch (\ParseError) {
            $this->error("Invalid component class name: {$class}");

            return self::FAILURE;
        }

        if ($this->isReservedName($class) || in_array($class, ['View', 'SectionComponent', 'Self', 'Parent', 'True', 'False', 'Null', 'Int', 'Float', 'Bool', 'String', 'Void', 'Iterable', 'Object', 'Mixed', 'Never'], true)) {
            $this->error("Invalid component class name: {$class}");

            return self::FAILURE;
        }

        $slug = str_replace('_', '-', $handle);
        $qualified = $this->qualifyClass($class);
        $paths = [
            $this->getPath($qualified),
            resource_path("views/components/page-sections/{$slug}.blade.php"),
            resource_path("fieldsets/page_section_{$handle}.yaml"),
        ];

        if ($this->option('test')) {
            $paths[] = base_path("tests/Feature/View/Components/PageSections/{$class}Test.php");
        }

        foreach ($paths as $path) {
            if (File::exists($path) && (! $this->option('force') || ! File::isFile($path))) {
                $this->error(__('File already exists: :path', ['path' => $path]));

                return self::FAILURE;
            }
        }

        [$classPath, $viewPath, $fieldsetPath] = $paths;
        $fieldsetFields = [];

        foreach ($fields as $field) {
            if ($field['type'] === 'simple_content') {
                $fieldsetFields[] = ['import' => 'simple_content'];

                continue;
            }

            $configurationField = [
                'type' => $field['type'],
                'display' => 'cms.'.$field['display'],
                'localizable' => true,
            ];

            if ($field['type'] === 'assets') {
                $configurationField['container'] = 'assets';
                $configurationField['max_files'] = 1;
            }

            $fieldsetFields[] = ['handle' => $field['handle'], 'field' => $configurationField];
        }

        if (in_array('simple_content', array_column($fields, 'type'), true) && ! Fieldset::find('simple_content')) {
            $this->error('Missing resources/fieldsets/simple_content.yaml.');

            return self::FAILURE;
        }

        if (in_array('super_link', array_column($fields, 'type'), true) && ! app('statamic.fieldtypes')->has('super_link')) {
            throw new InvalidArgumentException('Install Super Link before generating a super_link field.');
        }
        if (in_array('assets', array_column($fields, 'type'), true) && ! AssetContainer::find('assets')) {
            throw new InvalidArgumentException('Define the assets container before generating an assets field.');
        }

        $configuration['fields'][0]['field']['sets'][$group]['sets'][$handle] = [
            ...($groups[$group]['sets'][$handle] ?? []),
            'display' => 'cms.'.$display,
            'fields' => [['import' => "page_section_{$handle}"]],
        ];
        $writes = [
            $classPath => $this->componentSource($qualified, $slug, $fields),
            $viewPath => $this->viewSource($slug, $fields),
            $fieldsetPath => Yaml::dump(['title' => 'cms.'.$display, 'fields' => $fieldsetFields], 8, 2),
        ];
        if ($this->option('test')) {
            $writes[$paths[3]] = $this->testSource($slug);
        }
        foreach ($mergedCatalogs as $locale => $catalog) {
            ksort($catalog);
            $writes[lang_path("{$locale}.json")] = json_encode($catalog, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
        }
        $writes[$registry->path()] = $registry->render($configuration);

        $this->writeFiles($writes);

        $this->info(__(':handle scaffolded. Finish its Blade layout and behavior tests before using it.', ['handle' => $handle]));

        return self::SUCCESS;
    }

    private function parseFields(array $specifications, array $dutchLabels): ?array
    {
        $translations = [];

        foreach ($dutchLabels as $specification) {
            $parts = explode(':', (string) $specification, 2);

            if (count($parts) !== 2 || isset($translations[$parts[0]]) || mb_trim($parts[1]) === '') {
                return null;
            }

            $translations[$parts[0]] = mb_trim($parts[1]);
        }

        $fields = [];

        foreach ($specifications as $specification) {
            $parts = explode(':', (string) $specification, 3);

            if (count($parts) < 2) {
                return null;
            }

            [$handle, $type, $display] = array_pad($parts, 3, '');
            $property = Str::camel($handle);
            $isImport = $type === 'simple_content';
            $displayNl = $translations[$handle] ?? '';

            if (! preg_match('/^[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/', $handle)
                || ! in_array($type, ['text', 'textarea', 'toggle', 'super_link', 'assets', 'simple_content'], true)
                || (! $isImport && (mb_trim($display) === '' || mb_trim($displayNl) === ''))
                || in_array($property, ['this', 'type', 'slot', 'component'], true)
                || property_exists(Component::class, $property)
                || method_exists(Component::class, $property)
                || isset($fields[$property])
                || ($type === 'simple_content' && $handle !== 'simple_content')) {
                return null;
            }

            $fields[$property] = ['handle' => $handle, 'type' => $type, 'display' => mb_trim($display), 'display_nl' => mb_trim($displayNl)];
        }

        $unusedLabels = array_diff(array_keys($translations), array_column($fields, 'handle'));

        return $unusedLabels === [] ? array_values($fields) : null;
    }

    private function componentSource(string $qualified, string $slug, array $fields): string
    {
        $properties = [];
        $parameters = [];
        $assignments = [];

        foreach ($fields as $field) {
            $name = Str::camel($field['handle']);
            $type = $field['type'];
            $phpType = match ($type) {
                'toggle' => 'bool',
                'super_link' => 'array',
                'assets' => 'mixed',
                default => 'string',
            };
            $resolver = match ($type) {
                'toggle' => 'bool',
                'super_link' => 'link',
                'assets' => 'singleAsset',
                'simple_content' => 'html',
                default => 'string',
            };

            $properties[] = "    public {$phpType} \${$name};";
            $parameters[] = "        mixed \${$name} = null,";
            $assignments[] = "        \$this->{$name} = \$this->{$resolver}(\${$name});";
        }

        $propertiesText = implode("\n\n", $properties);
        $parametersText = implode("\n", $parameters);
        $assignmentsText = implode("\n", $assignments);

        return str_replace(
            ['{{ properties }}', '{{ parameters }}', '{{ assignments }}', '{{ slug }}'],
            [$propertiesText, $parametersText, $assignmentsText, $slug],
            $this->buildClass($qualified),
        );
    }

    private function writeFiles(array $writes): void
    {
        $originals = [];
        $createdDirectories = [];

        try {
            foreach ($writes as $path => $contents) {
                $originals[$path] = File::isFile($path) ? [File::get($path), fileperms($path) & 0777] : null;
                if (File::exists($path) && $originals[$path] === null) {
                    throw new InvalidArgumentException("Expected a file at {$path}.");
                }
                $directory = dirname($path);
                while (! File::isDirectory($directory)) {
                    $createdDirectories[] = $directory;
                    $directory = dirname($directory);
                }
                File::ensureDirectoryExists(dirname($path));
                File::replace($path, $contents, $originals[$path][1] ?? (0666 & ~umask()));
                if (File::get($path) !== $contents) {
                    throw new InvalidArgumentException("Could not write {$path}.");
                }
            }
        } catch (Throwable $exception) {
            foreach (array_reverse($originals, true) as $path => $original) {
                if ($original === null) {
                    if (File::isFile($path)) {
                        File::delete($path);
                    }
                } elseif (! File::isFile($path) || File::get($path) !== $original[0]) {
                    File::replace($path, $original[0], $original[1]);
                }
            }
            foreach (array_unique($createdDirectories) as $directory) {
                if (File::isDirectory($directory) && File::isEmptyDirectory($directory)) {
                    File::deleteDirectory($directory);
                }
            }
            throw $exception;
        }
    }

    private function viewSource(string $slug, array $fields): string
    {
        $emptyChecks = [];

        foreach ($fields as $field) {
            $name = Str::camel($field['handle']);
            $emptyChecks[] = match ($field['type']) {
                'super_link' => "empty(\${$name}['url'])",
                'toggle', 'assets' => "empty(\${$name})",
                default => "\${$name} === ''",
            };
        }

        $guard = implode(' && ', $emptyChecks);

        return <<<BLADE
@if ({$guard})
    @php return; @endphp
@endif

<section page-section="{$slug}" {{ \$attributes->class('container my-16 md:my-20') }}>
</section>
BLADE;
    }

    private function testSource(string $slug): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;

it('omits an empty {$slug} section', function (): void {
    expect(Blade::render('<x-page-sections.{$slug} />'))->toBe('');
});
PHP;
    }
}
