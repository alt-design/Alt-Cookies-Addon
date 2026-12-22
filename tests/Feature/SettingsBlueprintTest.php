<?php

use AltDesign\AltCookiesAddon\Helpers\Data;
use Illuminate\Support\Facades\File;
use Statamic\Fields\Blueprint;
use Statamic\Fields\BlueprintRepository;

/**
 * Another addon's own blueprint, also in a file called settings.yaml, loaded the same way.
 */
function otherAddonBlueprint(string $root): Blueprint
{
    $directory = $root.'/content/other-addon/blueprints';

    File::ensureDirectoryExists($directory);
    File::put($directory.'/settings.yaml', "tabs:\n  main:\n    sections:\n      -\n        fields:\n          -\n            handle: other_field\n            field:\n              type: text\n");

    return (new BlueprintRepository)->setDirectory($directory)->find('settings');
}

it('keeps its own fields when another addon has loaded a settings blueprint first', function () {
    otherAddonBlueprint($this->fixturePath())->fields();

    $fields = (new Data('settings'))->getBlueprint(true)->fields()->all();

    expect($fields->has('simple_popup'))->toBeTrue()
        ->and($fields->has('other_field'))->toBeFalse();
});

it('leaves another addon its own settings blueprint after loading ours', function () {
    (new Data('settings'))->getBlueprint(true)->fields();

    $fields = otherAddonBlueprint($this->fixturePath())->fields()->all();

    expect($fields->keys()->all())->toBe(['other_field']);
});

it('shows its own settings page after another addon has loaded a settings blueprint', function () {
    otherAddonBlueprint($this->fixturePath())->fields();

    expect(settingsPageValues())->toHaveKey('simple_popup')->not->toHaveKey('other_field');
});
