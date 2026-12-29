<?php

declare(strict_types=1);

use App\View\Components\PageSections\ExamplePanel;
use Illuminate\Support\Facades\Blade;
use Statamic\Fieldtypes\Text;
use SuperInteractive\StatamicSuperSections\Tests\CommandTestCase;
use Symfony\Component\Yaml\Yaml;

uses(CommandTestCase::class);

it('scaffolds translated fields including labels containing colons', function (string $english, string $dutch): void {
    app('statamic.fieldtypes')->put('super_link', Text::class);
    $this->artisan('make:page-section', [
        'name' => 'example_panel',
        '--test' => true,
        '--group' => 'storytelling',
        '--display' => 'Example Panel',
        '--display-nl' => 'Voorbeeldpaneel',
        '--field' => ['title:text:'.$english, 'simple_content:simple_content', 'link:super_link:Link'],
        '--field-nl' => ['title:'.$dutch, 'link:Link'],
    ])->assertSuccessful();

    expect(json_decode(file_get_contents(lang_path('nl.json')), true))
        ->toMatchArray(['cms.Example Panel' => 'Voorbeeldpaneel', 'cms.'.$english => $dutch, 'cms.Link' => 'Link']);
    expect(json_decode(file_get_contents(lang_path('en.json')), true))
        ->toMatchArray(['cms.Example Panel' => 'Example Panel', 'cms.'.$english => $english]);

    expect(file_get_contents(app_path('View/Components/PageSections/ExamplePanel.php')))
        ->toContain('final class ExamplePanel extends SectionComponent')
        ->toContain('$this->html($simpleContent)')
        ->toContain('$this->link($link)');
    expect(file_get_contents(resource_path('fieldsets/page_section_example_panel.yaml')))
        ->toContain('import: simple_content')
        ->toContain('type: super_link');
    expect(file_get_contents(resource_path('views/components/page-sections/example-panel.blade.php')))
        ->toContain('page-section="example-panel"');
    $saved = Yaml::parseFile(resource_path('fieldsets/page_sections.yaml'));
    expect($saved['fields'][0]['field']['sets']['storytelling']['sets']['example_panel']['fields'])
        ->toBe([['import' => 'page_section_example_panel']]);
})->with([['Title', 'Titel'], ['Contact: Title', 'Contact: Titel']]);

it('rejects an invalid field without writing files', function (): void {
    $this->artisan('make:page-section', [
        'name' => 'example_panel',
        '--test' => true,
        '--group' => 'storytelling',
        '--display' => 'Example Panel',
        '--display-nl' => 'Voorbeeldpaneel',
        '--field' => ['bad-handle:text:Title'],
        '--field-nl' => ['bad-handle:Titel'],
    ])->assertFailed();
});

it('rejects missing or conflicting Dutch labels before generating files', function (string $field, ?string $dutch, ?string $existing): void {
    if ($existing !== null) {
        file_put_contents(lang_path('nl.json'), json_encode(['cms.Title' => $existing]));
    }

    $this->artisan('make:page-section', [
        'name' => 'example_panel',
        '--test' => true,
        '--group' => 'storytelling',
        '--display' => 'Example Panel',
        '--display-nl' => 'Voorbeeldpaneel',
        '--field' => [$field],
        '--field-nl' => $dutch === null ? [] : ['title:'.$dutch],
    ])->assertFailed();

    expect(is_file(lang_path('en.json')))->toBeFalse();
})->with([
    ['title:text:Title', null, null],
    ['title:text:Title', '', null],
    ['title:text:Title', 'Titel', 'Bestaande titel'],
]);

it('refuses duplicate handles across groups before writing files', function (): void {
    $this->registerSets(['example_panel' => ['fields' => []]]);
    $this->artisan('make:page-section', [
        'name' => 'example_panel',
        '--test' => true,
        '--group' => 'headers',
        '--display' => 'Panel',
        '--display-nl' => 'Paneel',
        '--field' => ['title:text:Title'],
        '--field-nl' => ['title:Titel'],
    ])->expectsOutputToContain('already registered')->assertFailed();

    expect(is_file(lang_path('en.json')))->toBeFalse();
});

it('renders a generated component for zero text and omits empty input', function (): void {
    $this->scaffoldPanel();
    require app_path('View/Components/PageSections/ExamplePanel.php');
    view()->addLocation(resource_path('views'));
    Blade::component(ExamplePanel::class, 'page-sections.example-panel');

    expect(Blade::render('<x-page-sections.example-panel />'))->toBe('')
        ->and(Blade::render('<x-page-sections.example-panel title="0" />'))->toContain('page-section="example-panel"');
});

it('rejects unusable PHP class names before scaffolding', function (string $handle): void {
    $this->artisan('make:page-section', [
        'name' => $handle,
        '--test' => true,
        '--group' => 'headers',
        '--display' => 'Panel',
        '--display-nl' => 'Paneel',
        '--field' => ['title:text:Title'],
        '--field-nl' => ['title:Titel'],
    ])->expectsOutputToContain('Invalid component class name')->assertFailed();

    expect(is_file(lang_path('en.json')))->toBeFalse();
})->with(['class', 'view', 'section_component']);

it('accepts a class name and creates only the requested files', function (): void {
    $this->artisan('make:page-section', [
        'name' => 'QuotePanel', '--group' => 'storytelling',
        '--display' => 'Quote Panel', '--display-nl' => 'Citaat',
        '--field' => ['title:text:Title'], '--field-nl' => ['title:Titel'],
    ])->assertSuccessful();

    expect(is_file(app_path('View/Components/PageSections/QuotePanel.php')))->toBeTrue()
        ->and(is_file(base_path('tests/Feature/View/Components/PageSections/QuotePanelTest.php')))->toBeFalse();

    $this->artisan('sections:audit', ['--skip-previews' => true])->assertSuccessful();
});

it('creates non-executable files and preserves existing catalog permissions', function (): void {
    file_put_contents(lang_path('nl.json'), '{}');
    chmod(lang_path('nl.json'), 0640);

    $this->scaffoldPanel();

    foreach ([
        app_path('View/Components/PageSections/ExamplePanel.php'),
        resource_path('views/components/page-sections/example-panel.blade.php'),
        resource_path('fieldsets/page_section_example_panel.yaml'),
        base_path('tests/Feature/View/Components/PageSections/ExamplePanelTest.php'),
        lang_path('en.json'),
    ] as $path) {
        expect(fileperms($path) & 0777)->toBe(0666 & ~umask());
    }

    expect(fileperms(lang_path('nl.json')) & 0777)->toBe(0640);
});

it('removes partial files and restores existing catalogs after a failed scaffold', function (): void {
    $registry = resource_path('fieldsets/page_sections.yaml');
    $original = file_get_contents($registry);
    mkdir(lang_path('nl.json'));
    file_put_contents(lang_path('en.json'), '{"Existing":"Existing"}');

    $this->artisan('make:page-section', [
        'name' => 'QuotePanel', '--group' => 'storytelling', '--test' => true,
        '--display' => 'Quote Panel', '--display-nl' => 'Citaat',
        '--field' => ['title:text:Title'], '--field-nl' => ['title:Titel'],
    ])->assertFailed();

    expect(file_get_contents($registry))->toBe($original)
        ->and(file_get_contents(lang_path('en.json')))->toBe('{"Existing":"Existing"}')
        ->and(is_file(app_path('View/Components/PageSections/QuotePanel.php')))->toBeFalse()
        ->and(is_file(resource_path('fieldsets/page_section_quote_panel.yaml')))->toBeFalse()
        ->and(is_file(resource_path('views/components/page-sections/quote-panel.blade.php')))->toBeFalse()
        ->and(is_file(base_path('tests/Feature/View/Components/PageSections/QuotePanelTest.php')))->toBeFalse();
});

it('protects reserved section and Blade field handles', function (string $handle): void {
    $this->artisan('make:page-section', [
        'name' => 'QuotePanel', '--group' => 'storytelling',
        '--display' => 'Quote Panel', '--display-nl' => 'Citaat',
        '--field' => [$handle.':text:Title'], '--field-nl' => [$handle.':Titel'],
    ])->assertFailed();

    expect(is_file(app_path('View/Components/PageSections/QuotePanel.php')))->toBeFalse();
})->with([
    'type', 'slot', 'component', 'factory', 'data', 'view', 'render', 'resolve',
    'resolve_view', 'should_render', 'with_attributes', 'with_name', 'property_cache',
]);

it('fails before writing when a required fieldtype or container is missing', function (string $type): void {
    $this->artisan('make:page-section', [
        'name' => 'QuotePanel', '--group' => 'storytelling',
        '--display' => 'Quote Panel', '--display-nl' => 'Citaat',
        '--field' => ['image:'.$type.':Image'], '--field-nl' => ['image:Afbeelding'],
    ])->assertFailed();

    expect(is_file(lang_path('en.json')))->toBeFalse();
})->with(['super_link', 'assets']);

it('preserves registry comments and permission mode when adding a section', function (): void {
    $path = resource_path('fieldsets/page_sections.yaml');
    $contents = file_get_contents($path);
    file_put_contents($path, "# registry comment\n".str_replace('storytelling:', 'storytelling: # group comment', $contents));
    chmod($path, 0644);

    $this->scaffoldPanel();

    clearstatcache(true, $path);
    expect(file_get_contents($path))->toContain('# registry comment')->toContain('# group comment')
        ->and(fileperms($path) & 0777)->toBe(0644);
});

it('only replaces generated files when explicitly forced in the same group', function (): void {
    $this->scaffoldPanel();
    $path = app_path('View/Components/PageSections/ExamplePanel.php');
    file_put_contents($path, '<?php // hand-edited');
    $options = [
        'name' => 'ExamplePanel', '--group' => 'storytelling',
        '--display' => 'Example Panel', '--display-nl' => 'Voorbeeldpaneel',
        '--field' => ['title:text:Title'], '--field-nl' => ['title:Titel'],
    ];
    $this->artisan('make:page-section', $options)->assertFailed();
    expect(file_get_contents($path))->toBe('<?php // hand-edited');
    $this->artisan('make:page-section', [...$options, '--force' => true])->assertSuccessful();
    expect(file_get_contents($path))->toContain('final class ExamplePanel');
});

it('uses the project namespace rather than hardcoding App', function (): void {
    file_put_contents(base_path('composer.json'), json_encode(['autoload' => ['psr-4' => ['Custom\\' => 'app/']]]));
    $this->artisan('make:page-section', [
        'name' => 'QuotePanel', '--group' => 'storytelling', '--test' => true,
        '--display' => 'Quote Panel', '--display-nl' => 'Citaat',
        '--field' => ['title:text:Title'], '--field-nl' => ['title:Titel'],
    ])->assertSuccessful();
    expect(file_get_contents(app_path('View/Components/PageSections/QuotePanel.php')))->toContain('namespace Custom\\View\\Components\\PageSections;');
});
