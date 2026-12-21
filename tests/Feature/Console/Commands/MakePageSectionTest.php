<?php

declare(strict_types=1);

use App\View\Components\PageSections\ExamplePanel;
use Illuminate\Support\Facades\Blade;
use SuperInteractive\StatamicSuperSections\Tests\CommandTestCase;
use Symfony\Component\Yaml\Yaml;

uses(CommandTestCase::class);

it('scaffolds translated fields including labels containing colons', function (string $english, string $dutch): void {
    $this->artisan('sections:make-page', [
        'handle' => 'example_panel',
        '--group' => 'storytelling',
        '--display' => 'Example Panel',
        '--display-nl' => 'Voorbeeldpaneel',
        '--field' => ['title:text:'.$english, 'simple_content:simple_content:Body', 'link:super_link:Link'],
        '--field-nl' => ['title:'.$dutch, 'simple_content:Inhoud', 'link:Link'],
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
    $this->artisan('sections:make-page', [
        'handle' => 'example_panel',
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

    $this->artisan('sections:make-page', [
        'handle' => 'example_panel',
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
    $this->artisan('sections:make-page', [
        'handle' => 'example_panel',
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
    $this->artisan('sections:make-page', [
        'handle' => $handle,
        '--group' => 'headers',
        '--display' => 'Panel',
        '--display-nl' => 'Paneel',
        '--field' => ['title:text:Title'],
        '--field-nl' => ['title:Titel'],
    ])->expectsOutputToContain('Invalid component class name')->assertFailed();

    expect(is_file(lang_path('en.json')))->toBeFalse();
})->with(['class', 'view', 'section_component']);
