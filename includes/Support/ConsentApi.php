<?php
namespace FabrielSoftware\TeamManager\Support;

if (!defined('ABSPATH')) exit;

/**
 * Integration der offiziellen WP Consent API (gegen den Quellcode der
 * WP Consent API v2.1.0 geprüft; deren „Tested up to“: WordPress 7.2).
 *
 * Meldet das Plugin für die Site-Health-Prüfung der WP Consent API an,
 * registriert die genutzten Browser-Speichereinträge sowie den externen Dienst
 * fussball.de über `wp_add_cookie_info()` und erkennt, ob ein
 * Consent-Management-Plugin (CMP) aktiv ist.
 *
 * Ohne aktive WP Consent API – oder wenn kein CMP einen Einwilligungstyp bzw.
 * Wartehaken definiert – bleibt das Verhalten des Plugins unverändert.
 */
class ConsentApi {

    const DEFAULT_CATEGORY       = 'marketing';
    const DEFAULT_SERVICE        = 'fussball.de';
    const STORAGE_KEY_PERSISTENT = 'fsTmWidgetConsent';
    const STORAGE_KEY_SESSION    = 'fsTmWidgetConsentSession';
    const SERVICE_ENTRY_NAME     = 'fussballde_widget';

    /**
     * Registriert die Compliance-Meldung und die Cookie-/Storage-Hinweise.
     */
    public static function init() {
        $plugin = plugin_basename(FS_TM_FILE);
        add_filter("wp_consent_api_registered_{$plugin}", '__return_true');

        // Erst auf `init` registrieren, damit Übersetzungen nicht vor `init`
        // geladen werden (WordPress 6.7–7.2 `_load_textdomain_just_in_time`).
        add_action('init', array(__CLASS__, 'registerCookieInfo'));
    }

    /**
     * Prüft, ob das WP-Consent-API-Plugin aktiv ist.
     *
     * @return bool
     */
    public static function isAvailable() {
        return function_exists('wp_get_consent_type');
    }

    /**
     * Liefert den aktiven Einwilligungstyp ('optin', 'optout' oder '').
     *
     * @return string
     */
    public static function consentType() {
        if (!self::isAvailable()) {
            return '';
        }

        return (string) wp_get_consent_type();
    }

    /**
     * Prüft, ob ein CMP den dynamischen Wartehaken (`waitfor_consent_hook`)
     * registriert hat (z. B. für clientseitige GeoIP-Regionserkennung).
     *
     * Verwendet bewusst `has_filter()` statt `apply_filters()` auf den fremden
     * Hook-Namen, um weder fremde Callbacks verfrüht auszulösen noch gegen
     * Präfix-Regeln zu verstoßen. Die eigentliche Laufzeit-Auswertung von
     * `window.waitfor_consent_hook` übernimmt das Frontend-Skript.
     *
     * @return bool
     */
    public static function waitsForConsentHook() {
        if (!self::isAvailable()) {
            return false;
        }

        return has_filter('wp_consent_api_waitfor_consent_hook') !== false;
    }

    /**
     * Prüft, ob über die WP Consent API tatsächlich ein CMP aktiv ist.
     *
     * Ist die WP Consent API installiert, aber kein CMP definiert einen
     * Einwilligungstyp oder Wartehaken, liefert diese Methode `false` und das
     * Plugin verhält sich unverändert.
     *
     * @return bool
     */
    public static function isCmpActive() {
        if (!self::isAvailable()) {
            return false;
        }

        return self::consentType() !== '' || self::waitsForConsentHook();
    }

    /**
     * Einwilligungskategorie für externe fussball.de-Widgets.
     *
     * @return string Standardmäßig 'marketing'.
     */
    public static function category() {
        /**
         * Ermöglicht es, die WP-Consent-API-Kategorie für fussball.de-Widgets
         * anzupassen (z. B. 'marketing', 'preferences', 'statistics').
         *
         * @param string $category Standardmäßig 'marketing'.
         */
        $raw      = apply_filters('fs_tm_consent_category', self::DEFAULT_CATEGORY);
        $category = is_string($raw) ? trim($raw) : '';

        if ($category === '') {
            $category = self::DEFAULT_CATEGORY;
        }

        if (function_exists('wp_validate_consent_category')) {
            return (string) wp_validate_consent_category($category);
        }

        $sanitized = sanitize_key($category);
        return $sanitized !== '' ? $sanitized : self::DEFAULT_CATEGORY;
    }

    /**
     * Dienstname für feingranulare Service-Einwilligungen der WP Consent API.
     *
     * @return string Standardmäßig 'fussball.de'.
     */
    public static function serviceName() {
        /**
         * Ermöglicht es, den Dienstnamen für die WP Consent API anzupassen
         * (Standard: 'fussball.de').
         *
         * @param string $service Dienstname.
         */
        $raw     = apply_filters('fs_tm_consent_service', self::DEFAULT_SERVICE);
        $service = is_string($raw) ? trim(sanitize_text_field($raw)) : '';

        return $service !== '' ? $service : self::DEFAULT_SERVICE;
    }

    /**
     * Serverseitige Einwilligungsprüfung für externe fussball.de-Widgets.
     *
     * Hinweis: Für Frontend-Blöcke nutzt der Core den cache-sicheren
     * Slot-Modus mit clientseitiger Auswertung in `frontend.js`. Diese Methode
     * steht für serverseitige Prüfungen und Erweiterungen bereit.
     *
     * @return bool
     */
    public static function hasConsent() {
        if (!self::isCmpActive()) {
            return true;
        }

        if (self::consentType() === '' && self::waitsForConsentHook()) {
            return false;
        }

        $requested_by = plugin_basename(FS_TM_FILE);

        if (function_exists('wp_has_service_consent')) {
            return (bool) wp_has_service_consent(self::serviceName(), $requested_by);
        }

        if (function_exists('wp_has_consent')) {
            return (bool) wp_has_consent(self::category(), $requested_by);
        }

        return true;
    }

    /**
     * Konfiguration für `window.fsTmFrontend.consentApi`.
     *
     * @return array{active:bool,category:string,service:string}
     */
    public static function frontendConfig() {
        return array(
            'active'   => self::isCmpActive(),
            'category' => self::category(),
            'service'  => self::serviceName(),
        );
    }

    /**
     * Registriert die Browser-Speichereinträge der Zwei-Klick-Lösung sowie den
     * externen Dienst fussball.de bei der WP Consent API.
     *
     * Durch die Registrierung des Dienstes erscheint er in
     * `WP_Consent_API::$cookie_info->get_service_info()` und ordnet
     * `wp_has_service_consent()` automatisch der konfigurierten Kategorie zu.
     */
    public static function registerCookieInfo() {
        if (!function_exists('wp_add_cookie_info')) {
            return;
        }

        wp_add_cookie_info(
            self::STORAGE_KEY_PERSISTENT,
            'Fabriel Team Manager',
            'functional',
            __('Dauerhaft (bis zur Löschung im Browser oder Widerruf)', 'fabriel-team-manager'),
            __('Speichert die ausdrückliche Zustimmung der Zwei-Klick-Lösung für eingebettete fussball.de-Widgets im Browser.', 'fabriel-team-manager'),
            '',
            false,
            false,
            'LOCALSTORAGE',
            ''
        );

        wp_add_cookie_info(
            self::STORAGE_KEY_SESSION,
            'Fabriel Team Manager',
            'functional',
            __('Sitzung', 'fabriel-team-manager'),
            __('Merkt sich die einmalige Zustimmung der Zwei-Klick-Lösung für eingebettete fussball.de-Widgets bis zum Schließen des Browser-Tabs.', 'fabriel-team-manager'),
            '',
            false,
            false,
            'LOCALSTORAGE',
            ''
        );

        wp_add_cookie_info(
            self::SERVICE_ENTRY_NAME,
            self::serviceName(),
            self::category(),
            __('Vom Anbieter fussball.de festgelegt (siehe dessen Datenschutzerklärung)', 'fabriel-team-manager'),
            __('Einbindung von Spielplänen und Tabellen über den externen Dienst fussball.de.', 'fabriel-team-manager'),
            __('IP-Adresse und technische Verbindungsdaten (User-Agent) beim Laden externer Widgets', 'fabriel-team-manager'),
            false,
            false,
            'API',
            'https://www.fussball.de'
        );
    }
}
