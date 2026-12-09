<?php

namespace VasskisgepTheme;

/**
 * GLS összekötés (MyGLS API, ügyfélkérés 2026-11, Dávid 1. pontja):
 *  – WooCommerce → GLS (MyGLS): felhasználó, jelszó (csak SHA-512 kivonata tárolódik), ügyfélszám, feladó címe,
 *    címkeformátum, értesítés, automatikus státusz; „Kapcsolat tesztelése”.
 *  – Rendelés: „GLS-címke készítése” (utánvétnél az összeggel), „Címke letöltése (PDF)”; a csomagszám magától a
 *    Csomagkövetés dobozba kerül (OrderStatuses). Több rendelés címkéje egyszerre: csoportművelet, egy PDF-ben.
 *  – Automatikus státusz (óránként): a GLS-nek átadott csomag → „Postázva” (a vásárló levelet kap a csomagszámmal),
 *    a kézbesített → „Teljesítve”; visszaforduló csomagról belső jegyzet.
 * A MyGLS-hívások a HelloProVision Dropship bővítmény bevált kódjából (plugins/helloprovision-dropship).
 */
class Gls {
    const OPTION = 'vk_gls';
    const PAGE = 'vk-gls';
    const CRON = 'vasskisgep_gls_track';
    const PRINTERS = [ 'A4_2x2' => 'A4, 4 címke egy lapon (2×2)', 'A4_4x1' => 'A4, 4 címke egymás alatt', 'Thermo' => 'Címkenyomtató (thermo, 10×15)' ];

    private static $instance;
    static function get_instance(){
        if (is_null(self::$instance)){
            self::$instance = new self();
        }
        return self::$instance;
    }

    function __construct(){
        add_action('admin_menu', [$this, 'menu'], 70);
        add_action('admin_post_vk_gls_save', [$this, 'save_settings']);
        add_action('admin_post_vk_gls_label', [$this, 'action_label']);
        add_action('admin_post_vk_gls_download', [$this, 'action_download']);
        add_action('admin_post_vk_gls_relabel', [$this, 'action_relabel']);
        add_action('add_meta_boxes', [$this, 'meta_box'], 31);
        add_filter('bulk_actions-woocommerce_page_wc-orders', [$this, 'bulk_actions'], 40);
        add_filter('bulk_actions-edit-shop_order', [$this, 'bulk_actions'], 40);
        add_filter('handle_bulk_actions-woocommerce_page_wc-orders', [$this, 'handle_bulk'], 10, 3);
        add_filter('handle_bulk_actions-edit-shop_order', [$this, 'handle_bulk'], 10, 3);
        add_action('admin_notices', [$this, 'notices']);
        // Tömeges címkénél is választható a címke napja (a rendeléslista szűrői mellett).
        add_action('woocommerce_order_list_table_extra_tablenav', function($type, $which){ if ($type === 'shop_order') $this->bulk_date_field($which); }, 20, 2);
        add_action('manage_posts_extra_tablenav', function($which){ if (($GLOBALS['typenow'] ?? '') === 'shop_order') $this->bulk_date_field($which); }, 20);
        add_action('init', [$this, 'schedule']);
        add_action(self::CRON, [__CLASS__, 'track']);
    }

    /* ---------- Beállítások ---------- */

    static function settings(){
        return wp_parse_args((array)get_option(self::OPTION, []), [
            'username' => '', 'password_hash' => '', 'client_number' => '', 'test' => 0,
            'sender_name' => 'Vass Kisgép 2011 Kft.', 'sender_line' => 'Városmajor út 20.', 'sender_city' => 'Kisvárda', 'sender_postcode' => '4600',
            'sender_phone' => '+36302895977', 'sender_email' => '', 'printer' => 'A4_2x2', 'notify' => 1, 'auto_status' => 1,
        ]);
    }

    static function ready(){
        $s = self::settings();
        return $s['username'] !== '' && strlen($s['password_hash']) === 128 && ctype_digit((string)$s['client_number']);
    }

    function menu(){
        add_submenu_page('woocommerce', 'GLS (MyGLS)', 'GLS (MyGLS)', 'manage_woocommerce', self::PAGE, [$this, 'page']);
    }

    function page(){
        $s = self::settings();
        echo '<div class="wrap"><h1>GLS (MyGLS) összekötés</h1>';
        if (isset($_GET['vk_gls_msg'])) echo '<div class="notice notice-'.(($_GET['vk_gls_ok'] ?? '') === '1' ? 'success' : 'error').'"><p>'.esc_html(wp_unslash($_GET['vk_gls_msg'])).'</p></div>';
        echo '<p>A rendeléseknél ezzel készül a GLS-címke (a csomagszám magától a rendelésbe kerül), és a csomag állapota alapján magától változik a rendelés státusza: a GLS-nek átadva „Postázva”, kézbesítve „Teljesítve”.</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('vk_gls_save');
        echo '<input type="hidden" name="action" value="vk_gls_save"><table class="form-table" role="presentation">';
        $row = function($label, $html, $desc = ''){ echo '<tr><th scope="row">'.$label.'</th><td>'.$html.($desc ? '<p class="description">'.$desc.'</p>' : '').'</td></tr>'; };
        $row('MyGLS felhasználó', '<input class="regular-text" name="username" value="'.esc_attr($s['username']).'" autocomplete="off">', 'A MyGLS-be belépő e-mail cím.');
        $row('MyGLS jelszó', '<input class="regular-text" type="password" name="password" value="" autocomplete="new-password" placeholder="'.($s['password_hash'] ? '•••••••• (elmentve – csak csere esetén írd be)' : '').'">', 'A jelszót nem tároljuk, csak a kivonatát (így a GLS-nek elég).');
        $row('Ügyfélszám', '<input class="regular-text" name="client_number" value="'.esc_attr($s['client_number']).'" inputmode="numeric">', 'A GLS ügyfélszám (a MyGLS-ben a fiók adatainál, vagy a GLS szerződésen).');
        $row('Feladó neve', '<input class="regular-text" name="sender_name" value="'.esc_attr($s['sender_name']).'">');
        $row('Feladó címe', '<input class="regular-text" name="sender_line" value="'.esc_attr($s['sender_line']).'" placeholder="utca, házszám"><br><input name="sender_postcode" value="'.esc_attr($s['sender_postcode']).'" size="6" placeholder="irsz."> <input name="sender_city" value="'.esc_attr($s['sender_city']).'" placeholder="település">', 'Innen viszi el a futár a csomagot.');
        $row('Feladó telefon / e-mail', '<input name="sender_phone" value="'.esc_attr($s['sender_phone']).'" placeholder="+36…"> <input class="regular-text" name="sender_email" value="'.esc_attr($s['sender_email']).'" placeholder="e-mail">');
        $printer = '<select name="printer">';
        foreach(self::PRINTERS as $key => $label) $printer .= '<option value="'.esc_attr($key).'"'.selected($s['printer'], $key, false).'>'.esc_html($label).'</option>';
        $row('Címke formátuma', $printer.'</select>');
        $row('Értesítés', '<label><input type="checkbox" name="notify" value="1"'.checked($s['notify'], 1, false).'> A GLS e-mailben / SMS-ben értesítse a vásárlót a kézbesítésről</label>');
        $row('Automatikus státusz', '<label><input type="checkbox" name="auto_status" value="1"'.checked($s['auto_status'], 1, false).'> A csomag állapota alapján: átadva → Postázva, kézbesítve → Teljesítve</label>');
        $row('Teszt környezet', '<label><input type="checkbox" name="test" value="1"'.checked($s['test'], 1, false).'> MyGLS teszt rendszer (csak próbához)</label>', 'Éles MyGLS-fiókkal hagyd kikapcsolva: a teszt rendszerben az éles fiók nem létezik.');
        echo '</table><p><button class="button button-primary" name="do" value="save">Mentés</button> <button class="button" name="do" value="test">Mentés és kapcsolat tesztelése</button></p></form></div>';
    }

    function save_settings(){
        if (!current_user_can('manage_woocommerce') || !check_admin_referer('vk_gls_save')) wp_die('', '', [ 'response' => 403 ]);
        $s = self::settings();
        foreach([ 'username', 'sender_name', 'sender_line', 'sender_city', 'sender_postcode', 'sender_phone', 'sender_email' ] as $key) $s[$key] = sanitize_text_field(wp_unslash($_POST[$key] ?? ''));
        $s['client_number'] = preg_replace('/\D/', '', (string)wp_unslash($_POST['client_number'] ?? ''));
        $s['printer'] = isset(self::PRINTERS[$_POST['printer'] ?? '']) ? $_POST['printer'] : 'A4_2x2';
        foreach([ 'notify', 'auto_status', 'test' ] as $key) $s[$key] = empty($_POST[$key]) ? 0 : 1;
        $password = (string)wp_unslash($_POST['password'] ?? '');
        if ($password !== '') $s['password_hash'] = hash('sha512', $password);
        update_option(self::OPTION, $s, false);
        $msg = 'Mentve.';
        $ok = 1;
        if (($_POST['do'] ?? '') === 'test'){
            $res = self::request('GetParcelList', [ 'PrintDateFrom' => '/Date('.((time() - 7 * DAY_IN_SECONDS) * 1000).')/', 'PrintDateTo' => '/Date('.(time() * 1000).')/' ]);
            if (is_wp_error($res)){ $msg = 'Mentve, de a kapcsolat nem jó: '.$res->get_error_message(); $ok = 0; }
            else $msg = 'Mentve, a MyGLS kapcsolat rendben ('.count((array)($res['PrintDataInfoList'] ?? [])).' csomag az elmúlt héten).';
        }
        wp_safe_redirect(add_query_arg([ 'page' => self::PAGE, 'vk_gls_msg' => rawurlencode($msg), 'vk_gls_ok' => $ok ], admin_url('admin.php')));
        exit;
    }

    /* ---------- MyGLS API ---------- */

    private static function password_bytes($hex){
        $bin = preg_match('/^[a-f0-9]{128}$/i', $hex) ? hex2bin($hex) : '';
        return $bin === '' ? [] : array_values(unpack('C*', $bin));
    }

    private static function error_key($method){
        $map = [ 'PrintLabels' => 'PrintLabelsErrorList', 'GetPrintedLabels' => 'GetPrintedLabelsErrorList', 'DeleteLabels' => 'DeleteLabelsErrorList', 'GetParcelStatuses' => 'GetParcelStatusErrors', 'GetParcelListStatuses' => 'GetParcelListStatusesErrors', 'GetParcelList' => 'GetParcelListErrors' ];
        return $map[$method] ?? 'Errors';
    }

    /** @return array|\WP_Error */
    static function request($method, array $body){
        $s = self::settings();
        if (!self::ready()) return new \WP_Error('vk_gls', 'A GLS nincs beállítva (WooCommerce → GLS (MyGLS): felhasználó, jelszó, ügyfélszám).');
        $req = array_merge([ 'Username' => $s['username'], 'Password' => self::password_bytes($s['password_hash']), 'WebshopEngine' => 'WooCommerce' ], $body);
        $url = 'https://api'.($s['test'] ? '.test' : '').'.mygls.hu/ParcelService.svc/json/'.$method;
        // Alap json_encode: a WCF a "\/Date(ms)\/" alakot várja.
        $res = wp_remote_post($url, [ 'timeout' => 45, 'headers' => [ 'Content-Type' => 'application/json' ], 'body' => (string)json_encode($req) ]);
        if (is_wp_error($res)) return new \WP_Error('vk_gls_transport', 'A MyGLS nem érhető el: '.$res->get_error_message());
        $code = (int)wp_remote_retrieve_response_code($res);
        $json = json_decode((string)wp_remote_retrieve_body($res), true);
        if ($code === 401) return new \WP_Error('vk_gls_auth', 'MyGLS: hibás felhasználó vagy jelszó.'.($s['test'] ? ' A „Teszt környezet” be van kapcsolva: éles MyGLS-fiókkal kapcsold ki (WooCommerce → GLS (MyGLS)).' : ''));
        if ($code !== 200 || !is_array($json)) return new \WP_Error('vk_gls', 'MyGLS: HTTP '.$code);
        if (isset($json['ErrorCode']) && !isset($json[self::error_key($method)])) return new \WP_Error('vk_gls_'.(int)$json['ErrorCode'], 'MyGLS ('.(int)$json['ErrorCode'].'): '.(string)($json['ErrorDescription'] ?? 'hibás kérés'));
        $errs = (array)($json[self::error_key($method)] ?? []);
        if ($errs){
            $e = (array)$errs[0];
            if ((int)($e['ErrorCode'] ?? 0) === -1) return new \WP_Error('vk_gls_auth', 'MyGLS: hibás felhasználó vagy jelszó.'.($s['test'] ? ' A „Teszt környezet” be van kapcsolva: éles MyGLS-fiókkal kapcsold ki (WooCommerce → GLS (MyGLS)).' : ''));
            return new \WP_Error('vk_gls_'.(int)($e['ErrorCode'] ?? 0), 'MyGLS ('.(int)($e['ErrorCode'] ?? 0).'): '.(string)($e['ErrorDescription'] ?? 'hiba'), [ 'json' => $json ]);
        }
        return $json;
    }

    private static function bytes($v){
        if (is_array($v)) return implode('', array_map(function($b){ return chr((int)$b & 0xFF); }, $v));
        $b = is_string($v) ? base64_decode($v, true) : false;
        return $b === false ? '' : $b;
    }

    static function phone($raw){
        $d = preg_replace('/[^\d+]/', '', (string)$raw);
        if ($d === '' || strpos($d, '+') === 0) return $d;
        if (strpos($d, '0036') === 0) return '+'.substr($d, 2);
        if (strpos($d, '06') === 0 && strlen($d) >= 10) return '+36'.substr($d, 2);
        if (strpos($d, '36') === 0 && strlen($d) >= 11) return '+'.$d;
        if (strlen($d) === 9 && preg_match('/^(20|30|31|50|70|1)/', $d)) return '+36'.$d;
        return $d;
    }

    private static function split_address($line){
        $line = trim((string)preg_replace('/\s+/u', ' ', (string)$line));
        $tok = $line === '' ? [] : explode(' ', $line);
        $type = '/^(utca|u\.?|út|útja|tér|tere|köz|körút|krt\.?|sor|sétány|dűlő|lakótelep|ltp\.?|fasor|park|híd|rakpart|liget|udvar|lejtő|lépcső|árok|telep|major|tanya|puszta)[,.]?$/iu';
        for ($i = 1, $n = count($tok); $i < $n; $i++){
            if (!preg_match('/^\d/u', $tok[$i])) continue;
            $later = false;
            for ($k = $i + 1; $k < $n; $k++) if (preg_match($type, $tok[$k])){ $later = true; break; }
            if (!$later) return [ rtrim(implode(' ', array_slice($tok, 0, $i)), ' ,'), implode(' ', array_slice($tok, $i)) ];
        }
        return [ $line, '' ];
    }

    private static function address(array $a){
        [ $street, $house ] = self::split_address(trim((string)($a['address_1'] ?? '')));
        $num = '';
        $info = trim((string)($a['address_2'] ?? ''));
        if (preg_match('/^(\d+)(.*)$/u', $house, $m) && (int)$m[1] > 0){
            $num = (string)(int)$m[1];
            $rest = trim(ltrim(trim($m[2]), './'));
            $info = trim($rest.($rest !== '' && $info !== '' ? ' ' : '').$info);
        } elseif ($house !== ''){
            $street = trim($street.' '.$house);
        }
        $out = [
            'Name' => mb_substr(trim((string)($a['name'] ?? '')), 0, 60),
            'Street' => $street !== '' ? $street : trim((string)($a['address_1'] ?? '')),
            'HouseNumber' => $num,
            'HouseNumberInfo' => mb_substr($info, 0, 40),
            'City' => trim((string)($a['city'] ?? '')),
            'ZipCode' => trim((string)($a['postcode'] ?? '')),
            'CountryIsoCode' => strtoupper((string)($a['country'] ?? 'HU') ?: 'HU'),
            'ContactName' => mb_substr(trim((string)($a['contact'] ?? ($a['name'] ?? ''))), 0, 60),
            'ContactPhone' => self::phone((string)($a['phone'] ?? '')),
            'ContactEmail' => trim((string)($a['email'] ?? '')),
        ];
        if ($out['HouseNumber'] === '') unset($out['HouseNumber']);
        if ($out['HouseNumberInfo'] === '') unset($out['HouseNumberInfo']);
        return $out;
    }

    /** A rendelés csomagja a PrintLabels-hez. */
    /** A Számlázz.hu bővítmény számlájának (vagy nyugtájának) száma, ha már elkészült. */
    static function invoice_number(\WC_Order $order){
        foreach([ '_wc_szamlazz_invoice', '_wc_szamlazz_receipt' ] as $key){
            $value = trim((string)$order->get_meta($key));
            if ($value !== '') return $value;
        }
        return '';
    }

    /** Címke-beállítások egy rendeléshez: dobozok száma, e-mail / SMS értesítés (alapból a GLS beállítás szerint). */
    static function options($opt = []){
        $s = self::settings();
        if (!is_array($opt)) $opt = [ 'count' => (int)$opt ];
        return [
            'count' => max(1, min(20, (int)($opt['count'] ?? 1))),
            'email' => array_key_exists('email', $opt) ? (bool)$opt['email'] : !empty($s['notify']),
            'sms' => array_key_exists('sms', $opt) ? (bool)$opt['sms'] : !empty($s['notify']),
            // Utánvét: alapból a fizetési mód szerint; a címkénél kikapcsolható (Dávid, 2026-11-13: utánvéttel rendelt,
            // de előre kifizetett rendelés).
            'cod' => array_key_exists('cod', $opt) ? (bool)$opt['cod'] : null,
            // A címke napja (MyGLS „Felvétel dátuma”, PickupDate; Dávid, 2026-12-08): üres = ma.
            'date' => self::pickup_date($opt['date'] ?? ''),
        ];
    }

    /** Érvényes felvételi nap (É-H-N, ma és a következő 30 nap között), különben üres (= ma). */
    static function pickup_date($raw){
        $raw = is_string($raw) ? trim($raw) : '';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) return '';
        $tz = new \DateTimeZone('Europe/Budapest');
        $d = \DateTime::createFromFormat('!Y-m-d', $raw, $tz);
        if (!$d || $d->format('Y-m-d') !== $raw) return '';
        $today = new \DateTime('today', $tz);
        if ($d <= $today || $d > (clone $today)->modify('+30 days')) return '';
        return $raw;
    }

    /** A WCF dátumformátuma (déli 12 óra budapesti idő szerint, hogy az időzóna ne csússzon át másik napra). */
    private static function wcf_date($ymd){
        $d = new \DateTime($ymd.' 12:00:00', new \DateTimeZone('Europe/Budapest'));
        return '/Date('.($d->getTimestamp() * 1000).')/';
    }

    private static function parcel(\WC_Order $order, $opt = []){
        $s = self::settings();
        $opt = self::options($opt);
        $count = $opt['count'];
        $pre = $order->has_shipping_address() ? 'shipping' : 'billing';
        $first = (string)$order->{'get_'.$pre.'_first_name'}();
        $last = (string)$order->{'get_'.$pre.'_last_name'}();
        $country = (string)$order->{'get_'.$pre.'_country'}() ?: 'HU';
        $name = trim($country === 'HU' ? $last.' '.$first : $first.' '.$last);
        $company = trim((string)$order->{'get_'.$pre.'_company'}());
        $phone = (string)((method_exists($order, 'get_shipping_phone') ? $order->get_shipping_phone() : '') ?: $order->get_billing_phone());
        $ship = [
            'name' => $company !== '' ? trim($name.' ('.$company.')') : $name, 'contact' => $name,
            'address_1' => (string)$order->{'get_'.$pre.'_address_1'}(), 'address_2' => (string)$order->{'get_'.$pre.'_address_2'}(),
            'city' => (string)$order->{'get_'.$pre.'_city'}(), 'postcode' => (string)$order->{'get_'.$pre.'_postcode'}(), 'country' => $country,
            'phone' => $phone, 'email' => (string)$order->get_billing_email(),
        ];
        $p = [
            'ClientNumber' => (int)$s['client_number'],
            'ClientReference' => mb_substr((string)$order->get_order_number(), 0, 40),
            'Count' => max(1, min(20, (int)$count)),
            'Content' => mb_substr('Rendelés '.$order->get_order_number(), 0, 60),
            'PickupAddress' => self::address([ 'name' => $s['sender_name'], 'address_1' => $s['sender_line'], 'city' => $s['sender_city'], 'postcode' => $s['sender_postcode'], 'country' => 'HU', 'phone' => $s['sender_phone'], 'email' => $s['sender_email'] ]),
            'DeliveryAddress' => self::address($ship),
            'ServiceList' => [],
        ];
        if ($opt['date'] !== '') $p['PickupDate'] = self::wcf_date($opt['date']);
        $cod = $opt['cod'];
        if ($cod === null){
            $cod = self::default_cod($order);
        } else {
            // A címkénél választott utánvét megmarad (újrakészítés, tömeges címke).
            $order->update_meta_data('_vk_gls_cod', $cod ? 'yes' : 'no');
            $order->save_meta_data();
        }
        if ($cod){
            $p['CODAmount'] = round((float)$order->get_total());
            // Utánvét-hivatkozás: a számla száma (Dávid, 2026-11), ha még nincs számla, a rendelésszám.
            $p['CODReference'] = mb_substr(self::invoice_number($order) ?: (string)$order->get_order_number(), 0, 40);
        }
        // GLS CsomagPont / Csomagautomata: a csomag a választott pontra megy (PSD szolgáltatás a pont azonosítójával).
        $point = GlsPoint::order_point($order);
        if ($point) $p['ServiceList'][] = [ 'Code' => 'PSD', 'PSDParameter' => [ 'StringValue' => $point['id'] ] ];
        $email = $ship['email'];
        $tel = self::phone($phone);
        // Pontra szóló csomagnál (PSD) a GLS maga értesít; az e-mail / SMS értesítést (FDS, FSS, SM2) a szolgáltatás-
        // mátrix nem engedi: „MyGLS (13): Service matrix violated, Service 'FDS'” (Dávid, 2026-11-23).
        if ($point){
            // nincs külön értesítés
        } elseif ($opt['email'] && $email !== ''){
            $p['ServiceList'][] = [ 'Code' => 'FDS', 'FDSParameter' => [ 'Value' => $email ] ];
            if ($opt['sms'] && strpos($tel, '+') === 0) $p['ServiceList'][] = [ 'Code' => 'FSS', 'FSSParameter' => [ 'Value' => $tel ] ];
        } elseif ($opt['sms'] && strpos($tel, '+') === 0){
            $p['ServiceList'][] = [ 'Code' => 'SM2', 'SM2Parameter' => [ 'Value' => $tel ] ];
        }
        if (!$p['ServiceList']) unset($p['ServiceList']);
        return $p;
    }

    /** Személyes átvételnél nem kell GLS-címke. */
    /** Utánvétes-e a címke: a címkénél utoljára választott, különben a fizetési mód szerint. */
    static function default_cod(\WC_Order $order){
        $saved = (string)$order->get_meta('_vk_gls_cod');
        if ($saved !== '') return $saved === 'yes';
        return $order->get_payment_method() === 'cod';
    }

    static function needs_label(\WC_Order $order){
        foreach($order->get_shipping_methods() as $method){
            $id = (string)$method->get_method_id();
            if (in_array($id, [ 'local_pickup', 'pickup_location' ], true) || stripos($method->get_name(), 'átvétel') !== false) return false;
        }
        return (bool)$order->get_shipping_methods();
    }

    private static function label_dir(){
        $dir = trailingslashit(wp_upload_dir()['basedir']).'vk-gls-'.substr(wp_hash('vk-gls'), 0, 12);
        if (!is_dir($dir)){
            wp_mkdir_p($dir);
            file_put_contents($dir.'/.htaccess', "Require all denied\nDeny from all\n");
            file_put_contents($dir.'/index.php', "<?php // Silence is golden.\n");
        }
        return $dir;
    }

    /** A rendelés GLS-adatai: [ parcel_id, parcel, file ]. */
    static function info(\WC_Order $order){
        $info = $order->get_meta('_vk_gls');
        return is_array($info) ? $info : [];
    }

    /** A rendelés GLS-csomagjainak azonosítói (több dobozos küldeménynél több). */
    static function parcel_ids(array $info){
        if (!empty($info['parcel_ids'])) return array_map('intval', (array)$info['parcel_ids']);
        return !empty($info['parcel_id']) ? [ (int)$info['parcel_id'] ] : [];
    }

    /** @param int[] $parcel_ids @param string[] $parcels csomagszámok (az első a küldemény követési száma) */
    private static function store(\WC_Order $order, array $parcel_ids, array $parcels, $pdf = ''){
        $info = self::info($order);
        $info['parcel_ids'] = array_values(array_map('intval', $parcel_ids));
        $info['parcel_id'] = (int)($info['parcel_ids'][0] ?? 0);
        $info['parcels'] = array_values(array_map('strval', $parcels));
        $info['parcel'] = (string)($info['parcels'][0] ?? '');
        $parcel = $info['parcel'];
        if ($pdf !== ''){
            $file = 'gls-'.$order->get_id().'-'.wp_generate_password(8, false).'.pdf';
            file_put_contents(self::label_dir().'/'.$file, $pdf);
            if (!empty($info['file'])) @unlink(self::label_dir().'/'.$info['file']);
            $info['file'] = $file;
        }
        $order->update_meta_data('_vk_gls', $info);
        if ($parcel !== ''){
            $order->update_meta_data('_vk_tracking_carrier', 'gls');
            $order->update_meta_data('_vk_tracking_number', (string)$parcel);
        }
        $order->save();
    }

    /**
     * Címke egy vagy több rendeléshez. Ami már kapott csomagszámot, újranyomtat (nem hoz létre új csomagot).
     * @return array|\WP_Error [ 'pdf' => bináris, 'done' => [order_id => csomagszám], 'errors' => [order_id => hiba] ]
     */
    static function labels(array $orders, array $opts = []){
        $s = self::settings();
        $type = isset(self::PRINTERS[$s['printer']]) ? $s['printer'] : 'A4_2x2';
        $new = $ids = $done = $errors = [];
        foreach($orders as $order){
            $existing = self::parcel_ids(self::info($order));
            if ($existing){ $ids[$order->get_id()] = $existing; continue; }
            if (!self::needs_label($order)){ $errors[$order->get_id()] = 'személyes átvétel – nem kell GLS-címke'; continue; }
            $new[$order->get_id()] = $order;
        }
        if ($new){
            $list = [];
            foreach($new as $id => $order) $list[] = self::parcel($order, $opts[$id] ?? []);
            $res = self::request('PrintLabels', [ 'ParcelList' => $list, 'TypeOfPrinter' => $type, 'PrintPosition' => 1, 'ShowPrintDialog' => false ]);
            if (is_wp_error($res)){
                foreach($new as $id => $order){ $errors[$id] = $res->get_error_message(); $order->add_order_note('GLS-címke nem készült el: '.$res->get_error_message()); }
            } else {
                $by_ref = $got = [];
                foreach($new as $id => $order) $by_ref[(string)$order->get_order_number()] = $order;
                foreach((array)($res['PrintLabelsInfoList'] ?? []) as $row){
                    $order = $by_ref[(string)($row['ClientReference'] ?? '')] ?? null;
                    if (!$order || empty($row['ParcelId'])) continue;
                    $got[$order->get_id()]['ids'][] = (int)$row['ParcelId'];
                    $got[$order->get_id()]['numbers'][] = (string)($row['ParcelNumber'] ?? '');
                }
                // A PrintLabels a címkét is visszaadja: ezt mentjük (a GetPrintedLabels a már kinyomtatottra 18-as hibát ad).
                $printed = self::bytes($res['Labels'] ?? null);
                if (strpos($printed, '%PDF') !== 0) $printed = '';
                foreach($got as $order_id => $g){
                    $order = $new[$order_id];
                    self::store($order, $g['ids'], $g['numbers'], $printed);
                    $day = self::options($opts[$order_id] ?? [])['date'];
                    $order->add_order_note('GLS-címke elkészült ('.count($g['ids']).' csomag; csomagszám: '.implode(', ', $g['numbers']).($day !== '' ? '; felvétel napja: '.str_replace('-', '.', $day).'.' : '').').');
                    $ids[$order_id] = $g['ids'];
                }
            }
        }
        if (!$ids) return $errors ? new \WP_Error('vk_gls', implode('; ', array_unique($errors))) : new \WP_Error('vk_gls', 'Nincs címkézhető rendelés.');
        // Ha minden most készült, a PrintLabels PDF-je megy ki; egyetlen rendelésnél a mentett PDF.
        if (!empty($printed)){
            // Vegyes csoportnál a korábban már címkézett rendelések PDF-je a rendelésüknél tölthető le.
            foreach(array_diff_key($ids, $got) as $order_id => $unused) $errors[$order_id] = 'már volt címkéje – a rendelésnél tölthető le';
            return [ 'pdf' => $printed, 'done' => array_map(function($g){ return (string)($g['numbers'][0] ?? ''); }, $got), 'errors' => $errors ];
        }
        if (count($ids) === 1){
            $only = wc_get_order(array_key_first($ids));
            $file = $only ? (string)(self::info($only)['file'] ?? '') : '';
            if ($file !== '' && is_file(self::label_dir().'/'.basename($file))) return [ 'pdf' => (string)file_get_contents(self::label_dir().'/'.basename($file)), 'done' => [ $only->get_id() => (string)(self::info($only)['parcel'] ?? '') ], 'errors' => $errors ];
        }
        $res = self::request('GetPrintedLabels', [ 'ParcelIdList' => array_values(array_merge(...array_values($ids))), 'PrintPosition' => 1, 'ShowPrintDialog' => false, 'TypeOfPrinter' => $type ]);
        if (is_wp_error($res)) return $res;
        $pdf = self::bytes($res['Labels'] ?? null);
        if (strpos($pdf, '%PDF') !== 0) return new \WP_Error('vk_gls', 'A MyGLS nem adott PDF-címkét.');
        foreach($ids as $order_id => $parcel_ids){
            $order = wc_get_order($order_id);
            if (!$order) continue;
            $info = self::info($order);
            if (count($ids) === 1) self::store($order, $parcel_ids, (array)($info['parcels'] ?? [ $info['parcel'] ?? '' ]), $pdf);
            $done[$order_id] = (string)($info['parcel'] ?? '');
        }
        return [ 'pdf' => $pdf, 'done' => $done, 'errors' => $errors ];
    }

    /** Kapcsolat-diagnosztika titok nélkül (a státusz-végpont diag=gls kérésére). */
    static function diagnose(){
        $s = self::settings();
        $out = [
            'ready' => self::ready(),
            'username_set' => $s['username'] !== '',
            'username_is_email' => (bool)is_email($s['username']),
            'password_hash_len' => strlen($s['password_hash']),
            'client_number_len' => strlen((string)$s['client_number']),
            'client_number_digits' => ctype_digit((string)$s['client_number']),
            'test' => (int)$s['test'],
            'sender' => $s['sender_postcode'].' '.$s['sender_city'],
        ];
        if (!self::ready()) return $out;
        $res = self::request('GetParcelList', [ 'PrintDateFrom' => '/Date('.((time() - 7 * DAY_IN_SECONDS) * 1000).')/', 'PrintDateTo' => '/Date('.(time() * 1000).')/' ]);
        $out['GetParcelList'] = is_wp_error($res) ? 'HIBA: '.$res->get_error_message() : 'OK ('.count((array)($res['PrintDataInfoList'] ?? [])).')';
        if (is_wp_error($res)){
            // A MyGLS nyers válasza (hibakód, leírás) – titok nélkül.
            $raw = wp_remote_post('https://api'.($s['test'] ? '.test' : '').'.mygls.hu/ParcelService.svc/json/GetParcelList', [ 'timeout' => 30, 'headers' => [ 'Content-Type' => 'application/json' ], 'body' => (string)json_encode([ 'Username' => $s['username'], 'Password' => self::password_bytes($s['password_hash']), 'WebshopEngine' => 'WooCommerce', 'PrintDateFrom' => '/Date('.((time() - DAY_IN_SECONDS) * 1000).')/', 'PrintDateTo' => '/Date('.(time() * 1000).')/' ]) ]);
            $out['raw_http'] = is_wp_error($raw) ? $raw->get_error_message() : (int)wp_remote_retrieve_response_code($raw);
            $out['raw_body'] = is_wp_error($raw) ? '' : mb_substr(preg_replace('/"Password"[^,}]*/', '', (string)wp_remote_retrieve_body($raw)), 0, 600);
            $out['username_domain'] = substr(strrchr($s['username'], '@') ?: '', 1);
            $out['username_trimmed'] = trim($s['username']) === $s['username'];
        }
        $orders = wc_get_orders([ 'limit' => 5, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'objects' ]);
        $notes = [];
        foreach($orders as $order){
            foreach(wc_get_order_notes([ 'order_id' => $order->get_id(), 'limit' => 5 ]) as $note){
                if (stripos($note->content, 'GLS') !== false) $notes[] = '#'.$order->get_order_number().': '.$note->content;
            }
        }
        $out['notes'] = $notes;
        return $out;
    }

    private static function send_pdf($pdf, $name){
        nocache_headers();
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="'.$name.'"');
        header('Content-Length: '.strlen($pdf));
        echo $pdf;
        exit;
    }

    /* ---------- Admin: rendelés ---------- */

    function meta_box(){
        $screen = function_exists('wc_get_page_screen_id') ? wc_get_page_screen_id('shop-order') : 'shop_order';
        add_meta_box('vk-gls', 'GLS-címke', [$this, 'meta_box_html'], $screen, 'side', 'high');
    }

    function meta_box_html($post_or_order){
        $order = $post_or_order instanceof \WC_Order ? $post_or_order : wc_get_order($post_or_order instanceof \WP_Post ? $post_or_order->ID : $post_or_order);
        if (!$order) return;
        if (!self::ready()){
            echo '<p>A GLS még nincs beállítva: <a href="'.esc_url(admin_url('admin.php?page='.self::PAGE)).'">WooCommerce → GLS (MyGLS)</a>.</p>';
            return;
        }
        $info = self::info($order);
        $label_url = wp_nonce_url(admin_url('admin-post.php?action=vk_gls_label&order='.$order->get_id()), 'vk_gls_label_'.$order->get_id());
        if (!empty($info['parcel_id'])){
            $all = (array)($info['parcels'] ?? [ $info['parcel'] ?? '' ]);
            echo '<p>'.(count($all) > 1 ? count($all).' csomag, csomagszámok' : 'Csomagszám').': <strong>'.esc_html(implode(', ', $all)).'</strong></p>';
            echo '<p><a class="button" target="_blank" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=vk_gls_download&order='.$order->get_id()), 'vk_gls_dl_'.$order->get_id())).'">Címke letöltése (PDF)</a></p>';
            echo '<p><a href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=vk_gls_relabel&order='.$order->get_id()), 'vk_gls_relabel_'.$order->get_id())).'" onclick="return confirm(\'A címke törlődik a GLS-ben, és újat készíthetsz. Mehet?\')">Címke törlése és újrakészítése</a></p>';
            $status = $order->get_meta('_vk_gls_status');
            if (is_array($status) && !empty($status['text'])) echo '<p class="description">GLS-állapot: '.esc_html($status['text']).'</p>';
        } elseif (!self::needs_label($order)){
            echo '<p class="description">Személyes átvétel – nem kell GLS-címke.</p>';
        } else {
            $o = self::options();
            echo '<p><label for="vk-gls-count">Dobozok száma:</label> <input type="number" id="vk-gls-count" min="1" max="20" value="1" style="width:4.5em"></p>';
            echo '<p><label><input type="checkbox" id="vk-gls-email"'.checked($o['email'], true, false).'> E-mail értesítés a vásárlónak</label><br><label><input type="checkbox" id="vk-gls-sms"'.checked($o['sms'], true, false).'> SMS értesítés a vásárlónak</label></p>';
            $today = (new \DateTime('today', new \DateTimeZone('Europe/Budapest')));
            echo '<p><label for="vk-gls-date">A címke napja (felvétel):</label><br><input type="date" id="vk-gls-date" value="'.esc_attr($today->format('Y-m-d')).'" min="'.esc_attr($today->format('Y-m-d')).'" max="'.esc_attr((clone $today)->modify('+30 days')->format('Y-m-d')).'"><br><span class="description">Későbbi napot választva a címke arra a napra szól, a futár akkor veszi fel a csomagot.</span></p>';
            $cod = self::default_cod($order);
            echo '<p><label><input type="checkbox" id="vk-gls-cod"'.checked($cod, true, false).'> Utánvét ('.esc_html(wp_strip_all_tags(wc_price($order->get_total()))).')</label><br><span class="description">'.($order->get_payment_method() === 'cod' ? 'Ha a vásárló előre fizetett, vedd ki a pipát.' : 'A rendelés nem utánvétes; pipáld be, ha a futár szedje be az összeget.').'</span></p>';
            $js = "var g=function(i){return document.getElementById(i)};var n=parseInt(g('vk-gls-count').value,10)||1;this.href=this.href.replace(/&(count|email|sms|cod|date)=[^&]*/g,'')+'&count='+Math.max(1,Math.min(20,n))+'&email='+(g('vk-gls-email').checked?1:0)+'&sms='+(g('vk-gls-sms').checked?1:0)+'&cod='+(g('vk-gls-cod').checked?1:0)+'&date='+encodeURIComponent(g('vk-gls-date').value||'');";
            echo '<p><a class="button button-primary" target="_blank" href="'.esc_url($label_url).'" onclick="'.esc_attr($js).'">GLS-címke készítése</a></p>';
            if ($order->get_payment_method() === 'cod'){
                $inv = self::invoice_number($order);
                echo '<p class="description">Utánvét-hivatkozás: '.($inv !== '' ? '<strong>'.esc_html($inv).'</strong> (a számla száma)' : 'még nincs számla – a rendelésszám megy; a számla elkészülte után készítsd a címkét, ha a számlaszám kell').'.</p>';
            }
            echo '<p class="description">A csomagszám magától a rendelésbe kerül.</p>';
        }
    }

    function action_label(){
        $id = (int)($_GET['order'] ?? 0);
        if (!current_user_can('edit_shop_orders') || !check_admin_referer('vk_gls_label_'.$id)) wp_die('', '', [ 'response' => 403 ]);
        $order = wc_get_order($id);
        if (!$order) wp_die('Nincs ilyen rendelés.');
        $res = self::labels([ $order ], [ $order->get_id() => [ 'count' => (int)($_GET['count'] ?? 1), 'email' => !empty($_GET['email']), 'sms' => !empty($_GET['sms']), 'cod' => isset($_GET['cod']) ? !empty($_GET['cod']) : null, 'date' => sanitize_text_field(wp_unslash($_GET['date'] ?? '')) ] ]);
        if (is_wp_error($res)) wp_die('<p>'.esc_html($res->get_error_message()).'</p><p><a href="javascript:history.back()">Vissza</a></p>', 'GLS-címke', [ 'response' => 200 ]);
        self::send_pdf($res['pdf'], 'gls-'.$order->get_order_number().'.pdf');
    }

    function action_download(){
        $id = (int)($_GET['order'] ?? 0);
        if (!current_user_can('edit_shop_orders') || !check_admin_referer('vk_gls_dl_'.$id)) wp_die('', '', [ 'response' => 403 ]);
        $order = wc_get_order($id);
        $info = $order ? self::info($order) : [];
        $file = !empty($info['file']) ? self::label_dir().'/'.basename($info['file']) : '';
        if ($file && is_file($file)) self::send_pdf((string)file_get_contents($file), 'gls-'.$order->get_order_number().'.pdf');
        $res = $order ? self::labels([ $order ]) : new \WP_Error('vk_gls', 'Nincs ilyen rendelés.');
        if (is_wp_error($res)){
            $again = $order ? wp_nonce_url(admin_url('admin-post.php?action=vk_gls_relabel&order='.$order->get_id()), 'vk_gls_relabel_'.$order->get_id()) : '';
            wp_die('<p>'.esc_html($res->get_error_message()).'</p>'.($again ? '<p>A címke PDF-je nincs meg. <a href="'.esc_url($again).'">Címke újrakészítése</a> (a régi csomagszám törlődik a GLS-ben, és új készül).</p>' : '').'<p><a href="javascript:history.back()">Vissza</a></p>', 'GLS-címke', [ 'response' => 200 ]);
        }
        self::send_pdf($res['pdf'], 'gls-'.$order->get_order_number().'.pdf');
    }

    /** A rendelés GLS-címkéjének törlése a GLS-ben és új címke (pl. elveszett PDF, rossz dobozszám). */
    function action_relabel(){
        $id = (int)($_GET['order'] ?? 0);
        if (!current_user_can('edit_shop_orders') || !check_admin_referer('vk_gls_relabel_'.$id)) wp_die('', '', [ 'response' => 403 ]);
        $order = wc_get_order($id);
        if (!$order) wp_die('Nincs ilyen rendelés.');
        $info = self::info($order);
        $ids = self::parcel_ids($info);
        if ($ids){
            $del = self::request('DeleteLabels', [ 'ParcelIdList' => $ids ]);
            if (is_wp_error($del)) wp_die('<p>A régi címke törlése nem sikerült: '.esc_html($del->get_error_message()).'</p><p>Ha a csomagot a futár már felvette, a címke nem törölhető; a MyGLS felületén nyomtatható újra.</p><p><a href="javascript:history.back()">Vissza</a></p>', 'GLS-címke', [ 'response' => 200 ]);
            $order->add_order_note('GLS-címke törölve (csomagszám: '.implode(', ', (array)($info['parcels'] ?? [ $info['parcel'] ?? '' ])).').');
        }
        if (!empty($info['file'])) @unlink(self::label_dir().'/'.basename($info['file']));
        $order->delete_meta_data('_vk_gls');
        if ($order->get_meta('_vk_tracking_carrier') === 'gls'){
            $order->delete_meta_data('_vk_tracking_number');
        }
        $order->save();
        wp_safe_redirect($order->get_edit_order_url());
        exit;
    }

    function bulk_actions($actions){
        $actions['vk_gls_labels'] = 'GLS-címke készítése / nyomtatása';
        return $actions;
    }

    function bulk_date_field($which){
        if ($which !== 'top' || !self::ready()) return;
        $today = new \DateTime('today', new \DateTimeZone('Europe/Budapest'));
        echo '<div class="alignleft actions vk-gls-bulk-date"><label for="vk-gls-bulk-date" title="A „GLS-címke készítése / nyomtatása” csoportművelet erre a napra kéri a címkéket.">GLS-címke napja:</label> '
            .'<input type="date" id="vk-gls-bulk-date" name="vk_gls_date" value="'.esc_attr($today->format('Y-m-d')).'" min="'.esc_attr($today->format('Y-m-d')).'" max="'.esc_attr((clone $today)->modify('+30 days')->format('Y-m-d')).'"></div>';
    }

    function handle_bulk($redirect, $action, $ids){
        if ($action !== 'vk_gls_labels' || !current_user_can('edit_shop_orders')) return $redirect;
        $orders = array_filter(array_map('wc_get_order', array_map('intval', (array)$ids)));
        $date = self::pickup_date(sanitize_text_field(wp_unslash($_REQUEST['vk_gls_date'] ?? '')));
        $opts = [];
        if ($date !== '') foreach($orders as $o) $opts[$o->get_id()] = [ 'date' => $date ];
        $res = self::labels($orders, $opts);
        if (is_wp_error($res)){
            set_transient('vk_gls_notice_'.get_current_user_id(), 'GLS: '.$res->get_error_message(), 120);
            return $redirect;
        }
        if ($res['errors']) set_transient('vk_gls_notice_'.get_current_user_id(), 'GLS: '.count($res['done']).' címke kész; nem készült: '.implode('; ', array_map(function($id, $err){ return '#'.$id.' ('.$err.')'; }, array_keys($res['errors']), $res['errors'])), 300);
        self::send_pdf($res['pdf'], 'gls-cimkek-'.gmdate('Ymd-His').'.pdf');
    }

    function notices(){
        $msg = get_transient('vk_gls_notice_'.get_current_user_id());
        if (!$msg) return;
        delete_transient('vk_gls_notice_'.get_current_user_id());
        echo '<div class="notice notice-warning is-dismissible"><p>'.esc_html($msg).'</p></div>';
    }

    /* ---------- Automatikus státusz ---------- */

    function schedule(){
        if (!wp_next_scheduled(self::CRON)) wp_schedule_event(time() + 300, 'hourly', self::CRON);
    }

    static function status_kind($code){
        $code = (int)$code;
        if (in_array($code, [ 5, 58, 59, 92, 93 ], true)) return 'delivered';
        if (in_array($code, [ 23, 40 ], true)) return 'returned';
        if (in_array($code, [ 8, 54, 55, 56, 97 ], true)) return 'waiting';
        if ($code === 57) return 'expired';
        if (in_array($code, [ 4, 32 ], true)) return 'out';
        if (in_array($code, [ 51, 52, 83, 84 ], true)) return 'label';
        if (in_array($code, [ 1, 2, 3, 6, 7, 9, 10, 22, 24, 26, 27, 37, 41, 46, 47, 53, 80, 86, 99 ], true)) return 'transit';
        return 'other';
    }

    /** A legutóbbi GLS-es rendelések: állapot, jegyzetek (állapotváltás, levelek) és a GLS állapotkódjai (diag=glsorders). */
    static function diagnose_orders(){
        $orders = wc_get_orders([ 'limit' => 8, 'meta_key' => '_vk_gls', 'meta_compare' => 'EXISTS', 'orderby' => 'date', 'order' => 'DESC' ]);
        $out = []; $by = [];
        foreach($orders as $order){
            $parcel = (string)(self::info($order)['parcel'] ?? '');
            $notes = [];
            foreach(array_reverse(wc_get_order_notes([ 'order_id' => $order->get_id(), 'limit' => 25 ])) as $n) $notes[] = $n->date_created->date('m-d H:i').' '.mb_substr(wp_strip_all_tags($n->content), 0, 140);
            $out[$order->get_id()] = [ 'status' => $order->get_status(), 'parcel' => $parcel, 'gls_status' => $order->get_meta('_vk_gls_status'), 'notes' => $notes ];
            if (ctype_digit($parcel)) $by[$parcel] = $order->get_id();
        }
        if ($by){
            $res = self::request('GetParcelListStatuses', [ 'ParcelNumberList' => array_map('intval', array_keys($by)), 'LanguageIsoCode' => 'HU' ]);
            if (!is_wp_error($res)) foreach((array)($res['ParcelList'] ?? []) as $p){
                $id = $by[(string)($p['ParcelNumber'] ?? '')] ?? 0;
                if (!$id) continue;
                foreach((array)($p['ParcelStatusList'] ?? []) as $st){
                    $t = preg_match('/Date\((\d+)/', (string)($st['StatusDate'] ?? ''), $m) ? (int)($m[1] / 1000) : 0;
                    $out[$id]['gls'][] = ($t ? wp_date('m-d H:i', $t) : '?').' '.(int)($st['StatusCode'] ?? 0).' '.self::status_kind((int)($st['StatusCode'] ?? 0)).' '.mb_substr((string)($st['StatusDescription'] ?? ''), 0, 60);
                }
            }
        }
        return $out;
    }

    /** Óránként: a GLS-csomaggal rendelkező, még nem teljesített rendelések állapota. */
    static function track(){
        if (!self::ready()) return;
        $s = self::settings();
        $orders = wc_get_orders([ 'limit' => 100, 'status' => [ OrderStatuses::NEW_ORDER, 'processing', 'on-hold', OrderStatuses::SHIPPED, OrderStatuses::PARTIAL ], 'meta_key' => '_vk_gls', 'meta_compare' => 'EXISTS', 'date_created' => '>'.(time() - 45 * DAY_IN_SECONDS) ]);
        $by = [];
        foreach($orders as $order){
            $parcel = (string)(self::info($order)['parcel'] ?? '');
            if (ctype_digit($parcel)) $by[$parcel] = $order;
        }
        if (!$by) return;
        $res = self::request('GetParcelListStatuses', [ 'ParcelNumberList' => array_map('intval', array_keys($by)), 'LanguageIsoCode' => 'HU' ]);
        if (is_wp_error($res)) return;
        foreach((array)($res['ParcelList'] ?? []) as $p){
            $order = $by[(string)($p['ParcelNumber'] ?? '')] ?? null;
            if (!$order) continue;
            $latest = null;
            foreach((array)($p['ParcelStatusList'] ?? []) as $st){
                $t = preg_match('/Date\((\d+)/', (string)($st['StatusDate'] ?? ''), $m) ? (int)$m[1] : 0;
                if (!$latest || $t >= $latest['t']) $latest = [ 't' => $t, 'code' => (int)($st['StatusCode'] ?? 0), 'text' => (string)($st['StatusDescription'] ?? '') ];
            }
            if (!$latest) continue;
            $kind = self::status_kind($latest['code']);
            $prev = $order->get_meta('_vk_gls_status');
            $order->update_meta_data('_vk_gls_status', [ 'code' => $latest['code'], 'text' => $latest['text'], 'kind' => $kind ]);
            $order->save();
            if (!$s['auto_status']) continue;
            if ($kind === 'delivered'){
                $order->update_status('completed', 'GLS: kézbesítve ('.$latest['text'].').');
            } elseif (in_array($kind, [ 'transit', 'out', 'waiting' ], true) && in_array($order->get_status(), [ OrderStatuses::NEW_ORDER, 'processing', 'on-hold' ], true)){
                $order->update_status(OrderStatuses::SHIPPED, 'GLS: a csomag úton van ('.$latest['text'].').');
            } elseif (in_array($kind, [ 'returned', 'expired' ], true) && (!is_array($prev) || ($prev['kind'] ?? '') !== $kind)){
                $order->add_order_note('GLS: '.($kind === 'returned' ? 'a csomag visszafordult a feladóhoz' : 'lejárt a csomagponti tárolás').' ('.$latest['text'].'). Vedd fel a kapcsolatot a vásárlóval.');
            }
        }
    }
}
