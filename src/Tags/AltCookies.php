<?php namespace AltDesign\AltCookiesAddon\Tags;

use Illuminate\Foundation\Vite;

use Statamic\Tags\Tags;
use Statamic\Facades\Blink;

use AltDesign\AltCookiesAddon\Helpers\Data;
use AltDesign\AltCookiesAddon\Support\PolicyWriter;

class AltCookies extends Tags
{
    protected static $handle = 'AltCookies';

    /**
     * The {{ AltCookies:init }} tag.
     * Returns script to init the Frontend Manager from Vite
     * @return string|array
     */
    public function init()
    {
        $data = new Data('settings');

        $return = [];
        $return[] = '<script>';
        // Read the file and swap out the tags
        $js = file_get_contents(__DIR__ . '/../../resources/js/alt-cookies-init.js');
        $js = str_replace([
            '{{ cookie_lifetime }}',
            '{{ consent_event_name }}',
            '{{ policy_url }}',
        ], [
            $data->get('cookie_lifetime') ?? 30,
            json_encode($data->get('consent_event_name') ?? 'alt_cookies_consent_update', JSON_HEX_TAG),
            json_encode($this->policyLink(), JSON_HEX_TAG),
        ], $js);
        $return[] = $js;
        $return[] = '</script>';
        return implode(' ', $return);
    }

    /**
     * The {{ AltCookies:consentDefault }} tag.
     * Declares the consent baseline, then any stored choice, before anything on the page can
     * track. Called both by scripts.antlers.html and by the google tag, so it only returns the
     * script the first time it runs in a request.
     * @return string|array
     */
    public function consentDefault()
    {
        if (Blink::has('alt-cookies-consent-default')) {
            return;
        }

        Blink::put('alt-cookies-consent-default', true);

        $data = new Data('settings');

        $js = file_get_contents(__DIR__ . '/../../resources/js/alt-cookies-consent-default.js');
        $js = str_replace([
            '{{ default_analytics_consent }}',
            '{{ default_advertising_consent }}',
        ], [
            // Absent on installs that predate the setting, where denied is the safe read
            $data->get('default_analytics_consent') ?? 'denied',
            $data->get('default_advertising_consent') ?? 'denied',
        ], $js);

        return '<script>' . $js . '</script>';
    }

    /**
     * The {{ AltCookies:google }} tag.
     * gtag.js / Tag Manager stuff, put the tagID in etc.
     * Self contained, it sets consent itself before loading anything.
     * @return string|array
     */
    public function google()
    {
        $data = new Data('settings');
        $gConf = new Data('google');

        // bail if google's disabled or there's no tag id
        if (!$data->get('enable_google') || !($gtagId = $data->get('google_tag_id'))) {
            return;
        }

        $return = [];

        // Consent has to be set before the tag loads, otherwise tags that aren't consent mode
        // aware (Meta, TikTok et al in a GTM container) fire before the user has chosen. This
        // also defines dataLayer and gtag. scripts.antlers.html has normally emitted it already,
        // in which case this returns nothing, but asking keeps the tag safe used on its own.
        $return[] = $this->consentDefault();

        // GTM- ids are containers and need the Tag Manager snippet, everything else is a gtag.js tag
        if (str_starts_with($gtagId, 'GTM-')) {
            $return[] = sprintf($gConf->get('gtm_js_formatter'), $gtagId);

            return implode(' ', $return);
        }

        $return[] = sprintf($gConf->get('gtag_js_formatter'), $gtagId); // Load gtag.js
        $return[] = sprintf($gConf->get('gtag_js_datalayer'), $gtagId); // Setup datalayer

        return implode(' ', $return);
    }

    /**
     * The {{ AltCookies:AddonAssets }} tag.
     * Puts the Vite assets on the frontent
     * @return string|array
     */
    public function AddonAssets()
    {
        $vite = (new Vite)->useHotfile( __DIR__ . '/../../resources/dist/hot')->useBuildDirectory('vendor/alt-cookies/build');
        $assets = sprintf('<script data-cfasync="false" type="module" src="%s"></script>', $vite->asset('resources/js/alt-cookies-addon.js'));
        $assets .= sprintf('<script data-cfasync="false" type="module" src="%s"></script>', $vite->asset('resources/js/frontend-manager.js'));
        return $assets;
    }

    public function defaultCSS()
    {
        $vite = (new Vite)->useHotfile( __DIR__ . '/../../resources/dist/hot')->useBuildDirectory('vendor/alt-cookies/build');
        $assets = sprintf('<link data-cfasync="false" rel="stylesheet" href="%s"/>', $vite->asset('resources/css/alt-cookies-addon.css'));
        return $assets;
    }

    /**
     * The {{ AltCookies:cookieFields }} tag.
     * Outputs the necessary snippet as it is, and each optional category inside an inert
     * template that the frontend manager activates once the visitor has consented to it.
     * @return string
     */
    public function cookieFields()
    {
        $data = new Data('settings');

        $return = [$data->get('necessary')];

        foreach (['analytics', 'advertising'] as $category) {
            if ($data->get('enable_' . $category) && filled($data->get($category))) {
                $return[] = sprintf(
                    '<template data-alt-cookies-category="%s">%s</template>',
                    $category,
                    $data->get($category)
                );
            }
        }

        return implode(' ', $return);
    }

    /**
     * The {{ AltCookies:toast }} tag.
     * Pass overlay="false" to show a compact banner at the bottom of the viewport without the page backdrop.
     * @return \Illuminate\Contracts\View\View
     */
    public function toast()
    {
        $data = new Data('settings');
        $view = ($data->get('simple_popup') ?? false) ? 'alt-cookies::consent-simple' : 'alt-cookies::consent';
        return view($view, ['overlay' => $this->overlayEnabled()]);
    }

    /**
     * Whether the toast should dim the page behind it. Defaults to true when the parameter is not given.
     * Statamic already turns the literal strings 'true' and 'false' into booleans, and filter_var is kept
     * for the other spellings authors use, such as "no", "off" and "0". Unrecognised values keep the overlay.
     * @return bool
     */
    protected function overlayEnabled()
    {
        $overlay = $this->params->get('overlay');
        if ($overlay === null || $overlay === '') {
            return true;
        }
        return filter_var($overlay, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
    }

    public function scripts()
    {
        return view('alt-cookies::scripts');
    }

    // Support for customs
    public function reset()
    {
        return 'window.altCookies.resetConsent()';
    }

    /**
     * The {{ AltCookies:preferences }} tag.
     * Reopens the panel with the visitor's current choices, for a template that
     * wants a button of its own rather than a link in page content.
     *
     * @return string
     */
    public function preferences()
    {
        return 'window.altCookies.showPreferences()';
    }

    public function accept()
    {
        $simple = $this->params->get('simple') ?? false;
        if ($simple) {
            return 'window.altCookies.simpleConsentGranted()';
        }
        return 'window.altCookies.userConsentGranted()';
    }

    /**
     * The {{ AltCookies:acceptAll }} tag.
     * Accepts every category the banner offers.
     * @return string
     */
    public function acceptAll()
    {
        return 'window.altCookies.acceptAll()';
    }

    public function decline()
    {
        return 'window.altCookies.userConsentDenied()';
    }

    /**
     * The {{ AltCookies:declineLabel }} tag.
     * The text on the decline button.
     * @return string
     */
    public function declineLabel()
    {
        return e((new Data('settings'))->get('decline_label') ?: 'Accept Necessary');
    }

    /**
     * The {{ AltCookies:purposes }} tag pair.
     * What each category the panel asks about is for, so the visitor knows what they are agreeing to.
     * @return array<int, array{label: string, purpose: string}>
     */
    public function purposes()
    {
        $data = new Data('settings');

        return collect(['necessary' => 'Necessary', 'analytics' => 'Analytics', 'advertising' => 'Advertising'])
            ->filter(fn (string $label, string $category) => $category === 'necessary' || $this->categoryEnabled($category))
            ->map(fn (string $label, string $category) => [
                'label' => $label,
                'purpose' => e($data->get($category.'_purpose') ?: PolicyWriter::BLURBS[$category]),
            ])
            ->values()
            ->all();
    }

    /**
     * The {{ AltCookies:policyUrl }} tag.
     * The cookie policy page from the settings, empty when none is set.
     * @return string
     */
    public function policyUrl()
    {
        return e($this->policyLink() ?? '');
    }

    /**
     * The cookie policy address, accepted only as a path or a web address so it cannot run script.
     * @return string|null
     */
    protected function policyLink()
    {
        $url = trim((string) (new Data('settings'))->get('policy_url'));

        return preg_match('#^(/(?!/)|https?://)#i', $url) ? $url : null;
    }

    /**
     * The {{ AltCookies:enabled category="analytics" }} tag.
     * Whether a consent category is switched on in the settings, so the panel only asks
     * about cookies the site can actually set.
     * @return bool
     */
    public function enabled()
    {
        return $this->categoryEnabled((string) $this->params->get('category'));
    }

    /**
     * Whether an optional consent category is switched on in the settings.
     * @param string $category
     * @return bool
     */
    protected function categoryEnabled(string $category)
    {
        return in_array($category, ['analytics', 'advertising'], true)
            && (bool) (new Data('settings'))->get('enable_'.$category);
    }

    /**
     * The {{ AltCookies:checkboxes }} tag.
     * Ticks a checkbox from its configured default. A returning visitor's own choices are
     * applied in the browser when the panel reopens, so the page does not vary by cookie.
     * @return string
     */
    public function checkboxes()
    {
        $data = new Data('settings');

        return $data->get($this->params->get('checkbox')) ? 'checked' : '';
    }
}
