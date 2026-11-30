<?php
namespace FabrielSoftware\TeamManager\Admin;

if (!defined('ABSPATH')) exit;

/**
 * Meldungen nach einer Weiterleitung.
 *
 * Nach jeder schreibenden Aktion wird umgeleitet. Der Grund steht als Parameter in der
 * Adresse und wird hier in Text übersetzt. Die Ausgabe trägt `fs-tm-notice`; das
 * Admin-Skript verschiebt sie in den schwebenden Stapel, damit nichts den Inhalt verrückt.
 */
class Notices {

    /** Nonce, mit dem die eigenen Weiterleitungen ihre Anzeigeparameter kennzeichnen. */
    const NONCE_ACTION = 'fs_tm_notice';
    const NONCE_FIELD  = 'fs_tm_notice_nonce';

    /**
     * Leitet nach einer schreibenden Aktion auf eine Verwaltungsseite um (Post/Redirect/Get)
     * und beendet die Ausführung. Der mitgegebene Nonce weist die Anzeigeparameter als
     * eigene aus; fremd gesetzte Parameter werden dadurch ignoriert.
     */
    public static function redirect($page, array $args = array()) {
        wp_safe_redirect(Layout::url($page, self::withNonce($args)));
        exit;
    }

    /**
     * Ergänzt eine Parameterliste um den Anzeige-Nonce.
     *
     * Öffentlicher Erweiterungs-Punkt: Add-ons, die auf eine Seite des Core umleiten,
     * lassen ihre Anzeigeparameter hier kennzeichnen, damit der Core sie akzeptiert.
     *
     * @param array<string,mixed> $args
     * @return array<string,mixed>
     */
    public static function withNonce(array $args) {
        $args[self::NONCE_FIELD] = wp_create_nonce(self::NONCE_ACTION);
        return $args;
    }

    public static function render() {
        // PRG-Muster: Die Statusparameter werden ausschließlich über den eigenen Redirect
        // gesetzt. Der Nonce wird dort erzeugt und hier geprüft, damit fremde Parameter
        // in der Adresse keine Meldung auslösen.
        $fs_tm_nonce = isset($_GET[self::NONCE_FIELD]) ? sanitize_text_field(wp_unslash($_GET[self::NONCE_FIELD])) : '';
        if ($fs_tm_nonce === '' || !wp_verify_nonce($fs_tm_nonce, self::NONCE_ACTION)) {
            do_action('fs_tm_admin_notices');
            return;
        }

        $success = array(
            'deleted'       => __('Mannschaft gelöscht.', 'fabriel-team-manager'),
            'saved'         => __('Mannschaft und Zeiträume gespeichert.', 'fabriel-team-manager'),
            'created'       => __('Neue Mannschaft angelegt. Trage nun die Widget-IDs ein.', 'fabriel-team-manager'),
            'privacy_saved' => __('Datenschutz-Einstellungen gespeichert.', 'fabriel-team-manager'),
            'restored'      => __('Der Stand vor dem letzten Import wurde wiederhergestellt.', 'fabriel-team-manager'),
        );

        foreach ($success as $key => $message) {
            if (isset($_GET[$key])) {
                Layout::notice('success', $message);
            }
        }

        if (isset($_GET['duplicate_page'])) {
            $dup_key   = 'fs_tm_dup_page_warning_' . get_current_user_id();
            $dup_teams = get_transient($dup_key);
            if ($dup_teams !== false) {
                delete_transient($dup_key);
            }
            if (is_array($dup_teams) && !empty($dup_teams)) {
                $dup_list = implode(', ', array_map('wp_strip_all_tags', $dup_teams));
                $dup_msg  = sprintf(
                    /* translators: %s: comma-separated list of team names */
                    __('Hinweis: Die zugeordnete Seite wird bereits von einer anderen Mannschaft verwendet (%s). Bei automatischer Erkennung gewinnt die zuerst aufgeführte Mannschaft.', 'fabriel-team-manager'),
                    $dup_list
                );
            } else {
                $dup_msg = __('Hinweis: Die zugeordnete Seite wird bereits von einer anderen Mannschaft verwendet. Bei automatischer Erkennung gewinnt die zuerst aufgeführte Mannschaft.', 'fabriel-team-manager');
            }
            Layout::notice('warning', $dup_msg);
        }

        if (isset($_GET['imported'])) {
            $mode = isset($_GET['mode']) ? sanitize_key(wp_unslash($_GET['mode'])) : 'replace';
            $text = ($mode === 'merge')
                ? __('Sicherung eingespielt: vorhandene Mannschaften wurden ergänzt bzw. aktualisiert.', 'fabriel-team-manager')
                : __('Sicherung eingespielt: der bisherige Bestand wurde ersetzt.', 'fabriel-team-manager');

            $undo = '';
            if (ExportImport::hasRestorePoint()) {
                $url  = wp_nonce_url(
                    Layout::url(SettingsPage::SLUG, array('action' => 'fs_tm_restore_backup')),
                    'fs_tm_restore_backup_action',
                    'fs_tm_restore_nonce'
                );
                $undo = ' <a href="' . esc_url($url) . '">' . esc_html__('Import rückgängig machen', 'fabriel-team-manager') . '</a>';
            }
            Layout::notice('success', $text, $undo);
        }

        if (isset($_GET['error'])) {
            $errors = array(
                'slug_exists'              => __('Eine Mannschaft mit diesem Kürzel existiert bereits.', 'fabriel-team-manager'),
                'invalid_json'             => __('Ungültige JSON-Datei oder Datei zu groß.', 'fabriel-team-manager'),
                'import_failed'            => __('Die Sicherung konnte nicht eingespielt werden. Möglicherweise stammt sie aus einer neueren Version.', 'fabriel-team-manager'),
                'import_validation_failed' => __('Import abgebrochen: Die Datei enthält ungültige Angaben.', 'fabriel-team-manager'),
                'empty_name'               => __('Bitte einen Namen für die Mannschaft eingeben.', 'fabriel-team-manager'),
                'no_restore_point'         => __('Es ist kein Wiederherstellungspunkt mehr vorhanden.', 'fabriel-team-manager'),
                'validation_failed'        => __('Speichern abgebrochen. Bitte die rot markierten Felder korrigieren; die Eingaben wurden beibehalten.', 'fabriel-team-manager'),
            );

            $code = sanitize_key(wp_unslash($_GET['error']));
            if (isset($errors[$code])) {
                $details_html = '';
                if ($code === 'import_validation_failed') {
                    $transient_key = 'fs_tm_import_errors_' . get_current_user_id();
                    $import_errors = get_transient($transient_key);
                    if (is_array($import_errors) && !empty($import_errors)) {
                        delete_transient($transient_key);
                        $items = '';
                        foreach ($import_errors as $err) {
                            $items .= '<li>' . esc_html(wp_strip_all_tags((string) $err)) . '</li>';
                        }
                        $details_html = '<ul>' . $items . '</ul>';
                    }
                }
                Layout::notice('error', $errors[$code], $details_html);
            }
        }

        do_action('fs_tm_admin_notices');
    }
}
