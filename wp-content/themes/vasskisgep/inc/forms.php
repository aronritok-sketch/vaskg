<?php

namespace VasskisgepTheme;

/**
 * Űrlap e-mailek.
 *
 * A keretrendszer iu/form blokkja az e-mailben csak a "message" attribútum fix
 * szövegét küldi el, a kitöltött mezőket nem. Ezért a saját űrlapjainknál az
 * iu/form "email" attribútuma üres, és itt, az iu_form_submit_{formId} szűrőben
 * küldjük el a teljes, mezőnkénti e-mailt.
 */
class Forms {
    const RECIPIENT = 'info@vasskisgep.hu';

    const FORMS = [
        'quick-contact' => 'Visszahívás kérés',
        'ajanlatkeres' => 'Ajánlatkérés',
        'szerviz' => 'Szerviz bejelentés',
        'kapcsolat' => 'Üzenet a kapcsolat oldalról',
        'termek-kerdes' => 'Kérdés egy termékről',
    ];

    private static $instance;
    static function get_instance(){
        if (is_null(self::$instance)){
            self::$instance = new self();
        }
        return self::$instance;
    }

    // Védelem az automatikus kérések ellen (2026-12-07: sebezhetőség-keresők „probe” tartalmú visszahívás-kérései).
    const HONEYPOT = 'vk_website';
    const LOG_OPTION = 'vk_form_log';
    const MAIL_LOG_OPTION = 'vk_mail_log';
    const RATE_IP = 4;        // ugyanarról az IP-ről 10 percen belül
    const RATE_GLOBAL = 30;   // összesen óránként

    function __construct(){
        foreach(array_keys(self::FORMS) as $form_id){
            add_filter('iu_form_submit_'.$form_id, [$this, 'send'], 10, 2);
        }
        add_filter('render_block_iu/form', [$this, 'honeypot_field'], 10, 2);
        // Kimenő levelek naplója (tárgy, címzett domainje): kiderül, hogy egy levelet a webshop küldött-e.
        add_filter('wp_mail', [$this, 'log_mail'], 999);
    }

    /** Rejtett mező: ember nem látja, nem tölti ki; a robot kitölti. */
    function honeypot_field($content, $block){
        if (empty($block['attrs']['formId']) || !isset(self::FORMS[$block['attrs']['formId']])) return $content;
        if (strpos($content, 'name="'.self::HONEYPOT.'"') !== false) return $content;
        $field = '<div class="vk-hp" aria-hidden="true" style="position:absolute!important;left:-9999px!important;top:auto;width:1px;height:1px;overflow:hidden">'
            .'<label>Weboldal<input type="text" name="'.self::HONEYPOT.'" value="" tabindex="-1" autocomplete="off"></label></div>';
        return preg_replace('~(<input type="hidden" name="iu_form_id"[^>]*>)~', '$1'.$field, $content, 1);
    }

    static function client_ip(){
        return isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '';
    }

    /** Miért szűrjük ki a beküldést (üres: rendben). */
    private function spam_reason($fields){
        if (!empty($_POST[self::HONEYPOT])) return 'rejtett mező kitöltve';
        foreach($fields as $name => $field){
            $raw = isset($_POST[$name]) ? (string)wp_unslash($_POST[$name]) : '';
            if ($field['type'] === 'accept'){
                if ($raw !== '' && $raw !== 'on') return 'hibás elfogadás-érték';
                continue;
            }
            if ($raw !== '' && preg_match('~<\?|\?>|<script|\${|\{\{|\bunion\s+select\b|\bBF-[0-9a-f]{6,}~i', $raw)) return 'kódbefecskendezési minta';
            if ($raw !== '' && strtolower(trim($raw)) === 'probe') return 'teszt-kérés (probe)';
            if ($name === 'phone' && $raw !== '' && strlen(preg_replace('~\D~', '', $raw)) < 6) return 'érvénytelen telefonszám';
        }
        $ip = self::client_ip();
        if ($ip !== ''){
            $key = 'vk_form_rate_'.md5($ip);
            $n = (int)get_transient($key);
            if ($n >= self::RATE_IP) return 'túl sok kérés erről az IP-ről';
            set_transient($key, $n + 1, 10 * MINUTE_IN_SECONDS);
        }
        $g = (int)get_transient('vk_form_rate_all');
        if ($g >= self::RATE_GLOBAL) return 'túl sok kérés összesen';
        set_transient('vk_form_rate_all', $g + 1, HOUR_IN_SECONDS);
        return '';
    }

    private static function log($form_id, $result){
        $log = get_option(self::LOG_OPTION, []);
        if (!is_array($log)) $log = [];
        $ip = self::client_ip();
        array_unshift($log, [ 't' => gmdate('Y-m-d H:i:s'), 'form' => $form_id, 'result' => $result,
            'ip' => $ip !== '' ? substr(hash('sha256', $ip.wp_salt('nonce')), 0, 10) : '',
            'ua' => isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])), 0, 80) : '' ]);
        update_option(self::LOG_OPTION, array_slice($log, 0, 50), false);
    }

    function log_mail($atts){
        $log = get_option(self::MAIL_LOG_OPTION, []);
        if (!is_array($log)) $log = [];
        $to = is_array($atts['to'] ?? '') ? implode(',', $atts['to']) : (string)($atts['to'] ?? '');
        $domains = array_values(array_unique(array_map(function($a){ $a = trim($a); return strtolower(substr(strrchr($a, '@') ?: '', 1) ?: '?'); }, explode(',', $to))));
        array_unshift($log, [ 't' => gmdate('Y-m-d H:i:s'), 'subject' => mb_substr(wp_strip_all_tags((string)($atts['subject'] ?? '')), 0, 120), 'to' => implode(',', $domains) ]);
        update_option(self::MAIL_LOG_OPTION, array_slice($log, 0, 80), false);
        return $atts;
    }

    static function diagnose(){
        return [ 'forms' => get_option(self::LOG_OPTION, []), 'mails' => get_option(self::MAIL_LOG_OPTION, []) ];
    }

    function send($response, $form){
        if (empty($form) || empty($form['attrs']['formId'])) return $response;
        $form_id = $form['attrs']['formId'];

        $fields = $this->fields($form['innerBlocks']);

        // Robot / sebezhetőség-kereső: nem küldünk levelet, de a választ sikeresnek mutatjuk (ne próbálkozzon tovább).
        $reason = $this->spam_reason($fields);
        if ($reason !== ''){
            self::log($form_id, 'kiszűrve: '.$reason);
            return $response;
        }

        // A kötelező elfogadó checkboxot a keretrendszer szerveroldalon nem ellenőrzi.
        foreach($fields as $name => $field){
            if ($field['type'] === 'accept' && empty($_POST[$name])){
                return [ 'errors' => [ $name => $field['error'] ?: 'Kötelező mező' ] ];
            }
        }

        $rows = [];
        $reply_to = '';
        foreach($fields as $name => $field){
            if ($field['type'] === 'accept') continue;
            $value = isset($_POST[$name]) ? trim(sanitize_textarea_field(wp_unslash($_POST[$name]))) : '';
            if ($value === '') continue;
            if ($reply_to === '' && is_email($value)) $reply_to = $value;
            $rows[] = '<tr><th align="left" valign="top" style="padding:6px 12px 6px 0;white-space:nowrap">'.esc_html($field['label'] ?: $name).'</th><td style="padding:6px 0">'.nl2br(esc_html($value)).'</td></tr>';
        }

        // Az űrlap a saját oldalára küld, ezért a wp_get_referer() itt üres lenne.
        $page = isset($_SERVER['HTTP_REFERER']) ? esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])) : '';
        $subject = self::FORMS[$form_id].' – '.get_bloginfo('name');

        $body = '<p><strong>'.esc_html(self::FORMS[$form_id]).'</strong> érkezett a weboldalról.</p>';
        $body .= '<table cellspacing="0" cellpadding="0" style="font-family:Arial,sans-serif;font-size:14px">'.implode('', $rows).'</table>';
        if ($page) $body .= '<p style="color:#666;font-size:12px">Oldal: '.esc_html($page).'</p>';

        $headers = [ 'Content-Type: text/html; charset=UTF-8' ];
        if ($reply_to !== '') $headers[] = 'Reply-To: '.$reply_to;

        $recipient = apply_filters('vasskisgep_form_recipient', self::RECIPIENT, $form_id);
        if (!wp_mail($recipient, $subject, $body, $headers)){
            self::log($form_id, 'levélküldés sikertelen');
            return [ 'errors' => [], 'error' => 'Az üzenet küldése nem sikerült. Kérjük, hívjon minket: +36 30 289 5977.' ];
        }

        self::log($form_id, 'elküldve');
        return $response;
    }

    private function fields($blocks){
        $fields = [];
        foreach($blocks as $block){
            if (!empty($block['innerBlocks'])){
                $fields = array_merge($fields, $this->fields($block['innerBlocks']));
            }
            if (empty($block['blockName']) || strpos($block['blockName'], 'iu/form-') !== 0) continue;
            if (empty($block['attrs']['name'])) continue;

            $fields[$block['attrs']['name']] = [
                'type' => str_replace('iu/form-', '', $block['blockName']),
                'label' => isset($block['attrs']['label']) ? wp_strip_all_tags($block['attrs']['label']) : '',
                'error' => $block['attrs']['error'] ?? ''
            ];
        }
        return $fields;
    }
}
