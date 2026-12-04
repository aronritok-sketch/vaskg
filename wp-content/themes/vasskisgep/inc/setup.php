<?php

namespace VasskisgepTheme;

/**
 * Egyszeri, verziózott telepítő lépések (beállítások, oldalak, sablonok, menü).
 *
 * A lépések az admin felület első betöltésekor futnak le (vagy WP-CLI-ből:
 * `wp vasskisgep setup`). Minden lépés csak egyszer fut; a lefutott verziót a
 * `vasskisgep_setup_version` opció tárolja. Új lépést a STEPS végére kell felvenni.
 *
 * A lépések idempotensek: meglévő tartalmat csak akkor írnak felül, ha az adott
 * lépés kifejezetten erre készült (pl. hibás link javítása).
 */
class Setup {
    const OPTION = 'vasskisgep_setup_version';
    const LOG_OPTION = 'vasskisgep_setup_log';

    const STEPS = [
        1 => 'store_settings',
        2 => 'tax_rates',
        3 => 'shipping_methods',
        4 => 'payment_methods',
        5 => 'product_taxonomies',
        6 => 'pages',
        7 => 'managed_content',
        8 => 'menu',
        9 => 'permalinks',
        10 => 'blog_posts',
        11 => 'email_branding',
        12 => 'demo_products',
        13 => 'product_page',
        14 => 'about_page',
        15 => 'about_design',
        16 => 'wc_pages_layout',
        17 => 'footer_design',
        18 => 'megamenu_labels',
        19 => 'category_migration',
        20 => 'managed_placeholders',
        21 => 'pages_refresh',
        22 => 'price_format',
        23 => 'demo_notices',
        24 => 'catalog_extension',
        25 => 'migration_rescore',
        26 => 'migration_redirects',
        27 => 'sale_menu',
        28 => 'brand_slider',
        29 => 'brand_slider_order',
        30 => 'second_phone',
        31 => 'spec_tiles',
        32 => 'phone_sections',
        33 => 'description_icons',
        34 => 'footer_social',
        35 => 'weight_shipping',
        36 => 'air_flow_unit',
        37 => 'description_cleanup',
        38 => 'brands_page',
        39 => 'related_products',
        40 => 'arukereso_feed',
        41 => 'size_variants',
        42 => 'berrin_logo',
        43 => 'aszf_shipping',
        44 => 'aszf_rates',
        45 => 'feed_refresh',
        46 => 'stihl_battery_groups',
        47 => 'category_order_meta',
        48 => 'old_weights_dims',
        49 => 'shredder_types',
        50 => 'old_availability',
        51 => 'power_types',
        52 => 'hedge_long_reach',
        53 => 'chain_pitch',
        54 => 'kasei_petrol',
        55 => 'duplicate_old_ids',
        56 => 'accessory_links',
        57 => 'fake_weights',
        58 => 'old_shipping_rules',
        59 => 'old_wholesale_prices',
        60 => 'cofidis_constructions',
        61 => 'cofidis_info_page',
        62 => 'barion_plugin',
        63 => 'barion_statuses',
        64 => 'szamlazz_barion',
        65 => 'order_attribution',
        66 => 'gls_point_method',
        67 => 'apple_pay_domain',
        68 => 'cedrus_categories',
        69 => 'promo_and_cedrus_blowers',
        70 => 'search_visible',
        71 => 'cofidis_certs',
        72 => 'discount_meta',
    ];

    /**
     * A setup/pages/*.html korábbi (már lecserélt) változatainak ujjlenyomata (szóközök nélküli
     * tartalom md5-je, {{home}} helyőrzővel). A 21. lépés az ezekkel egyező, tehát kézzel nem
     * szerkesztett oldalakat frissíti a jelenlegi változatra. Új oldalváltozat kiadásakor a
     * lecserélt változat ujjlenyomata ide kerül (README: Élesítés).
     */
    const PAGE_HISTORY = [
        'adatkezelesi-tajekoztato.html' => [ '71930b8697ba9ed32f8ef9c6fc9f2193' ],
        'ajanlatkeres.html' => [ 'ba30da8d047fba9e9c8344b62de9aa87', '9e813817fc61db2d4f7f1f1844b3364e', '51dee9e6c9bcfc605ebf94a6608903b5', 'c47ee5d3788c43d8960d34dc13a857e0' ],
        'aszf.html' => [ '50cca4ea2a93dbe44e988ea27414e81c' ],
        'elallas-es-visszakuldes.html' => [ '8a7133c4b6a14f9bc9280e0e91954bc5' ],
        'kapcsolat.html' => [ 'dd652189b88f647786cf5838e19d6707' ],
        'osszehasonlitas.html' => [ '18b68a7bb657d063a9e5ef746e3703ac' ],
        'rolunk.html' => [ '9da10ceb55f530036a8337d9b6c436f4', 'c2ed85e14ed60101b676d3bcc9f975d4', '0b2e38cf5959735af55591eb1d813683' ],
        'szallitas-es-fizetes.html' => [ '91632ae63430f8afdc3b978ce3e01b41', '193b6a94d1bd67053b36620f5ed18196', '926e2c1268d6ee2658c87bc2b3451bd0' ],
        'szerviz.html' => [ '24f48617e651a65c780605f4d3cd29f4', 'ce5c2c9617940dd4ad418e9d491146ad', 'e59c3e4d3fd3b65c485e6812a5c78bfc' ],
        'szolgaltatasok.html' => [ 'db0d0a451060f55c8b4d6c7285106006' ],
    ];

    private $log = [];

    private static $instance;
    static function get_instance(){
        if (is_null(self::$instance)){
            self::$instance = new self();
        }
        return self::$instance;
    }

    function __construct(){
        add_action('admin_init', [$this, 'maybe_run'], 20);
        add_action('admin_notices', [$this, 'notice']);

        if (defined('WP_CLI') && WP_CLI){
            \WP_CLI::add_command('vasskisgep setup', function($args, $assoc){
                if (isset($assoc['step'])){
                    $this->run_step((int)$assoc['step']);
                } else {
                    $this->run();
                }
                foreach($this->log as $line) \WP_CLI::log($line);
                \WP_CLI::success('Telepítő verzió: '.get_option(self::OPTION, 0));
            });
        }
    }

    static function latest_version(){
        return max(array_keys(self::STEPS));
    }

    function maybe_run(){
        if (!current_user_can('manage_options') || wp_doing_ajax()) return;
        if (defined('VASSKISGEP_SETUP_MANUAL') && VASSKISGEP_SETUP_MANUAL) return;
        if (!class_exists('WooCommerce')) return;
        if ((int)get_option(self::OPTION, 0) >= self::latest_version()) return;

        $this->run();
    }

    function run(){
        $current = (int)get_option(self::OPTION, 0);
        foreach(self::STEPS as $version => $method){
            if ($version <= $current) continue;
            $this->run_step($version);
            update_option(self::OPTION, $version);
        }
        if (!empty($this->log)){
            update_option(self::LOG_OPTION, $this->log, false);
        }
    }

    function run_step($version){
        // A tartalmak blokk-markupot tartalmaznak, amit a kses és a blokk-CSS
        // szűrő elrontana, ha nincs bejelentkezett adminisztrátor (WP-CLI).
        if (!current_user_can('unfiltered_html')){
            $admins = get_users([ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ]);
            if (!empty($admins)) wp_set_current_user((int)$admins[0]);
        }
        kses_remove_filters();
        remove_filter('content_save_pre', 'wp_strip_custom_css_from_blocks', 8);

        $method = self::STEPS[$version];
        $this->log[] = '— '.$version.'. lépés: '.$method;
        $this->$method();
    }

    function notice(){
        $log = get_option(self::LOG_OPTION);
        if (empty($log) || !current_user_can('manage_options')) return;
        delete_option(self::LOG_OPTION);

        echo '<div class="notice notice-success is-dismissible"><p><strong>Vasskisgép téma: a telepítő lépések lefutottak.</strong></p><ul style="list-style:disc;margin-left:1.5em">';
        foreach($log as $line) echo '<li>'.esc_html($line).'</li>';
        echo '</ul></div>';
    }

    /* ---------------------------------------------------------------------
     * Segédfüggvények
     * ------------------------------------------------------------------- */

    static function content_file($name){
        $file = get_stylesheet_directory().'/setup/'.$name;
        if (!file_exists($file)) return '';
        return self::expand(file_get_contents($file));
    }

    /**
     * Helyőrzők a setup/ tartalmakban:
     *   {{home}}                  – a webhely címe
     *   {{media:fajl.jpg}}        – a setup/media/fajl.jpg médiatárba töltött példányának URL-je
     *   {{media-thumb:fajl.jpg}}  – ugyanennek 150×150-es mérete
     *   {{media-id:fajl.jpg}}     – a csatolmány azonosítója
     * A képek az első hivatkozáskor kerülnek a médiatárba (egyszer).
     */
    static function expand($content){
        $content = str_replace('{{home}}', untrailingslashit(home_url()), $content);
        return preg_replace_callback('/\{\{media(-thumb|-id)?:([a-z0-9._-]+)\}\}/', function($m){
            $id = self::media($m[2]);
            if (!$id) return $m[1] === '-id' ? '0' : '';
            if ($m[1] === '-id') return (string)$id;
            if ($m[1] === '-thumb'){
                $thumb = wp_get_attachment_image_src($id, 'thumbnail');
                return $thumb ? $thumb[0] : wp_get_attachment_url($id);
            }
            return wp_get_attachment_url($id);
        }, $content);
    }

    /** A expand() fordítottja (a dev/canon.php használja a fájlba visszaíráskor). */
    static function collapse($content){
        foreach(get_posts([ 'post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => -1, 'meta_key' => '_vk_media_source' ]) as $post){
            $name = get_post_meta($post->ID, '_vk_media_source', true);
            $thumb = wp_get_attachment_image_src($post->ID, 'thumbnail');
            if ($thumb && $thumb[0] !== wp_get_attachment_url($post->ID)) $content = str_replace($thumb[0], '{{media-thumb:'.$name.'}}', $content);
            $content = str_replace(wp_get_attachment_url($post->ID), '{{media:'.$name.'}}', $content);
            $content = preg_replace('/("imageID":)'.$post->ID.'([,}])/', '$1{{media-id:'.$name.'}}$2', $content);
        }
        return str_replace(untrailingslashit(home_url()), '{{home}}', $content);
    }

    /**
     * Igaz, ha a tartalom egy korábbi telepítői változat ($known md5-ök) vagy megegyezik a
     * setup/ mappa jelenlegi fájljával – vagyis senki nem szerkesztette, felülírható.
     */
    static function is_setup_content($content, $file, $known = []){
        if (trim($content) === '') return true;
        $current = md5(self::collapse($content));
        if (in_array($current, $known, true)) return true;
        $path = get_stylesheet_directory().'/setup/'.$file;
        return file_exists($path) && $current === md5(file_get_contents($path));
    }

    /** A setup/media/<fájl> médiatárbeli azonosítója; ha még nincs feltöltve, feltölti. */
    static function media($name){
        static $cache = [];
        if (isset($cache[$name])) return $cache[$name];

        $existing = get_posts([ 'post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_vk_media_source', 'meta_value' => $name ]);
        if (!empty($existing)) return $cache[$name] = (int)$existing[0];

        $source = get_stylesheet_directory().'/setup/media/'.$name;
        if (!file_exists($source)) return $cache[$name] = 0;

        require_once(ABSPATH.'wp-admin/includes/image.php');
        $upload = wp_upload_bits($name, null, file_get_contents($source));
        if (!empty($upload['error'])) return $cache[$name] = 0;

        $type = wp_check_filetype($upload['file']);
        $id = wp_insert_attachment([
            'post_mime_type' => $type['type'],
            'post_title' => preg_replace('/\.[^.]+$/', '', $name),
            'post_status' => 'inherit'
        ], $upload['file']);
        if (is_wp_error($id) || !$id) return $cache[$name] = 0;

        wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $upload['file']));
        update_post_meta($id, '_vk_media_source', $name);
        return $cache[$name] = (int)$id;
    }

    private function set_option($name, $value){
        update_option($name, $value);
        $this->log[] = 'Beállítás: '.$name;
    }

    /**
     * Oldal létrehozása, ha még nincs ilyen slugú oldal. Meglévő oldalt csak
     * akkor ír felül, ha $overwrite igaz, vagy ha az oldal tartalma üres.
     */
    function upsert_page($slug, $title, $content_file, $args = []){
        $args = wp_parse_args($args, [ 'overwrite' => false, 'parent' => 0, 'status' => 'publish' ]);
        $content = self::content_file($content_file);

        $page = get_page_by_path($slug, OBJECT, 'page');
        if (!$page){
            $trashed = get_posts([ 'post_type' => 'page', 'name' => $slug, 'post_status' => ['draft', 'pending', 'private', 'trash'], 'numberposts' => 1 ]);
            $page = !empty($trashed) ? $trashed[0] : null;
        }

        if ($page){
            $update = [ 'ID' => $page->ID ];
            if ($args['overwrite'] || trim($page->post_content) === '') $update['post_content'] = wp_slash($content);
            if ($page->post_status !== $args['status']) $update['post_status'] = $args['status'];
            if ($args['overwrite']) $update['post_title'] = $title;
            if (count($update) > 1){
                wp_update_post($update);
                $this->log[] = 'Oldal frissítve: '.$title;
            }
            return $page->ID;
        }

        $id = wp_insert_post([
            'post_type' => 'page',
            'post_status' => $args['status'],
            'post_name' => $slug,
            'post_title' => $title,
            'post_parent' => $args['parent'],
            'post_content' => wp_slash($content)
        ]);
        $this->log[] = 'Oldal létrehozva: '.$title;
        return $id;
    }

    private function ensure_term($name, $taxonomy, $slug, $parent = 0, $description = ''){
        $term = get_term_by('slug', $slug, $taxonomy);
        if ($term) return (int)$term->term_id;

        $result = wp_insert_term($name, $taxonomy, [ 'slug' => $slug, 'parent' => $parent, 'description' => $description ]);
        if (is_wp_error($result)) return 0;
        return (int)$result['term_id'];
    }

    private function attachment_by_name($name){
        $posts = get_posts([ 'post_type' => 'attachment', 'name' => $name, 'numberposts' => 1, 'post_status' => 'inherit' ]);
        return !empty($posts) ? $posts[0]->ID : 0;
    }

    /* ---------------------------------------------------------------------
     * Lépések
     * ------------------------------------------------------------------- */

    /** Bolt alapadatok, árak megjelenítése, e-mailek, pénztár. */
    function store_settings(){
        $settings = [
            'woocommerce_store_address' => 'Városmajor út 20.',
            'woocommerce_store_address_2' => '',
            'woocommerce_store_city' => 'Kisvárda',
            'woocommerce_store_postcode' => '4600',
            'woocommerce_default_country' => 'HU:SZ',
            'woocommerce_allowed_countries' => 'specific',
            'woocommerce_specific_allowed_countries' => ['HU'],
            'woocommerce_ship_to_countries' => '',
            'woocommerce_default_customer_address' => 'base',
            'woocommerce_currency' => 'HUF',
            'woocommerce_currency_pos' => 'right_space',
            'woocommerce_price_thousand_sep' => '.',
            'woocommerce_price_decimal_sep' => ',',
            'woocommerce_price_num_decimals' => '0',
            'woocommerce_weight_unit' => 'kg',
            'woocommerce_dimension_unit' => 'cm',
            'woocommerce_email_from_name' => 'Vass Kisgép',
            'woocommerce_email_from_address' => 'info@vasskisgep.hu',
            'woocommerce_email_footer_text' => 'Vass Kisgép 2011 Kft. · 4600 Kisvárda, Városmajor út 20. · +36 30 289 5977 · info@vasskisgep.hu',
            'woocommerce_enable_guest_checkout' => 'yes',
            'woocommerce_enable_checkout_login_reminder' => 'yes',
            'woocommerce_enable_signup_and_login_from_checkout' => 'yes',
            'woocommerce_enable_myaccount_registration' => 'yes',
            'woocommerce_registration_generate_password' => 'no',
            'woocommerce_hide_out_of_stock_items' => 'no',
            'woocommerce_notify_low_stock_amount' => '2',
            'woocommerce_cart_redirect_after_add' => 'no',
            'woocommerce_enable_ajax_add_to_cart' => 'yes',
            'woocommerce_checkout_highlight_required_fields' => 'yes',
            'woocommerce_checkout_company_field' => 'optional',
            'woocommerce_checkout_address_2_field' => 'optional',
            'woocommerce_checkout_phone_field' => 'required',
        ];
        foreach($settings as $name => $value) $this->set_option($name, $value);

        // Új rendelés értesítő az üzletnek.
        $new_order = get_option('woocommerce_new_order_settings', []);
        $new_order = is_array($new_order) ? $new_order : [];
        $new_order['enabled'] = 'yes';
        $new_order['recipient'] = 'info@vasskisgep.hu';
        $this->set_option('woocommerce_new_order_settings', $new_order);

        $this->set_option('admin_email_lifespan', time() + YEAR_IN_SECONDS);

        // Google cégprofil (a kezdőlap értékelés blokkja erre linkel, amíg nincs API kulcs).
        $theme = get_option('iu_theme', []);
        $theme = is_array($theme) ? $theme : [];
        if (empty($theme['google_profile_url'])){
            $theme['google_profile_url'] = 'https://www.google.com/maps/place/Vass+Kisg%C3%A9p+2011+Kft.+STIHL/@48.2265414,22.0686757,17z/data=!3m1!4b1!4m6!3m5!1s0x4738ecf10ed575d3:0x940dcbc45f60fc4e!8m2!3d48.2265379!4d22.0712506!16s%2Fg%2F1hhxr_n7_';
            $this->set_option('iu_theme', $theme);
        }
    }

    /** Bruttó árak, 27% ÁFA. */
    function tax_rates(){
        $this->set_option('woocommerce_calc_taxes', 'yes');
        $this->set_option('woocommerce_prices_include_tax', 'yes');
        $this->set_option('woocommerce_tax_based_on', 'base');
        $this->set_option('woocommerce_shipping_tax_class', '');
        $this->set_option('woocommerce_tax_round_at_subtotal', 'no');
        $this->set_option('woocommerce_tax_display_shop', 'incl');
        $this->set_option('woocommerce_tax_display_cart', 'incl');
        $this->set_option('woocommerce_price_display_suffix', '');
        $this->set_option('woocommerce_tax_total_display', 'single');

        global $wpdb;
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT tax_rate_id FROM {$wpdb->prefix}woocommerce_tax_rates WHERE tax_rate_country = %s AND tax_rate_class = ''",
            'HU'
        ));
        if (!$exists){
            \WC_Tax::_insert_tax_rate([
                'tax_rate_country' => 'HU',
                'tax_rate_state' => '',
                'tax_rate' => '27.0000',
                'tax_rate_name' => 'ÁFA',
                'tax_rate_priority' => 1,
                'tax_rate_compound' => 0,
                'tax_rate_shipping' => 1,
                'tax_rate_order' => 0,
                'tax_rate_class' => ''
            ]);
            $this->log[] = 'ÁFA-kulcs létrehozva: HU 27%';
        }
    }

    /**
     * Szállítás: házhozszállítás + személyes átvétel mindkét üzletben.
     * A blokkos pénztárhoz kötött "pickup_location" módot kikapcsoljuk, mert a
     * téma klasszikus (shortcode-os) pénztárat használ, ott nem jelenik meg.
     */
    function shipping_methods(){
        // A meglévő "Magyarország" zónához nem volt hely rendelve (így minden címre
        // illeszkedett); ha van ilyen, azt használjuk, és megkapja Magyarországot.
        $zone_id = 0;
        $empty_zone_id = 0;
        foreach(\WC_Shipping_Zones::get_zones() as $zone){
            if (empty($zone['zone_locations']) && !$empty_zone_id) $empty_zone_id = $zone['id'];
            foreach($zone['zone_locations'] as $location){
                if ($location->type === 'country' && $location->code === 'HU') $zone_id = $zone['id'];
            }
        }

        if ($zone_id){
            $zone = new \WC_Shipping_Zone($zone_id);
        } elseif ($empty_zone_id){
            $zone = new \WC_Shipping_Zone($empty_zone_id);
            $zone->set_zone_name('Magyarország');
            $zone->add_location('HU', 'country');
            $zone->save();
        } else {
            $zone = new \WC_Shipping_Zone();
            $zone->set_zone_name('Magyarország');
            $zone->add_location('HU', 'country');
            $zone->save();
        }

        $methods = $zone->get_shipping_methods();
        $has = function($id, $title = null) use ($methods){
            foreach($methods as $method){
                if ($method->id === $id && (is_null($title) || $method->get_title() === $title)) return $method;
            }
            return false;
        };

        $flat = $has('flat_rate');
        if (!$flat){
            $instance_id = $zone->add_shipping_method('flat_rate');
        } else {
            $instance_id = $flat->get_instance_id();
        }
        $flat_settings = get_option('woocommerce_flat_rate_'.$instance_id.'_settings', []);
        $flat_settings = wp_parse_args([ 'title' => 'Házhozszállítás futárszolgálattal', 'tax_status' => 'taxable' ], (array)$flat_settings);
        if (!isset($flat_settings['cost']) || $flat_settings['cost'] === '') $flat_settings['cost'] = '1000';
        update_option('woocommerce_flat_rate_'.$instance_id.'_settings', $flat_settings);
        $this->log[] = 'Szállítási mód: Házhozszállítás futárszolgálattal ('.$flat_settings['cost'].' Ft)';

        $stores = [
            'Személyes átvétel – Kisvárda, Városmajor út 20.',
            'Személyes átvétel – Vásárosnamény, Jókai M. út 51.',
        ];
        foreach($stores as $title){
            $pickup = $has('local_pickup', $title);
            $instance_id = $pickup ? $pickup->get_instance_id() : $zone->add_shipping_method('local_pickup');
            update_option('woocommerce_local_pickup_'.$instance_id.'_settings', [
                'title' => $title,
                'tax_status' => 'none',
                'cost' => ''
            ]);
            $this->log[] = 'Szállítási mód: '.$title;
        }

        $pickup_location = get_option('woocommerce_pickup_location_settings', []);
        if (is_array($pickup_location) && !empty($pickup_location)){
            $pickup_location['enabled'] = 'no';
            update_option('woocommerce_pickup_location_settings', $pickup_location);
        }

        \WC_Cache_Helper::invalidate_cache_group('shipping_zones');
        delete_transient('wc_shipping_method_count');
    }

    /**
     * Fizetés: utánvét / fizetés átvételkor mindig elérhető. A banki átutalás
     * csak akkor marad bekapcsolva, ha van megadott bankszámlaszám. A Barion
     * (kártyás fizetés) külön bővítmény, a POSKey megadása után kapcsolható be.
     */
    function payment_methods(){
        $cod = get_option('woocommerce_cod_settings', []);
        $cod = wp_parse_args([
            'enabled' => 'yes',
            'title' => 'Fizetés átvételkor',
            'description' => 'Házhozszállításnál a futárnak, személyes átvételnél az üzletben fizethet készpénzzel vagy bankkártyával.',
            'instructions' => 'A rendelés összegét átvételkor kell kifizetni (futárnál vagy az üzletben).',
            'enable_for_methods' => [],
            'enable_for_virtual' => 'yes'
        ], (array)$cod);
        update_option('woocommerce_cod_settings', $cod);
        $this->log[] = 'Fizetési mód: Fizetés átvételkor';

        $accounts = get_option('woocommerce_bacs_accounts', []);
        $has_account = false;
        foreach((array)$accounts as $account){
            if (!empty($account['account_number']) || !empty($account['iban'])) $has_account = true;
        }
        $bacs = get_option('woocommerce_bacs_settings', []);
        $bacs = wp_parse_args([
            'title' => 'Előre utalás',
            'description' => 'Fizetés banki átutalással. A közleményben tüntesse fel a rendelésszámot. A terméket a jóváírás után adjuk át vagy küldjük el.',
            'instructions' => 'Kérjük, a rendelés végösszegét az alábbi bankszámlára utalja, a közleményben a rendelésszámmal.'
        ], (array)$bacs);
        $bacs['enabled'] = $has_account ? 'yes' : 'no';
        update_option('woocommerce_bacs_settings', $bacs);
        $this->log[] = $has_account ? 'Fizetési mód: Előre utalás' : 'Előre utalás kikapcsolva (nincs megadva bankszámlaszám – WooCommerce → Beállítások → Fizetés → Előre utalás)';

        update_option('woocommerce_gateway_order', [ 'barion' => 0, 'cod' => 1, 'bacs' => 2, 'cheque' => 3 ]);
    }

    /**
     * Termékkategória-fa (a Figma megamenüje alapján: fül → oszlop → csoport → kategória),
     * szűrhető tulajdonságok (globális attribútumok), márkák, évszak címkék.
     */
    function product_taxonomies(){
        $catalog = json_decode(self::content_file('catalog/categories.json'), true);

        $this->category_tree();
        $this->log[] = 'Termékkategóriák létrehozva (megamenü szerinti fa)';

        $this->catalog_attributes($catalog);

        $other = get_term_by('slug', 'egyeb', 'product_cat');

        if (taxonomy_exists('product_brand')){
            $brands = [
                'Stihl' => [ 'stihl', 'stihl-logo', 'A STIHL gépei jó szervizháttérrel, széles alkatrészellátással és hosszú távra tervezett, kiforrott konstrukciókkal készülnek.' ],
                'Stiga' => [ 'stiga', 'stiga-logo', 'A STIGA ePower rendszere ugyanazt az akkumulátort több géphez használja, így a gyepápolás egyetlen platformon megoldható.' ],
                'Cedrus' => [ 'cedrus', 'cedrus-logo', 'A CEDRUS a széles gépkínálat szinonimája: fűnyírótól és talajmarótól az áramfejlesztőig sokféle feladat is lefedhető egy márkával.' ],
                'Bluebird' => [ 'bluebird', 'bluebird-logo', 'A BLUEBIRD fő erőssége a metszéstechnika: könnyű akkumulátoros ollói, ágvágói szőlőben, gyümölcsösben is pontos munkát eredményeznek.' ],
                'Rato' => [ 'rato', 'rato-logo', 'A RATO saját motorokra épülő kapálógépeket és áramfejlesztőket kínál, ezért erős, tartós energiaforrást igénylő munkákhoz ideális választás.' ],
                'Kasei' => [ 'kasei', 'kasei-logo', 'A KASEI fűkaszákban, permetezőkben és földfúrókban kínál gépeket, bozótirtáshoz és növényvédelemhez is célszerű.' ],
            ];
            foreach($brands as $name => [$slug, $logo, $description]){
                $term_id = $this->ensure_term($name, 'product_brand', $slug, 0, $description);
                if (!$term_id) continue;
                if (!get_term_meta($term_id, 'thumbnail_id', true)){
                    $logo_id = $this->attachment_by_name($logo);
                    if ($logo_id) update_term_meta($term_id, 'thumbnail_id', $logo_id);
                }
                if (get_term($term_id)->description === ''){
                    wp_update_term($term_id, 'product_brand', [ 'description' => $description ]);
                }
            }
            $this->log[] = 'Márkák létrehozva';
        }

        // Évszak címkék a kezdőlap szezonális karusszeléhez.
        foreach(Shop::SEASONS as $slug => $name){
            $this->ensure_term($name, 'product_tag', $slug);
        }
        $this->log[] = 'Évszak címkék: Tavasz, Nyár, Ősz, Tél (a termékeknél címkeként adhatók meg)';

        delete_transient('wc_term_counts');
    }

    /**
     * A categories.json fája (név + szülő alapján: a meglévőt használja, a hiányzót létrehozza,
     * beállítja az `order` term metát). Visszaadja a fa kategóriáinak azonosítóit
     * név-útvonal szerint („Szülő/Gyerek”).
     */
    private function category_tree(){
        $catalog = json_decode(self::content_file('catalog/categories.json'), true);
        $ids = [];
        $create = function($nodes, $parent, $path) use (&$create, &$ids){
            $order = 0;
            foreach($nodes as $node){
                [$name, $children] = is_array($node) ? $node : [$node, []];
                $existing = get_terms([ 'taxonomy' => 'product_cat', 'name' => $name, 'parent' => $parent, 'hide_empty' => false, 'number' => 1 ]);
                if (!empty($existing) && !is_wp_error($existing)){
                    $term_id = $existing[0]->term_id;
                } else {
                    $result = wp_insert_term($name, 'product_cat', [ 'parent' => $parent ]);
                    if (is_wp_error($result)) continue;
                    $term_id = $result['term_id'];
                }
                update_term_meta($term_id, 'order', $order++);
                $ids[ltrim($path.'/'.$name, '/')] = (int)$term_id;
                if (!empty($children)) $create($children, $term_id, $path.'/'.$name);
            }
        };
        $create($catalog['tree'], 0, '');
        delete_option('product_cat_children');
        return $ids;
    }

    /**
     * Az első telepítő változat kategóriafájáról (Kertészeti gépek, Erdészeti gépek, …) a Figma
     * szerinti fára: a fa létrehozása, a régi kategóriák termékeinek átsorolása a megfelelő új
     * kategóriába, a régi kategóriák (és menüpontjaik) törlése, a bemutató termékek besorolása,
     * a Termékek almenü és a megamenü frissítése. Ahol a régi fa nincs meg, csak a fát és a
     * bemutató termékeket ellenőrzi.
     */
    function category_migration(){
        // Fa + szűrhető tulajdonságok + márkák + évszakok (a régi 5. lépésben még nem voltak tulajdonságok).
        $this->product_taxonomies();
        $ids = $this->category_tree();
        $new = array_flip($ids);

        $moved = 0;
        $removed = 0;
        foreach(Catalog::LEGACY_CATEGORIES as $slug => [$name, $target]){
            $term = get_term_by('slug', $slug, 'product_cat');
            // Csak a régi fa kategóriája (azonos név), és nem az új fa része.
            if (!$term || $term->name !== $name || isset($new[(int)$term->term_id]) || empty($ids[$target])) continue;
            $target_id = $ids[$target];

            $products = get_posts([ 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids',
                'tax_query' => [[ 'taxonomy' => 'product_cat', 'terms' => [ (int)$term->term_id ], 'include_children' => false ]] ]);
            foreach($products as $product_id){
                $terms = wp_get_object_terms($product_id, 'product_cat', [ 'fields' => 'ids' ]);
                $terms = array_diff(array_map('intval', $terms), [ (int)$term->term_id ]);
                $terms[] = $target_id;
                wp_set_object_terms($product_id, array_values(array_unique($terms)), 'product_cat');
                $moved++;
            }
            // (A lista előbb a gyerekeket sorolja, így törléskor a régi szülőnek már nincs gyereke.)
            wp_delete_term($term->term_id, 'product_cat');
            $removed++;
        }
        delete_option('product_cat_children');
        if ($removed) $this->log[] = 'Régi kategóriák törölve: '.$removed.', átsorolt termékek: '.$moved;

        // A régi kategóriák miatt kapott „-2” / „-szulo-kategoria” végű slugok helyett a név
        // szerinti slug, ha már szabad.
        foreach($ids as $term_id){
            $term = get_term($term_id, 'product_cat');
            if (!$term || is_wp_error($term)) continue;
            $slug = sanitize_title($term->name);
            if ($slug !== $term->slug && strpos($term->slug, $slug.'-') === 0 && !get_term_by('slug', $slug, 'product_cat')){
                wp_update_term($term_id, 'product_cat', [ 'slug' => $slug ]);
            }
        }

        // Régi kategórialinkek a bejegyzésekben, oldalakon (pl. Tudástár cikkek, Szerviz).
        global $wpdb;
        $posts = $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('post','page','iu_template','iu_managed') AND post_status <> 'trash' AND post_content LIKE '%termekkategoria/%'");
        $links = 0;
        foreach($posts as $post_id){
            $content = get_post_field('post_content', $post_id, 'raw');
            $updated = preg_replace_callback('~(https?://[^"\'\s<>]+?|\{\{home\}\})?/termekkategoria/([a-z0-9/-]+?)/?(?=["\'\s<>#?])~', function($m){
                $url = Catalog::legacy_category_url($m[2]);
                return $url ?: $m[0];
            }, $content);
            $updated = str_replace([ '"text":"Alkatrészek, tartozékok"', '<span>Alkatrészek, tartozékok</span>', '>Láncok, vezetőlemezek<', '>Láncfűrészek<' ], [ '"text":"Alkatrészek és karbantartás"', '<span>Alkatrészek és karbantartás</span>', '>Láncok és vezetőlemezek<', '>Láncfűrészek és ágnyesők<' ], $updated);
            if ($updated !== $content){
                wp_update_post([ 'ID' => $post_id, 'post_content' => wp_slash($updated) ]);
                $links++;
            }
        }
        if ($links) $this->log[] = 'Régi kategórialinkek frissítve: '.$links.' tartalomban';

        // Bemutató termékek tulajdonságok nélkül (a tulajdonságok a régi telepítésből hiányoztak):
        // a bemutató termékek újratöltése a demo-products.json alapján.
        $products = json_decode(self::content_file('catalog/demo-products.json'), true) ?: [];
        foreach($products as $item){
            $id = wc_get_product_id_by_sku($item['sku']);
            $product = $id ? wc_get_product($id) : null;
            if ($product && !empty($item['attributes']) && empty($product->get_attributes())){
                $this->demo_products();
                break;
            }
        }

        // Bemutató termékek a saját kategóriájukba (az „Egyéb”-be kerültek, ha a fa hiányzott).
        $by_name = [];
        foreach($ids as $path => $term_id){
            $by_name[basename($path)] = $term_id;
        }
        $other = get_term_by('slug', 'egyeb', 'product_cat');
        $fixed = 0;
        foreach($products as $item){
            $id = wc_get_product_id_by_sku($item['sku']);
            if (!$id || empty($by_name[$item['category']])) continue;
            $current = array_map('intval', wp_get_object_terms($id, 'product_cat', [ 'fields' => 'ids' ]));
            $in_tree = array_intersect($current, $ids);
            if (!empty($in_tree) && !($other && in_array((int)$other->term_id, $current, true))) continue;
            wp_set_object_terms($id, [ $by_name[$item['category']] ], 'product_cat');
            $fixed++;
        }
        if ($fixed) $this->log[] = 'Bemutató termékek besorolva: '.$fixed;

        // Kategóriák termékszámai (a WooCommerce saját számlálója).
        if (function_exists('_wc_term_recount')){
            $terms = get_terms([ 'taxonomy' => 'product_cat', 'hide_empty' => false ]);
            if (!is_wp_error($terms)) _wc_term_recount($terms, get_taxonomy('product_cat'), true, false);
        }
        delete_transient('wc_term_counts');

        $this->products_submenu();
        $this->megamenu_labels();
        $this->log[] = 'Kategóriafa a Figma szerint';
    }

    /** Hiányzó oldalak és a jogi oldalak. */
    function pages(){
        $pages = [
            [ 'rolunk', 'Rólunk', 'pages/rolunk.html' ],
            [ 'szolgaltatasok', 'Szolgáltatások', 'pages/szolgaltatasok.html' ],
            [ 'ajanlatkeres', 'Ajánlatkérés', 'pages/ajanlatkeres.html' ],
            [ 'szerviz', 'Szerviz', 'pages/szerviz.html' ],
            [ 'kapcsolat', 'Kapcsolat', 'pages/kapcsolat.html' ],
            [ 'kedvencek', 'Kedvencek', 'pages/kedvencek.html' ],
            [ 'osszehasonlitas', 'Összehasonlítás', 'pages/osszehasonlitas.html' ],
            [ 'szallitas-es-fizetes', 'Szállítás és fizetés', 'pages/szallitas-es-fizetes.html' ],
            [ 'aszf', 'Általános Szerződési Feltételek', 'pages/aszf.html' ],
            [ 'gyartok', 'Gyártók', 'pages/gyartok.html' ],
        ];
        foreach($pages as [$slug, $title, $file]){
            $this->upsert_page($slug, $title, $file);
        }

        // A WordPress/WooCommerce angol mintaszövegei helyére magyar jogi szövegek.
        $this->upsert_page('adatkezelesi-tajekoztato', 'Adatkezelési tájékoztató', 'pages/adatkezelesi-tajekoztato.html', [ 'overwrite' => true ]);
        $returns = get_posts([ 'post_type' => 'page', 'name' => 'elallas_visszakuldes', 'post_status' => 'any', 'numberposts' => 1 ]);
        if (!empty($returns)){
            wp_update_post([
                'ID' => $returns[0]->ID,
                'post_name' => 'elallas-es-visszakuldes',
                'post_title' => 'Elállás és visszaküldés',
                'post_status' => 'publish',
                'post_content' => wp_slash(self::content_file('pages/elallas-es-visszakuldes.html'))
            ]);
            $this->log[] = 'Oldal frissítve: Elállás és visszaküldés';
        } else {
            $this->upsert_page('elallas-es-visszakuldes', 'Elállás és visszaküldés', 'pages/elallas-es-visszakuldes.html');
        }

        $terms = get_page_by_path('aszf');
        if ($terms) $this->set_option('woocommerce_terms_page_id', $terms->ID);
        $privacy = get_page_by_path('adatkezelesi-tajekoztato');
        if ($privacy) $this->set_option('wp_page_for_privacy_policy', $privacy->ID);

        $this->set_option('woocommerce_checkout_terms_and_conditions_checkbox_text', 'Elolvastam és elfogadom az [terms] és az [privacy_policy]');
        $this->set_option('woocommerce_checkout_privacy_policy_text', 'Személyes adatait a rendelés teljesítéséhez és a vásárlási élmény biztosításához használjuk, az [privacy_policy] szerint.');
        $this->set_option('woocommerce_registration_privacy_policy_text', 'Személyes adatait a fiókja kezeléséhez használjuk, az [privacy_policy] szerint.');

        // A Tudástár (bejegyzések oldala) bevezető szöveget kap, ha üres.
        $blog = (int)get_option('page_for_posts');
        if ($blog && trim(get_post_field('post_content', $blog)) === ''){
            wp_update_post([ 'ID' => $blog, 'post_excerpt' => 'Kertészeti, erdészeti és építőipari gépekről: választási tanácsok, karbantartás, szezonális teendők.' ]);
        }
    }

    /**
     * Meglévő, DB-ben tárolt tartalmak (fejléc, lábléc, kezdőlap, terméklista
     * kártya, oldalsablon) cseréje a setup/managed/ mappában lévő változatra.
     *
     * Csak akkor ír felül, ha a jelenlegi tartalom megegyezik azzal, amiből a
     * módosítás készült (a 2026-09-25-i mentés), így a közben kézzel szerkesztett
     * tartalom nem vész el – ilyenkor csak figyelmeztet.
     */
    function managed_content(){
        $home = untrailingslashit(home_url());
        $manifest = json_decode(self::content_file('managed/manifest.json'), true);
        if (empty($manifest)) return;

        foreach($manifest as $entry){
            $post = get_post($entry['id']);
            if (!$post || $post->post_type !== $entry['post_type']){
                $this->log[] = 'Kihagyva (nem található): '.$entry['file'];
                continue;
            }

            $new = self::content_file('managed/'.$entry['file']);
            $current = str_replace($home, '{{home}}', $post->post_content);
            $current_hash = md5($current);

            if (trim($post->post_content) === trim($new)) continue;
            if ($current_hash !== $entry['original_md5']){
                $this->log[] = 'FIGYELEM: "'.$post->post_title.'" a mentés óta módosult, nem írtam felül. Az új változat: themes/vasskisgep/setup/managed/'.$entry['file'];
                continue;
            }

            wp_update_post([ 'ID' => $post->ID, 'post_content' => wp_slash($new) ]);
            $this->log[] = 'Tartalom frissítve: '.$post->post_title;
        }
    }

    /**
     * A 7. lépés az md5 eltérés miatt kihagyja a mentés óta módosult tartalmat. Ha egy ilyen
     * tartalomban még az eredeti helyőrző szövegek (lorem ipsum, kitalált vélemények) vannak,
     * a kész változatra cseréljük; az előző változat a revíziók között visszaállítható.
     */
    function managed_placeholders(){
        $manifest = json_decode(self::content_file('managed/manifest.json'), true);
        foreach((array)$manifest as $entry){
            $post = get_post($entry['id']);
            if (!$post || $post->post_type !== $entry['post_type']) continue;
            if (!preg_match('/lorem ipsum|temposssrj/i', $post->post_content)) continue;
            $new = self::content_file('managed/'.$entry['file']);
            if (preg_match('/lorem ipsum/i', $new)) continue;
            if ($post->post_type === 'page') wp_save_post_revision($post->ID);
            wp_update_post([ 'ID' => $post->ID, 'post_content' => wp_slash($new) ]);
            $this->log[] = 'Helyőrző szövegek lecserélve: '.$post->post_title.' (az előző változat a revíziók között)';
        }
    }

    /**
     * A 6. lépés a meglévő oldalt nem írja felül, ezért a korábbi telepítéssel létrehozott oldalak
     * a régi változatukon maradnak. Ha egy oldal tartalma valamelyik korábbi telepítői
     * változattal egyezik (nem szerkesztették), a jelenlegire frissül.
     */
    function pages_refresh(){
        foreach(self::PAGE_HISTORY as $file => $hashes){
            $page = get_page_by_path(basename($file, '.html'), OBJECT, 'page');
            if (!$page) continue;
            $hash = md5(preg_replace('/\s+/', '', self::collapse($page->post_content)));
            if (!in_array($hash, $hashes, true)) continue;
            wp_save_post_revision($page->ID);
            wp_update_post([ 'ID' => $page->ID, 'post_content' => wp_slash(self::content_file('pages/'.$file)) ]);
            $this->log[] = 'Oldal frissítve a jelenlegi változatra: '.$page->post_title;
        }
        // Rólunk: saját fejléc és hero fotó a Figma szerint.
        $this->about_design();
    }

    const DEMO_NOTICE = "Személyes átvétel esetén az ár tartalmazza a gép összeszerelését és beüzemelését.\nMotorolaj nélkül szállítva.";

    /** Motoros bemutató gépeknél (van lökettérfogat) a termékoldali tájékoztató doboz. */
    private function demo_notice($product, $notice = self::DEMO_NOTICE){
        $engine = wc_get_product_terms($product->get_id(), 'pa_loketterfogat', [ 'fields' => 'ids' ]);
        if (empty($engine) || $product->get_meta('_vk_notice') !== '') return false;
        $product->update_meta_data('_vk_notice', $notice);
        $product->save();
        return true;
    }

    /** A 13. lépés tulajdonságok nélküli bemutató termékeken futott (régebbi telepítés): pótlás. */
    function demo_notices(){
        $count = 0;
        foreach(get_posts([ 'post_type' => 'product', 'numberposts' => -1, 'post_status' => 'any', 'meta_key' => '_sku', 'meta_value' => 'DEMO-', 'meta_compare' => 'LIKE' ]) as $post){
            $product = wc_get_product($post->ID);
            if ($product && $this->demo_notice($product)) $count++;
        }
        if ($count) $this->log[] = 'Termékoldali tájékoztató a bemutató gépeken: '.$count.' db';
    }

    /**
     * A kategóriafa bővítése a régi webshop kínálatához (Tartozékok főkategória, hiányzó géptípusok,
     * munkaruházat, ajándéktárgyak); a Termékek almenü és a megamenü frissítése.
     */
    /**
     * 25. Átköltöztetés: a már beolvasott (még nem importált) régi termékek újrabesorolása a
     * termékszintű Claude-besorolással; a méretválasztós termékek már nem kerülnek emiatt
     * ellenőrzésre. A kézzel beállított kategóriákhoz nem nyúl.
     */
    function migration_rescore(){
        if (!class_exists(__NAMESPACE__.'\\Migration')) return;
        $reset = 0;
        foreach(Migration::ids([ 'check', 'review', 'ready' ]) as $id){
            if ((Migration::suggestion($id)['source'] ?? '') === 'kézi') continue;
            update_post_meta($id, '_vk_mig_status', 'new');
            $reset++;
        }
        if (!$reset) return;
        do { $result = MigrationClassifier::apply_map(); } while (!$result['done']);
        $counts = Migration::counts();
        $this->log[] = sprintf('Régi termékek újrabesorolva: %d; jóváhagyva %d, ellenőrizendő %d.', $reset, $counts['ready'], $counts['review'] + $counts['check']);
    }

    /** A categories.json tulajdonságai globális WooCommerce attribútumként (a hiányzók létrehozva, a kérésben regisztrálva). */
    private function catalog_attributes($catalog = null){
        if ($catalog === null) $catalog = json_decode(self::content_file('catalog/categories.json'), true);
        foreach($catalog['attributes'] as $attribute){
            if (!wc_attribute_taxonomy_id_by_name($attribute['slug'])){
                wc_create_attribute([
                    'name' => $attribute['label'],
                    'slug' => $attribute['slug'],
                    'type' => 'select',
                    'order_by' => 'name_num',
                    'has_archives' => false
                ]);
                $this->log[] = 'Tulajdonság: '.$attribute['label'].' ('.$attribute['unit'].')';
            }
            $taxonomy = wc_attribute_taxonomy_name($attribute['slug']);
            if (!taxonomy_exists($taxonomy)) register_taxonomy($taxonomy, 'product', [ 'hierarchical' => false, 'public' => false ]);
        }
        delete_transient('wc_attribute_taxonomies');
    }

    /**
     * 31. Új termékoldali csempék (ügyfélkérés, 2026-10): max. teljesítmény, hasítóerő, max. ágátmérő,
     * vízáteresztő képesség, max. munkanyomás. Létrehozza a tulajdonságokat, és a régi webshopból átvett
     * termékeknél a régi mezőkből / leírásból kitölti őket (MigrationImporter::spec_fields). Csak hiányzó
     * értéket ad hozzá; a régi azonos nevű helyi tulajdonság (pl. „Munkanyomás: 8 bar”) helyére kerül.
     */
    function spec_tiles(){
        $this->catalog_attributes();
        if (!class_exists(__NAMESPACE__.'\\Migration') || !class_exists(__NAMESPACE__.'\\MigrationImporter')) return;
        $map = MigrationClassifier::map();
        $new = [ 'max-teljesitmeny', 'hasitoero', 'max-agatmero', 'vizatereszto-kepesseg', 'max-munkanyomas' ];
        $labels = array_keys(array_filter((array)$map['fields'], function($slug) use ($new){ return in_array($slug, $new, true); }));
        $counts = [];
        foreach(Migration::ids('imported') as $record){
            $product = wc_get_product((int)get_post_meta($record, '_vk_mig_product', true));
            if (!$product) continue;
            $fields = array_intersect_key(MigrationImporter::spec_fields(Migration::data($record)), array_flip($labels));
            if (empty($fields)) continue;
            $attributes = $product->get_attributes();
            $changed = false;
            foreach($fields as $label => $value){
                $taxonomy = wc_attribute_taxonomy_name($map['fields'][$label]);
                if (isset($attributes[$taxonomy])) continue;
                [$created, $terms] = MigrationImporter::attributes([ $label => $value ]);
                if (empty($created) || empty($terms[$taxonomy])) continue;
                foreach($attributes as $key => $attribute){
                    if (!$attribute->is_taxonomy() && mb_strtolower($attribute->get_name()) === mb_strtolower($label)) unset($attributes[$key]);
                }
                $created[0]->set_position(count($attributes));
                $attributes[$taxonomy] = $created[0];
                wp_set_object_terms($product->get_id(), [ $terms[$taxonomy] ], $taxonomy);
                $counts[$label] = ($counts[$label] ?? 0) + 1;
                $changed = true;
            }
            if ($changed){
                $product->set_attributes($attributes);
                $product->save();
            }
        }
        wc_delete_product_transients();
        delete_transient('wc_term_counts');
        foreach($counts as $label => $count) $this->log[] = 'Új csempe adat a régi webshopból – '.$label.': '.$count.' termék';
        if (empty($counts)) $this->log[] = 'Új csempék: tulajdonságok létrehozva (régi webshopból átvett érték nem volt).';
    }

    /** Termékinformáció, árak és rendelésfelvétel telefonszáma (ügyfélkérés, 2026-10). */
    const PHONE_2 = '+36 30 304 1524';
    /** A 30. lépés tévesen megadott (egy számjeggyel hosszabb) változata; a 32. lépés eltávolítja. */
    const PHONE_2_WRONG = '+36 30 304 15241';
    const PHONE_2_TITLE = 'Termékinformáció, árak és rendelésfelvétel:';

    /** 30. Második telefonszám – a 32. lépés váltotta fel (az ügyfél javított száma és saját címe). */
    function second_phone(){
        $this->log[] = 'Második telefonszám: a 32. lépés állítja be.';
    }

    /**
     * 32. Elérhetőségek az ügyfél kérése szerint: „Központi ügyfélszolgálat” alatt +36 30 289 5977, külön
     * „Termékinformáció, árak és rendelésfelvétel:” cím alatt +36 30 304 1524 és +36 30 289 5977 – a lábléc
     * elérhetőségeinél és az Ajánlatkérés oldalon. A 30. lépés téves számát eltávolítja.
     */
    function phone_sections(){
        $first = '+36 30 289 5977';
        $tel = 'tel:'.preg_replace('/[^0-9+]/', '', self::PHONE_2);
        $icon_block = '#<!-- wp:iu/icon-text (?:(?!<!-- /wp:iu/icon-text -->).)*?%s.*?<!-- /wp:iu/icon-text -->#s';

        // Lábléc.
        foreach(get_posts([ 'post_type' => 'iu_template', 'post_status' => 'any', 'numberposts' => -1 ]) as $template){
            $content = $template->post_content;
            $start = strpos($content, 'Központi ügyfélszolgálat');
            if ($start === false) continue;
            $before = $content;
            if (preg_match(sprintf($icon_block, preg_quote(self::PHONE_2_WRONG, '#')), $content, $wrong)){
                $content = str_replace([ "\n\n".$wrong[0], $wrong[0] ], '', $content);
            }
            if (strpos($content, self::PHONE_2_TITLE) === false && preg_match(sprintf($icon_block, preg_quote($first, '#')), $content, $m, 0, $start)){
                $second = str_replace([ 'tel:'.$first, 'tel:+36302895977', $first ], [ $tel, $tel, self::PHONE_2 ], $m[0]);
                $title = "<!-- wp:paragraph {\"className\":\"\"} -->\n<p class=\"iu-text\"><strong>".self::PHONE_2_TITLE."</strong></p>\n<!-- /wp:paragraph -->";
                $content = str_replace($m[0], $m[0]."\n\n".$title."\n\n".$second."\n\n".$m[0], $content);
            }
            if ($content !== $before){
                wp_update_post([ 'ID' => $template->ID, 'post_content' => wp_slash($content) ]);
                $this->log[] = 'Lábléc: „'.self::PHONE_2_TITLE.'” '.self::PHONE_2.', '.$first.'.';
            }
        }

        // Ajánlatkérés oldal.
        $page = get_page_by_path('ajanlatkeres');
        if (!$page) return;
        $content = str_replace('<br><a href="tel:+363030415241">'.self::PHONE_2_WRONG.'</a>', '', $page->post_content);
        if (strpos($content, self::PHONE_2_TITLE) === false){
            $central = '#<!-- wp:paragraph[^>]*-->\s*<p class="iu-text"><strong>Központi ügyfélszolgálat</strong>.*?</p>\s*<!-- /wp:paragraph -->#s';
            $block = "<!-- wp:paragraph {\"className\":\"\"} -->\n<p class=\"iu-text\"><strong>".self::PHONE_2_TITLE.'</strong><br><a href="'.$tel.'">'.self::PHONE_2.'</a><br><a href="tel:+36302895977">'.$first."</a></p>\n<!-- /wp:paragraph -->";
            if (preg_match($central, $content, $m)) $content = str_replace($m[0], $m[0]."\n\n".$block, $content);
            else $this->log[] = 'FIGYELEM: az Ajánlatkérés oldalon nem találtam a „Központi ügyfélszolgálat” bekezdést; a '.self::PHONE_2.' számot kézzel kell felvenni.';
        }
        if ($content !== $page->post_content){
            wp_update_post([ 'ID' => $page->ID, 'post_content' => wp_slash($content) ]);
            $this->log[] = 'Ajánlatkérés oldal: „'.self::PHONE_2_TITLE.'” '.self::PHONE_2.', '.$first.'.';
        }
    }

    /**
     * 33. A régi webshopból átvett leírások kis ikonjai (YouTube gomb 25×18, 34×34-es ikon) az átvételkor nagy képpé
     * váltak; az eredeti méretük visszaállítása a régi leírás alapján (MigrationImporter::description_icon_sizes).
     */
    function description_icons(){
        if (!class_exists(__NAMESPACE__.'\\Migration')) return;
        $count = 0;
        foreach(Migration::ids('imported') as $record){
            $data = Migration::data($record);
            $icons = MigrationImporter::description_icon_sizes((string)($data['description'] ?? ''));
            if (empty($icons)) continue;
            $product_id = (int)get_post_meta($record, '_vk_mig_product', true);
            $post = $product_id ? get_post($product_id) : null;
            if (!$post || strpos($post->post_content, '<img') === false) continue;
            $content = preg_replace_callback('/<img\s[^>]*>/i', function($m) use ($icons){
                if (strpos($m[0], 'vk-desc-icon') !== false || !preg_match('/\ssrc="([^"]+)"/i', $m[0], $src)) return $m[0];
                $icon = $icons[MigrationImporter::image_key($src[1])] ?? null;
                if (!$icon) return $m[0];
                $attachment = preg_match('/wp-image-(\d+)/', $m[0], $id) ? (int)$id[1] : attachment_url_to_postid(preg_replace('/-\d+x\d+(?=\.[a-z]+$)/i', '', $src[1]));
                return $attachment ? MigrationImporter::icon_image($attachment, $icon) : $m[0];
            }, $post->post_content);
            if ($content !== $post->post_content){
                wp_update_post([ 'ID' => $post->ID, 'post_content' => wp_slash($content) ]);
                $count++;
            }
        }
        $this->log[] = 'Leírásbeli ikonok eredeti méretre: '.$count.' termék';
    }

    /** 34. A lábléc Instagram és YouTube ikonja (# link) ki: nem használják (ügyfél, 2026-10). A Facebook marad. */
    function footer_social(){
        foreach(get_posts([ 'post_type' => 'iu_template', 'post_status' => 'any', 'numberposts' => -1 ]) as $template){
            if (strpos($template->post_content, 'iu-icon-group') === false) continue;
            $content = preg_replace('#\n*<!-- wp:iu/icon (?:(?!<!-- /wp:iu/icon -->).)*?href="\#".*?<!-- /wp:iu/icon -->#s', '', $template->post_content, -1, $count);
            if ($count){
                wp_update_post([ 'ID' => $template->ID, 'post_content' => wp_slash($content) ]);
                $this->log[] = 'Lábléc: '.$count.' üres közösségi ikon (Instagram, YouTube) eltávolítva.';
            }
        }
    }

    /**
     * 35. Súly szerinti házhozszállítás a régi webshop díjtáblája szerint (ügyfélkérés, 2026-10): a Magyarország
     * zónába kerül, a régi egységes díjú „Házhozszállítás futárszolgálattal” (flat_rate) kikapcsolva marad (vissza-
     * kapcsolható). A Szállítás és fizetés oldalra a díjtábla blokk kerül.
     */
    function weight_shipping(){
        global $wpdb;
        foreach(\WC_Shipping_Zones::get_zones() as $data){
            $zone = new \WC_Shipping_Zone($data['id']);
            $hu = false;
            foreach($zone->get_zone_locations() as $location) if ($location->type === 'country' && $location->code === 'HU') $hu = true;
            if (!$hu) continue;
            $methods = $zone->get_shipping_methods();
            $exists = false;
            foreach($methods as $method) if ($method->id === Shipping::METHOD) $exists = true;
            if ($exists) continue;
            $instance_id = $zone->add_shipping_method(Shipping::METHOD);
            update_option('woocommerce_'.Shipping::METHOD.'_'.$instance_id.'_settings', [
                'title' => 'Házhozszállítás futárszolgálattal',
                'rates' => Shipping::DEFAULT_RATES,
                'free_total' => '30000',
                'free_weight' => '10',
                'tax_status' => 'taxable',
            ]);
            $table = $wpdb->prefix.'woocommerce_shipping_zone_methods';
            $wpdb->update($table, [ 'method_order' => 0 ], [ 'instance_id' => $instance_id ]);
            foreach($methods as $method){
                if ($method->id === 'flat_rate'){
                    $wpdb->update($table, [ 'is_enabled' => 0 ], [ 'instance_id' => $method->get_instance_id() ]);
                    $this->log[] = 'Szállítás: az egységes díjú házhozszállítás kikapcsolva (WooCommerce → Szállítás, visszakapcsolható).';
                } else {
                    $wpdb->update($table, [ 'method_order' => (int)$method->method_order + 1 ], [ 'instance_id' => $method->get_instance_id() ]);
                }
            }
            $this->log[] = 'Szállítás: súly szerinti házhozszállítás a régi díjtáblával (10 kg-ig 1 900 Ft … 500 kg-ig 17 790 Ft; 30 000 Ft felett 10 kg-ig ingyenes).';
        }
        \WC_Cache_Helper::invalidate_cache_group('shipping_zones');
        delete_transient('wc_shipping_method_count');

        // Szállítás és fizetés oldal: a díjtábla (ha az oldal még a korábbi változat).
        $page = get_page_by_path('szallitas-es-fizetes');
        if ($page && strpos($page->post_content, 'vasskisgep/shipping-rates') === false){
            $old = '#<!-- wp:paragraph[^>]*-->\s*<p class="iu-text">Nagyobb méretű gépeknél[^<]*</p>\s*<!-- /wp:paragraph -->#u';
            $new = "<!-- wp:heading {\"level\":4} -->\n<h4 class=\"wp-block-heading iu-heading\">Házhozszállítás díja a csomag súlya szerint</h4>\n<!-- /wp:heading -->\n\n<!-- wp:vasskisgep/shipping-rates /-->";
            $content = preg_replace($old, str_replace('$', '\\$', $new), $page->post_content, 1, $count);
            if ($count){
                wp_update_post([ 'ID' => $page->ID, 'post_content' => wp_slash($content) ]);
                $this->log[] = 'Szállítás és fizetés oldal: díjtábla.';
            } else {
                $this->log[] = 'FIGYELEM: a Szállítás és fizetés oldalon a díjtábla blokkot (Szállítási díjtábla) kézzel kell elhelyezni.';
            }
        }
    }

    /** 36. A „Légszállítás” (lombfúvók) mértékegysége a régi webshop szerint: m³/h (az átvételkor üres maradt). */
    function air_flow_unit(){
        global $wpdb;
        $ids = $wpdb->get_col($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_product_attributes' AND meta_value LIKE %s", '%'.$wpdb->esc_like('Légszállítás').'%'));
        $count = 0;
        foreach($ids as $id){
            $product = wc_get_product($id);
            if (!$product) continue;
            // Másolatokkal: a helyben módosított attribútumot a WooCommerce nem érzékeli változásnak.
            $attributes = [];
            $changed = false;
            foreach($product->get_attributes() as $key => $attribute){
                $attribute = clone $attribute;
                if (!$attribute->is_taxonomy() && $attribute->get_name() === 'Légszállítás'){
                    $options = array_map(function($v){ return preg_match('/\d$/', trim($v)) ? trim($v).' m³/h' : $v; }, $attribute->get_options());
                    if ($options !== $attribute->get_options()){ $attribute->set_options($options); $changed = true; }
                }
                $attributes[$key] = $attribute;
            }
            if ($changed){ $product->set_attributes($attributes); $product->save(); $count++; }
        }
        $this->log[] = 'Légszállítás mértékegysége (m³/h): '.$count.' termék';
    }

    /**
     * 37. Termékleírások rendbetétele (ügyfélkérés, 2026-10): a régi webshopból jött lezáratlan címkék lezárva
     * (ezek miatt nem lehetett a Dokumentumok, Vélemények fülre kattintani, és tűnt el a szállítás-fizetés doboz),
     * a nagyra nőtt „kattints” kéz ikon ki (a linkek végére a stíluslap tesz ikont), a régi bolt termék- és
     * kategórialinkjei az új oldalakra.
     */
    function description_cleanup(){
        global $wpdb;
        $redirects = class_exists(__NAMESPACE__.'\\Migration') ? Migration::redirects() : [ 'products' => [], 'categories' => [] ];
        $by_slug = [];
        foreach($redirects['products'] as $path => $id) $by_slug[basename($path)] = (int)$id;
        $link = function($m) use ($redirects, $by_slug){
            $path = Migration::normalize_path($m[2]);
            $target = '';
            $id = (int)($redirects['products'][$path] ?? ($by_slug[basename($path)] ?? 0));
            if ($id && get_post_status($id) === 'publish') $target = get_permalink($id);
            for ($try = $path; $target === '' && $try !== '' && $try !== '.' && $try !== 'termekek'; $try = dirname($try)){
                if (empty($redirects['categories'][$try])) continue;
                $term = get_term($redirects['categories'][$try]);
                if ($term && !is_wp_error($term)) $target = get_term_link($term);
                break;
            }
            return $target && !is_wp_error($target) ? $m[1].esc_url($target).'"' : $m[0];
        };
        $count = 0;
        $links = 0;
        foreach($wpdb->get_results("SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status NOT IN ('trash', 'auto-draft') AND post_content <> ''") as $row){
            $content = ProductPage::tidy_description($row->post_content);
            $content = preg_replace_callback('~(href=")(?:https?://(?:www\.)?vasskisgep\.hu)?(/termekek/[^"?#]+)[^"]*"~i', function($m) use ($link, &$links){
                $out = $link($m);
                if ($out !== $m[0]) $links++;
                return $out;
            }, $content);
            if ($content === $row->post_content) continue;
            $wpdb->update($wpdb->posts, [ 'post_content' => $content ], [ 'ID' => $row->ID ]);
            clean_post_cache($row->ID);
            $count++;
        }
        $this->log[] = 'Termékleírások rendbe téve: '.$count.' termék ('.$links.' régi webshop-link az új oldalra).';
    }

    /** 38. Gyártók oldal (az összes márka logóval), a főmenüben a Tudástár helyén (ügyfélkérés, 2026-10). */
    function brands_page(){
        $page_id = $this->upsert_page('gyartok', 'Gyártók', 'pages/gyartok.html');
        $menu = wp_get_nav_menu_object('fomenu');
        if (!$page_id || !$menu) return;
        $blog = (int)get_option('page_for_posts');
        foreach(wp_get_nav_menu_items($menu->term_id, [ 'post_status' => 'any' ]) as $item){
            if ((int)$item->object_id === (int)$page_id && $item->object === 'page') return;
        }
        foreach(wp_get_nav_menu_items($menu->term_id, [ 'post_status' => 'any' ]) as $item){
            if ($item->menu_item_parent || !($item->object === 'page' && $blog && (int)$item->object_id === $blog) && $item->title !== 'Tudástár') continue;
            $this->update_menu_item_to_page($menu->term_id, $item, $page_id, 'Gyártók');
            $this->log[] = 'Főmenü: „Tudástár” helyett „Gyártók” (a Tudástár a láblécben marad).';
            return;
        }
    }

    /** 39. Kapcsolódó termékek a régi webshopból (a háttérben, MigrationRelated). */
    function related_products(){
        if (!class_exists(__NAMESPACE__.'\\MigrationRelated')) return;
        global $wpdb;
        if (!$wpdb->get_var("SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_vk_old_url' LIMIT 1")) return;
        MigrationRelated::start();
        $this->log[] = 'Kapcsolódó termékek átvétele a régi webshopból elindítva a háttérben (Termékek → Régi webshop átköltöztetés).';
    }

    /** 41. Méretek a régi webshopból: a ruhák méretválasztósak lesznek (a háttérben, MigrationVariants). */
    function size_variants(){
        if (!class_exists(__NAMESPACE__.'\\MigrationVariants')) return;
        global $wpdb;
        if (!$wpdb->get_var("SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_vk_old_url' LIMIT 1")) return;
        MigrationVariants::start();
        $this->log[] = 'Méretek átvétele a régi webshopból elindítva a háttérben (Termékek → Régi webshop átköltöztetés).';
    }

    /**
     * 42. Új Berrin logó (ügyfélkérés, 2026-10): a márka logója (Gyártók oldal, megamenü, termékkép, márkaoldal) és a
     * kezdőlapi márkasáv Berrin diája. A sávban 230 px széles (a fájl nagyobb, hogy éles legyen).
     */
    function berrin_logo(){
        $logo = self::media('berrin-logo-2026.png');
        if (!$logo) return;
        $term = taxonomy_exists('product_brand') ? get_term_by('slug', 'berrin', 'product_brand') : null;
        if ($term) update_term_meta($term->term_id, 'thumbnail_id', $logo);

        $page_id = (int)get_option('page_on_front');
        $post = $page_id ? get_post($page_id) : null;
        if ($post){
            $url = wp_get_attachment_url($logo);
            // A blokk-attribútumokban a kép kódolva áll (src=\u0022…\u0022), a kirajzolt HTML-ben nem: mindkettő.
            $count = 0;
            $content = preg_replace_callback('#src=(\\\\u0022|")[^"\\\\]*?/berrin-logo(?:-\d+x\d+)?\.png\1#', function($m) use ($url, &$count){
                $count++;
                $q = $m[1];
                return 'width='.$q.'230'.$q.' src='.$q.$url.$q;
            }, $post->post_content);
            if ($count){
                wp_update_post([ 'ID' => $post->ID, 'post_content' => wp_slash($content) ]);
            }
            $this->log[] = 'Berrin logó: márka'.($term ? '' : ' (nincs Berrin márka)').', kezdőlapi márkasáv: '.$count.' helyen.';
        }
        if (class_exists(__NAMESPACE__.'\\MegaMenu')) MegaMenu::flush();
    }

    /** 40. Árukereső termékfeed: /arukereso.xml (Feed); a cím a permalinkek frissítése után él. */
    function arukereso_feed(){
        Feed::rewrite();
        flush_rewrite_rules(false);
        $this->log[] = 'Árukereső termékfeed: '.Feed::url().' (élesítéskor az Árukereső Partner Portálon ezt kell megadni).';
    }

    /**
     * 29. Kezdőlap márkasáv (ügyfélkérés, 2026-10): sorrend STIHL, STIGA, Cedrus, Rato, Berrin, Bluebird (a Rato a
     * Bluebird helyére, a Bluebird a jobb szélre), és a Berrin dia az ügyféltől kapott, jobb minőségű képpel.
     */
    function brand_slider_order(){
        $page_id = (int)get_option('page_on_front');
        $post = $page_id ? get_post($page_id) : null;
        if (!$post) return;
        $pattern = '#<!-- wp:vasskisgep/pager-hero-slide (\{.*?\}) /-->#s';
        if (!preg_match_all($pattern, $post->post_content, $m, PREG_OFFSET_CAPTURE) || count($m[0]) < 2) return;
        $order = [ 'stihl-logo', 'stiga-logo', 'cedrus-logo', 'rato-logo', 'berrin-logo', 'bluebird-logo' ];
        $berrin_bg = self::media('berrin-kapalogep-2.jpg');
        $slides = [];
        foreach($m[0] as $i => $match){
            $attrs = json_decode($m[1][$i][0], true);
            $key = '';
            foreach($order as $k){ if (is_array($attrs) && strpos((string)($attrs['closed'] ?? ''), $k) !== false){ $key = $k; break; } }
            $block = $match[0];
            if ($key === 'berrin-logo' && $berrin_bg && is_array($attrs)){
                $attrs['bg'] = (int)$berrin_bg;
                $block = '<!-- wp:vasskisgep/pager-hero-slide '.serialize_block_attributes($attrs).' /-->';
            }
            $rank = $key !== '' ? array_search($key, $order, true) : 100 + $i;
            $slides[] = [ 'rank' => $rank, 'i' => $i, 'block' => $block ];
        }
        usort($slides, function($a, $b){ return $a['rank'] <=> $b['rank'] ?: $a['i'] <=> $b['i']; });
        // A blokkok a helyükön cserélődnek (a köztük lévő tartalom marad), hátulról előre.
        $content = $post->post_content;
        for ($i = count($m[0]) - 1; $i >= 0; $i--){
            $content = substr_replace($content, $slides[$i]['block'], $m[0][$i][1], strlen($m[0][$i][0]));
        }
        if ($content === $post->post_content) return;
        wp_update_post([ 'ID' => $post->ID, 'post_content' => wp_slash($content) ]);
        $this->log[] = 'Kezdőlap márkasáv: sorrend STIHL, STIGA, Cedrus, Rato, Berrin, Bluebird; új Berrin kép.';
    }

    /**
     * 28. Kezdőlap márkasáv: a Kasei helyett a Berrin (főprofil: kapálógép), a Rato fő profilja áramfejlesztő és kapa
     * (ügyfélkérés, 2026-10). A diák képe, logója, szövege és linkje cserélődik; a többi diához nem nyúl.
     */
    function brand_slider(){
        $page_id = (int)get_option('page_on_front');
        $post = $page_id ? get_post($page_id) : null;
        if (!$post || strpos($post->post_content, 'pager-hero-slide') === false) return;
        $home = untrailingslashit(home_url());
        $button = function($slug) use ($home){ return '<a href="'.$home.'/gyarto/'.$slug.'/" class="iu-button iu-button-default" >Termékek megtekintése</a>'; };
        $berrin_logo = wp_get_attachment_url(self::media('berrin-logo.png'));
        $slides = [
            'kasei-logo' => [
                'bg' => self::media('berrin-kapalogep.jpg'),
                'closed' => '<img src="'.$berrin_logo.'" alt="Berrin Logo" />',
                'open' => '<img src="'.$berrin_logo.'" alt="Berrin Logo" />'."\n"
                    .'<p class="iu-text">A BERRIN rotációs kapái erős motorral és nagy gumikerekekkel készülnek, ekével, töltögetővel és utánfutóval bővíthetők: a kerti talajmunka megbízható gépei.</p>'."\n"
                    .$button('berrin'),
            ],
            'rato-logo' => [
                'bg' => self::media('rato-kapa-aramfejleszto.jpg'),
                'open_text' => 'A RATO áramfejlesztői és kapálógépei saját motorokra épülnek: tartós energiaforrás a ház körül és az építkezésen, megbízható erő a kertben.',
            ],
        ];
        $changed = [];
        $content = preg_replace_callback('#<!-- wp:vasskisgep/pager-hero-slide (\{.*?\}) /-->#s', function($m) use ($slides, &$changed){
            $attrs = json_decode($m[1], true);
            if (!is_array($attrs)) return $m[0];
            foreach($slides as $key => $new){
                if (strpos((string)($attrs['closed'] ?? ''), $key) === false) continue;
                if (!empty($new['bg'])) $attrs['bg'] = (int)$new['bg'];
                if (isset($new['closed'])) $attrs['closed'] = $new['closed'];
                if (isset($new['open'])) $attrs['open'] = $new['open'];
                if (isset($new['open_text'])) $attrs['open'] = preg_replace('#<p class="iu-text">.*?</p>#s', '<p class="iu-text">'.$new['open_text'].'</p>', (string)$attrs['open']);
                $changed[] = $key;
                return '<!-- wp:vasskisgep/pager-hero-slide '.serialize_block_attributes($attrs).' /-->';
            }
            return $m[0];
        }, $post->post_content);
        if (!$changed) return;
        wp_update_post([ 'ID' => $post->ID, 'post_content' => wp_slash($content) ]);
        $this->log[] = 'Kezdőlap márkasáv: Kasei → Berrin (kapálógép), Rato: áramfejlesztő + kapa ('.implode(', ', $changed).').';
    }

    /** 27. Főmenü: „Akciók” menüpont a Termékek után (a terméklista akciós szűrővel, „Akciós termékek” címmel). */
    function sale_menu(){
        $menu = wp_get_nav_menu_object('fomenu');
        if (!$menu) return;
        $items = wp_get_nav_menu_items($menu->term_id, [ 'post_status' => 'any' ]);
        $products = null;
        foreach($items as $item){
            if (in_array('vk-menu-sale', (array)$item->classes, true)) return;
            if ($item->object === 'page' && (int)$item->object_id === (int)wc_get_page_id('shop') && !$item->menu_item_parent) $products = $item;
        }
        if (!$products) return;
        // Közvetlenül a Termékek után; a későbbi menüpontok eggyel hátrébb csúsznak.
        $last = (int)$products->menu_order;
        foreach($items as $item){
            if ((int)$item->menu_order > $last) wp_update_post([ 'ID' => $item->ID, 'menu_order' => (int)$item->menu_order + 1 ]);
        }
        wp_update_nav_menu_item($menu->term_id, 0, [
            'menu-item-title' => 'Akciók',
            'menu-item-url' => add_query_arg('onsale', 'yes', get_permalink(wc_get_page_id('shop'))),
            'menu-item-type' => 'custom',
            'menu-item-classes' => 'vk-menu-sale',
            'menu-item-position' => $last + 1,
            'menu-item-status' => 'publish'
        ]);
        $this->log[] = 'Főmenü: „Akciók” menüpont a Termékek után (akciós termékek listája).';
    }

    /** 26. Átköltöztetés: a régi kategóriacímek átirányításának újraszámolása (pontosabb közös kategória). */
    function migration_redirects(){
        if (!class_exists(__NAMESPACE__.'\\MigrationImporter') || !Migration::ids('imported', 1)) return;
        MigrationImporter::category_redirects();
        $this->log[] = 'Régi kategóriacímek átirányítása újraszámolva: '.count(Migration::redirects()['categories']).' kategória.';
    }

    function catalog_extension(){
        $this->category_tree();
        $this->products_submenu();
        $this->megamenu_labels();
        $this->log[] = 'Kategóriafa bővítve (Tartozékok, hiányzó géptípusok) – a régi webshop átköltöztetéséhez';
    }

    /** Árformátum a design szerint: ezres elválasztó pont (249.900 Ft). */
    function price_format(){
        update_option('woocommerce_price_thousand_sep', '.');
        update_option('woocommerce_price_decimal_sep', ',');
        update_option('woocommerce_price_num_decimals', '0');
        wc_delete_product_transients();
        MegaMenu::flush();
        $this->log[] = 'Árformátum: 249.900 Ft (a design szerint)';
    }

    /** Főmenü: valós célok, a Termékek alatt a főkategóriák. */
    function menu(){
        $menu = wp_get_nav_menu_object('fomenu');
        if (!$menu) return;

        $home = untrailingslashit(home_url());
        $targets = [
            'Rólunk' => 'rolunk',
            'Szolgáltatások' => 'szolgaltatasok',
            'Ajánlatkérés' => 'ajanlatkeres',
            'Szervíz' => 'szerviz',
            'Szerviz' => 'szerviz',
            'Kapcsolat' => 'kapcsolat',
        ];

        $items = wp_get_nav_menu_items($menu->term_id, [ 'post_status' => 'any' ]);
        $products_item = 0;
        foreach($items as $item){
            if ($item->object === 'page' && (int)$item->object_id === (int)wc_get_page_id('shop')){
                $products_item = $item->ID;
                continue;
            }
            if ($item->type !== 'custom' || $item->url !== '#') continue;

            if ($item->title === 'Tudástár'){
                $this->update_menu_item_to_page($menu->term_id, $item, (int)get_option('page_for_posts'));
                continue;
            }
            if ($item->title === 'Kategória'){
                wp_delete_post($item->ID, true);
                continue;
            }
            if (isset($targets[$item->title])){
                $page = get_page_by_path($targets[$item->title]);
                if ($page) $this->update_menu_item_to_page($menu->term_id, $item, $page->ID, $item->title === 'Szervíz' ? 'Szerviz' : $item->title);
            }
        }

        if ($products_item) $this->products_submenu();
        $this->log[] = 'Főmenü: linkek beállítva';
    }

    private function update_menu_item_to_page($menu_id, $item, $page_id, $title = null){
        if (!$page_id) return;
        wp_update_nav_menu_item($menu_id, $item->ID, [
            'menu-item-object-id' => $page_id,
            'menu-item-object' => 'page',
            'menu-item-type' => 'post_type',
            'menu-item-title' => $title ?? $item->title,
            'menu-item-parent-id' => $item->menu_item_parent,
            'menu-item-position' => $item->menu_order,
            'menu-item-status' => 'publish'
        ]);
    }

    /**
     * Tudástár: a mentésben lévő "Lorem ipsum dolor" helyőrző bejegyzések helyére
     * valódi cikkek (csak ha a bejegyzés még a helyőrző címet viseli).
     */
    function blog_posts(){
        $data = json_decode(self::content_file('posts/posts.json'), true);
        if (empty($data)) return;

        $topics = [];
        foreach($data['topics'] as $slug => $name){
            $topics[$slug] = $this->ensure_term($name, 'category', $slug);
        }

        foreach($data['posts'] as $item){
            $post = get_post($item['id']);
            if (!$post || $post->post_type !== 'post' || $post->post_title !== 'Lorem ipsum dolor') continue;

            wp_update_post([
                'ID' => $post->ID,
                'post_title' => $item['title'],
                'post_name' => $item['slug'],
                'post_excerpt' => $item['excerpt'],
                'post_content' => wp_slash(self::content_file('posts/'.$item['slug'].'.html')),
                'post_status' => 'publish'
            ]);
            if (!empty($topics[$item['topic']])) wp_set_post_categories($post->ID, [ $topics[$item['topic']] ]);

            $image = $this->attachment_by_name($item['image']);
            if ($image) set_post_thumbnail($post->ID, $image);

            $this->log[] = 'Tudástár cikk: '.$item['title'];
        }

        // A helyőrző "Kategória" téma üresen maradt.
        $placeholder = get_term_by('slug', 'kategoria', 'category');
        if ($placeholder && $placeholder->name === 'Kategória'){
            $placeholder = get_term($placeholder->term_id, 'category');
            if ((int)$placeholder->count === 0) wp_delete_term($placeholder->term_id, 'category');
        }
    }

    /**
     * Bemutató termékek (SKU: DEMO-xxx) a webshop teszteléséhez. A korábbi,
     * egyforma "TESZT001" termékek piszkozatba kerülnek. Élesítés előtt a DEMO
     * termékek törlendők (Termékek → keresés: DEMO-).
     */
    function demo_products(){
        $products = json_decode(self::content_file('catalog/demo-products.json'), true);
        if (empty($products)) return;

        // Az újonnan létrehozott attribútum-taxonómiák ebben a kérésben még nincsenek regisztrálva.
        foreach(wc_get_attribute_taxonomies() as $tax){
            $taxonomy = wc_attribute_taxonomy_name($tax->attribute_name);
            if (!taxonomy_exists($taxonomy)) register_taxonomy($taxonomy, 'product', [ 'hierarchical' => false, 'public' => false ]);
        }

        foreach(get_posts([ 'post_type' => 'product', 'numberposts' => -1, 'post_status' => 'publish' ]) as $post){
            $sku = get_post_meta($post->ID, '_sku', true);
            if (strpos($sku, 'TESZT001') === 0){
                wp_update_post([ 'ID' => $post->ID, 'post_status' => 'draft' ]);
            }
        }

        $ids_by_sku = [];
        foreach($products as $item){
            $id = wc_get_product_id_by_sku($item['sku']);
            $product = $id ? wc_get_product($id) : new \WC_Product_Simple();

            $product->set_name($item['name']);
            $product->set_sku($item['sku']);
            $product->set_status('publish');
            $product->set_regular_price((string)$item['regular_price']);
            $product->set_sale_price($item['sale_price'] ? (string)$item['sale_price'] : '');
            $product->set_short_description($item['short_description']);
            $product->set_description($item['description']);
            $product->set_featured(!empty($item['featured']));
            $product->set_weight((string)$item['weight']);

            [$status, $qty] = array_pad(explode(':', $item['stock']), 2, null);
            if ($status === 'instock'){
                $product->set_manage_stock(true);
                $product->set_stock_quantity((int)$qty);
                $product->set_backorders('no');
            } elseif ($status === 'backorder'){
                $product->set_manage_stock(true);
                $product->set_stock_quantity(0);
                $product->set_backorders('notify');
            } else {
                $product->set_manage_stock(true);
                $product->set_stock_quantity(0);
                $product->set_backorders('no');
            }

            $category = get_terms([ 'taxonomy' => 'product_cat', 'name' => $item['category'], 'hide_empty' => false, 'number' => 1 ]);
            if (!empty($category) && !is_wp_error($category)) $product->set_category_ids([ $category[0]->term_id ]);

            $tags = [];
            foreach($item['seasons'] as $season){
                $tag = get_term_by('slug', $season, 'product_tag');
                if ($tag) $tags[] = $tag->term_id;
            }
            $product->set_tag_ids($tags);

            if (!empty($item['image'])){
                $image = $this->attachment_by_name($item['image']);
                if ($image) $product->set_image_id($image);
            }

            $attributes = [];
            $attribute_terms = [];
            $position = 0;
            foreach($item['attributes'] as $slug => $value){
                $taxonomy = wc_attribute_taxonomy_name($slug);
                $term = get_term_by('name', $value, $taxonomy);
                if (!$term){
                    // Tizedes értéknél a vessző helyett kötőjel a slugban („0,9” → 0-9, nem 09).
                    $result = wp_insert_term($value, $taxonomy, [ 'slug' => sanitize_title(str_replace([',', '.'], '-', $value)) ]);
                    if (is_wp_error($result)) continue;
                    $term = get_term($result['term_id'], $taxonomy);
                }
                $attribute = new \WC_Product_Attribute();
                $attribute->set_id(wc_attribute_taxonomy_id_by_name($slug));
                $attribute->set_name($taxonomy);
                $attribute->set_options([ $term->term_id ]);
                $attribute_terms[$taxonomy] = (int)$term->term_id;
                $attribute->set_position($position++);
                $attribute->set_visible(true);
                $attribute->set_variation(false);
                $attributes[] = $attribute;
            }
            $product->set_attributes($attributes);

            $product->update_meta_data('_vk_promo', $item['promo']);
            $product->update_meta_data('_vk_cofidis', $item['cofidis'] ? 'yes' : 'no');
            $id = $product->save();

            // Az attribútum-kifejezések kapcsolata (a set_attributes csak a termék-metát írja).
            foreach($attribute_terms as $taxonomy => $term_id){
                wp_set_object_terms($id, [ $term_id ], $taxonomy);
            }
            if (!empty($item['brand'])) wp_set_object_terms($id, $item['brand'], 'product_brand');

            $ids_by_sku[$item['sku']] = $id;
        }

        foreach($products as $item){
            if (empty($item['cross_sells'])) continue;
            $product = wc_get_product($ids_by_sku[$item['sku']]);
            $product->set_cross_sell_ids(array_values(array_filter(array_map(function($sku) use ($ids_by_sku){ return $ids_by_sku[$sku] ?? 0; }, $item['cross_sells']))));
            $product->save();
        }

        wc_delete_product_transients();
        delete_transient('wc_term_counts');
        $this->log[] = 'Bemutató termékek: '.count($products).' db (DEMO-001…), a TESZT001 termékek piszkozatba kerültek';
    }

    /** Rendelési e-mailek a webshop színeivel. */
    function email_branding(){
        $this->set_option('woocommerce_email_base_color', '#F36517');
        $this->set_option('woocommerce_email_background_color', '#F3F4F6');
        $this->set_option('woocommerce_email_body_background_color', '#FFFFFF');
        $this->set_option('woocommerce_email_text_color', '#1A1A1A');
        $this->set_option('woocommerce_email_footer_text_color', '#6B7280');
    }

    /** Tudástár cikkek URL-je: /tudastar/cikk-neve/ (dátum nélkül). */
    function permalinks(){
        global $wp_rewrite;
        $wp_rewrite->set_permalink_structure('/tudastar/%postname%/');
        update_option('category_base', 'tudastar/tema');
        update_option('tag_base', 'tudastar/cimke');
        flush_rewrite_rules(false);
        $this->log[] = 'Permalinkek: /tudastar/%postname%/';
    }

    /**
     * Termékoldal: értékelések bekapcsolása minden terméken, a bemutató gépeknél
     * tájékoztató doboz és néhány minta értékelés (a DEMO termékekkel együtt törlendők).
     */
    function product_page(){
        global $wpdb;
        update_option('woocommerce_enable_reviews', 'yes');
        update_option('woocommerce_enable_review_rating', 'yes');
        update_option('woocommerce_review_rating_required', 'yes');
        $opened = $wpdb->query("UPDATE {$wpdb->posts} SET comment_status = 'open' WHERE post_type = 'product' AND comment_status <> 'open'");
        $this->log[] = 'Értékelések bekapcsolva ('.(int)$opened.' termék)';

        $notice = self::DEMO_NOTICE;
        $reviews = [
            [ 5, 'Gyorsan megérkezett, a gép elsőre indult. Az üzletben mindent elmagyaráztak.' ],
            [ 4, 'Jó ár-érték arány, a kezelése egyszerű. A fűgyűjtő lehetne nagyobb.' ],
            [ 5, 'Harmadik szezonja használom gond nélkül, a szerviz is gyors volt.' ]
        ];

        foreach(get_posts([ 'post_type' => 'product', 'numberposts' => -1, 'post_status' => 'any', 'meta_key' => '_sku', 'meta_value' => 'DEMO-', 'meta_compare' => 'LIKE' ]) as $post){
            $product = wc_get_product($post->ID);
            if (!$product) continue;

            $this->demo_notice($product, $notice);

            // Minta értékelések a kiemelt bemutató termékekre.
            if (!$product->is_featured() || get_comments([ 'post_id' => $post->ID, 'type' => 'review', 'count' => true ])) continue;
            foreach($reviews as $index => [$rating, $text]){
                $comment_id = wp_insert_comment([
                    'comment_post_ID' => $post->ID,
                    'comment_author' => 'Teszt vásárló '.($index + 1),
                    'comment_author_email' => 'teszt'.($index + 1).'@example.com',
                    'comment_content' => $text,
                    'comment_type' => 'review',
                    'comment_approved' => 1,
                    'comment_date' => gmdate('Y-m-d H:i:s', time() - ($index + 1) * 20 * DAY_IN_SECONDS)
                ]);
                if ($comment_id) add_comment_meta($comment_id, 'rating', $rating);
            }
            \WC_Comments::clear_transients($post->ID);
            $this->log[] = 'Minta értékelések: '.$product->get_name();
        }
    }

    /**
     * Rólunk oldal a design szerint. Csak akkor íródik felül, ha a tartalom még a
     * korábbi telepítői változat (szerkesztés után nem nyúlunk hozzá).
     */
    function about_page(){
        $previous = [ '00fa5715e0cfd908e77557d47087b1a3' ];
        $page = get_page_by_path('rolunk');
        if (!$page){
            $this->upsert_page('rolunk', 'Rólunk', 'pages/rolunk.html');
            $page = get_page_by_path('rolunk');
        } else {
            if (self::is_setup_content($page->post_content, 'pages/rolunk.html', $previous)){
                wp_update_post([ 'ID' => $page->ID, 'post_content' => wp_slash(self::content_file('pages/rolunk.html')) ]);
                $this->log[] = 'Oldal frissítve: Rólunk (design szerint)';
            } else {
                $this->log[] = 'Rólunk: a tartalom szerkesztve lett, nem íródik felül (setup/pages/rolunk.html)';
            }
        }
        if ($page && !get_post_thumbnail_id($page->ID)){
            $image = $this->attachment_by_name('stihl-termekek');
            if ($image) set_post_thumbnail($page->ID, $image);
        }
    }

    /**
     * Rólunk oldal pontosan a Figma szerint: saját fejléc (hero fotó + nagy cím), a terv
     * fotói és márkalogói (setup/media → médiatár). Csak a korábbi telepítői változatot írja felül.
     */
    function about_design(){
        $previous = [ '00fa5715e0cfd908e77557d47087b1a3', 'f575d706e38ace6d064bea78dfeaa308' ];
        $page = get_page_by_path('rolunk');
        if (!$page){
            $this->upsert_page('rolunk', 'Rólunk', 'pages/rolunk.html');
            $page = get_page_by_path('rolunk');
        } else {
            if (self::is_setup_content($page->post_content, 'pages/rolunk.html', $previous)){
                wp_update_post([ 'ID' => $page->ID, 'post_content' => wp_slash(self::content_file('pages/rolunk.html')) ]);
                $this->log[] = 'Oldal frissítve: Rólunk (Figma szerinti fotókkal, logókkal)';
            } else {
                $this->log[] = 'FIGYELEM: a Rólunk oldalt szerkesztették, nem íródik felül – az új változat: setup/pages/rolunk.html';
                return;
            }
        }
        if (!$page) return;
        update_post_meta($page->ID, Pages::CUSTOM_HEADER, '1');
        $hero = self::media('rolunk-hero.jpg');
        if ($hero) set_post_thumbnail($page->ID, $hero);
    }

    /**
     * WooCommerce oldalak: a Fiókom oldal (belépés, jelszó-visszaállítás, profil) shortcode-ja
     * iu/section → iu/row → iu/column keretbe kerül (mint a kosár és a pénztár); a Termékek
     * oldal régi szűrője (iu-woocommerce/filter + [products]) helyére az új szűrős lista.
     */
    function wc_pages_layout(){
        $wrap = function($shortcode){
            return "<!-- wp:iu/section -->\n<section class=\"iu-section\"><!-- wp:iu/row -->\n<div class=\"iu-row\"><!-- wp:iu/column -->\n<div class=\"iu-column iu-column-1-1\"><!-- wp:shortcode -->\n".$shortcode."\n<!-- /wp:shortcode --></div>\n<!-- /wp:iu/column --></div>\n<!-- /wp:iu/row --></section>\n<!-- /wp:iu/section -->";
        };
        foreach([ 'myaccount' => '[woocommerce_my_account]', 'cart' => '[woocommerce_cart]', 'checkout' => '[woocommerce_checkout]' ] as $key => $shortcode){
            $id = wc_get_page_id($key);
            if ($id <= 0) continue;
            $content = get_post_field('post_content', $id);
            if (strpos($content, 'wp:iu/section') !== false || strpos($content, $shortcode) === false) continue;
            wp_update_post([ 'ID' => $id, 'post_content' => wp_slash($wrap($shortcode)) ]);
            $this->log[] = 'Oldal keretezve (iu/section): '.get_the_title($id);
        }

        $shop = wc_get_page_id('shop');
        if ($shop > 0){
            $content = get_post_field('post_content', $shop);
            if (strpos($content, 'wp:iu-woocommerce/filter') !== false && strpos($content, 'vasskisgep/product-listing') === false){
                wp_update_post([ 'ID' => $shop, 'post_content' => wp_slash(self::content_file('managed/termekek.html')) ]);
                $this->log[] = 'Termékek oldal: a régi szűrő helyett az új szűrős terméklista';
            }
        }
    }

    /** Lábléc szövegei a design szerint („© 2026 Provision…”, „Adatvédelmi tájékoztató”), ha nem szerkesztették. */
    function footer_design(){
        $known = [ '73e37ba18a47b2f1b950cd84a228fbf3', '70e3d9415290791a68f4d11e133703f0' ];
        $footer = get_post(30);
        if (!$footer || $footer->post_type !== 'iu_template'){
            $found = get_posts([ 'post_type' => 'iu_template', 'title' => 'Footer', 'post_status' => 'any', 'numberposts' => 1 ]);
            $footer = $found ? $found[0] : null;
        }
        if (!$footer) return;
        if (!self::is_setup_content($footer->post_content, 'managed/footer.html', $known)){
            $this->log[] = 'FIGYELEM: a láblécet szerkesztették, nem íródik felül – az új változat: setup/managed/footer.html';
            return;
        }
        wp_update_post([ 'ID' => $footer->ID, 'post_content' => wp_slash(self::content_file('managed/footer.html')) ]);
        $this->log[] = 'Lábléc frissítve a design szerint';
    }

    /** Megamenü a design szerint: rövid menünevek és „Összes …” linkek a csoportok alatt. */
    /** A főmenü Termékek pontja alá a főkategóriák (mobil menü; asztalon a megamenü látszik). */
    private function products_submenu(){
        $menu = wp_get_nav_menu_object('fomenu');
        if (!$menu || !function_exists('wc_get_page_id')) return;
        $items = wp_get_nav_menu_items($menu->term_id, [ 'post_status' => 'any' ]) ?: [];
        $products_item = 0;
        foreach($items as $item){
            if ((int)$item->menu_item_parent === 0 && $item->object === 'page' && (int)$item->object_id === (int)wc_get_page_id('shop')) $products_item = $item->ID;
        }
        if (!$products_item) return;

        $position = 0;
        $parents = get_terms([ 'taxonomy' => 'product_cat', 'parent' => 0, 'hide_empty' => false, 'orderby' => 'meta_value_num', 'meta_key' => 'order' ]);
        foreach(is_wp_error($parents) ? [] : $parents as $term){
            if (in_array($term->slug, MegaMenu::HIDDEN_CATEGORIES, true)) continue;
            $position++;
            $exists = false;
            foreach($items as $item){
                if ($item->object === 'product_cat' && (int)$item->object_id === $term->term_id) $exists = true;
            }
            if ($exists) continue;

            wp_update_nav_menu_item($menu->term_id, 0, [
                'menu-item-object-id' => $term->term_id,
                'menu-item-object' => 'product_cat',
                'menu-item-type' => 'taxonomy',
                'menu-item-parent-id' => $products_item,
                'menu-item-position' => $position,
                'menu-item-status' => 'publish'
            ]);
        }
        $this->log[] = 'Főmenü: Termékek almenü a főkategóriákkal';
    }

    function megamenu_labels(){
        $labels = [ 'Fűgyűjtős fűnyíró traktorok' => 'Fűgyűjtős', 'Oldalkidobós fűnyíró traktorok' => 'Oldalkidobós', 'Helyben forduló fűnyíró traktorok' => 'Helyben forduló', 'Frontkaszás fűnyíró traktorok' => 'Frontkaszás' ];
        $all = [ 'Láncfűrészek és ágnyesők' => 'Összes láncfűrész', 'Talajművelő gépek' => 'Összes talajművelő gép', 'Permetezés' => 'Összes permetező' ];
        foreach([ 'vk_menu_label' => $labels, 'vk_menu_all' => $all ] as $meta => $map){
            foreach($map as $name => $value){
                $term = get_term_by('name', $name, 'product_cat');
                if (!$term) continue;
                if (get_term_meta($term->term_id, $meta, true) === '') update_term_meta($term->term_id, $meta, $value);
            }
        }
        MegaMenu::flush();
        $this->log[] = 'Megamenü feliratok beállítva';
    }

    /** 43. Szállítás és fizetés oldal: a fizetési módok és a szállítási díjak az ÁSZF-ből (Aszf, Dávid 17. pontja). */
    function aszf_shipping(){
        $page = get_page_by_path('szallitas-es-fizetes');
        if (!$page || strpos($page->post_content, 'vasskisgep/aszf-shipping') !== false) return;
        $pattern = '#<!-- wp:heading \{"level":4\} -->\s*<h4[^>]*>Házhozszállítás díja.*?(?=<!-- wp:heading [^>]*-->\s*<h3[^>]*>Rendelés menete)#su';
        $new = "<!-- wp:heading {\"level\":3,\"marginTop\":\"2.1rem\",\"iu_style\":\"margin-top:2.1rem\"} -->\n<h3 class=\"wp-block-heading iu-heading\">Fizetési módok és szállítási díjak</h3>\n<!-- /wp:heading -->\n\n"
            ."<!-- wp:vasskisgep/aszf-shipping /-->\n\n"
            ."<!-- wp:paragraph {\"className\":\"\"} -->\n<p class=\"iu-text\">Az árak forintban értendők és tartalmazzák a 27% ÁFA-t. A vásárlásról elektronikus számlát küldünk.</p>\n<!-- /wp:paragraph -->\n\n";
        $content = preg_replace($pattern, str_replace('$', '\\$', $new), $page->post_content, 1, $count);
        if ($count){
            wp_update_post([ 'ID' => $page->ID, 'post_content' => wp_slash($content) ]);
            $this->log[] = 'Szállítás és fizetés oldal: a fizetési módok és a szállítási díjak az ÁSZF-ből.';
        } else {
            $this->log[] = 'FIGYELEM: a Szállítás és fizetés oldalra az „ÁSZF: fizetés és szállítás” blokkot kézzel kell betenni.';
        }
    }


    /** 44. Házhozszállítás díjai az ÁSZF szerint (Dávid, 2026-11-06: „az ÁSZF a mérvadó”, 40 kg felett a megadott díjak). */
    function aszf_rates(){
        $done = 0;
        foreach(\WC_Shipping_Zones::get_zones() as $data){
            $zone = new \WC_Shipping_Zone($data['id']);
            foreach($zone->get_shipping_methods() as $method){
                if ($method->id !== Shipping::METHOD) continue;
                $key = 'woocommerce_'.Shipping::METHOD.'_'.$method->get_instance_id().'_settings';
                $settings = (array)get_option($key, []);
                $settings['rates'] = Shipping::DEFAULT_RATES;
                update_option($key, $settings);
                $done++;
            }
        }
        \WC_Cache_Helper::invalidate_cache_group('shipping_zones');
        $this->log[] = $done ? 'Szállítás: új díjtábla az ÁSZF szerint (10 kg-ig 2 490 Ft … 300 kg-ig 19 990 Ft, felette 24 990 Ft).' : 'FIGYELEM: nem találtam a súly szerinti házhozszállítást – a díjakat kézzel kell beírni (WooCommerce → Szállítás).';
    }


    /** 45. Árukereső feed azonnali újragenerálása (delivery_time / delivery_cost javítás, új díjtábla). */
    function feed_refresh(){
        Feed::flush();
        $this->log[] = 'Árukereső feed: a következő lekéréskor újragenerálódik (kisbetűs delivery_time / delivery_cost, új díjak).';
    }


    /**
     * 46. A régi webshop STIHL-csoportjai (Dávid, 2026-11-09): rendszer szerinti akkus tartozékok (AK / COMPACT, AP / PRO,
     * AS) és akkus fűnyírók (AK, AP) alkategóriaként, a régi kategóriák termékeivel (a termék a mostani kategóriáiban is marad).
     */
    function stihl_battery_groups(){
        global $wpdb;
        if (MigrationData::prefix() === '' || !MigrationData::has('virtuemart_product_categories')){ $this->log[] = 'FIGYELEM: STIHL-csoportok: nincs meg a régi adatbázis.'; return; }
        $lang = MigrationData::lang_table('virtuemart_categories');
        $groups = [
            [ 'Alkatrészek és karbantartás/Akkumulátorok és töltők/Energiaellátás', 'STIHL AK rendszer (COMPACT)', 'Tartozékok COMPACT akkumulátoros gépekhez' ],
            [ 'Alkatrészek és karbantartás/Akkumulátorok és töltők/Energiaellátás', 'STIHL AP rendszer (PRO)', 'Tartozékok PRO akkumulátoros gépekhez' ],
            [ 'Alkatrészek és karbantartás/Akkumulátorok és töltők/Energiaellátás', 'STIHL AS rendszer', 'AS 2 Akkumulátor és töltő' ],
            [ 'Kerti és erdészeti gépek/Fűnyírás és gyepápolás/Fűnyírók/Akkumulátoros fűnyírók', 'STIHL AK rendszerű akkus fűnyírók', 'Akkumulátoros fűnyíró gépek AK Rendszer' ],
            [ 'Kerti és erdészeti gépek/Fűnyírás és gyepápolás/Fűnyírók/Akkumulátoros fűnyírók', 'STIHL AP rendszerű profi akkus fűnyírók', 'Professzionális Akkumulátoros fűnyíró gépek AP Rendszer' ],
        ];
        foreach($groups as [ $parent_path, $name, $old_name ]){
            $parent = Catalog::category_by_path($parent_path);
            if (!$parent){ $this->log[] = 'FIGYELEM: STIHL-csoportok: nincs ilyen kategória: '.$parent_path; continue; }
            $old_ids = array_map('intval', (array)$wpdb->get_col($wpdb->prepare('SELECT virtuemart_category_id FROM '.MigrationData::t($lang).' WHERE category_name = %s', $old_name)));
            if (!$old_ids){ $this->log[] = 'FIGYELEM: STIHL-csoportok: a régi kategória nincs meg: '.$old_name; continue; }
            $old_products = array_map('intval', (array)$wpdb->get_col('SELECT DISTINCT virtuemart_product_id FROM '.MigrationData::t('virtuemart_product_categories').' WHERE virtuemart_category_id IN ('.implode(',', $old_ids).')'));
            if (!$old_products) continue;
            $products = array_map('intval', (array)$wpdb->get_col("SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'product' WHERE pm.meta_key = '_vk_old_id' AND pm.meta_value IN ('".implode("','", $old_products)."')"));
            if (!$products) continue;
            $existing = get_terms([ 'taxonomy' => 'product_cat', 'name' => $name, 'parent' => $parent->term_id, 'hide_empty' => false, 'number' => 1 ]);
            $term_id = !is_wp_error($existing) && $existing ? (int)$existing[0]->term_id : 0;
            if (!$term_id){
                $made = wp_insert_term($name, 'product_cat', [ 'parent' => $parent->term_id ]);
                if (is_wp_error($made)){ $this->log[] = 'FIGYELEM: STIHL-csoportok: '.$made->get_error_message(); continue; }
                $term_id = (int)$made['term_id'];
            }
            foreach($products as $product_id) wp_set_object_terms($product_id, $term_id, 'product_cat', true);
            $this->log[] = 'STIHL-csoport: '.$name.' ('.count($products).' termék).';
        }
        delete_transient('wc_term_counts');
        if (function_exists('_wc_term_recount')) _wc_term_recount(get_terms([ 'taxonomy' => 'product_cat', 'hide_empty' => false ]), get_taxonomy('product_cat'), true, false);
    }


    /** 47. A sorrend-mező (order) pótlása az új kategóriákon: e nélkül a kategóriaoldal csempéi közül kimaradnak. */
    function category_order_meta(){
        $done = 0;
        foreach(get_terms([ 'taxonomy' => 'product_cat', 'hide_empty' => false ]) ?: [] as $term){
            if (metadata_exists('term', $term->term_id, 'order')) continue;
            update_term_meta($term->term_id, 'order', 0);
            $done++;
        }
        $this->log[] = 'Kategóriák: sorrend-mező pótolva ('.$done.' kategória).';
    }


    /**
     * 48. Súly és dobozméret a régi webshop adatbázisából (Dávid, 2026-11-09: „nem jött át a súly és a doboz méretek”):
     * a régi termék product_weight / product_length / _width / _height értéke, a WooCommerce mértékegységére váltva. Csak
     * ott, ahol az új terméken még nincs érték (a kézzel beírtat nem írja felül).
     */
    function old_weights_dims(){
        global $wpdb;
        if (MigrationData::prefix() === '' || !MigrationData::has('virtuemart_products')){ $this->log[] = 'FIGYELEM: súly / méret: nincs meg a régi adatbázis.'; return; }
        $cols = MigrationData::columns('virtuemart_products');
        $want = [ 'product_weight', 'product_weight_uom', 'product_length', 'product_width', 'product_height', 'product_lwh_uom' ];
        $have = array_values(array_intersect($want, $cols));
        if (!in_array('product_weight', $have, true)){ $this->log[] = 'FIGYELEM: súly / méret: a régi táblában nincs súly oszlop.'; return; }
        $map = [];
        foreach($wpdb->get_results("SELECT pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'product' WHERE pm.meta_key = '_vk_old_id'") as $row) $map[(int)$row->meta_value][] = (int)$row->post_id;
        if (!$map) return;
        $wunit = get_option('woocommerce_weight_unit', 'kg');
        $dunit = get_option('woocommerce_dimension_unit', 'cm');
        $wmap = [ 'KG' => 'kg', 'G' => 'g', 'LB' => 'lbs', 'LBS' => 'lbs', 'OZ' => 'oz' ];
        $dmap = [ 'M' => 'm', 'CM' => 'cm', 'MM' => 'mm', 'IN' => 'in', 'YD' => 'yd' ];
        $weights = $dims = 0;
        foreach(array_chunk(array_keys($map), 300) as $chunk){
            $rows = $wpdb->get_results('SELECT virtuemart_product_id id, '.implode(', ', $have).' FROM '.MigrationData::t('virtuemart_products').' WHERE virtuemart_product_id IN ('.implode(',', array_map('intval', $chunk)).')', ARRAY_A);
            foreach((array)$rows as $r){
                $w = (float)($r['product_weight'] ?? 0);
                $wu = $wmap[strtoupper(trim((string)($r['product_weight_uom'] ?? 'KG')))] ?? 'kg';
                $du = $dmap[strtoupper(trim((string)($r['product_lwh_uom'] ?? 'CM')))] ?? 'cm';
                $l = (float)($r['product_length'] ?? 0); $wi = (float)($r['product_width'] ?? 0); $h = (float)($r['product_height'] ?? 0);
                foreach($map[(int)$r['id']] ?? [] as $product_id){
                    // Közvetlen meta-írás (gyors, ~1900 termék egy kérésben); utána a termék gyorsítótára törlődik.
                    $changed = false;
                    if ($w > 0 && (float)get_post_meta($product_id, '_weight', true) <= 0){
                        update_post_meta($product_id, '_weight', wc_format_decimal(wc_get_weight($w, $wunit, $wu), 3));
                        $weights++; $changed = true;
                    }
                    $has_dims = (float)get_post_meta($product_id, '_length', true) > 0 || (float)get_post_meta($product_id, '_width', true) > 0 || (float)get_post_meta($product_id, '_height', true) > 0;
                    if (($l > 0 || $wi > 0 || $h > 0) && !$has_dims){
                        if ($l > 0) update_post_meta($product_id, '_length', wc_format_decimal(wc_get_dimension($l, $dunit, $du), 2));
                        if ($wi > 0) update_post_meta($product_id, '_width', wc_format_decimal(wc_get_dimension($wi, $dunit, $du), 2));
                        if ($h > 0) update_post_meta($product_id, '_height', wc_format_decimal(wc_get_dimension($h, $dunit, $du), 2));
                        $dims++; $changed = true;
                    }
                    if ($changed) wc_delete_product_transients($product_id);
                }
            }
        }
        if (class_exists(__NAMESPACE__.'\\Feed')) Feed::flush();
        $this->log[] = 'Súly és méret a régi webshopból: '.$weights.' termék súlya, '.$dims.' termék mérete pótolva.';
    }


    /**
     * 49. Ágaprítók és komposztaprítók: benzinmotoros / elektromos alkategória (Dávid, 2026-11-09; a régi webshopban így
     * volt). Besorolás: a régi kategória neve („Benzin…” / „Elektromos…”), különben a terméknév.
     */
    function shredder_types(){
        global $wpdb;
        $parents = [
            'Kerti és erdészeti gépek/Fa- és sövényápolás/Faanyag-feldolgozás/Ágaprítók és ágdarálók' => [ 'Benzinmotoros ágaprítók', 'Elektromos ágaprítók' ],
            'Kerti és erdészeti gépek/Fa- és sövényápolás/Faanyag-feldolgozás/Komposztaprítók' => [ 'Benzinmotoros komposztaprítók', 'Elektromos komposztaprítók' ],
        ];
        $old_kind = [];
        if (MigrationData::prefix() !== '' && MigrationData::has('virtuemart_product_categories')){
            $lang = MigrationData::lang_table('virtuemart_categories');
            $rows = $wpdb->get_results('SELECT pc.virtuemart_product_id pid, c.category_name name FROM '.MigrationData::t('virtuemart_product_categories').' pc JOIN '.MigrationData::t($lang).' c ON c.virtuemart_category_id = pc.virtuemart_category_id WHERE c.category_name LIKE \'%aprít%\' OR c.category_name LIKE \'%darál%\'');
            foreach((array)$rows as $r){
                if (preg_match('/benzin/iu', $r->name)) $old_kind[(int)$r->pid] = 0;
                elseif (preg_match('/elektrom/iu', $r->name)) $old_kind[(int)$r->pid] = 1;
            }
        }
        foreach($parents as $path => $names){
            $parent = Catalog::category_by_path($path);
            if (!$parent) continue;
            $ids = [];
            foreach($names as $i => $name){
                $found = get_terms([ 'taxonomy' => 'product_cat', 'name' => $name, 'parent' => $parent->term_id, 'hide_empty' => false, 'number' => 1 ]);
                $ids[$i] = !is_wp_error($found) && $found ? (int)$found[0]->term_id : 0;
                if (!$ids[$i]){ $made = wp_insert_term($name, 'product_cat', [ 'parent' => $parent->term_id ]); $ids[$i] = is_wp_error($made) ? 0 : (int)$made['term_id']; }
                if ($ids[$i] && !metadata_exists('term', $ids[$i], 'order')) update_term_meta($ids[$i], 'order', $i);
            }
            $products = get_posts([ 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'tax_query' => [[ 'taxonomy' => 'product_cat', 'terms' => $parent->term_id, 'include_children' => false ]] ]);
            $counts = [ 0, 0 ];
            foreach($products as $product_id){
                $old = (int)get_post_meta($product_id, '_vk_old_id', true);
                $kind = $old && isset($old_kind[$old]) ? $old_kind[$old] : null;
                if ($kind === null){
                    $title = get_the_title($product_id);
                    if (preg_match('/benzin|motoros|cm³|cm3|\bLC\d|loncin|briggs|honda/iu', $title)) $kind = 0;
                    elseif (preg_match('/elektromos|elektr\.|\b\d{3,4}\s?W\b|230\s?V/iu', $title)) $kind = 1;
                }
                if ($kind === null || !$ids[$kind]) continue;
                wp_set_object_terms($product_id, $ids[$kind], 'product_cat', true);
                $counts[$kind]++;
            }
            $this->log[] = $path.': '.$names[0].' '.$counts[0].', '.$names[1].' '.$counts[1].' termék.';
        }
        if (function_exists('_wc_term_recount')) _wc_term_recount(get_terms([ 'taxonomy' => 'product_cat', 'hide_empty' => false ]), get_taxonomy('product_cat'), true, false);
    }

    /** 50. A régi webshop „Elérhetőség” szövege → Készlet megjegyzés (ahol üres; képfájl-nevet nem). */
    function old_availability(){
        global $wpdb;
        if (MigrationData::prefix() === '' || !in_array('product_availability', MigrationData::columns('virtuemart_products'), true)){ $this->log[] = 'Elérhetőség: a régi táblában nincs ilyen oszlop.'; return; }
        $done = 0;
        foreach($wpdb->get_results("SELECT pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'product' WHERE pm.meta_key = '_vk_old_id'") as $row){
            $text = trim(wp_strip_all_tags(html_entity_decode((string)$wpdb->get_var($wpdb->prepare('SELECT product_availability FROM '.MigrationData::t('virtuemart_products').' WHERE virtuemart_product_id = %d', (int)$row->meta_value)), ENT_QUOTES, 'UTF-8')));
            if ($text === '' || preg_match('/\.(gif|png|jpe?g|svg|webp)$/i', $text)) continue;
            if (trim((string)get_post_meta((int)$row->post_id, StockNote::NOTE, true)) !== '') continue;
            update_post_meta((int)$row->post_id, StockNote::NOTE, mb_substr($text, 0, 200));
            $done++;
        }
        $this->log[] = 'Elérhetőség a régi webshopból: '.$done.' termék készlet megjegyzése.';
    }

    /**
     * 51. Gépek hajtás szerint (Dávid, 2026-11-09: a régi webshopban így volt, pl. STIHL fűkaszák, sövényvágók):
     * akkumulátoros / benzinmotoros / elektromos (sövényvágóknál magassági is) alkategória, és az alkatrészeknél a
     * Láncok és vezetőlemezek → Fűrészláncok / Vezetőlemezek. Besorolás: a régi kategória neve (ha egyértelmű), különben a
     * terméknév (STIHL típusjel is: FSA = akkus, FSE = elektromos, FS = benzines). Ami nem sorolható be, a szülőben marad.
     */
    function power_types(){
        global $wpdb;
        $machines = 'Kerti és erdészeti gépek/';
        $targets = [
            $machines.'Fűnyírás és gyepápolás/További gépek/Fűkaszák és szegélynyírók' => [ 'akku' => 'Akkumulátoros fűkaszák és szegélynyírók', 'benz' => 'Benzinmotoros fűkaszák és szegélynyírók', 'elek' => 'Elektromos fűkaszák és szegélynyírók' ],
            $machines.'Fa- és sövényápolás/Metszés és sövényápolás/Sövénynyírók és sövényvágók' => [ 'akku' => 'Akkumulátoros sövényvágók', 'benz' => 'Benzinmotoros sövényvágók', 'elek' => 'Elektromos sövényvágók', 'magas' => 'Magassági sövényvágók' ],
            $machines.'Tisztítás, víz és energia/Terület- és kerttisztítás/Lombfúvók' => [ 'akku' => 'Akkumulátoros lombfúvók', 'benz' => 'Benzinmotoros lombfúvók', 'elek' => 'Elektromos lombfúvók' ],
            $machines.'Tisztítás, víz és energia/Terület- és kerttisztítás/Lombszívók és aprítók' => [ 'akku' => 'Akkumulátoros lombszívók', 'benz' => 'Benzinmotoros lombszívók', 'elek' => 'Elektromos lombszívók' ],
            $machines.'Fűnyírás és gyepápolás/További gépek/Gyepszellőztetők' => [ 'akku' => 'Akkumulátoros gyepszellőztetők', 'benz' => 'Benzinmotoros gyepszellőztetők', 'elek' => 'Elektromos gyepszellőztetők' ],
            $machines.'Tisztítás, víz és energia/Gépi tisztítás/Magasnyomású mosók' => [ 'akku' => 'Akkumulátoros magasnyomású mosók', 'elek' => 'Elektromos magasnyomású mosók', 'benz' => 'Benzinmotoros magasnyomású mosók' ],
            'Alkatrészek és karbantartás/Alkatrészek/Vágóelemek/Láncok és vezetőlemezek' => [ 'lanc' => 'Fűrészláncok', 'lemez' => 'Vezetőlemezek' ],
        ];
        $order = [ 'akku' => 0, 'benz' => 1, 'elek' => 2, 'magas' => 3, 'lanc' => 0, 'lemez' => 1 ];
        $kind_of = function($text, $magas){
            if ($magas && preg_match('/magassági/iu', $text)) return 'magas';
            if (preg_match('/akku|\b(?:FSA|HSA|HLA|BGA|SHA|RLA|RMA|KMA|MSA|SGA|REA|RCA)\s?-?\d|\b(?:1[028]|2[04]|36|40|48|56|58|60|80|82)\s?V\b/iu', $text)) return 'akku';
            if (preg_match('/elektrom|elektr\.|\b(?:FSE|HSE|BGE|SHE|RLE|RE|RME|MSE|HLE)\s?-?\d|\b\d{3,4}\s?W\b|230\s?V/iu', $text)) return 'elek';
            if (preg_match('/benzin|motoros|cm³|ccm|cm3|\b\d+(?:[.,]\d+)?\s?LE\b|ütem|loncin|briggs|honda|\bB&S\b|kawasaki|\bLC\d|\b(?:FS|HS|HL|BG|BR|SH|RL|KM)\s?-?\d/iu', $text)) return 'benz';
            return null;
        };
        // A régi webshop kategóriái termékenként (a tartozék-kategóriák nélkül).
        $old_names = [];
        if (MigrationData::prefix() !== '' && MigrationData::has('virtuemart_product_categories')){
            $lang = MigrationData::lang_table('virtuemart_categories');
            foreach((array)$wpdb->get_results('SELECT pc.virtuemart_product_id pid, c.category_name name FROM '.MigrationData::t('virtuemart_product_categories').' pc JOIN '.MigrationData::t($lang).' c ON c.virtuemart_category_id = pc.virtuemart_category_id') as $r){
                if (!preg_match('/tartoz/iu', $r->name)) $old_names[(int)$r->pid][] = $r->name;
            }
        }
        foreach($targets as $path => $names){
            $parent = Catalog::category_by_path($path);
            if (!$parent){ $this->log[] = $path.': nincs ilyen kategória.'; continue; }
            $chains = isset($names['lanc']);
            $products = get_posts([ 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'tax_query' => [[ 'taxonomy' => 'product_cat', 'terms' => $parent->term_id, 'include_children' => false ]] ]);
            $plan = [];
            $left = [];
            foreach($products as $product_id){
                $title = html_entity_decode(get_the_title($product_id), ENT_QUOTES, 'UTF-8');
                $kind = null;
                if ($chains){
                    $kind = preg_match('/vezetőlemez|lemez/iu', $title) ? 'lemez' : (preg_match('/lánc/iu', $title) ? 'lanc' : null);
                } else {
                    // A régi kategória akkor dönt, ha egyértelmű (a „Benzines és elektromos fúvógépek” nem az).
                    $old = (int)get_post_meta($product_id, '_vk_old_id', true);
                    if (isset($names['magas']) && preg_grep('/magassági/iu', $old_names[$old] ?? [])) $kind = 'magas';
                    if ($kind === null) foreach($old_names[$old] ?? [] as $name){
                        $hits = array_filter([ isset($names['magas']) && preg_match('/magassági/iu', $name) ? 'magas' : null, preg_match('/akku/iu', $name) ? 'akku' : null, preg_match('/elektrom/iu', $name) ? 'elek' : null, preg_match('/benzin|motoros/iu', $name) ? 'benz' : null ]);
                        if (count($hits) === 1 || (isset($hits[0]) && $hits[0] === 'magas')){ $kind = reset($hits); break; }
                    }
                    if ($kind === null) $kind = $kind_of($title, isset($names['magas']));
                    // Bozótvágó / multifunkciós fűkasza: benzinmotoros (ha a név mást nem mond).
                    if ($kind === null && isset($names['akku']) && strpos($path, 'Fűkaszák') !== false && preg_match('/bozótvágó|multifunkciós|többfunkciós/iu', $title)) $kind = 'benz';
                }
                if ($kind === null || !isset($names[$kind])){ $left[] = $title; continue; }
                $plan[$kind][] = $product_id;
            }
            // Csak akkor bontjuk, ha legalább két fajta van benne.
            if (count($plan) < 2){ $this->log[] = $path.': nem bontva ('.count($plan).' fajta).'; continue; }
            $report = [];
            foreach($plan as $kind => $ids){
                $name = $names[$kind];
                $found = get_terms([ 'taxonomy' => 'product_cat', 'name' => $name, 'parent' => $parent->term_id, 'hide_empty' => false, 'number' => 1 ]);
                $term_id = !is_wp_error($found) && $found ? (int)$found[0]->term_id : 0;
                if (!$term_id){ $made = wp_insert_term($name, 'product_cat', [ 'parent' => $parent->term_id ]); $term_id = is_wp_error($made) ? 0 : (int)$made['term_id']; }
                if (!$term_id) continue;
                if (!metadata_exists('term', $term_id, 'order')) update_term_meta($term_id, 'order', $order[$kind]);
                foreach($ids as $product_id) wp_set_object_terms($product_id, $term_id, 'product_cat', true);
                $report[] = $name.' '.count($ids);
            }
            $this->log[] = basename($path).': '.implode(', ', $report).($left ? '; nincs besorolva: '.implode(' | ', $left) : '').'.';
        }
        if (function_exists('_wc_term_recount')) _wc_term_recount(get_terms([ 'taxonomy' => 'product_cat', 'hide_empty' => false ]), get_taxonomy('product_cat'), true, false);
    }

    /**
     * 52. Magassági sövényvágók (STIHL HL / HLA): az 51. lépés az akkusokhoz tette őket; a régi webshop szerint a
     * „Magassági sövényvágók” közé is tartoznak (az akkus / benzines csoportjukban is maradnak).
     */
    function hedge_long_reach(){
        global $wpdb;
        $parent = Catalog::category_by_path('Kerti és erdészeti gépek/Fa- és sövényápolás/Metszés és sövényápolás/Sövénynyírók és sövényvágók');
        if (!$parent){ $this->log[] = 'Sövényvágók: nincs ilyen kategória.'; return; }
        $old_magas = [];
        if (MigrationData::prefix() !== '' && MigrationData::has('virtuemart_product_categories')){
            $lang = MigrationData::lang_table('virtuemart_categories');
            foreach((array)$wpdb->get_col('SELECT pc.virtuemart_product_id FROM '.MigrationData::t('virtuemart_product_categories').' pc JOIN '.MigrationData::t($lang).' c ON c.virtuemart_category_id = pc.virtuemart_category_id WHERE c.category_name LIKE \'%agassági sövény%\'') as $pid) $old_magas[(int)$pid] = true;
        }
        $found = get_terms([ 'taxonomy' => 'product_cat', 'name' => 'Magassági sövényvágók', 'parent' => $parent->term_id, 'hide_empty' => false, 'number' => 1 ]);
        $term_id = !is_wp_error($found) && $found ? (int)$found[0]->term_id : 0;
        if (!$term_id){ $made = wp_insert_term('Magassági sövényvágók', 'product_cat', [ 'parent' => $parent->term_id ]); $term_id = is_wp_error($made) ? 0 : (int)$made['term_id']; }
        if (!$term_id) return;
        if (!metadata_exists('term', $term_id, 'order')) update_term_meta($term_id, 'order', 3);
        $done = [];
        foreach(get_posts([ 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'tax_query' => [[ 'taxonomy' => 'product_cat', 'terms' => $parent->term_id, 'include_children' => true ]] ]) as $product_id){
            $title = html_entity_decode(get_the_title($product_id), ENT_QUOTES, 'UTF-8');
            $old = (int)get_post_meta($product_id, '_vk_old_id', true);
            if (!isset($old_magas[$old]) && !preg_match('/magassági|\bHLA?\s?\d/iu', $title)) continue;
            if (has_term($term_id, 'product_cat', $product_id)) continue;
            wp_set_object_terms($product_id, $term_id, 'product_cat', true);
            $done[] = $title;
        }
        if (function_exists('_wc_term_recount')) _wc_term_recount(get_terms([ 'taxonomy' => 'product_cat', 'hide_empty' => false ]), get_taxonomy('product_cat'), true, false);
        $this->log[] = 'Magassági sövényvágók: '.count($done).' termék hozzáadva'.($done ? ' ('.implode(' | ', $done).')' : '').'.';
    }

    /** Alkategória (név szerint a szülő alatt), szükség esetén létrehozva, sorrend-mezővel. */
    private function child_term($parent_id, $name, $order){
        $found = get_terms([ 'taxonomy' => 'product_cat', 'name' => $name, 'parent' => $parent_id, 'hide_empty' => false, 'number' => 1 ]);
        $term_id = !is_wp_error($found) && $found ? (int)$found[0]->term_id : 0;
        if (!$term_id){ $made = wp_insert_term($name, 'product_cat', [ 'parent' => $parent_id ]); $term_id = is_wp_error($made) ? 0 : (int)$made['term_id']; }
        if ($term_id && !metadata_exists('term', $term_id, 'order')) update_term_meta($term_id, 'order', $order);
        return $term_id;
    }

    /**
     * 53. Fűrészláncok osztás szerint, mint a régi webshopban (Dávid, 2026-11-09): 1/4 Picco, 3/8 Picco, .325, 3/8, .404,
     * Rapid Hexa, vídiás. Besorolás a terméknévből; a Fűrészláncok kategóriában is maradnak.
     */
    function chain_pitch(){
        $parent = Catalog::category_by_path('Alkatrészek és karbantartás/Alkatrészek/Vágóelemek/Láncok és vezetőlemezek/Fűrészláncok');
        if (!$parent){ $this->log[] = 'Fűrészláncok: nincs ilyen kategória.'; return; }
        $groups = [ 'Vídiás fűrészláncok', 'Rapid Hexa fűrészláncok', '1/4 Picco osztású fűrészláncok', '3/8 Picco osztású fűrészláncok', '.325 osztású fűrészláncok', '3/8 osztású fűrészláncok', '.404 osztású fűrészláncok' ];
        $order = [ '1/4 Picco osztású fűrészláncok' => 0, '3/8 Picco osztású fűrészláncok' => 1, '.325 osztású fűrészláncok' => 2, '3/8 osztású fűrészláncok' => 3, '.404 osztású fűrészláncok' => 4, 'Rapid Hexa fűrészláncok' => 5, 'Vídiás fűrészláncok' => 6 ];
        $counts = [];
        $left = [];
        foreach(get_posts([ 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'tax_query' => [[ 'taxonomy' => 'product_cat', 'terms' => $parent->term_id, 'include_children' => false ]] ]) as $product_id){
            $title = html_entity_decode(get_the_title($product_id), ENT_QUOTES, 'UTF-8');
            if (preg_match('/vídiá|vidia/iu', $title)) $group = $groups[0];
            elseif (preg_match('/rapid\s*hexa/iu', $title)) $group = $groups[1];
            elseif (preg_match('/1\/4/u', $title)) $group = $groups[2];
            elseif (preg_match('/3\/8\W{0,3}\s*(?:Picco|P)\b/iu', $title)) $group = $groups[3];
            elseif (preg_match('/\b325\b/u', $title)) $group = $groups[4];
            elseif (preg_match('/3\/8/u', $title)) $group = $groups[5];
            elseif (preg_match('/\b404\b/u', $title)) $group = $groups[6];
            else { $left[] = $title; continue; }
            $term_id = $this->child_term($parent->term_id, $group, $order[$group]);
            if (!$term_id) continue;
            wp_set_object_terms($product_id, $term_id, 'product_cat', true);
            $counts[$group] = ($counts[$group] ?? 0) + 1;
        }
        if (function_exists('_wc_term_recount')) _wc_term_recount(get_terms([ 'taxonomy' => 'product_cat', 'hide_empty' => false ]), get_taxonomy('product_cat'), true, false);
        $report = [];
        foreach($counts as $group => $n) $report[] = $group.' '.$n;
        $this->log[] = 'Fűrészláncok osztás szerint: '.implode(', ', $report).($left ? '; nincs besorolva: '.implode(' | ', $left) : '').'.';
    }

    /** 54. Kasei: a webshopon csak benzinmotoros gépek vannak (Dávid, 2026-11-09) – a hajtás szerint be nem sorolt Kasei gépek. */
    function kasei_petrol(){
        $machines = 'Kerti és erdészeti gépek/';
        $targets = [
            $machines.'Fűnyírás és gyepápolás/További gépek/Fűkaszák és szegélynyírók' => 'Benzinmotoros fűkaszák és szegélynyírók',
            $machines.'Fa- és sövényápolás/Metszés és sövényápolás/Sövénynyírók és sövényvágók' => 'Benzinmotoros sövényvágók',
            $machines.'Tisztítás, víz és energia/Terület- és kerttisztítás/Lombfúvók' => 'Benzinmotoros lombfúvók',
            $machines.'Tisztítás, víz és energia/Terület- és kerttisztítás/Lombszívók és aprítók' => 'Benzinmotoros lombszívók',
        ];
        $done = [];
        foreach($targets as $path => $name){
            $parent = Catalog::category_by_path($path);
            if (!$parent) continue;
            $children = get_terms([ 'taxonomy' => 'product_cat', 'parent' => $parent->term_id, 'hide_empty' => false, 'fields' => 'ids' ]);
            $term_id = $this->child_term($parent->term_id, $name, 1);
            if (!$term_id) continue;
            foreach(get_posts([ 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'tax_query' => [[ 'taxonomy' => 'product_cat', 'terms' => $parent->term_id, 'include_children' => false ]] ]) as $product_id){
                $title = html_entity_decode(get_the_title($product_id), ENT_QUOTES, 'UTF-8');
                if (!preg_match('/^kasei\b/iu', $title)) continue;
                if (!is_wp_error($children) && $children && has_term($children, 'product_cat', $product_id)) continue;
                wp_set_object_terms($product_id, $term_id, 'product_cat', true);
                $done[] = $title;
            }
        }
        if (function_exists('_wc_term_recount')) _wc_term_recount(get_terms([ 'taxonomy' => 'product_cat', 'hide_empty' => false ]), get_taxonomy('product_cat'), true, false);
        $this->log[] = 'Kasei benzinmotoros csoportba: '.count($done).($done ? ' ('.implode(' | ', $done).')' : '').'.';
    }

    /** 55. Másolással készült termékek: a régi webshop azonosítója csak az eredetin maradjon („Új termék” jelvény). */
    function duplicate_old_ids(){
        global $wpdb;
        $rows = $wpdb->get_results("SELECT pm.meta_value old_id, GROUP_CONCAT(pm.post_id ORDER BY pm.post_id) ids FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'product' WHERE pm.meta_key = '_vk_old_id' AND pm.meta_value <> '' GROUP BY pm.meta_value HAVING COUNT(*) > 1");
        $done = [];
        foreach((array)$rows as $row){
            $ids = array_map('intval', explode(',', $row->ids));
            // Az eredeti a legkorábban létrehozott (a legkisebb azonosító); a többi másolat.
            foreach(array_slice($ids, 1) as $id){
                delete_post_meta($id, '_vk_old_id');
                wc_delete_product_transients($id);
                $done[] = get_the_title($id);
            }
        }
        $this->log[] = 'Másolt termékek régi azonosító nélkül: '.count($done).($done ? ' ('.implode(' | ', array_slice($done, 0, 30)).')' : '').'.';
    }

    /**
     * 56. A gép → tartozék kapcsolatok azonosítóval (a név szerinti alapból), hogy átnevezés után is megmaradjanak;
     * a „Traktorok és Multifunkciós művelőgépek” (átnevezett Multifunkciós művelőgépek) a saját tartozékaival.
     */
    function accessory_links(){
        $find = function($name, $root = null){
            foreach(get_terms([ 'taxonomy' => 'product_cat', 'name' => $name, 'hide_empty' => false ]) ?: [] as $t){
                if ($root === null) return $t;
                $chain = get_ancestors($t->term_id, 'product_cat');
                $top = $chain ? get_term(end($chain), 'product_cat') : $t;
                if ($top && !is_wp_error($top) && $top->name === $root) return $t;
            }
            return null;
        };
        $done = [];
        foreach(Catalog::ACCESSORY_FOR as $machine => $acc_name){
            $m = $find($machine, 'Kerti és erdészeti gépek') ?: $find($machine, 'Építőipari gépek');
            $a = $find($acc_name, 'Tartozékok');
            if (!$m || !$a || metadata_exists('term', $m->term_id, Catalog::ACCESSORIES)) continue;
            update_term_meta($m->term_id, Catalog::ACCESSORIES, [ (int)$a->term_id ]);
            $done[] = $m->name.' → '.$a->name;
        }
        $m = $find('Traktorok és Multifunkciós művelőgépek');
        $a = $find('Traktorok és Multifunkciós művelőgép tartozékok', 'Tartozékok');
        if ($m && $a){
            $ids = array_map('intval', (array)get_term_meta($m->term_id, Catalog::ACCESSORIES, true));
            if (!in_array((int)$a->term_id, $ids, true)){ $ids[] = (int)$a->term_id; update_term_meta($m->term_id, Catalog::ACCESSORIES, array_values(array_filter($ids))); $done[] = $m->name.' → '.$a->name; }
        }
        $this->log[] = 'Gép → tartozék kapcsolatok: '.count($done).($done ? ' ('.implode(' | ', $done).')' : '').'.';
    }

    /**
     * 57. A régi webshop álsúlyai (1001, 1002, 2001, 5001, 49999 kg – a régi szállítási szabályokhoz voltak) nem valódi
     * súlyok: a 48. lépés átvette őket, ettől pl. a STIHL RM fűnyírók szállítása 24 990 Ft lett és az Árukereső 5001 kg-ot
     * látott. Törlöm őket; a súly ilyenkor a „Tömeg” tulajdonságból jön, ha van.
     */
    function fake_weights(){
        global $wpdb;
        $ids = $wpdb->get_col("SELECT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type IN ('product','product_variation') WHERE pm.meta_key = '_weight' AND pm.meta_value <> '' AND ROUND(pm.meta_value + 0, 3) IN (1001, 1002, 2001, 5001, 49999)");
        $titles = [];
        foreach(array_map('intval', (array)$ids) as $id){
            update_post_meta($id, '_weight', '');
            wc_delete_product_transients($id);
            $titles[] = get_the_title($id);
        }
        if ($titles && class_exists(__NAMESPACE__.'\\Feed')) Feed::flush();
        $this->log[] = 'Álsúly törölve: '.count($titles).' termék'.($titles ? ' ('.implode(' | ', array_slice($titles, 0, 15)).( count($titles) > 15 ? ' …' : '').')' : '').'.';
    }

    /**
     * 58. A régi webshop szállítási szabályai a régi álsúlyokból (diag=oldship): 5001 kg = „Ingyenes házhozszállítás STIHL
     * termékekre”, 1001–2000 kg = „Saját teherautóval” (0 Ft), 49999 kg = „Kumi futár (ingyenes)” → „Ingyenes szállítás”
     * jelölés; 2001 kg = „Fűnyíró traktor saját teherautóval” (19 990 Ft) → ahol nincs 100–300 kg közötti súly, 200 kg
     * (a díjtábla ugyanígy 19 990 Ft-ot ad).
     */
    function old_shipping_rules(){
        global $wpdb;
        if (MigrationData::prefix() === '' || !MigrationData::has('virtuemart_products')){ $this->log[] = 'Régi szállítási szabályok: nincs régi adatbázis.'; return; }
        $old = [];
        foreach((array)$wpdb->get_results('SELECT virtuemart_product_id id, ROUND(product_weight) w FROM '.MigrationData::t('virtuemart_products').' WHERE ROUND(product_weight) IN (1001, 1002, 2001, 5001, 49999)') as $r) $old[(int)$r->id] = (int)$r->w;
        if (!$old){ $this->log[] = 'Régi szállítási szabályok: nincs ilyen termék.'; return; }
        $free = $truck = 0;
        $names = [];
        foreach($wpdb->get_results("SELECT pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'product' WHERE pm.meta_key = '_vk_old_id'") as $row){
            $w = $old[(int)$row->meta_value] ?? 0;
            if (!$w) continue;
            $id = (int)$row->post_id;
            if ($w === 2001){
                $product = wc_get_product($id);
                $kg = $product ? Shipping::product_weight($product) : 0;
                if ($kg <= 100 || $kg > 300){ update_post_meta($id, '_weight', '200'); $truck++; $names[] = get_the_title($id).' (200 kg)'; }
            } else {
                if (get_post_meta($id, Shipping::FREE, true) !== 'yes'){ update_post_meta($id, Shipping::FREE, 'yes'); $free++; }
            }
            wc_delete_product_transients($id);
        }
        if (class_exists(__NAMESPACE__.'\\Feed')) Feed::flush();
        $this->log[] = 'Régi szállítási szabályok: ingyenes szállítás bekapcsolva '.$free.' terméknél (STIHL 5001, saját teherautó 1001–2000, Kumi ingyenes 49999); fűnyíró traktor 19 990 Ft-hoz 200 kg: '.$truck.($names ? ' ('.implode(' | ', array_slice($names, 0, 12)).')' : '').'.';
    }

    /** 59. Nagyker árak a régi webshopból („Nagyker” vásárlói csoport ára, nettó → bruttó az áfakulccsal), ahol még üres. */
    function old_wholesale_prices(){
        global $wpdb;
        if (MigrationData::prefix() === '' || !MigrationData::has('virtuemart_product_prices') || !MigrationData::has('virtuemart_shoppergroups')){ $this->log[] = 'Nagyker árak: nincs régi ártábla.'; return; }
        $group = (int)$wpdb->get_var('SELECT virtuemart_shoppergroup_id FROM '.MigrationData::t('virtuemart_shoppergroups')." WHERE shopper_group_name LIKE '%agyker%' LIMIT 1");
        if (!$group){ $this->log[] = 'Nagyker árak: nincs „Nagyker” csoport.'; return; }
        $rates = [];
        if (MigrationData::has('virtuemart_calcs')) foreach((array)$wpdb->get_results('SELECT virtuemart_calc_id id, calc_value v FROM '.MigrationData::t('virtuemart_calcs')) as $c) $rates[(int)$c->id] = (float)$c->v;
        $prices = [];
        foreach((array)$wpdb->get_results($wpdb->prepare('SELECT virtuemart_product_id id, product_price price, product_tax_id tax FROM '.MigrationData::t('virtuemart_product_prices').' WHERE virtuemart_shoppergroup_id = %d AND product_price > 0', $group)) as $r){
            $rate = isset($rates[(int)$r->tax]) ? $rates[(int)$r->tax] : 27.0;
            $prices[(int)$r->id] = round((float)$r->price * (1 + $rate / 100));
        }
        $done = 0;
        foreach($wpdb->get_results("SELECT pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'product' WHERE pm.meta_key = '_vk_old_id'") as $row){
            $price = $prices[(int)$row->meta_value] ?? 0;
            if (!$price || get_post_meta((int)$row->post_id, Catalog::WHOLESALE, true) !== '') continue;
            update_post_meta((int)$row->post_id, Catalog::WHOLESALE, (string)$price);
            $done++;
        }
        $this->log[] = 'Nagyker árak a régi webshopból: '.$done.' termék (a régiben '.count($prices).' nagyker ár volt).';
    }

    /** 60. Cofidis konstrukciók a szerződés szerint (Dávid, 2026-11-14), ha még nincs megadva. */
    function cofidis_constructions(){
        $theme = get_option('iu_theme', []);
        $theme = is_array($theme) ? $theme : [];
        if (!empty($theme['cofidis_constructions'])){ $this->log[] = 'Cofidis konstrukciók: már meg vannak adva.'; return; }
        $theme['cofidis_constructions'] = implode("\n", [
            '717; 4 hó ingyen hitel; 0; 4',
            '265; 6 hó ingyen hitel; 0; 6',
            '600; 10 hó ingyen hitel; 0; 10',
            '223; 20 hó ingyen hitel; 0; 20',
            '176; THM 19,9% (II); 19,9; 12,24,36',
        ]);
        $this->set_option('iu_theme', $theme);
        $this->log[] = 'Cofidis konstrukciók beállítva (4 ingyenhitel + THM 19,9%).';
    }

    /**
     * 61. „Cofidis expressz online áruhitel” tájékoztató oldal a bank által küldött forráskóddal (Katona Zoltán,
     * Cofidis Bank, 2026-11-06), a hirdetmény és az ügynöki tájékoztató PDF-jével (médiatárba feltöltve, belinkelve).
     * Élesítésig nem indexelhető (CofidisBank::noindex_page), menüpont az élesítéskor.
     */
    function cofidis_info_page(){
        $notice = self::media('cofidis-hirdetmeny-thm-19-9-II-176.pdf');
        $agent = self::media('cofidis-ugynoki-tajekoztato-vass-kisgep.pdf');
        $notice_url = $notice ? wp_get_attachment_url($notice) : '';
        $agent_url = $agent ? wp_get_attachment_url($agent) : '';
        // Konstrukciónként a hirdetmény (2026-11-25, Katona Zoltán: 961 – 176, 950 – 717, 959 – 223).
        $notices = [ 'THM 19,9% (II.)' => $notice_url ];
        foreach([ '4 hónap, 0% THM' => 'cofidis-hirdetmeny-4-honap-0-thm-717.pdf', '20 hónap, 0% THM' => 'cofidis-hirdetmeny-20-honap-0-thm-223.pdf' ] as $label => $file){
            $id = is_file(get_stylesheet_directory().'/setup/media/'.$file) ? self::media($file) : 0;
            if ($id) $notices[$label] = wp_get_attachment_url($id);
        }
        $notice_html = '';
        foreach($notices as $label => $url) if ($url) $notice_html .= '<p>A hitelkonstrukcióhoz tartozó hirdetményt itt találja ('.esc_html($label).'): <a target="_blank" href="'.esc_url($url).'" style="color: blue !important;">Hirdetmény</a></p>'."\n";
        $html = '<div style="max-width: 820px !important; margin: auto !important;">
<h1 style="color: rgb(208, 16, 58) !important;"><strong>Cofidis expressz online áruhitel</strong></h1><br>
<p><strong>Gyors és kényelmes online hiteligénylési folyamatunkkal egyszerűen intézheti vásárlását, teljesen digitális módon.</strong></p><br>
<p>Az alábbi linkeken részletes tájékoztatást talál a hiteligénylés menetéről, a kapcsolódó dokumentumokról, valamint a hitelkártyával kapcsolatos tudnivalókról.</p>
<p>Kérjük, a hiteligénylés megkezdése előtt tekintse át az Ön számára releváns információkat.</p><br>
<p>A hiteligényléssel kapcsolatos információkat itt találja: <a target="_blank" href="https://www.cofidisbank.hu/aruhitel/online-aruhitel" style="color: blue !important;">Cofidis expressz online áruhitel</a></p>
'.$notice_html.'<p>Az ügynöki tájékoztatót itt találja: <a target="_blank" href="'.esc_url($agent_url).'" style="color: blue !important;">Ügynöki tájékoztató</a></p>
</div>';
        $content = "<!-- wp:html -->\n".$html."\n<!-- /wp:html -->";
        $page = get_page_by_path(Cofidis::INFO_PAGE);
        $data = [ 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => Cofidis::INFO_PAGE, 'post_title' => 'Cofidis expressz online áruhitel', 'post_content' => wp_slash($content) ];
        if ($page){ $data['ID'] = $page->ID; wp_update_post($data); }
        else wp_insert_post($data);
        // A fizetési mód bekapcsolva, de bank-kapcsolattal élesítésig csak a tesztlinkkel látszik (CofidisBank::visible).
        $gw = get_option('woocommerce_'.Cofidis::ID.'_settings', []);
        if (is_array($gw) && ($gw['enabled'] ?? 'no') !== 'yes' && CofidisBank::configured()){ $gw['enabled'] = 'yes'; update_option('woocommerce_'.Cofidis::ID.'_settings', $gw); $this->log[] = 'Cofidis fizetési mód bekapcsolva (élesítésig csak tesztlinkkel látható).'; }
        $this->log[] = 'Cofidis tájékoztató oldal: '.($page ? 'frissítve' : 'létrehozva').' (hirdetmény: '.($notice ? 'feltöltve' : 'HIÁNYZIK').', ügynöki tájékoztató: '.($agent ? 'feltöltve' : 'HIÁNYZIK').').';
    }

    /**
     * 62. Barion fizetési bővítmény (Pay via Barion for WooCommerce, wordpress.org) telepítése és bekapcsolása, ha
     * még nincs meg (Dávid, 2026-11-15: „a barion mikortól lesz újból elérhető?”). A fizetési mód kikapcsolva
     * marad: a POSKey-t a WooCommerce → Fizetés → Barion alatt kell megadni, utána diag=barion-gateway&enable=1.
     */
    function barion_plugin(){
        $file = 'pay-via-barion-for-woocommerce/index.php';
        require_once(ABSPATH.'wp-admin/includes/plugin.php');
        if (version_compare(PHP_VERSION, '8.2', '<')){ $this->log[] = 'Barion bővítmény: PHP 8.2 kell, a tárhelyen '.PHP_VERSION.' van – nem telepítettem.'; return; }
        if (!file_exists(WP_PLUGIN_DIR.'/'.$file)){
            require_once(ABSPATH.'wp-admin/includes/file.php');
            require_once(ABSPATH.'wp-admin/includes/misc.php');
            require_once(ABSPATH.'wp-admin/includes/class-wp-upgrader.php');
            WP_Filesystem();
            $skin = new \WP_Ajax_Upgrader_Skin();
            $upgrader = new \Plugin_Upgrader($skin);
            $res = $upgrader->install('https://downloads.wordpress.org/plugin/pay-via-barion-for-woocommerce.latest-stable.zip');
            if (is_wp_error($res) || !$res){ $this->log[] = 'Barion bővítmény telepítése sikertelen: '.(is_wp_error($res) ? $res->get_error_message() : implode('; ', (array)$skin->get_error_messages())); return; }
            $this->log[] = 'Barion bővítmény telepítve.';
        }
        if (!is_plugin_active($file)){
            $res = activate_plugin($file);
            $this->log[] = is_wp_error($res) ? 'Barion bővítmény bekapcsolása sikertelen: '.$res->get_error_message() : 'Barion bővítmény bekapcsolva.';
        }
        // A fizetési mód kikapcsolva marad, amíg nincs POSKey.
        foreach([ 'woocommerce_barion_settings' ] as $key){
            $settings = get_option($key);
            if (is_array($settings) && empty($settings['poskey']) && ($settings['enabled'] ?? '') === 'yes'){ $settings['enabled'] = 'no'; update_option($key, $settings); }
        }
    }

    /** 63. Barion: elutasított fizetés után „Sikertelen” állapot (nem „Visszamondva”), hogy egyértelmű legyen (Dávid, 2026-11-16). */
    function barion_statuses(){
        $settings = get_option('woocommerce_barion_settings');
        if (!is_array($settings)){ $this->log[] = 'Barion: még nincs beállítás.'; return; }
        if (empty($settings['rejected_status']) || $settings['rejected_status'] === 'no'){
            $settings['rejected_status'] = 'wc-failed';
            update_option('woocommerce_barion_settings', $settings);
            $this->log[] = 'Barion: elutasított fizetés → Sikertelen állapot.';
        }
    }

    /** 64. Számlázz.hu: Barion fizetésnél a számlán „Barion Payment” a fizetési mód, és a számla teljesítettként (fizetve) készül (Dávid, 2026-11-16). */
    function szamlazz_barion(){
        $opts = get_option('wc_szamlazz_payment_method_options_v2');
        if (!is_array($opts)) $opts = [];
        $opts['barion'] = array_merge([ 'deadline' => '', 'complete' => false, 'proform' => false, 'deposit' => false, 'name' => '', 'auto_disabled' => false ], (array)($opts['barion'] ?? []), [ 'complete' => true, 'name' => 'Barion Payment' ]);
        update_option('wc_szamlazz_payment_method_options_v2', $opts);
        $this->log[] = 'Számlázz.hu: Barion → „Barion Payment”, teljesítettként.';
    }

    /** 65. WooCommerce rendelés-forrás (Order Attribution) bekapcsolva – az Analitika kéri (Dávid, 2026-11-16). */
    function order_attribution(){
        update_option('woocommerce_feature_order_attribution_enabled', 'yes');
        $this->log[] = 'WooCommerce: rendelés-forrás (Order Attribution) bekapcsolva.';
    }

    /**
     * 66. GLS CsomagPont / Csomagautomata szállítási mód a Magyarország zónába, a házhozszállítás után; az ingyenes
     * szállítás értékhatára és súlyhatára a házhozszállításéból (Dávid, 2026-11-16).
     */
    function gls_point_method(){
        global $wpdb;
        foreach(\WC_Shipping_Zones::get_zones() as $data){
            $zone = new \WC_Shipping_Zone($data['id']);
            $hu = false;
            foreach($zone->get_zone_locations() as $location) if ($location->type === 'country' && $location->code === 'HU') $hu = true;
            if (!$hu) continue;
            $free_total = '30000'; $free_weight = '10'; $after = 0;
            foreach($zone->get_shipping_methods() as $method){
                if ($method->id === GlsPoint::METHOD){ $this->log[] = 'GLS CsomagPont: már megvan.'; return; }
                if ($method->id === Shipping::METHOD){
                    $free_total = (string)$method->get_option('free_total', '30000');
                    $free_weight = (string)$method->get_option('free_weight', '10');
                    $after = (int)$method->method_order;
                }
            }
            $instance_id = $zone->add_shipping_method(GlsPoint::METHOD);
            update_option('woocommerce_'.GlsPoint::METHOD.'_'.$instance_id.'_settings', [
                'title' => 'GLS CsomagPont / Csomagautomata',
                'rates' => GlsPoint::DEFAULT_RATES,
                'free_total' => $free_total,
                'free_weight' => $free_weight,
                'tax_status' => 'taxable',
            ]);
            $table = $wpdb->prefix.'woocommerce_shipping_zone_methods';
            foreach($zone->get_shipping_methods() as $method){
                if ((int)$method->get_instance_id() !== (int)$instance_id && (int)$method->method_order > $after) $wpdb->update($table, [ 'method_order' => (int)$method->method_order + 1 ], [ 'instance_id' => $method->get_instance_id() ]);
            }
            $wpdb->update($table, [ 'method_order' => $after + 1 ], [ 'instance_id' => $instance_id ]);
            \WC_Cache_Helper::get_transient_version('shipping', true);
            $this->log[] = 'GLS CsomagPont / Csomagautomata szállítási mód felvéve (10 kg-ig 2 490 Ft, 20 kg-ig 3 490 Ft; ingyenes: '.$free_total.' Ft felett, '.$free_weight.' kg-ig).';
            return;
        }
        $this->log[] = 'GLS CsomagPont: nincs Magyarország zóna.';
    }

    /**
     * 67. Apple Pay domain-igazolás a Barionhoz (Dávid, 2026-11-17): a fájl a webhely gyökerének .well-known mappájába
     * kerül. Az ELIN a /.well-known/ címeket maga szolgálja ki (nem jut el a WordPressig), ezért fizikai fájl kell.
     */
    /** Alkategória a szülő alá (ha még nincs), sorrenddel. */
    private function child_category($parent_id, $name, $order){
        $found = get_terms([ 'taxonomy' => 'product_cat', 'name' => $name, 'parent' => $parent_id, 'hide_empty' => false, 'number' => 1 ]);
        if (!is_wp_error($found) && $found) return (int)$found[0]->term_id;
        $made = wp_insert_term($name, 'product_cat', [ 'parent' => $parent_id ]);
        if (is_wp_error($made)) return 0;
        update_term_meta((int)$made['term_id'], 'order', $order);
        return (int)$made['term_id'];
    }

    /** A régi webshop kategórianeve(i) termékenként (régi azonosító → nevek), LIKE-mintára szűrve. */
    private function old_category_names($like){
        global $wpdb;
        $out = [];
        if (MigrationData::prefix() === '' || !MigrationData::has('virtuemart_product_categories')) return $out;
        $lang = MigrationData::lang_table('virtuemart_categories');
        $rows = $wpdb->get_results($wpdb->prepare('SELECT pc.virtuemart_product_id pid, c.category_name name FROM '.MigrationData::t('virtuemart_product_categories').' pc JOIN '.MigrationData::t($lang).' c ON c.virtuemart_category_id = pc.virtuemart_category_id WHERE c.category_name LIKE %s', $like));
        foreach((array)$rows as $r) $out[(int)$r->pid][] = trim(html_entity_decode((string)$r->name, ENT_QUOTES, 'UTF-8'));
        return $out;
    }

    /**
     * 68. Cedrus-bontás a régi webshop szerint (Dávid, 2026-11-18): a Motorok tengely és gyártó szerint (Függőleges /
     * Vízszintes tengelyű motorok – Loncin, Rato; a Berrin vízszintes motorok külön), a Fűnyíró traktoroknál
     * „Professzionális fűnyíró traktorok” (a régi „Cedrus Professzionális Fűgyűjtős Fűnyíró Traktorok” termékei).
     * A termékek a szülőben is maradnak; ami nem sorolható be, csak a szülőben van.
     */
    function cedrus_categories(){
        $motors = Catalog::category_by_path('Kerti és erdészeti gépek/Tisztítás, víz és energia/Víz és energia/Motorok');
        if ($motors){
            $old = $this->old_category_names('%Tengelyű Motor%');
            $names = [ 'Függőleges tengelyű motorok (Loncin)', 'Függőleges tengelyű motorok (Rato)', 'Vízszintes tengelyű motorok (Loncin)', 'Vízszintes tengelyű motorok (Rato)', 'Vízszintes tengelyű motorok (Berrin)' ];
            $counts = array_fill_keys($names, 0);
            $skipped = [];
            $products = get_posts([ 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'tax_query' => [[ 'taxonomy' => 'product_cat', 'terms' => $motors->term_id, 'include_children' => false ]] ]);
            foreach($products as $product_id){
                $title = get_the_title($product_id);
                $old_id = (int)get_post_meta($product_id, '_vk_old_id', true);
                $hint = $title.' '.implode(' ', $old[$old_id] ?? []);
                $axis = preg_match('/függőleges/iu', $hint) ? 'Függőleges' : (preg_match('/vízszintes/iu', $hint) ? 'Vízszintes' : '');
                $maker = preg_match('/loncin/iu', $hint) ? 'Loncin' : (preg_match('/\brato\b/iu', $hint) ? 'Rato' : (preg_match('/berrin/iu', $hint) ? 'Berrin' : ''));
                $name = $axis && $maker ? $axis.' tengelyű motorok ('.$maker.')' : '';
                if (!isset($counts[$name])){ $skipped[] = $title; continue; }
                $term = $this->child_category($motors->term_id, $name, array_search($name, $names, true));
                if (!$term) continue;
                wp_set_object_terms($product_id, $term, 'product_cat', true);
                $counts[$name]++;
            }
            $parts = [];
            foreach($counts as $name => $n) if ($n) $parts[] = $name.' '.$n;
            $this->log[] = 'Motorok: '.implode(', ', $parts).' termék'.($skipped ? '; nem sorolható be (a Motorokban marad): '.implode('; ', $skipped) : '').'.';
        } else $this->log[] = 'Motorok: a kategória nincs meg.';

        $tractors = Catalog::category_by_path('Kerti és erdészeti gépek/Fűnyírás és gyepápolás/Fűnyíró traktorok');
        if ($tractors){
            $old = $this->old_category_names('%Professzionális%Fűnyíró Traktor%');
            $term = $this->child_category($tractors->term_id, 'Professzionális fűnyíró traktorok', 4);
            $done = [];
            if ($term && $old){
                foreach(get_posts([ 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_query' => [[ 'key' => '_vk_old_id', 'value' => array_map('strval', array_keys($old)), 'compare' => 'IN' ]] ]) as $product_id){
                    wp_set_object_terms($product_id, $term, 'product_cat', true);
                    $done[] = get_the_title($product_id);
                }
            }
            $this->log[] = 'Professzionális fűnyíró traktorok: '.count($done).' termék'.($done ? ' ('.implode('; ', $done).')' : '').'.';
        } else $this->log[] = 'Fűnyíró traktorok: a kategória nincs meg.';

        if (function_exists('_wc_term_recount')) _wc_term_recount(get_terms([ 'taxonomy' => 'product_cat', 'hide_empty' => false ]), get_taxonomy('product_cat'), true, false);
    }

    /**
     * 69. (Dávid, 2026-11-19) „Orange Week akció” kategória kiemelt akcióként a Termékek menüben (üres: a termékeket a
     * csapat teszi bele; amíg üres, nem látszik), és a Cedrus gyártói oldalán egy „Lombfúvók és lombszívók” csempe
     * „Kézi és háti lombfúvók” és „Kerekes lombszívók és aprítók” bontással (csak gyártói oldali kategória: a menüben és
     * a kategóriaoldalakon nem látszik, a többi gyártót nem érinti).
     */
    function promo_and_cedrus_blowers(){
        $found = get_terms([ 'taxonomy' => 'product_cat', 'name' => 'Orange Week akció', 'parent' => 0, 'hide_empty' => false, 'number' => 1 ]);
        $promo = !is_wp_error($found) && $found ? (int)$found[0]->term_id : 0;
        if (!$promo){
            $made = wp_insert_term('Orange Week akció', 'product_cat', [ 'parent' => 0, 'slug' => 'orange-week-akcio' ]);
            $promo = is_wp_error($made) ? 0 : (int)$made['term_id'];
            if ($promo) update_term_meta($promo, 'order', 999);
        }
        if ($promo){
            update_term_meta($promo, Catalog::PROMO, 'yes');
            $this->log[] = 'Orange Week akció kategória kész (kiemelt akció a Termékek menüben; termékek nélkül még nem látszik).';
        }

        $area = Catalog::category_by_path('Kerti és erdészeti gépek/Tisztítás, víz és energia/Terület- és kerttisztítás');
        $blowers = Catalog::category_by_path('Kerti és erdészeti gépek/Tisztítás, víz és energia/Terület- és kerttisztítás/Lombfúvók');
        $vacuums = Catalog::category_by_path('Kerti és erdészeti gépek/Tisztítás, víz és energia/Terület- és kerttisztítás/Lombszívók és aprítók');
        $cedrus = get_term_by('slug', 'cedrus', 'product_brand');
        if (!$area || !$blowers || !$vacuums || !$cedrus){ $this->log[] = 'Cedrus lombfúvók: a kategória vagy a gyártó nincs meg.'; return; }
        $parent = $this->child_category($area->term_id, 'Lombfúvók és lombszívók', 99);
        if (!$parent) return;
        update_term_meta($parent, Catalog::BRAND_ONLY, 'yes');
        $hand = $this->child_category($parent, 'Kézi és háti lombfúvók', 0);
        $wheel = $this->child_category($parent, 'Kerekes lombszívók és aprítók', 1);
        $done = [ 0, 0 ];
        foreach([ [ $blowers, $hand, 0 ], [ $vacuums, $wheel, 1 ] ] as [$source, $target, $k]){
            if (!$target) continue;
            $ids = get_posts([ 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'tax_query' => [
                'relation' => 'AND',
                [ 'taxonomy' => 'product_cat', 'terms' => $source->term_id, 'include_children' => true ],
                [ 'taxonomy' => 'product_brand', 'terms' => $cedrus->term_id ],
            ] ]);
            foreach($ids as $id){ wp_set_object_terms($id, $target, 'product_cat', true); $done[$k]++; }
        }
        if (function_exists('_wc_term_recount')) _wc_term_recount(get_terms([ 'taxonomy' => 'product_cat', 'hide_empty' => false ]), get_taxonomy('product_cat'), true, false);
        MegaMenu::flush();
        Shop::flush_block_cache();
        $this->log[] = 'Cedrus: Lombfúvók és lombszívók (csak gyártói oldal) – Kézi és háti lombfúvók '.$done[0].', Kerekes lombszívók és aprítók '.$done[1].' termék.';
    }

    /**
     * 70. A keresők indexelhetik a webshopot (2026-11-26): élesen a „Keresőmotorok ne indexeljék” beállítás volt bekapcsolva
     * (minden oldalon noindex, nofollow), a Search Console indexelési figyelmeztetést küldött.
     */
    function search_visible(){
        if ((string)get_option('blog_public') === '1'){ $this->log[] = 'Keresők: az oldal már indexelhető.'; return; }
        update_option('blog_public', '1');
        $this->log[] = 'Keresők: a „Keresőmotorok ne indexeljék” beállítás kikapcsolva, az oldal indexelhető (Beállítások → Olvasás).';
    }

    /**
     * 71. Cofidis: a bank által kiállított tanúsítványok (2026-11-24, Katona Zoltán; a demó CSR-re készült mindkettő, ezért
     * az éles környezet is a demó kulcsát kapja) és a konstrukciók (barem kódok, 2026-11-25): 961 – 19,9% THM, 950 – 4 hó,
     * 952 – 6 hó, 954 – 10 hó, 959 – 20 hó 0% THM. A technikai felhasználó titok: nem a repóban, a státusz-végponton állítva.
     */
    function cofidis_certs(){
        $dir = get_stylesheet_directory().'/setup/cofidis/';
        $demo_key = CofidisBank::key_pem('demo');
        foreach([ 'demo' => 'vasskisgep.hu_demo.pem', 'live' => 'vasskisgep.hu_prod.pem' ] as $env => $file){
            $cert = trim((string)@file_get_contents($dir.$file));
            if ($cert === ''){ $this->log[] = 'Cofidis: '.$file.' hiányzik.'; continue; }
            $key = CofidisBank::key_pem($env);
            if ($key === '' && $env === 'live' && $demo_key !== '' && @openssl_x509_check_private_key($cert, $demo_key)){
                update_option('vk_cofidis_key_live', $demo_key, false);
                $key = $demo_key;
            }
            if ($key === '' || !@openssl_x509_check_private_key($cert, $key)){ $this->log[] = 'Cofidis ('.$env.'): a tanúsítvány nem a szerver kulcsához tartozik – nincs beállítva.'; continue; }
            update_option('vk_cofidis_cert_'.$env, $cert, false);
            $this->log[] = 'Cofidis ('.$env.'): tanúsítvány beállítva ('.CofidisBank::cert_info($cert).').';
        }
        $settings = get_option('woocommerce_'.Cofidis::ID.'_settings', []);
        if (!is_array($settings)) $settings = [];
        $settings['barems'] = "961; THM 19,9% (II)\n950; 4 hónap, 0% THM\n952; 6 hónap, 0% THM\n954; 10 hónap, 0% THM\n959; 20 hónap, 0% THM";
        update_option('woocommerce_'.Cofidis::ID.'_settings', $settings);
        $this->log[] = 'Cofidis: konstrukciók: 961, 950, 952, 954, 959.';
        $this->cofidis_info_page();
    }

    /** 72. A „Legnagyobb kedvezmény” rendezéshez minden termék kedvezmény-százaléka (Listing::DISCOUNT; Dávid, 2026-12-01). */
    function discount_meta(){
        $n = 0; $on = 0;
        foreach(get_posts([ 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ]) as $id){
            $p = wc_get_product($id);
            if (!$p) continue;
            $d = Listing::discount_percent($p);
            update_post_meta($id, Listing::DISCOUNT, $d);
            $n++; if ($d > 0) $on++;
        }
        $this->log[] = 'Kedvezmény-százalék: '.$n.' termék ('.$on.' akciós).';
    }

    function apple_pay_domain(){
        $name = 'apple-developer-merchantid-domain-association';
        $source = get_stylesheet_directory().'/setup/well-known/'.$name;
        $dir = rtrim(ABSPATH, '/').'/.well-known';
        $target = $dir.'/'.$name;
        if (!is_dir($dir) && !wp_mkdir_p($dir)){ $this->log[] = 'Apple Pay: a .well-known mappa nem hozható létre.'; return; }
        $content = (string)file_get_contents($source);
        if (is_file($target) && file_get_contents($target) === $content){ $this->log[] = 'Apple Pay: az igazoló fájl már a helyén van.'; return; }
        $this->log[] = file_put_contents($target, $content) === strlen($content)
            ? 'Apple Pay: az igazoló fájl kint van (/.well-known/'.$name.').'
            : 'Apple Pay: az igazoló fájl nem írható ki ('.$target.').';
    }

}
