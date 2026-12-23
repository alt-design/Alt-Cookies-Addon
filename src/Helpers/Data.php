<?php namespace AltDesign\AltCookiesAddon\Helpers;

use Statamic\Facades\Addon;
use Statamic\Facades\Blueprint;
use Statamic\Facades\YAML;
use Statamic\Filesystem\Manager;

/**
 * Class Data
 *
 * @package  AltDesign\AltCookiesAddon
 * @author   Ben Harvey <ben@alt-design.net>, Natalie Higgins <natalie@alt-design.net>, Benammi Swift <benammi@alt-design.net>
 * @license  Copyright (C) Alt Design Limited - All Rights Reserved - licensed under the MIT license
 * @link     https://alt-design.net
 */
class Data
{
    /**
     * The addon's package name, which is how Statamic identifies it.
     */
    const ADDON = 'alt-design/alt-cookies';

    /**
     * Container key holding the settings for the current request, so they are read once.
     */
    const BINDING = 'alt-cookies.settings';

    /**
     * Statamic caches a blueprint's fields by its handle, so no other addon may use this one.
     */
    const BLUEPRINT_HANDLE = 'alt_cookies_settings';

    /**
     * Where the settings lived before Statamic had addon settings, relative to the site root.
     */
    const LEGACY_PATH = 'content/alt-cookies/settings.yaml';

    /**
     * @var
     */
    public $type;

    /**
     * @var Manager - The manager class for Statamic
     */
    public $manager;

    /**
     * @var mixed|null
     */
    public $currentFile;

    /**
     * @var array
     */
    public $data;

    /**
     * Data constructor.
     *
     * @param $type
     */
    public function __construct($type)
    {
        $this->type = $type;

        // New up Statamic File Manager
        $this->manager = new Manager();

        // Statamic 6 keeps addon settings itself, in resources/addons or in the database,
        // whichever the site is set up for. Older versions only have our own file.
        if ($this->usesAddonSettings()) {
            $this->data = app()->bound(self::BINDING) ? app(self::BINDING) : self::readAddonSettings();
        } else {
            // Grab the current file we're working with
            if ($type == 'google') {
                $this->currentFile = $this->manager->disk()->get(__DIR__ . '/../../resources/config/google.yaml');
            } else {
                $this->currentFile = $this->manager->disk()->get('content/alt-cookies/' . $this->type . '.yaml');
            }

            $this->data = Yaml::parse($this->currentFile) ?? [];
        }
    }

    /**
     * Whether this version of Statamic stores addon settings for us (6 and up).
     *
     * @return bool
     */
    public function usesAddonSettings()
    {
        return $this->type === 'settings' && self::addonSettingsSupported();
    }

    /**
     * Whether Statamic has addon settings at all.
     *
     * @return bool
     */
    public static function addonSettingsSupported()
    {
        $addon = Addon::get(self::ADDON);

        return $addon !== null && method_exists($addon, 'settings');
    }

    /**
     * The saved settings, exactly as stored. A site that has not saved since updating has no
     * record yet, so it is given the old content/alt-cookies/settings.yaml. Once a record exists
     * it wins, even when empty, so clearing every field does not bring the old values back.
     *
     * @return array
     */
    public static function readAddonSettings()
    {
        $stored = self::storedAddonSettings();

        if ($stored === null) {
            $stored = Yaml::parse((new Manager())->disk()->get(self::LEGACY_PATH));
        }

        return $stored ?? [];
    }

    /**
     * Whether Statamic holds a settings record for this addon, as opposed to the old content
     * file or nothing at all.
     *
     * @return bool
     */
    public static function hasAddonSettings()
    {
        return self::addonSettingsSupported() && self::storedAddonSettings() !== null;
    }

    /**
     * What Statamic has stored for this addon, or null when it has nothing.
     *
     * Read from where Statamic keeps it rather than through $addon->settings(): that object
     * runs every value through Antlers as it is built, on every page, and one value with a
     * stray "{{" in it would then take the whole site down, this settings page included.
     * Nothing here is a template.
     *
     * @return array|null
     */
    protected static function storedAddonSettings()
    {
        $repository = app(\Statamic\Contracts\Addons\SettingsRepository::class);

        // statamic/eloquent-driver with addon settings in the database
        if ($repository instanceof \Statamic\Eloquent\AddonSettings\AddonSettingsRepository) {
            $model = app('statamic.eloquent.addon_settings.model')::find(self::ADDON);

            return $model ? ($model->settings ?? []) : null;
        }

        // Statamic's default: resources/addons/alt-cookies.yaml
        if ($repository instanceof \Statamic\Addons\FileSettingsRepository) {
            $path = resource_path('addons/' . Addon::get(self::ADDON)->slug() . '.yaml');

            return file_exists($path) ? (Yaml::parse(file_get_contents($path)) ?? []) : null;
        }

        // Anything else a site has bound: ask it.
        $record = $repository->find(self::ADDON);

        return $record ? $record->raw() : null;
    }

    /**
     * Gets data from the Yaml file by key.
     *
     * @param $key
     * @return mixed|null
     */
    public function get($key)
    {
        return $this->data[$key] ?? null;
    }

    public function getBlueprint($default = false)
    {
        if($default) {
            $contents = YAML::file(__DIR__ . '/../../resources/blueprints/settings.yaml')->parse();

            return Blueprint::make(self::BLUEPRINT_HANDLE)->setContents($contents);
        }

        return false;
    }

    /**
     * Sets data in the Yaml file by key.
     *
     * @param $key
     * @param $value
     * @return void
     */
    public function set($key, $value)
    {
        $this->data[$key] = $value;

        $this->setAll($this->data);
    }

    /**
     * Save the settings through Statamic, so its events fire and it decides where they go,
     * then make what is stored match what was saved, value for value.
     *
     * Statamic leaves empty values out as it saves, and the eloquent driver also leaves out
     * false and 0, so a switch that is on unless told otherwise would read as on again after
     * being saved off. Statamic also reads every value as Antlers when it is handed them and
     * gives up on text it cannot read ("{{" with no "}}"), which a pasted script may well
     * contain. Those settings are stored all the same: they are scripts, not templates.
     *
     * @param array $values
     * @return void
     */
    protected function saveAddonSettings($values)
    {
        $repository = app(\Statamic\Contracts\Addons\SettingsRepository::class);
        $addon = Addon::get(self::ADDON);

        try {
            $settings = $repository->make($addon, $values);
        } catch (\Throwable $unreadable) {
            $settings = null;
        }

        if ($settings) {
            $settings->save();
        }

        if (self::storedAddonSettings() == $values) {
            return;
        }

        if ($repository instanceof \Statamic\Eloquent\AddonSettings\AddonSettingsRepository) {
            $model = app('statamic.eloquent.addon_settings.model')::firstOrNew(['addon' => self::ADDON]);
            $model->settings = $values;
            $model->save();
        } elseif ($repository instanceof \Statamic\Addons\FileSettingsRepository) {
            $path = resource_path('addons/' . $addon->slug() . '.yaml');

            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0755, true);
            }

            file_put_contents($path, Yaml::dump($values));
        } elseif (! $settings) {
            throw $unreadable;
        }
    }

    /**
     * Returns all data from the Yaml file.
     *
     * @return array
     */
    public function all()
    {
        return $this->data;
    }

    /**
     * Sets all data in the Yaml file.
     *
     * @param $data
     * @return void
     */
    public function setAll($data)
    {
        $this->data = $data;

        if ($this->usesAddonSettings()) {
            $this->saveAddonSettings($this->data);

            // The next read in this request must see what was just saved.
            app()->forgetInstance(self::BINDING);
        } else {
            $this->manager->disk()->put('content/alt-cookies/' . $this->type . '.yaml', Yaml::dump($this->data));
        }
    }

}
