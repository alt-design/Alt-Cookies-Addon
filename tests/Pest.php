<?php

use AltDesign\AltCookiesAddon\Helpers\Data;
use AltDesign\AltCookiesAddon\Tests\EloquentTestCase;
use AltDesign\AltCookiesAddon\Tests\TestCase;
use Statamic\Facades\User;

uses(TestCase::class)->in('Feature');
uses(EloquentTestCase::class)->in('Eloquent');

// Statamic 6 has addon settings; 4 and 5 do not, and carry on with the old content file.
function onStatamic6(): void
{
    if (! Data::addonSettingsSupported()) {
        test()->markTestSkipped('Statamic 6 and up only.');
    }
}

function beforeStatamic6(): void
{
    if (Data::addonSettingsSupported()) {
        test()->markTestSkipped('Statamic 4 and 5 only.');
    }
}

function skipUnlessSupported(string $source): void
{
    if ($source === 'writeAddonSettings') {
        onStatamic6();
    }
}

function cookiesTester()
{
    return User::make()->id('cookies-tester')->email('cookies@example.com')->makeSuper();
}

function saveThroughControlPanel(array $values)
{
    return test()->actingAs(cookiesTester())->post(cp_route('alt-cookies-addon.save'), $values);
}

/**
 * The values the settings page in the control panel is given to show.
 */
function settingsPageValues(): array
{
    app()->forgetInstance(Data::BINDING);

    $response = test()->actingAs(cookiesTester())->get(cp_route('alt-cookies-addon.index'))->assertOk();
    $data = $response->original->getData();

    $values = $data['page']['props']['values'] ?? $data['values'];

    return collect($values)->all();
}

/**
 * What a tag puts on the page, e.g. renderTag('cookieFields') for {{ AltCookies:cookieFields }}.
 */
function renderTag(string $method, array $params = []): string
{
    app()->forgetInstance(Data::BINDING);

    return trim((string) \Statamic\Statamic::tag('AltCookies:'.$method)->params($params)->fetch());
}
