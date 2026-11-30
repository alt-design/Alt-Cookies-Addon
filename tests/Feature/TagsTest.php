<?php

use Illuminate\Support\Facades\File;

// What a visitor's browser is sent, from settings wherever the site keeps them.

dataset('settings sources', [
    'the old content file' => ['writeSettings'],
    'Statamic addon settings' => ['writeAddonSettings'],
]);

beforeEach(function () {
    unset($_COOKIE['AltCookieAddon']);

    // The popup links the addon's stylesheet, which a site publishes to public/vendor.
    File::copyDirectory(__DIR__.'/../../resources/dist/build', public_path('vendor/alt-cookies/build'));
});

afterEach(function () {
    unset($_COOKIE['AltCookieAddon']);

    File::deleteDirectory(public_path('vendor/alt-cookies'));
});

function scripts(): array
{
    return [
        'necessary' => '<script>necessary()</script>',
        'enable_analytics' => true,
        'analytics' => '<script>analytics()</script>',
        'enable_advertising' => true,
        'advertising' => '<script>advertising()</script>',
    ];
}

it('sends only the necessary scripts before any choice is made', function (string $source) {
    skipUnlessSupported($source);
    $this->{$source}(scripts());

    expect(renderTag('cookieFields'))
        ->toContain('necessary()')
        ->not->toContain('analytics()')
        ->not->toContain('advertising()');
})->with('settings sources');

it('sends the scripts the visitor agreed to', function (string $source, int $choice, array $sent, array $held) {
    skipUnlessSupported($source);
    $this->{$source}(scripts());
    $_COOKIE['AltCookieAddon'] = $choice;

    $html = renderTag('cookieFields');

    foreach ($sent as $script) {
        expect($html)->toContain($script);
    }

    foreach ($held as $script) {
        expect($html)->not->toContain($script);
    }
})->with('settings sources')->with([
    'declined' => [1, ['necessary()'], ['analytics()', 'advertising()']],
    'analytics only' => [2, ['necessary()', 'analytics()'], ['advertising()']],
    'advertising only' => [3, ['necessary()', 'advertising()'], ['analytics()']],
    'everything' => [4, ['necessary()', 'analytics()', 'advertising()'], []],
]);

it('holds back a category that is switched off even when the visitor agreed', function (string $source) {
    skipUnlessSupported($source);
    $this->{$source}(['enable_analytics' => false, 'enable_advertising' => true] + scripts());
    $_COOKIE['AltCookieAddon'] = 4;

    expect(renderTag('cookieFields'))
        ->toContain('advertising()')
        ->not->toContain('analytics()');
})->with('settings sources');

it('treats a category missing from the settings as switched off', function (string $source) {
    skipUnlessSupported($source);
    $this->{$source}(['analytics' => '<script>analytics()</script>']);
    $_COOKIE['AltCookieAddon'] = 4;

    expect(renderTag('cookieFields'))->not->toContain('analytics()');
})->with('settings sources');

it('loads Google only when it is switched on and has a tag id', function (string $source) {
    skipUnlessSupported($source);

    $this->{$source}(['enable_google' => true, 'google_tag_id' => 'G-TEST123']);
    expect(renderTag('google'))->toContain('G-TEST123');

    $this->{$source}(['enable_google' => false, 'google_tag_id' => 'G-TEST123']);
    expect(renderTag('google'))->not->toContain('G-TEST123');

    $this->{$source}(['enable_google' => true]);
    expect(renderTag('google'))->not->toContain('gtag');
})->with('settings sources');

it('uses the cookie lifetime from the settings, or 30 days', function (string $source) {
    skipUnlessSupported($source);

    $this->{$source}(['cookie_lifetime' => 90]);
    $ninety = renderTag('init');

    $this->{$source}(['enable_google' => true]);
    $default = renderTag('init');

    expect($ninety)->not->toContain('{{ cookie_lifetime }}')
        ->and($default)->not->toContain('{{ cookie_lifetime }}')
        ->and($ninety)->not->toBe($default)
        ->and(str_replace('90', '30', $ninety))->toBe($default);
})->with('settings sources');

it('ticks the checkboxes that default to on until the visitor chooses', function (string $source) {
    skipUnlessSupported($source);
    $this->{$source}(['enable_analytics_default' => true, 'enable_advertising_default' => false]);

    expect(renderTag('checkboxes', ['checkbox' => 'enable_analytics_default']))->toBe('checked')
        ->and(renderTag('checkboxes', ['checkbox' => 'enable_advertising_default']))->toBe('');

    $_COOKIE['AltCookieAddon'] = 3;

    expect(renderTag('checkboxes', ['checkbox' => 'enable_analytics_default']))->toBe('')
        ->and(renderTag('checkboxes', ['checkbox' => 'enable_advertising_default']))->toBe('checked');
})->with('settings sources');

it('shows the simple popup only when asked to', function (string $source) {
    skipUnlessSupported($source);

    $this->{$source}(['simple_popup' => true]);
    $simple = renderTag('toast');

    $this->{$source}(['simple_popup' => false]);
    $full = renderTag('toast');

    expect($simple)->not->toBe($full)
        ->and($full)->toContain('alt-cookies-analytics')
        ->and($simple)->not->toContain('alt-cookies-analytics');
})->with('settings sources');
