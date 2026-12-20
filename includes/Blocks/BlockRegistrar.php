<?php
namespace FabrielSoftware\TeamManager\Blocks;

use FabrielSoftware\TeamManager\Data\TeamRepository;
use FabrielSoftware\TeamManager\Design\Scheme;
use FabrielSoftware\TeamManager\Support\ConsentApi;

if (!defined('ABSPATH')) exit;

class BlockRegistrar {
    private static $widget_editor_handle = '';
    private static $frontend_localized   = false;

    public static function init() {
        add_filter('block_categories_all', array(__CLASS__, 'addCategory'), 10, 2);
        add_action('init', array(__CLASS__, 'registerBlocks'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'localizeFrontendData'), PHP_INT_MAX - 50);
        add_action('enqueue_block_editor_assets', array(__CLASS__, 'localizeBlockEditorData'));
    }

    public static function addCategory($categories, $block_editor_context = null) {
        return array_merge(array(array('slug' => 'fs-tm-blocks', 'title' => '⚽ Fabriel Team Manager')), $categories);
    }

    /**
     * Erlaubte HTML-Elemente der Block-Ausgabe.
     *
     * Die Rückgabewerte der `render_callback`s werden von WordPress unverändert
     * ausgegeben und müssen daher vollständig maskiert sein. Der letzte Schritt vor
     * der Rückgabe ist deshalb `wp_kses()` mit genau dieser Liste.
     *
     * `wp_kses_post()` allein genügt nicht: Die Standardliste kennt weder
     * `<template>` (Lazy-Loading der inaktiven Zeiträume) noch `<select>`,
     * `<option>` oder `<input>` (Zeitraum-Auswahl und Zwei-Klick-Lösung). Diese
     * Elemente würden stillschweigend entfernt und die Karte wäre unbedienbar.
     *
     * @return array<string,array<string,bool>> Liste im Format von wp_kses_allowed_html().
     */
    public static function allowedCardHtml() {
        $allowed = wp_kses_allowed_html('post');

        $global = array(
            'class'      => true,
            'id'         => true,
            'style'      => true,
            'title'      => true,
            'hidden'     => true,
            // wp_kses() unterstützt den Platzhalter `data-*` seit WordPress 5.0
            // (siehe wp_kses_attr_check()); das Plugin verlangt mindestens 6.1.
            'data-*'     => true,
            'aria-label' => true,
            'aria-hidden' => true,
        );

        $allowed['template'] = $global;
        $allowed['select']   = array_merge($global, array(
            'name'     => true,
            'disabled' => true,
            'multiple' => true,
            'size'     => true,
            'required' => true,
        ));
        $allowed['option'] = array_merge($global, array(
            'value'    => true,
            'selected' => true,
            'label'    => true,
            'disabled' => true,
        ));
        $allowed['optgroup'] = array_merge($global, array(
            'label'    => true,
            'disabled' => true,
        ));
        $allowed['input'] = array_merge($global, array(
            'type'        => true,
            'name'        => true,
            'value'       => true,
            'checked'     => true,
            'disabled'    => true,
            'readonly'    => true,
            'placeholder' => true,
        ));

        /**
         * Öffentlicher Erweiterungs-Punkt (public extension point).
         *
         * Add-ons, die über die Karten-Filter zusätzliche Elemente ausgeben,
         * ergänzen die Liste hierüber. Ausschließlich unbedenkliche Elemente
         * aufnehmen – die Liste ist die letzte Verteidigungslinie vor der Ausgabe.
         *
         * @param array $allowed Liste im Format von wp_kses_allowed_html().
         */
        return apply_filters('fs_tm_allowed_card_html', $allowed);
    }

    /**
     * Maskiert die fertige Block-Ausgabe abschließend.
     */
    private static function kses($html) {
        return wp_kses((string) $html, self::allowedCardHtml());
    }

    /**
     * Registriert die Frontend-Assets als Handles. Die block.json referenziert sie
     * über "style" / "viewScript", damit WordPress sie nur bei Bedarf ausliefert.
     */
    private static function registerFrontendAssets() {
        // Einbindung exakt nach Vorgabe von fussball.de: unveränderte Skript-URL.
        wp_register_script('fussballde-widgets', TeamRepository::widgetScriptUrl(), array(), FS_TM_VERSION, true);

        $css_file = FS_TM_PATH . 'build/frontend.css';
        $css_ver  = file_exists($css_file) ? filemtime($css_file) : FS_TM_VERSION;
        wp_register_style('fs-tm-frontend-css', FS_TM_URL . 'build/frontend.css', array(), $css_ver);

        $asset_file = FS_TM_PATH . 'build/frontend.asset.php';
        $asset      = file_exists($asset_file) ? require $asset_file : array('dependencies' => array(), 'version' => FS_TM_VERSION);
        // defer: Das Skript startet ohnehin erst mit DOMContentLoaded. Vor WP 6.3 gilt das Array als in_footer = true.
        wp_register_script('fs-tm-frontend-js', FS_TM_URL . 'build/frontend.js', $asset['dependencies'], $asset['version'], array(
            'in_footer' => true,
            'strategy'  => 'defer',
        ));
    }

    /**
     * Übergibt Frontend-Konfiguration und Übersetzungen erst auf
     * `wp_enqueue_scripts` (nach der WP Consent API auf `PHP_INT_MAX - 100`),
     * damit CMP-Filter für den Einwilligungstyp bereits registriert sind.
     */
    public static function localizeFrontendData() {
        if (self::$frontend_localized || !wp_script_is('fs-tm-frontend-js', 'registered')) {
            return;
        }
        self::$frontend_localized = true;

        wp_localize_script('fs-tm-frontend-js', 'fsTmFrontend', array(
            'widgetScriptUrl'  => TeamRepository::widgetScriptUrl(),
            'clickToLoad'      => TeamRepository::clickToLoadEnabled(),
            'showAttribution'  => TeamRepository::attributionEnabled(),
            'consentApi'       => ConsentApi::frontendConfig(),
            // Zeichenketten, die das Skript selbst erzeugt (Ladeanzeige und
            // der nach einem Widerruf neu aufgebaute Hinweis).
            'i18n'             => array(
                'loading'             => __('Inhalte werden geladen …', 'fabriel-team-manager'),
                'consentText'         => __('An dieser Stelle wird ein Inhalt des externen Anbieters fussball.de eingebunden. Beim Laden werden Daten – unter anderem Ihre IP-Adresse – an den Anbieter übertragen.', 'fabriel-team-manager'),
                'consentRemember'     => __('Auswahl für diesen Browser merken', 'fabriel-team-manager'),
                'consentButton'       => __('Inhalt laden', 'fabriel-team-manager'),
                'consentProviderLink' => __('Zur Website des Anbieters', 'fabriel-team-manager'),
                'newTab'              => __('öffnet in neuem Tab', 'fabriel-team-manager'),
                'attributionPrefix'   => __('Eingebunden durch', 'fabriel-team-manager'),
                'attributionSuffix'   => __('Team-Manager', 'fabriel-team-manager'),
                'consentReset'        => __('Widget-Einwilligung zurücksetzen', 'fabriel-team-manager'),
            ),
        ));
    }

    /**
     * Registriert die gemeinsame Farbsteuerung des Blockeditors.
     *
     * Das Skript stellt `window.fsTmDesign` bereit — dieselbe Farbmathematik wie
     * `Support\Contrast` in PHP. Add-ons binden das Handle ein, statt die Berechnung
     * ein zweites Mal umzusetzen.
     */
    public static function designScriptHandle() {
        return 'fs-tm-design-js';
    }

    private static function registerDesignScript() {
        $handle = self::designScriptHandle();
        if (wp_script_is($handle, 'registered')) return;

        $asset_file = FS_TM_PATH . 'build/design.asset.php';
        $asset      = file_exists($asset_file) ? require $asset_file : array('dependencies' => array(), 'version' => FS_TM_VERSION);

        wp_register_script($handle, FS_TM_URL . 'build/design.js', $asset['dependencies'], $asset['version'], true);
        wp_set_script_translations($handle, 'fabriel-team-manager', FS_TM_PATH . 'languages');
        wp_localize_script($handle, 'fsTmDesignData', array(
            'central' => Scheme::central(),
            'presets' => Scheme::presets(),
        ));
    }

    /**
     * Handle des block-eigenen Editor-Skripts (`file:./index.js`).
     *
     * `editorScript` ist in der block.json eine Liste. WordPress vergibt für
     * Einträge ab der zweiten Position die Handles `{block}-editor-script-2`, `-3`
     * usw. (generate_block_asset_handle()). Ein von Hand zusammengesetzter Handle
     * verfehlt das Skript; wp_localize_script() und wp_set_script_translations()
     * schlagen dann ohne Meldung fehl. Deshalb wird der Handle aus dem
     * registrierten Blocktyp gelesen (`editor_script_handles`, ab WordPress 6.1).
     *
     * @param \WP_Block_Type|false $block_type Rückgabe von register_block_type().
     * @return string Leer, wenn der Block kein eigenes Editor-Skript hat.
     */
    private static function editorScriptHandle($block_type) {
        if (!$block_type instanceof \WP_Block_Type || empty($block_type->editor_script_handles)) return '';

        $handles = array_diff($block_type->editor_script_handles, array(self::designScriptHandle()));
        return $handles ? (string) reset($handles) : '';
    }

    public static function registerBlocks() {
        self::registerFrontendAssets();
        self::registerDesignScript();

        // 1. Spielplan/Tabellen-Block
        $widget_meta = FS_TM_PATH . 'build/blocks/fussball-widget';
        if (file_exists($widget_meta . '/block.json')) {
            $widget_handle = self::editorScriptHandle(register_block_type($widget_meta, array(
                'render_callback' => array(__CLASS__, 'renderSingleWidget')
            )));
            if ($widget_handle) {
                self::$widget_editor_handle = $widget_handle;
                wp_set_script_translations($widget_handle, 'fabriel-team-manager', FS_TM_PATH . 'languages');
            }
        }

        // 2. Tabellen Übersicht Block
        $overview_meta = FS_TM_PATH . 'build/blocks/tables-overview';
        if (file_exists($overview_meta . '/block.json')) {
            $overview_handle = self::editorScriptHandle(register_block_type($overview_meta, array(
                'render_callback' => array(__CLASS__, 'renderTablesOverview')
            )));
            if ($overview_handle) {
                wp_set_script_translations($overview_handle, 'fabriel-team-manager', FS_TM_PATH . 'languages');
            }
        }

        do_action('fs_tm_register_addon_blocks');
    }

    /**
     * Stellt Mannschaftsdaten für den Blockeditor erst dann bereit, wenn der Editor
     * tatsächlich geladen wird (spart Datenbankabfragen im öffentlichen Frontend).
     */
    public static function localizeBlockEditorData() {
        if (self::$widget_editor_handle === '') return;

        $teams      = TeamRepository::getSavedTeams();
        $teams_data = array();
        $options    = array(array(
            'label'     => '⚡ ' . __('Automatisch (anhand Seite)', 'fabriel-team-manager'),
            'value'     => 'auto',
            'cleanName' => __('Automatisch (aktuelle Seite)', 'fabriel-team-manager'),
        ));

        foreach ($teams as $slug => $data) {
            $options[] = array('label' => '👉 ' . $data['name'], 'value' => $slug, 'cleanName' => $data['name']);
            $teams_data[$slug] = array(
                'name'    => $data['name'],
                'periods' => !empty($data['periods']) ? $data['periods'] : array(),
            );
        }

        wp_localize_script(self::$widget_editor_handle, 'fsTmBlockData', apply_filters('fs_tm_block_editor_data', array(
            'teamOptions' => $options,
            'teamsData'   => $teams_data,
            'viewOptions' => array(
                array('label' => '📅 ' . __('Spielplan', 'fabriel-team-manager'), 'value' => 'matches'),
                array('label' => '🏆 ' . __('Tabelle', 'fabriel-team-manager'), 'value' => 'table'),
            ),
        ), $teams));
    }

    /**
     * Erzeugt den Widget-Container. Ohne Zwei-Klick-Lösung und ohne aktives
     * Consent-Management (WP Consent API) entspricht die Ausgabe exakt dem
     * Einbettungscode von fussball.de.
     *
     * Öffentlich, damit Add-ons denselben cache-sicheren Slot- und
     * Einwilligungsmechanismus ohne Markup-Duplikate nutzen können.
     *
     * @param string $widget_id   Widget-UUID von fussball.de.
     * @param string $widget_type Widget-Typ (z. B. 'team-matches', 'club-matches', 'table').
     * @return string
     */
    public static function renderWidgetSlot($widget_id, $widget_type) {
        if (empty($widget_id)) {
            return '<p class="fs-tm-no-data">' . esc_html__('Für diesen Zeitraum ist kein Widget hinterlegt.', 'fabriel-team-manager') . '</p>';
        }
        if (!TeamRepository::remoteWidgetsEnabled()) {
            return '<p class="fs-tm-no-data">' . esc_html__('Das Laden externer Inhalte ist auf dieser Website deaktiviert.', 'fabriel-team-manager') . '</p>';
        }

        if (!TeamRepository::clickToLoadEnabled() && !ConsentApi::isCmpActive()) {
            wp_enqueue_script('fussballde-widgets');
            return sprintf(
                '<div class="fussballde_widget" data-id="%s" data-type="%s" style="width: 100%%"></div>',
                esc_attr($widget_id),
                esc_attr($widget_type)
            );
        }

        // Zwei-Klick-Lösung oder aktives CMP über die WP Consent API:
        // Der identische Container wird erst nach bestätigter Einwilligung
        // clientseitig eingefügt – dadurch bleibt das HTML voll seiten-cache-sicher
        // und vor der Einwilligung wird keine Verbindung zu fussball.de aufgebaut.
        //
        // Reihenfolge der Bedienelemente: erst die Auswahl „merken“, dann die
        // Schaltfläche, die sie ausführt.
        //
        // Das Skript wertet die gespeicherte Einwilligung bzw. die WP Consent API
        // aus. Es wird hier ausdrücklich angefordert, weil diese Methode auch
        // außerhalb der Core-Blöcke (z. B. aus Add-ons) aufgerufen wird – dort
        // greift das viewScript der Core-block.json nicht.
        wp_enqueue_script('fs-tm-frontend-js');
        wp_enqueue_style('fs-tm-frontend-css');

        $html  = sprintf(
            '<div class="fs-tm-widget-slot" data-widget-id="%s" data-widget-type="%s">',
            esc_attr($widget_id),
            esc_attr($widget_type)
        );
        $html .= '<div class="fs-tm-consent">';
        $html .= '<span class="fs-tm-consent-icon" aria-hidden="true">🔒</span>';
        $html .= '<p class="fs-tm-consent-text">' . esc_html__('An dieser Stelle wird ein Inhalt des externen Anbieters fussball.de eingebunden. Beim Laden werden Daten – unter anderem Ihre IP-Adresse – an den Anbieter übertragen.', 'fabriel-team-manager') . '</p>';
        $html .= '<label class="fs-tm-consent-remember"><input type="checkbox"> ' . esc_html__('Auswahl für diesen Browser merken', 'fabriel-team-manager') . '</label>';
        $html .= '<button type="button" class="fs-tm-consent-btn">' . esc_html__('Inhalt laden', 'fabriel-team-manager') . '</button>';
        $html .= sprintf(
            '<a class="fs-tm-consent-link" href="%s" target="_blank" rel="noopener noreferrer" aria-label="%s">%s</a>',
            esc_url('https://www.fussball.de/'),
            esc_attr__('Zur Website des Anbieters (öffnet in neuem Tab)', 'fabriel-team-manager'),
            esc_html__('Zur Website des Anbieters', 'fabriel-team-manager')
        );
        $html .= '</div></div>';

        return $html;
    }

    private static function fallbackNoteHtml($period_label) {
        return sprintf(
            '<span class="fs-tm-card-note" title="%s">%s</span>',
            esc_attr(sprintf(
                /* translators: %s: label of the displayed period */
                __('Für den heutigen Tag ist kein Zeitraum hinterlegt. Angezeigt wird der zuletzt gepflegte Zeitraum: %s', 'fabriel-team-manager'),
                $period_label
            )),
            esc_html__('Letzter Zeitraum', 'fabriel-team-manager')
        );
    }

    private static function resolveTeam($slug) {
        $teams = TeamRepository::getSavedTeams();
        if ($slug === 'auto') {
            $current_id = get_queried_object_id();
            if (!$current_id) $current_id = get_the_ID();
            if ($current_id) {
                foreach ($teams as $t_slug => $t_data) {
                    if (isset($t_data['page_id']) && intval($t_data['page_id']) === intval($current_id)) return array($t_slug, $t_data);
                }
            }
        } elseif (isset($teams[$slug])) { return array($slug, $teams[$slug]); }
        return array(null, null);
    }

    public static function renderSingleWidget($attributes) {
        list($slug, $matched_team) = self::resolveTeam($attributes['team'] ?? 'auto');
        $view = $attributes['view'] ?? 'matches';
        if (!$matched_team) return '';

        $merged_periods = TeamRepository::getMergedPeriodsForView($matched_team, $view);
        if (empty($merged_periods)) return '';

        $today = current_time('Y-m-d');
        $target_period_key = $attributes['period'] ?? 'current';
        $active_idx  = 0;
        $is_fallback = false;

        if ($target_period_key !== 'current') {
            foreach ($merged_periods as $idx => $mp) {
                if (in_array($target_period_key, $mp['merged_keys'], true)) {
                    $active_idx = $idx;
                    break;
                }
            }
        } else {
            $resolved    = TeamRepository::resolvePeriodIndex($merged_periods, $today);
            $active_idx  = $resolved['index'];
            $is_fallback = $resolved['is_fallback'];
        }

        $date_format     = get_option('date_format') ?: 'd.m.Y';
        $available_items = array();
        foreach ($merged_periods as $idx => $mp) {
            $is_matching_today = TeamRepository::isPeriodActive($mp, $today);

            $from_fmt = !empty($mp['valid_from']) ? date_i18n($date_format, strtotime($mp['valid_from'])) : '';
            $to_fmt   = !empty($mp['valid_to']) ? date_i18n($date_format, strtotime($mp['valid_to'])) : '';
            $date_str = ($from_fmt && $to_fmt) ? $from_fmt . ' – ' . $to_fmt : ($from_fmt ? __('Ab', 'fabriel-team-manager') . ' ' . $from_fmt : '');

            $label = $mp['label'];
            if ($target_period_key === 'current' && $is_matching_today) {
                $label = __('Aktuell', 'fabriel-team-manager');
            } else {
                if (!empty($date_str)) {
                    $label .= ' (' . $date_str . ')';
                }
            }

            $available_items[] = array(
                'key'             => 'm-' . $idx,
                'label'           => $label,
                'raw_label'       => $mp['label'],
                'is_active'       => ($idx === $active_idx),
                'id_matches'      => $mp['id_matches'] ?? '',
                'id_table'        => $mp['id_table'] ?? '',
                'is_club_matches' => !empty($mp['is_club_matches']),
            );
        }

        // Farbschema und Übersteuerungen werden hier zu einem vollständigen Satz
        // Custom-Properties aufgelöst — einschließlich der Schriftfarben, die sich
        // aus dem Kontrast zur jeweiligen Fläche ergeben.
        $style_attr = Scheme::styleAttr($attributes);

		$page_id   = !empty($matched_team['page_id']) ? intval($matched_team['page_id']) : 0;
        $has_page  = $page_id > 0 && get_post_status($page_id) === 'publish';
        $team_name = esc_html($matched_team['name']);
        $title_html = $has_page ? sprintf('<a href="%s" class="fs-tm-card-link">%s</a>', esc_url(get_permalink($page_id)), $team_name) : '<span>' . $team_name . '</span>';

        $icon       = ($view === 'table') ? '🏆' : '📅';
        $badge_text = ($view === 'table') ? __('Tabelle', 'fabriel-team-manager') : __('Spielplan', 'fabriel-team-manager');

        $show_team_name = (bool) ($attributes['showTeamName'] ?? true);

        $output = sprintf('<div class="fs-tm-table-card fs-tm-widget-card"%s>', $style_attr);
        $output .= '  <div class="fs-tm-card-header">';
		$output .= '    <div class="fs-tm-card-header-left">';
		
        if ($show_team_name) {
            $output .= '      <span class="fs-tm-card-icon">' . $icon . '</span>';
            $output .= '      <h3 class="fs-tm-card-title">' . $title_html . '</h3>';
        }

		$output .= '      <span class="fs-tm-card-badge">' . esc_html($badge_text) . '</span>';
		$output .= '    </div>';

        $output .= '    <div class="fs-tm-card-header-right">';

        if (count($available_items) > 1) {
            $output .= '<div class="fs-tm-period-select-wrap"><select class="fs-tm-period-select" aria-label="' . esc_attr__('Zeitraum auswählen', 'fabriel-team-manager') . '">';
            foreach ($available_items as $item) {
                $output .= sprintf('<option value="%s"%s>%s</option>', esc_attr($item['key']), selected($item['is_active'], true, false), esc_html($item['label']));
            }
            $output .= '</select></div>';
        }

        if ($is_fallback) {
            $output .= self::fallbackNoteHtml($available_items[$active_idx]['raw_label']);
        }

        $output .= '    </div>';
        $output .= '  </div>';

        $output .= '  <div class="fs-tm-card-body">';
        /**
         * Öffentlicher Erweiterungs-Punkt (public extension point).
         *
         * Escaping contract: the callback receives the fully escaped HTML and must
         * return escaped HTML only. Do not return unescaped user or option data.
         * The returned value is sanitized with wp_kses() against
         * self::allowedCardHtml() before output.
         *
         * @filter string
         * @param string $html          Escaped HTML to prepend before the card body.
         * @param array  $matched_team  Team data (name, page_id, periods, ...).
         * @param string $slug          Team slug or 'auto'.
         * @param string $view          'matches' or 'table'.
         */
        $output .= self::kses(apply_filters('fs_tm_card_body_before', '', $matched_team, $slug, $view));
        foreach ($available_items as $item) {
            $pane_class = 'fs-tm-period-pane' . ($item['is_active'] ? ' is-active' : '');
            $widget_id   = ($view === 'table') ? trim($item['id_table'] ?? '') : trim($item['id_matches'] ?? '');
            $widget_type = ($view === 'table') ? 'table' : ($item['is_club_matches'] ? 'club-matches' : 'team-matches');

            $pane_inner = self::renderWidgetSlot($widget_id, $widget_type);

            if ($item['is_active']) {
                $output .= sprintf('<div class="%s" data-period-key="%s">%s</div>', esc_attr($pane_class), esc_attr($item['key']), $pane_inner);
            } else {
                // Lazy-Load: Inaktive Zeiträume werden erst bei der ersten Auswahl im Frontend aufgelöst.
                $output .= sprintf('<div class="%s" data-period-key="%s" data-fs-tm-lazy="1"><template>%s</template></div>', esc_attr($pane_class), esc_attr($item['key']), $pane_inner);
            }
        }
        /**
         * Öffentlicher Erweiterungs-Punkt (public extension point).
         *
         * Escaping contract: the callback receives the fully escaped HTML and must
         * return escaped HTML only. Do not return unescaped user or option data.
         * The returned value is sanitized with wp_kses() against
         * self::allowedCardHtml() before output.
         *
         * @filter string
         * @param string $html          Escaped HTML to append after the card body.
         * @param array  $matched_team  Team data (name, page_id, periods, ...).
         * @param string $slug          Team slug or 'auto'.
         * @param string $view          'matches' or 'table'.
         */
        $output .= self::kses(apply_filters('fs_tm_card_body_after', '', $matched_team, $slug, $view));
        $output .= '  </div></div>';

        /**
         * Öffentlicher Erweiterungs-Punkt (public extension point).
         *
         * Escaping contract: the callback receives the fully escaped HTML and must
         * return escaped HTML only. Do not return unescaped user or option data.
         * The returned value is sanitized with wp_kses() against
         * self::allowedCardHtml() before output.
         *
         * @filter string
         * @param string $output       Fully escaped card HTML.
         * @param array  $matched_team Team data (name, page_id, periods, ...).
         * @param string $slug         Team slug or 'auto'.
         * @param array  $attributes   Block attributes.
         */
        return self::kses(apply_filters('fs_tm_widget_card_html', $output, $matched_team, $slug, $attributes));
    }

    public static function renderTablesOverview($attributes = array()) {
        $teams = TeamRepository::getSavedTeams();
        $cols  = isset($attributes['columns']) && in_array($attributes['columns'], array('1', '2', '3'), true) ? $attributes['columns'] : '2';

        $grouped_tables = array();
        foreach ($teams as $slug => $data) {
            $active_ids = TeamRepository::getActiveTeamIds($data);
            $raw_table  = trim($active_ids['id_table'] ?? '');
            if (!empty($raw_table)) {
                if (!isset($grouped_tables[$raw_table])) {
                    $grouped_tables[$raw_table] = array(
                        'id_table'     => $raw_table,
                        'teams'        => array($data),
                        'is_fallback'  => !empty($active_ids['is_fallback']),
                        'period_label' => $active_ids['period_label'],
                    );
                } else {
                    $grouped_tables[$raw_table]['teams'][] = $data;
                }
            }
        }

        if (empty($grouped_tables)) return '';

        $style_attr = Scheme::styleAttr($attributes);

        $output = sprintf('<div class="fs-tm-tables-grid fs-tm-cols-%s"%s>', esc_attr($cols), $style_attr);

        foreach ($grouped_tables as $table_id => $group) {
            $title_lines = array();
            foreach ($group['teams'] as $team_data) {
                $page_id   = !empty($team_data['page_id']) ? intval($team_data['page_id']) : 0;
                $has_page  = $page_id > 0 && get_post_status($page_id) === 'publish';
                $team_name = esc_html($team_data['name']);
                if ($has_page) {
                    $title_lines[] = sprintf('<span class="fs-tm-card-title-line"><a href="%s" class="fs-tm-card-link">%s</a></span>', esc_url(get_permalink($page_id)), $team_name);
                } else {
                    $title_lines[] = sprintf('<span class="fs-tm-card-title-line">%s</span>', $team_name);
                }
            }

            $output .= '<div class="fs-tm-table-card">';
            $output .= '  <div class="fs-tm-card-header">';
            $output .= '    <div class="fs-tm-card-header-left">';
            $output .= '      <span class="fs-tm-card-icon">🏆</span>';
            $output .= '      <h3 class="fs-tm-card-title">' . implode('', $title_lines) . '</h3>';
            $output .= '    </div>';
            if (!empty($group['is_fallback'])) {
                $output .= '    <div class="fs-tm-card-header-right">' . self::fallbackNoteHtml($group['period_label']) . '</div>';
            }
            $output .= '  </div>';
            $output .= '  <div class="fs-tm-card-body">';
            $output .= self::renderWidgetSlot($table_id, 'table');
            $output .= '  </div>';
            $output .= '</div>';
        }
        $output .= '</div>';
        /**
         * Öffentlicher Erweiterungs-Punkt (public extension point).
         *
         * Escaping contract: the callback receives the fully escaped HTML and must
         * return escaped HTML only. Do not return unescaped user or option data.
         * The returned value is sanitized with wp_kses() against
         * self::allowedCardHtml() before output.
         *
         * @filter string
         * @param string $output        Fully escaped tables-overview HTML.
         * @param array  $grouped_tables Grouped table data keyed by table widget ID.
         * @param array  $attributes     Block attributes.
         */
        return self::kses(apply_filters('fs_tm_tables_overview_html', $output, $grouped_tables, $attributes));
    }
}
