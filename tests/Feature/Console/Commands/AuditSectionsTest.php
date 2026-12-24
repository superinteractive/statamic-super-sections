<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use SuperInteractive\StatamicSuperSections\Tests\CommandTestCase;

uses(CommandTestCase::class);

it('reports a missing section file', function (): void {
    $this->registerSets(['example_panel' => ['fields' => [['import' => 'page_section_example_panel']]]]);
    $this->artisan('sections:audit', ['--skip-previews' => true])
        ->expectsOutputToContain('example_panel: missing app/View/Components/PageSections/ExamplePanel.php')
        ->assertFailed();
});

it('reports a missing group translation without registered sections', function (): void {
    File::put(resource_path('fieldsets/page_sections.yaml'), 'fields: [{field: {sets: {new_group: {display: New Group, sets: []}}}}]');
    $this->artisan('sections:audit')->expectsOutputToContain('missing nl translation for New Group')->assertFailed();
});

it('checks generated files and distinguishes missing registrations from missing images', function (): void {
    $this->setUpSetPreviews();
    $this->scaffoldPanel();
    $this->artisan('sections:audit', ['--skip-previews' => true])->assertSuccessful();
    $this->artisan('sections:audit')->expectsOutputToContain('missing preview image registration')->assertFailed();

    $this->registerSets(['example_panel' => ['image' => 'missing.jpg', 'fields' => [['import' => 'page_section_example_panel']]]]);
    $this->artisan('sections:audit')->expectsOutputToContain('preview file is missing')->assertFailed();
});

it('only exempts configured template components', function (): void {
    File::ensureDirectoryExists(app_path('View/Components/PageSections'));
    File::put(app_path('View/Components/PageSections/FooterPanel.php'), '<?php');
    $this->artisan('sections:audit')->expectsOutputToContain('FooterPanel: class is not registered')->assertFailed();
    config()->set('super-sections.template_sections', ['footer_panel']);
    $this->artisan('sections:audit')->assertSuccessful();
});

it('reports an empty or malformed imported section fieldset without crashing', function (string $contents): void {
    $this->scaffoldPanel();
    File::put(resource_path('fieldsets/page_section_example_panel.yaml'), $contents);
    $this->artisan('sections:audit', ['--skip-previews' => true, '--skip-translations' => true])
        ->expectsOutputToContain('fieldset')
        ->assertFailed();
})->with(['', 'fields: [']);

it('accepts a full-width section without a container class', function (): void {
    $this->scaffoldPanel();
    File::put(resource_path('views/components/page-sections/example-panel.blade.php'), '<section page-section="example-panel"></section>');
    $this->artisan('sections:audit', ['--skip-previews' => true])->assertSuccessful();
});
