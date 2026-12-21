<?php

declare(strict_types=1);

namespace SuperInteractive\StatamicSuperSections\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;
use SuperInteractive\StatamicSuperSections\Support\CmsTranslations;
use SuperInteractive\StatamicSuperSections\Support\PageSectionRegistry;
use Symfony\Component\Yaml\Yaml;

final class MakePageSection extends Command
{
    protected $signature = 'sections:make-page
    {handle : Snake-case section handle}
    {--group= : Existing page-section group handle}
    {--display= : English section label}
    {--display-nl= : Dutch section label}
    {--field=* : Approved field as handle:type:English label}
    {--field-nl=* : Dutch field label as handle:Dutch label}';

    protected $description = 'Scaffold a registered page section from an approved field list.';

    public function handle(PageSectionRegistry $registry, CmsTranslations $catalogs): int
    {
        $handle = (string) $this->argument('handle');
        $group = (string) $this->option('group');
        $display = mb_trim((string) $this->option('display'));
        $displayNl = mb_trim((string) $this->option('display-nl'));

        if (! preg_match('/^[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/', $handle)) {
            $this->error(__('The handle must be snake_case.'));

            return self::FAILURE;
        }

        $configuration = $registry->read();
        $groups = $configuration['fields'][0]['field']['sets'] ?? [];

        if (! isset($groups[$group]['sets']) || $display === '' || $displayNl === '') {
            $this->error(__('Choose an existing group with --group and provide --display and --display-nl labels.'));

            return self::FAILURE;
        }

        if (isset($registry->sets($configuration)[$handle])) {
            $this->error(__('This page-section handle is already registered.'));

            return self::FAILURE;
        }

        $fields = $this->parseFields($this->option('field'), $this->option('field-nl'));

        if ($fields === null || $fields === []) {
            $this->error(__('Provide --field=handle:type:English label and --field-nl=handle:Dutch label for each field. Supported types: text, textarea, toggle, super_link, assets, simple_content.'));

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
            $catalogs->merged($translations);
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

        if (in_array($class, ['View', 'SectionComponent', 'Self', 'Parent', 'True', 'False', 'Null', 'Int', 'Float', 'Bool', 'String', 'Void', 'Iterable', 'Object', 'Mixed', 'Never'], true)) {
            $this->error("Invalid component class name: {$class}");

            return self::FAILURE;
        }

        $slug = str_replace('_', '-', $handle);
        $paths = [
            app_path("View/Components/PageSections/{$class}.php"),
            resource_path("views/components/page-sections/{$slug}.blade.php"),
            resource_path("fieldsets/page_section_{$handle}.yaml"),
            base_path("tests/Feature/View/Components/PageSections/{$class}Test.php"),
        ];

        foreach ($paths as $path) {
            if (File::exists($path)) {
                $this->error(__('File already exists: :path', ['path' => $path]));

                return self::FAILURE;
            }
        }

        [$classPath, $viewPath, $fieldsetPath, $testPath] = $paths;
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

        if (in_array('simple_content', array_column($fields, 'type'), true) && ! is_file(resource_path('fieldsets/simple_content.yaml'))) {
            $this->error('Missing resources/fieldsets/simple_content.yaml.');

            return self::FAILURE;
        }

        $catalogs->merge($translations);

        File::ensureDirectoryExists(dirname($classPath));
        File::ensureDirectoryExists(dirname($viewPath));
        File::ensureDirectoryExists(dirname($testPath));
        File::put($classPath, $this->componentSource($class, $slug, $fields));
        File::put($viewPath, $this->viewSource($slug, $fields));
        File::put($fieldsetPath, Yaml::dump(['title' => 'cms.'.$display, 'fields' => $fieldsetFields], 8, 2));
        File::put($testPath, $this->testSource($slug));

        $configuration['fields'][0]['field']['sets'][$group]['sets'][$handle] = [
            'display' => 'cms.'.$display,
            'fields' => [['import' => "page_section_{$handle}"]],
        ];
        $registry->save($configuration);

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

            if (count($parts) !== 3) {
                return null;
            }

            [$handle, $type, $display] = $parts;
            $displayNl = $translations[$handle] ?? '';

            if (! preg_match('/^[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/', $handle)
                || ! in_array($type, ['text', 'textarea', 'toggle', 'super_link', 'assets', 'simple_content'], true)
                || mb_trim($display) === ''
                || mb_trim($displayNl) === ''
                || in_array(Str::camel($handle), ['this', 'attributes', 'componentName', 'except'], true)
                || isset($fields[Str::camel($handle)])
                || ($type === 'simple_content' && $handle !== 'simple_content')) {
                return null;
            }

            $fields[Str::camel($handle)] = ['handle' => $handle, 'type' => $type, 'display' => mb_trim($display), 'display_nl' => mb_trim($displayNl)];
        }

        return count($fields) === count($translations) ? array_values($fields) : null;
    }

    private function componentSource(string $class, string $slug, array $fields): string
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

        return <<<PHP
<?php

declare(strict_types=1);

namespace App\View\Components\PageSections;

use Illuminate\Contracts\View\View;
use SuperInteractive\StatamicSuperSections\View\Components\SectionComponent;

final class {$class} extends SectionComponent
{
{$propertiesText}

    public function __construct(
{$parametersText}
    ) {
{$assignmentsText}
    }

    public function render(): View
    {
        return view('components.page-sections.{$slug}');
    }
}
PHP;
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
