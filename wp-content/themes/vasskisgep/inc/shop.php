<?php

namespace VasskisgepTheme;

/**
 * WooCommerce kiegészítések, amelyek a keretrendszerben (iu_woocommerce) nincsenek meg.
 */
class Shop {
    /** Évszakok: termékcímkék (product_tag), a kezdőlap szezonális karusszele használja. */
    const SEASONS = [
        'tavasz' => 'Tavasz',
        'nyar' => 'Nyár',
        'osz' => 'Ősz',
        'tel' => 'Tél',
    ];

    static function current_season(){
        $month = (int)current_time('n');
        if ($month >= 3 && $month <= 5) return 'tavasz';
        if ($month >= 6 && $month <= 8) return 'nyar';
        if ($month >= 9 && $month <= 11) return 'osz';
        return 'tel';
    }

    private static $instance;
    static function get_instance(){
        if (is_null(self::$instance)){
            self::$instance = new self();
        }
        return self::$instance;
    }

    function __construct(){
        // Termékblokk-gyorsítótár ürítése, ha egy termék változik (mentés, készlet, akció, közzététel, tömeges műveletek).
        foreach([ 'woocommerce_update_product', 'woocommerce_new_product', 'woocommerce_delete_product', 'woocommerce_trash_product',
            'woocommerce_product_set_stock', 'woocommerce_variation_set_stock', 'woocommerce_product_set_stock_status',
            'woocommerce_variation_set_stock_status', 'transition_post_status' ] as $hook){
            add_action($hook, [__CLASS__, 'flush_block_cache_maybe'], 10, 3);
        }
        foreach([ 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ] as $hook) add_action($hook, [__CLASS__, 'flush_on_meta'], 10, 3);
        add_action('set_object_terms', [__CLASS__, 'flush_on_terms'], 10, 4);
        // Szezon (évszak) választó a termékszerkesztőben és a tömeges szerkesztésben (a címkékkel szinkronban).
        add_action('add_meta_boxes_product', [$this, 'season_meta_box']);
        add_action('woocommerce_admin_process_product_object', [$this, 'season_save']);
        add_action('woocommerce_product_bulk_edit_end', [$this, 'season_bulk_field']);
        add_action('woocommerce_product_bulk_edit_save', [$this, 'season_bulk_save']);
        // A téma sablonmotorja nem futtatja a loopot, ezért a termékoldalon a
        // globális $product-ot nekünk kell beállítani a blokkok számára.
        add_action('wp', [$this, 'setup_single_product']);

        add_filter('iu_title', [$this, 'archive_titles']);
        // A kártyák (lista, karusszel, kereső, összehasonlítás) képe: a WooCommerce négyzetre vágott
        // bélyegképe helyett a vágatlan változat, így az álló vagy fekvő gép teljes egészében látszik.
        add_filter('image_downsize', [$this, 'uncropped_thumbnail'], 10, 3);
        // A termékgaléria kis képei (data-thumb) se legyenek négyzetre vágva.
        add_filter('woocommerce_gallery_thumbnail_size', function(){ return 'woocommerce_gallery_thumbnail'; });
        add_filter('document_title_parts', function($parts){
            if (self::is_sale_listing()) $parts['title'] = 'Akciós termékek';
            return $parts;
        });
        add_filter('render_block_iu/breadcrumbs', [$this, 'escape_search_breadcrumb']);
        add_filter('woocommerce_get_breadcrumb', '__return_empty_array');

        // Termékoldal: kapcsolódó termékek, készlet szövegek.
        add_filter('woocommerce_get_availability_text', [$this, 'availability_text'], 10, 2);
        add_filter('woocommerce_product_single_add_to_cart_text', function(){ return 'Kosárba teszem'; });
        add_filter('woocommerce_product_add_to_cart_text', [$this, 'loop_add_to_cart_text'], 10, 2);

        // A WooCommerce márka-archívuma saját sablonfájlt töltene be (fejléc,
        // lábléc nélkül); a téma sablonmotorja kell (tax_product_brand_content.html).
        add_filter('template_include', [$this, 'brand_template'], 99);

        // Márkaoldal: a terméklista a márkára szűr.
        add_filter('woocommerce_shortcode_products_query', [$this, 'brand_archive_filter'], 20, 2);

        // Az iu_woocommerce az is_archive('product_cat') feltétellel minden
        // archívumon (márka, címke) a lekérdezett elem slugját kategóriaként
        // adja át a [products] listának; ez a márka/címke oldalakon üres listát ad.
        add_filter('shortcode_atts_products', [$this, 'fix_archive_category'], 20, 3);
        // A design szerinti kereső felirat (a keretrendszer blokkjában fix szöveg).
        add_filter('render_block_iu-woocommerce/search', function($content){ return str_replace('placeholder="Termékek keresése..."', 'placeholder="Keresés..."', $content); });
        add_filter('render_block_iu/breadcrumbs', [$this, 'term_breadcrumbs'], 10, 2);
        // A keretrendszer morzsamenüjének schema-jelölése hibás (Search Console, 2026-11-28: „Érvénytelen objektumtípus az itemListElement mezőben”).
        add_filter('render_block_iu/breadcrumbs', [$this, 'breadcrumb_schema'], 30);

        // Kosár / pénztár apróságok.
        add_filter('woocommerce_cart_item_thumbnail', [$this, 'cart_thumbnail'], 10, 3);
        add_filter('gettext_woocommerce', [$this, 'texts'], 10, 2);

        // Strukturált adatok: a márka megjelenik a termék schemában.
        add_filter('woocommerce_structured_data_product', [$this, 'structured_data_brand'], 10, 2);

        // Adószám (a keretrendszer pénztár-mezője): megjelenik a rendelésben és az e-mailekben.
        add_filter('woocommerce_order_get_formatted_billing_address', [$this, 'billing_tax_number'], 10, 3);
        add_action('woocommerce_admin_order_data_after_billing_address', [$this, 'admin_tax_number']);
        add_filter('woocommerce_email_customer_details_fields', [$this, 'email_tax_number'], 10, 3);
        add_action('woocommerce_order_details_after_customer_details', [$this, 'customer_tax_number']);

        add_action('wp_enqueue_scripts', [$this, 'enqueue'], 100);
    }

    function billing_tax_number($address, $raw_address, $order){
        $tax_number = $order->get_meta('_billing_tax_number');
        if ($tax_number === '' || $address === '') return $address;
        return $address.'<br/>Adószám: '.esc_html($tax_number);
    }

    /** A rendelés adószáma: a téma mezője vagy (élesen) a Számlázz.hu bővítményé. */
    static function order_tax_number($order){
        if (!$order instanceof \WC_Order) return '';
        foreach([ '_billing_tax_number', '_billing_wc_szamlazz_adoszam', 'wc_szamlazz_adoszam', '_wc_szamlazz_adoszam', 'billing_tax_number' ] as $key){
            $v = trim((string)$order->get_meta($key));
            if ($v !== '') return $v;
        }
        return '';
    }

    function admin_tax_number($order){
        $tax_number = self::order_tax_number($order);
        if ($tax_number === '') return;
        echo '<p><strong>Adószám:</strong> '.esc_html($tax_number).'</p>';
    }

    /** A vásárlói és admin levelekben a vevőadatok között (Dávid, 2026-11-25: a cégek azt hitték, nem adták meg). */
    function email_tax_number($fields, $sent_to_admin = false, $order = null){
        $tax = self::order_tax_number($order);
        if ($tax !== '') $fields['vk_tax_number'] = [ 'label' => 'Adószám', 'value' => $tax ];
        return $fields;
    }

    /** Köszönőoldal és vásárlói fiók: a számlázási cím alatt. */
    function customer_tax_number($order){
        $tax = self::order_tax_number($order);
        if ($tax !== '') echo '<p class="vk-order-tax-number"><strong>Adószám:</strong> '.esc_html($tax).'</p>';
    }

    function enqueue(){
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        wp_enqueue_style('vasskisgep-shop', $uri.'/assets/shop.css', [], filemtime($dir.'/assets/shop.css'));
        wp_enqueue_script('vasskisgep-shop', $uri.'/assets/shop.js', ['jquery'], filemtime($dir.'/assets/shop.js'), true);
        wp_localize_script('vasskisgep-shop', 'vasskisgep', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'wishlist_url' => Lists::page_url('wishlist'),
            'compare_url' => Lists::page_url('compare'),
            'compare_limit' => Lists::COMPARE_LIMIT,
            'cookie_path' => COOKIEPATH ?: '/',
            'lists_nonce' => is_user_logged_in() ? wp_create_nonce('vasskisgep-lists') : '',
            'cart_qty_url' => class_exists('\\WC_AJAX') ? \WC_AJAX::get_endpoint('vk_cart_qty') : '',
        ]);

        // A termékgaléria (zoom, lightbox, slider) szkriptjei csak a termékoldalon kellenek.
        if (is_product()){
            wp_enqueue_script('wc-single-product');
            wp_enqueue_script('flexslider');
            wp_enqueue_script('photoswipe-ui-default');
            wp_enqueue_style('photoswipe-default-skin');
            add_action('wp_footer', 'woocommerce_photoswipe');
        }
    }

    /* ---------- Szezon (évszak) ---------- */

    /** A termék évszakai (címke slugok). */
    static function product_seasons($product_id){
        $slugs = wp_get_object_terms($product_id, 'product_tag', [ 'fields' => 'slugs' ]);
        return is_wp_error($slugs) ? [] : array_values(array_intersect(array_keys(self::SEASONS), $slugs));
    }

    /** Az évszak-címkék beállítása (a többi címke megmarad); hiányzó évszak-címkét létrehoz. */
    static function set_product_seasons($product_id, array $seasons){
        $seasons = array_values(array_intersect(array_keys(self::SEASONS), $seasons));
        $current = wp_get_object_terms($product_id, 'product_tag', [ 'fields' => 'all' ]);
        $keep = [];
        foreach(is_wp_error($current) ? [] : $current as $term){
            if (!isset(self::SEASONS[$term->slug])) $keep[] = (int)$term->term_id;
        }
        foreach($seasons as $slug){
            $term = get_term_by('slug', $slug, 'product_tag');
            if (!$term){
                $created = wp_insert_term(self::SEASONS[$slug], 'product_tag', [ 'slug' => $slug ]);
                if (is_wp_error($created)) continue;
                $keep[] = (int)$created['term_id'];
            } else {
                $keep[] = (int)$term->term_id;
            }
        }
        wp_set_object_terms($product_id, $keep, 'product_tag');
    }

    function season_meta_box(){
        add_meta_box('vk-season', 'Szezon', function($post){
            $active = self::product_seasons($post->ID);
            echo '<p class="description" style="margin-top:0">Melyik évszakban szezonális? A kezdőlap „Szezonális termékek” fülein jelenik meg.</p>';
            foreach([ 'tel', 'tavasz', 'nyar', 'osz' ] as $slug){
                echo '<label style="display:block;margin:.3rem 0"><input type="checkbox" name="vk_seasons[]" value="'.esc_attr($slug).'" '.checked(in_array($slug, $active, true), true, false).'> '.esc_html(self::SEASONS[$slug]).'</label>';
            }
            echo '<input type="hidden" name="vk_seasons_present" value="1">';
        }, 'product', 'side', 'default');
    }

    function season_save($product){
        if (empty($_POST['vk_seasons_present'])) return;
        $seasons = array_map('sanitize_key', (array)wp_unslash($_POST['vk_seasons'] ?? []));
        // A mentés végén a WooCommerce a címkemezőt is menti: utána állítjuk be az évszakokat.
        $id = $product->get_id();
        add_action('woocommerce_process_product_meta', function($post_id) use ($id, $seasons){
            if ((int)$post_id === (int)$id) self::set_product_seasons($id, $seasons);
        }, 99);
    }

    function season_bulk_field(){
        echo '<div class="inline-edit-group"><label class="alignleft"><span class="title">Szezon</span><span class="input-text-wrap"><select name="vk_season_bulk">'
            .'<option value="">— Nincs változás —</option>';
        foreach([ 'tel', 'tavasz', 'nyar', 'osz' ] as $slug){
            echo '<option value="add:'.esc_attr($slug).'">+ '.esc_html(self::SEASONS[$slug]).' hozzáadása</option>';
        }
        foreach([ 'tel', 'tavasz', 'nyar', 'osz' ] as $slug){
            echo '<option value="remove:'.esc_attr($slug).'">− '.esc_html(self::SEASONS[$slug]).' törlése</option>';
        }
        echo '<option value="clear">Minden évszak törlése</option></select></span></label></div>';
    }

    function season_bulk_save($product){
        $value = sanitize_text_field(wp_unslash($_REQUEST['vk_season_bulk'] ?? ''));
        if ($value === '') return;
        $seasons = self::product_seasons($product->get_id());
        if ($value === 'clear') $seasons = [];
        elseif (strpos($value, 'add:') === 0) $seasons[] = substr($value, 4);
        elseif (strpos($value, 'remove:') === 0) $seasons = array_diff($seasons, [ substr($value, 7) ]);
        self::set_product_seasons($product->get_id(), $seasons);
    }

    function setup_single_product(){
        if (!is_product()) return;
        global $product;
        $product = wc_get_product(get_queried_object_id());
    }

    /** A vágott (négyzetes) WooCommerce méretek helyett vágatlan kép: kártya → single, galéria kis kép → medium. */
    function uncropped_thumbnail($out, $id, $size){
        static $busy = false;
        $map = [ 'woocommerce_thumbnail' => 'woocommerce_single', 'woocommerce_gallery_thumbnail' => 'medium' ];
        if ($out !== false || $busy || !is_string($size) || !isset($map[$size]) || (is_admin() && !wp_doing_ajax())) return $out;
        $busy = true;
        $single = image_downsize($id, $map[$size]);
        $busy = false;
        return $single ?: $out;
    }

    /** A terméklista akciós szűrővel (?onsale=yes, pl. a főmenü „Akciók” pontja). */
    static function is_sale_listing(){
        return function_exists('is_shop') && is_shop() && isset($_GET['onsale']) && $_GET['onsale'] === 'yes';
    }

    function archive_titles($title){
        if (self::is_sale_listing()) return 'Akciós termékek';
        if (is_tax(['product_cat', 'product_brand', 'product_tag'])){
            return single_term_title('', false);
        }
        if (is_category()){
            return 'Téma: '.single_term_title('', false);
        }
        // A keretrendszer a keresőszót escape nélkül írná ki ($_GET['s']).
        if (is_search()){
            return 'Keresés erre: '.esc_html(get_search_query(false));
        }
        // Fiók végpontok (Elfelejtett jelszó, Rendelések, …): a végpont címe a „Fiókom” helyett.
        if (function_exists('is_account_page') && is_account_page() && is_wc_endpoint_url()){
            $endpoint = WC()->query->get_current_endpoint();
            $endpoint_title = $endpoint ? WC()->query->get_endpoint_title($endpoint) : '';
            if ($endpoint_title !== '') return esc_html($endpoint_title);
        }
        return $title;
    }

    /** A keretrendszer morzsamenüje a keresőszót escape nélkül írja ki ($_GET['s']). */
    function escape_search_breadcrumb($content){
        if (!is_search() || !isset($_GET['s']) || !is_string($_GET['s'])) return $content;
        return str_replace('Keresés erre: '.$_GET['s'].'</span>', 'Keresés erre: '.esc_html(get_search_query(false)).'</span>', $content);
    }

    function availability_text($text, $product){
        if ($product->is_on_backorder()) return '1-5 munkanap visszaigazolástól';
        if (!$product->is_in_stock()) return 'Jelenleg nem rendelhető';
        // Kevés készletnél is „Készleten” (Dávid, 2026-11-11: az „Utolsó darabok” miatt azt hitték, kivezetjük a terméket).
        return 'Készleten';
    }

    function loop_add_to_cart_text($text, $product){
        if (!$product->is_purchasable() || !$product->is_in_stock()) return 'Részletek';
        if ($product->is_type('variable')) return 'Kiválasztom';
        return 'Kosárba';
    }

    function fix_archive_category($out, $pairs, $atts){
        if (!isset($atts['class']) || $atts['class'] !== 'mainquery') return $out;
        if (!is_tax(['product_brand', 'product_tag']) || empty($out['category'])) return $out;

        $queried = get_queried_object();
        if ($queried && $out['category'] === $queried->slug){
            // A keretrendszer a márka/címke slugját kategóriaként adná át; a választott kategória (ha van) a helyes.
            $out['category'] = empty($_GET['product-categories']) ? '' : implode(',', array_map('sanitize_title', explode(',', wp_unslash($_GET['product-categories']))));
        }
        if (is_tax('product_tag') && !wp_doing_ajax()) $out['tag'] = $queried->slug;
        return $out;
    }

    /**
     * Érvényes BreadcrumbList: a ListItem elemekből hiányzott az itemscope, a név, a hivatkozás és a sorszám, ezért a
     * Google szövegnek látta őket. A látható markup marad (a <meta> elemek nem jelennek meg).
     */
    function breadcrumb_schema($content){
        if (strpos($content, 'schema.org/BreadcrumbList') === false) return $content;
        $pos = 0;
        $meta = function($name) use (&$pos){
            $pos++;
            $text = trim(html_entity_decode(wp_strip_all_tags($name), ENT_QUOTES, 'UTF-8'));
            return '<meta itemprop="name" content="'.esc_attr($text).'"><meta itemprop="position" content="'.$pos.'">';
        };
        $content = preg_replace_callback('~<span itemprop="itemListElement" itemtype="https?://schema\.org/ListItem">(\s*)<a href="([^"]*)">(.*?)</a>(\s*)</span>~s', function($m) use ($meta){
            return '<span itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">'.$m[1].'<a itemprop="item" href="'.$m[2].'">'.$m[3].'</a>'.$meta($m[3]).$m[4].'</span>';
        }, $content);
        $content = preg_replace_callback('~<span class="iu-breadcrumbs-current">(.*?)</span>~s', function($m) use ($meta){
            return '<span class="iu-breadcrumbs-current" itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">'.$m[1].$meta($m[1]).'</span>';
        }, $content, 1);
        return str_replace('itemtype="http://schema.org/BreadcrumbList"', 'itemtype="https://schema.org/BreadcrumbList"', $content);
    }

    /** A keretrendszer morzsamenüje a márka- és címkeoldalt nem ismeri, a kategóriaoldalon nem zárja le a markupot. */
    function term_breadcrumbs($content, $block){
        if (!is_tax(['product_brand', 'product_tag', 'product_cat'])) return $content;

        $separator = !empty($block['attrs']['separator']) ? $block['attrs']['separator'] : '/';
        $shop_id = wc_get_page_id('shop');
        $home = get_post(get_option('page_on_front'));

        // Kategóriánál a szülő kategóriák (a keretrendszer ennél nem zárja le a markupot).
        $ancestors = '';
        $term = get_queried_object();
        if ($term->taxonomy === 'product_cat'){
            foreach(array_reverse(get_ancestors($term->term_id, 'product_cat', 'taxonomy')) as $ancestor_id){
                $ancestor = get_term($ancestor_id, 'product_cat');
                $ancestors .= '<span itemprop="itemListElement" itemtype="http://schema.org/ListItem"><a href="'.esc_url(get_term_link($ancestor)).'">'.esc_html($ancestor->name).'</a></span>'
                    .'<span class="iu-breadcrumbs-separator">'.esc_html($separator).'</span>';
            }
        }

        return '<div class="iu-breadcrumbs" itemscope itemtype="http://schema.org/BreadcrumbList"><div class="iu-breadcrumbs-wrap">'
            .'<span itemprop="itemListElement" itemtype="http://schema.org/ListItem"><a href="'.esc_url(home_url('/')).'">'.esc_html($home ? $home->post_title : 'Kezdőlap').'</a></span>'
            .'<span class="iu-breadcrumbs-separator">'.esc_html($separator).'</span>'
            .'<span itemprop="itemListElement" itemtype="http://schema.org/ListItem"><a href="'.esc_url(get_permalink($shop_id)).'">'.esc_html(get_the_title($shop_id)).'</a></span>'
            .'<span class="iu-breadcrumbs-separator">'.esc_html($separator).'</span>'
            .$ancestors
            .'<span class="iu-breadcrumbs-current">'.esc_html(single_term_title('', false)).'</span>'
            .'</div></div>';
    }

    function brand_template($template){
        if (!is_tax('product_brand')) return $template;
        $index = locate_template('index.php');
        return $index ?: $template;
    }

    function brand_archive_filter($query_args, $atts){
        if (!isset($atts['class']) || $atts['class'] !== 'mainquery') return $query_args;

        $brand = '';
        if (is_tax('product_brand') && !wp_doing_ajax()) $brand = get_queried_object()->slug;
        if (!empty($_GET['product-brand'])) $brand = sanitize_title(wp_unslash($_GET['product-brand']));
        if ($brand === '') return $query_args;

        if (!isset($query_args['tax_query'])) $query_args['tax_query'] = [];
        $query_args['tax_query'][] = [
            'taxonomy' => 'product_brand',
            'field' => 'slug',
            'terms' => [ $brand ]
        ];
        return $query_args;
    }

    function cart_thumbnail($thumbnail, $cart_item, $cart_item_key){
        $product = $cart_item['data'];
        if (!$product || $product->get_image_id()) return $thumbnail;
        return wc_placeholder_img('woocommerce_thumbnail');
    }

    function texts($translation, $text){
        switch($text){
            case 'Related products': return 'Hasonló termékek';
            case 'Proceed to checkout': return 'Tovább a pénztárhoz';
        }
        return $translation;
    }

    function structured_data_brand($markup, $product){
        $brands = get_the_terms($product->get_id(), 'product_brand');
        if (!empty($brands) && !is_wp_error($brands)){
            $markup['brand'] = [ '@type' => 'Brand', 'name' => $brands[0]->name ];
        }
        return $markup;
    }

    /**
     * Egységes termékkártya-lista (a Loop Product minta használja a kártyát).
     * $products: WC_Product tömb.
     */
    static function render_product_list($products, $class = ''){
        if (empty($products)) return '';

        global $product, $post, $wp_query;
        $in_the_loop = $wp_query->in_the_loop;
        $wp_query->in_the_loop = true;

        ob_start();
        wc_set_loop_prop('columns', 4);
        echo '<div class="woocommerce '.esc_attr($class).'">';
        woocommerce_product_loop_start();
        foreach($products as $product_obj){
            $product = $product_obj;
            $post = get_post($product->get_id());
            setup_postdata($post);
            wc_get_template_part('content', 'product');
        }
        woocommerce_product_loop_end();
        echo '</div>';
        wp_reset_postdata();
        wc_reset_loop();

        $wp_query->in_the_loop = $in_the_loop;
        if (is_product()) $product = wc_get_product(get_queried_object_id());

        return ob_get_clean();
    }

    /**
     * Termékkarusszel a keretrendszer product-carousel blokkjának markupjával,
     * így annak szkriptje és stílusa érvényes rá.
     */
    const CACHE_VER = 'vk_block_cache_ver';

    /**
     * Termékblokk kész HTML-je egy óráig (tranziens); a kulcsban az attribútumok, az évszak és a gyorsítótár-verzió,
     * ami bármely termékváltozáskor nő (`flush_block_cache`). A karusszel szkriptje találatkor is betöltődik.
     */
    static function cached_block($kind, $attributes, callable $render){
        $nocache = is_admin() || is_customize_preview() || (defined('REST_REQUEST') && REST_REQUEST) || isset($_GET['vk_prof_nocache']);
        if ($nocache) return $render();
        global $iu_block_styles;
        $key = 'vk_blk_'.md5($kind.'|'.wp_json_encode($attributes).'|'.self::current_season().'|'.(int)get_option(self::CACHE_VER, 0).'|'.wp_date('Y-m-d').'|'.(class_exists(__NAMESPACE__.'\\Wholesale') ? Wholesale::cache_key() : ''));
        $hit = get_transient($key);
        if (is_array($hit) && isset($hit['html'], $hit['styles'], $hit['start'])){
            wp_enqueue_script('iu-woocommerce-product-carousel-script');
            wp_enqueue_style('iu-woocommerce-product-carousel-style');
            // Az iu_theme a blokkok egyedi stílusát sorszámozott osztállyal adja (pl. .iu-group_6): a tárolt
            // blokkok stílusait hozzáadjuk, a sorszámokat pedig az oldal mostani számlálójához igazítjuk.
            if (!is_array($iu_block_styles)) $iu_block_styles = [];
            $map = [];
            foreach($hit['styles'] as $name => $list){
                $now = count($iu_block_styles[$name] ?? []);
                $map[str_replace([ '/', 'core' ], [ '-', 'iu' ], $name)] = [ (int)($hit['start'][$name] ?? 0), $now, count($list) ];
                foreach($list as $atts) $iu_block_styles[$name][] = $atts;
            }
            return preg_replace_callback('/class="([^"]*)"/', function($m) use ($map){
                return 'class="'.preg_replace_callback('/(?<![\w-])([a-z0-9-]+)_(\d+)(?![\w-])/', function($c) use ($map){
                    if (!isset($map[$c[1]])) return $c[0];
                    [$from, $now, $n] = $map[$c[1]];
                    $i = (int)$c[2];
                    return $i > $from && $i <= $from + $n ? $c[1].'_'.($i - $from + $now) : $c[0];
                }, $m[1]).'"';
            }, $hit['html']);
        }
        $before = is_array($iu_block_styles) ? array_map('count', $iu_block_styles) : [];
        $html = (string)$render();
        $styles = [];
        foreach((array)$iu_block_styles as $name => $list){
            $from = (int)($before[$name] ?? 0);
            if (count($list) > $from) $styles[$name] = array_slice($list, $from);
        }
        set_transient($key, [ 'html' => $html, 'styles' => $styles, 'start' => $before ], HOUR_IN_SECONDS);
        return $html;
    }

    static function flush_block_cache(){
        static $done = false;
        if ($done) return;
        $done = true;
        update_option(self::CACHE_VER, (int)get_option(self::CACHE_VER, 0) + 1, true);
    }

    static function flush_block_cache_maybe($a = null, $b = null, $c = null){
        // transition_post_status: ($new, $old, $post) – csak terméknél.
        if ($c instanceof \WP_Post && $c->post_type !== 'product') return;
        self::flush_block_cache();
    }

    static function flush_on_meta($meta_id, $object_id, $key){
        if (in_array($key, [ '_edit_lock', '_edit_last', 'total_sales', '_wc_review_count', '_wc_rating_count', '_wc_average_rating' ], true)) return;
        if (get_post_type((int)$object_id) !== 'product') return;
        self::flush_block_cache();
    }

    static function flush_on_terms($object_id, $terms, $tt_ids, $taxonomy){
        if (in_array($taxonomy, [ 'product_cat', 'product_tag', 'product_brand', 'product_visibility' ], true)) self::flush_block_cache();
    }

    /** A kártyák adatai egyben (meta, kategóriák, képek), hogy ne termékenként fussanak a lekérdezések. */
    private static function prime_products($products){
        $ids = $thumbs = [];
        foreach($products as $p){
            if (!$p instanceof \WC_Product) continue;
            $ids[] = $p->get_id();
            if ($p->get_image_id()) $thumbs[] = (int)$p->get_image_id();
            $gallery = $p->get_gallery_image_ids();
            if ($gallery) $thumbs[] = (int)$gallery[0];
        }
        if (!$ids) return;
        _prime_post_caches($ids, true, true);
        if ($thumbs) _prime_post_caches(array_unique($thumbs), false, true);
    }

    static function render_product_carousel($products, $params = []){
        if (empty($products)) return '';
        self::prime_products($products);

        $params = wp_parse_args($params, [ 'slidesToShow' => 4, 'slidesToScroll' => 1, 'infinite' => false, 'dots' => true ]);

        wp_enqueue_script('iu-woocommerce-product-carousel-script');
        wp_enqueue_style('iu-woocommerce-product-carousel-style');

        global $product, $post, $wp_query;
        $in_the_loop = $wp_query->in_the_loop;
        $wp_query->in_the_loop = true;

        ob_start();
        echo '<div class="iu-woocommerce-product-carousel">';
            echo '<div class="iu-woocommerce-product-carousel-slider" data-slick=\''.esc_attr(wp_json_encode($params)).'\'>';
            foreach($products as $product_obj){
                $product = $product_obj;
                $post = get_post($product->get_id());
                setup_postdata($post);
                wc_get_template_part('content', 'product');
            }
            echo '</div>';
            echo '<div class="iu-woocommerce-product-carousel-arrows"></div>';
        echo '</div>';
        wp_reset_postdata();

        $wp_query->in_the_loop = $in_the_loop;
        if (is_product()) $product = wc_get_product(get_queried_object_id());

        return ob_get_clean();
    }
}
