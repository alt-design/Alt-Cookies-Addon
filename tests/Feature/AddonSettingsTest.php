<?php

use AltDesign\AltCookiesAddon\Helpers\Data;
use AltDesign\AltCookiesAddon\UpdateScripts\CopySettingsToResources;
use Statamic\Facades\YAML;

it('reads the settings from resources/addons', function () {
    onStatamic6();

    $this->writeAddonSettings(['cookie_lifetime' => 90]);

    expect((new Data('settings'))->get('cookie_lifetime'))->toBe(90);
});

it('falls back to the old content file while the site has no addon settings', function () {
    $this->writeSettings(['cookie_lifetime' => 60]);

    expect((new Data('settings'))->get('cookie_lifetime'))->toBe(60);
});

it('has no settings at all on a fresh install', function () {
    expect((new Data('settings'))->all())->toBe([]);
});

it('copes with an old settings file that is empty', function () {
    $this->writeSettings([]);
    file_put_contents($this->legacySettingsPath(), '');

    expect((new Data('settings'))->all())->toBe([]);
});

it('still reads the Google snippets that ship with the addon', function () {
    expect((new Data('google'))->get('gtag_js_formatter'))->toContain('googletagmanager.com');
});

it('prefers addon settings over the old content file', function () {
    onStatamic6();

    $this->writeSettings(['cookie_lifetime' => 60]);
    $this->writeAddonSettings(['cookie_lifetime' => 90]);

    expect((new Data('settings'))->get('cookie_lifetime'))->toBe(90);
});

it('saves from the control panel into resources/addons and leaves the old file alone', function () {
    onStatamic6();

    $this->writeSettings(['cookie_lifetime' => 60]);
    $before = file_get_contents($this->legacySettingsPath());

    saveThroughControlPanel(['cookie_lifetime' => 90, 'enable_google' => true, 'google_tag_id' => 'G-TEST'])->assertOk();

    $saved = YAML::file($this->addonSettingsPath())->parse();

    expect($saved['cookie_lifetime'])->toBe(90)
        ->and($saved['enable_google'])->toBeTrue()
        ->and($saved['google_tag_id'])->toBe('G-TEST')
        ->and($saved)->not->toHaveKey('addon_instructions')
        ->and(file_get_contents($this->legacySettingsPath()))->toBe($before)
        ->and((new Data('settings'))->get('cookie_lifetime'))->toBe(90);
});

it('reads a save back within the same request', function () {
    onStatamic6();

    $this->writeAddonSettings(['cookie_lifetime' => 60]);

    $data = new Data('settings');
    expect($data->get('cookie_lifetime'))->toBe(60);

    $data->setAll(['cookie_lifetime' => 90]);

    expect((new Data('settings'))->get('cookie_lifetime'))->toBe(90);
});

it('does not bring the old values back when every field is cleared', function () {
    onStatamic6();

    $this->writeSettings(['enable_google' => true, 'google_tag_id' => 'G-OLD', 'necessary' => '<script>old()</script>']);

    saveThroughControlPanel(['enable_google' => false])->assertOk();

    expect((new Data('settings'))->get('enable_google'))->toBeFalse()
        ->and((new Data('settings'))->get('google_tag_id'))->toBeNull()
        ->and((new Data('settings'))->get('necessary'))->toBeNull();
});

it('keeps a switch that was saved off, off', function () {
    onStatamic6();

    saveThroughControlPanel(['enable_analytics' => false, 'enable_analytics_default' => false])->assertOk();

    $saved = YAML::file($this->addonSettingsPath())->parse();

    expect($saved['enable_analytics'])->toBeFalse()
        ->and($saved['enable_analytics_default'])->toBeFalse()
        ->and(settingsPageValues()['enable_analytics'])->toBeFalse();
});

it('shows a switch missing from saved settings as off, the way the site reads it', function () {
    onStatamic6();

    // A file written by hand, or by something that leaves out what is off.
    $this->writeAddonSettings(['cookie_lifetime' => 90]);

    expect(settingsPageValues()['enable_analytics'])->toBeFalse()
        ->and(settingsPageValues()['cookie_lifetime'])->toBe(90);
});

it('shows the defaults on a site that has saved nothing yet', function () {
    expect(settingsPageValues()['enable_analytics'])->toBeTrue()
        ->and(settingsPageValues()['enable_advertising'])->toBeFalse();
});

it('shows the old file\'s values, with defaults for what it lacks, before the first save', function () {
    $this->writeSettings(['enable_advertising' => true]);

    expect(settingsPageValues()['enable_advertising'])->toBeTrue()
        ->and(settingsPageValues()['enable_analytics'])->toBeTrue();
});

it('stores scripts exactly as typed, braces and all', function (string $script) {
    onStatamic6();

    saveThroughControlPanel(['necessary' => $script])->assertOk();

    expect(YAML::file($this->addonSettingsPath())->parse()['necessary'])->toBe($script)
        ->and((new Data('settings'))->get('necessary'))->toBe($script);

    expect(renderTag('cookieFields'))->toContain($script);
})->with([
    'a tag manager snippet' => "<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});})(window,document,'script','dataLayer','GTM-TEST');</script>",
    'something that looks like Antlers' => '<script>var title = "{{ title }}"; var t = `${{ site:name }}`;</script>',
    'an opening brace pair that never closes' => '<script>if (a) {{ b(); }</script>',
]);

it('copies the old settings file to resources/addons when a site updates', function () {
    onStatamic6();

    $this->writeSettings(['enable_analytics' => false, 'necessary' => '<script>a()</script>']);

    (new CopySettingsToResources('alt-design/alt-cookies'))->update();

    expect(file_get_contents($this->addonSettingsPath()))->toBe(file_get_contents($this->legacySettingsPath()))
        ->and(file_exists($this->legacySettingsPath()))->toBeTrue();
});

it('never overwrites addon settings that already exist when a site updates', function () {
    onStatamic6();

    $this->writeSettings(['cookie_lifetime' => 60]);
    $this->writeAddonSettings(['cookie_lifetime' => 90]);

    (new CopySettingsToResources('alt-design/alt-cookies'))->update();

    expect(YAML::file($this->addonSettingsPath())->parse()['cookie_lifetime'])->toBe(90);
});

it('does nothing on update when the site has no old settings file', function () {
    (new CopySettingsToResources('alt-design/alt-cookies'))->update();

    expect(file_exists($this->addonSettingsPath()))->toBeFalse();
});

it('carries on saving to the old content file on Statamic 4 and 5', function () {
    beforeStatamic6();

    $this->writeSettings(['cookie_lifetime' => 60]);

    saveThroughControlPanel(['cookie_lifetime' => 90, 'enable_analytics' => false]);

    $saved = YAML::file($this->legacySettingsPath())->parse();

    expect($saved['cookie_lifetime'])->toBe(90)
        ->and($saved['enable_analytics'])->toBeFalse()
        ->and(file_exists($this->addonSettingsPath()))->toBeFalse()
        ->and((new Data('settings'))->get('cookie_lifetime'))->toBe(90);
});

it('does not ask to run the update script before Statamic 6', function () {
    beforeStatamic6();

    expect((new CopySettingsToResources('alt-design/alt-cookies'))->shouldUpdate('1.2.10', '1.2.9'))->toBeFalse();
});
