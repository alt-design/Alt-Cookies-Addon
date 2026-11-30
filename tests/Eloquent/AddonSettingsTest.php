<?php

use AltDesign\AltCookiesAddon\Helpers\Data;
use Statamic\Eloquent\AddonSettings\AddonSettingsModel;

function settingsRow(): ?array
{
    return AddonSettingsModel::find('alt-design/alt-cookies')?->settings;
}

afterEach(function () {
    unset($_COOKIE['AltCookieAddon']);
});

it('stores addon settings in the database on this site', function () {
    expect(app(\Statamic\Contracts\Addons\SettingsRepository::class))
        ->toBeInstanceOf(\Statamic\Eloquent\AddonSettings\AddonSettingsRepository::class);
});

it('reads the settings from the database', function () {
    AddonSettingsModel::create(['addon' => 'alt-design/alt-cookies', 'settings' => ['necessary' => '<script>necessary()</script>']]);

    expect((new Data('settings'))->get('necessary'))->toBe('<script>necessary()</script>')
        ->and(renderTag('cookieFields'))->toContain('necessary()');
});

it('falls back to the old content file while the database has no row', function () {
    $this->writeSettings(['necessary' => '<script>old()</script>']);

    expect(renderTag('cookieFields'))->toContain('old()');
});

it('saves from the control panel into the database, not to disk', function () {
    $this->writeSettings(['cookie_lifetime' => 60]);

    saveThroughControlPanel(['cookie_lifetime' => 90, 'enable_google' => true, 'google_tag_id' => 'G-TEST'])->assertOk();

    expect(settingsRow()['cookie_lifetime'])->toBe(90)
        ->and(settingsRow()['google_tag_id'])->toBe('G-TEST')
        ->and(file_exists($this->addonSettingsPath()))->toBeFalse()
        ->and(renderTag('google'))->toContain('G-TEST');
});

it('keeps a switch that was saved off, off, though the driver would drop it', function () {
    saveThroughControlPanel([
        'enable_analytics' => false,
        'enable_analytics_default' => false,
        'analytics' => '<script>analytics()</script>',
    ])->assertOk();

    $_COOKIE['AltCookieAddon'] = 4;

    expect(settingsRow())->toHaveKey('enable_analytics', false)
        ->and(settingsRow())->toHaveKey('enable_analytics_default', false)
        ->and(settingsPageValues()['enable_analytics'])->toBeFalse()
        ->and(renderTag('cookieFields'))->not->toContain('analytics()');
});

it('does not bring the old values back when every field is cleared', function () {
    $this->writeSettings(['enable_google' => true, 'google_tag_id' => 'G-OLD']);

    saveThroughControlPanel(['enable_google' => false])->assertOk();

    expect(settingsRow())->not->toBeNull()
        ->and(renderTag('google'))->not->toContain('G-OLD');
});

it('stores a script Statamic cannot read as a template', function () {
    $script = '<script>if (a) {{ b(); }</script>';

    saveThroughControlPanel(['necessary' => $script])->assertOk();

    expect(settingsRow()['necessary'])->toBe($script)
        ->and(renderTag('cookieFields'))->toContain($script);

    // And again, over the row that now exists.
    saveThroughControlPanel(['necessary' => $script.'<!-- more -->'])->assertOk();

    expect(settingsRow()['necessary'])->toBe($script.'<!-- more -->');
});

it('takes the committed resources/addons file into the database with the driver\'s import command', function () {
    $this->writeAddonSettings([
        'enable_analytics' => false,
        'analytics' => '<script>analytics()</script>',
        'enable_advertising' => true,
        'advertising' => '<script>advertising()</script>',
    ]);

    $this->artisan('statamic:eloquent:import-addon-settings')->assertExitCode(0);
    unlink($this->addonSettingsPath());

    // The command reads through the file repository and leaves it bound, which only matters
    // here because the test carries on in the same process. Put the site's own back.
    \Statamic\Statamic::repository(
        \Statamic\Contracts\Addons\SettingsRepository::class,
        \Statamic\Eloquent\AddonSettings\AddonSettingsRepository::class
    );

    $_COOKIE['AltCookieAddon'] = 4;

    expect(settingsRow())->toHaveKey('enable_analytics', false)
        ->and(renderTag('cookieFields'))->toContain('advertising()')->not->toContain('analytics()')
        ->and(settingsPageValues()['enable_analytics'])->toBeFalse()
        ->and(settingsPageValues()['enable_advertising'])->toBeTrue();
});

it('shows a switch missing from the row as off, the way the site reads it', function () {
    // As Statamic's own save leaves a row: nothing false or empty in it.
    AddonSettingsModel::create(['addon' => 'alt-design/alt-cookies', 'settings' => ['cookie_lifetime' => 90]]);

    expect(settingsPageValues()['enable_analytics'])->toBeFalse()
        ->and(settingsPageValues()['cookie_lifetime'])->toBe(90);
});

it('keeps a cleared consent event name cleared, though the driver would drop it', function () {
    saveThroughControlPanel(['cookie_lifetime' => 30, 'consent_event_name' => ''])->assertOk();

    expect(settingsRow())->toHaveKey('consent_event_name', '')
        ->and(settingsPageValues()['consent_event_name'])->toBe('')
        ->and((new Data('settings'))->get('consent_event_name'))->toBe('');
});
