<?php

namespace VasskisgepTheme;

/**
 * Admin rendeléslista: „Termékek” oszlop a rendelt tételekkel (kép, mennyiség, név, cikkszám), hogy a rendelést
 * ne kelljen megnyitni. Sok tételnél kis, görgethető dobozban. HPOS és a régi (bejegyzés alapú) tárolás is.
 *
 * Ügyfélkérés (2026-11, élesítés után): „Státusz” oszlop választóval – a státusz a listából módosítható, több
 * rendelésé egyszerre, egy mentéssel (mint a régi webshopban); nagyobb betű, jobban elváló sorok.
 */
class Orders {
    private static $instance;
    static function get_instance(){
        if (is_null(self::$instance)){
            self::$instance = new self();
        }
        return self::$instance;
    }

    function __construct(){
        add_filter('manage_woocommerce_page_wc-orders_columns', [$this, 'columns']);
        add_action('manage_woocommerce_page_wc-orders_custom_column', [$this, 'column'], 10, 2);
        add_filter('manage_edit-shop_order_columns', [$this, 'columns']);
        add_action('manage_shop_order_posts_custom_column', [$this, 'column'], 10, 2);
        add_action('admin_head', [$this, 'styles']);
        // Rendelés szerkesztése: bruttó egységár és bruttó összeg a tételeknél (ügyfélkérés, 2026-11: „csak a nettót látjuk”).
        add_action('woocommerce_admin_order_item_headers', [$this, 'gross_headers']);
        add_action('woocommerce_admin_order_item_values', [$this, 'gross_values'], 10, 3);
        // A tétel cikkszáma alatt a termék mérete és súlya (összekészítéshez; Dávid, 2026-11-27).
        add_action('woocommerce_before_order_itemmeta', [$this, 'item_measures'], 10, 3);
        add_action('admin_footer', [$this, 'status_script']);
        add_action('wp_ajax_vk_orders_status', [$this, 'save_statuses']);
        add_action('init', [$this, 'analytics_import'], 99);
        // A „Feldolgozás alatt” rendelés tételei is szerkeszthetők (tétel hozzáadása, törlése, mennyiség);
        // a WooCommerce alapból csak a függő és a visszatartott rendelést engedi.
        add_filter('wc_order_is_editable', [$this, 'editable'], 10, 2);
    }

    const EDITABLE_STATUSES = [ 'pending', 'on-hold', 'processing', 'new-order', 'supplier-ordered', 'auto-draft', 'checkout-draft' ];

    function editable($editable, $order){
        return $editable || ($order instanceof \WC_Order && in_array($order->get_status(), self::EDITABLE_STATUSES, true));
    }

    function columns($columns){
        $out = [];
        foreach($columns as $key => $label){
            if ($key === 'order_status') $label = 'Státusz';
            $out[$key] = $label;
            if ($key === 'order_status') $out['vk_notify'] = 'Értesítés';
            if ($key === 'order_number'){ $out['vk_items'] = 'Termékek'; $out['vk_shipping'] = 'Szállítás'; }
        }
        if (!isset($out['vk_items'])) $out['vk_items'] = 'Termékek';
        if (!isset($out['vk_shipping'])) $out['vk_shipping'] = 'Szállítás';
        return $out;
    }

    function column($column, $order){
        if ($column === 'order_status'){
            $this->status_select($order);
            return;
        }
        if ($column === 'vk_notify'){
            $id = $order instanceof \WC_Order ? $order->get_id() : (int)$order;
            echo '<span class="no-link"><label class="vk-notify-wrap" title="A vásárló e-mailt kap a státusz változásáról"><input type="checkbox" class="vk-notify" data-order="'.(int)$id.'" checked> vásárló</label></span>';
            return;
        }
        if ($column === 'vk_shipping'){
            // Szállítási mód a listában (Dávid, 2026-12-01: a régi webshop is mutatta): személyes átvétel, házhoz, csomagpont.
            $order = $order instanceof \WC_Order ? $order : wc_get_order($order);
            if (!$order) return;
            $labels = [];
            foreach($order->get_shipping_methods() as $m){
                $method = (string)$m->get_method_id();
                $kind = $method === 'local_pickup' || $method === 'pickup_location' ? 'pickup' : ($method === GlsPoint::METHOD ? 'point' : 'home');
                $labels[] = '<span class="vk-ship vk-ship-'.$kind.'">'.esc_html($m->get_name()).'</span>';
            }
            $point = GlsPoint::order_point($order);
            if ($point) $labels[] = '<small>'.esc_html($point['name'].', '.$point['city']).'</small>';
            echo $labels ? implode('<br>', $labels) : '<span class="na">–</span>';
            return;
        }
        if ($column !== 'vk_items') return;
        $order = $order instanceof \WC_Order ? $order : wc_get_order($order);
        if (!$order) return;
        $items = $order->get_items();
        if (!$items){
            echo '<span class="na">–</span>';
            return;
        }
        $count = array_sum(array_map(function($item){ return (int)$item->get_quantity(); }, $items));
        if (count($items) > 1) echo '<div class="vk-order-items-count">'.esc_html(sprintf('%d tétel · %d db', count($items), $count)).'</div>';
        echo '<div class="vk-order-items">';
        foreach($items as $item){
            $product = $item->get_product();
            $image = $product && $product->get_image_id() ? wp_get_attachment_image($product->get_image_id(), [ 32, 32 ], false, [ 'alt' => '' ]) : '<span class="vk-order-item-noimg"></span>';
            $sku = $product ? $product->get_sku() : '';
            echo '<div class="vk-order-item">'.$image
                .'<span class="vk-order-item-text"><b>'.(int)$item->get_quantity().' ×</b> '.esc_html($item->get_name())
                .($sku !== '' ? ' <small>'.esc_html($sku).'</small>' : '').'</span></div>';
        }
        echo '</div>';
    }

    /** Státuszválasztó a listában (a WooCommerce saját jelölése CSS-sel rejtve); a „no-link” miatt a sorra kattintás nem nyitja meg. */
    private function status_select($order){
        $order = $order instanceof \WC_Order ? $order : wc_get_order($order);
        if (!$order || !current_user_can('edit_shop_orders')) return;
        $current = 'wc-'.$order->get_status();
        echo '<span class="no-link vk-status-wrap"><select class="vk-status-select status-'.esc_attr($order->get_status()).'" data-order="'.(int)$order->get_id().'" data-orig="'.esc_attr($current).'" aria-label="Státusz">';
        foreach(wc_get_order_statuses() as $key => $label){
            echo '<option value="'.esc_attr($key).'"'.selected($key, $current, false).'>'.esc_html($label).'</option>';
        }
        echo '</select></span>';
    }

    /**
     * Analitika: a régi webshopból átvett rendelések a kimutatásokba (ügyfélkérés, 2026-11: az „Előzményadatok
     * importálása” gombhoz a boltkezelőnek nincs joga). Egyszer, a háttérben (a WooCommerce saját importja).
     */
    function analytics_import(){
        if (wp_doing_ajax() || get_option('vk_analytics_import2')) return;
        if (!get_option('vk_mig_data_auto') && !get_option('vk_mig_data_state')) return;
        // Az élesen az Analitika ki volt kapcsolva (WooCommerce → Beállítások → Haladó → Funkciók): egyszer bekapcsolja
        // (az ügyfél kéri a kimutatásokat); az import a következő kérésnél indul, amikor az Analitika már betöltődött.
        if (get_option('woocommerce_analytics_enabled') === 'no' && !get_option('vk_analytics_enabled')){
            update_option('vk_analytics_enabled', time(), false);
            update_option('woocommerce_analytics_enabled', 'yes');
            return;
        }
        if (!class_exists('\\Automattic\\WooCommerce\\Admin\\ReportsSync') || get_option('woocommerce_analytics_enabled') === 'no') return;
        update_option('vk_analytics_import2', time(), false);
        \Automattic\WooCommerce\Admin\ReportsSync::regenerate_report_data(false, true);
    }

    /** Több rendelés státuszának mentése (a listából). */
    function save_statuses(){
        if (!current_user_can('edit_shop_orders') || !check_ajax_referer('vk_orders_status', 'nonce', false)) wp_send_json_error([ 'message' => 'Nincs jogosultság.' ], 403);
        $statuses = wc_get_order_statuses();
        $changes = (array)json_decode(wp_unslash((string)($_POST['changes'] ?? '')), true);
        $notify = (array)json_decode(wp_unslash((string)($_POST['notify'] ?? '')), true);
        $done = 0;
        $errors = [];
        foreach($changes as $id => $status){
            $order = wc_get_order((int)$id);
            if (!$order || !isset($statuses[$status])){ $errors[] = '#'.(int)$id; continue; }
            if ('wc-'.$order->get_status() === $status) continue;
            // „Értesítés” pipa nélkül a vásárló nem kap levelet erről a státuszváltásról (a bolt értesítői maradnak).
            $silent = isset($notify[$id]) && !$notify[$id];
            $off = [];
            if ($silent){
                foreach(WC()->mailer()->get_emails() as $email){
                    if ($email->is_customer_email()){
                        $hook = 'woocommerce_email_enabled_'.$email->id;
                        add_filter($hook, '__return_false', 999);
                        $off[] = $hook;
                    }
                }
            }
            $order->update_status(substr($status, 3), 'Státusz módosítva a rendeléslistából'.($silent ? ' (a vásárló nem kapott értesítést).' : '.'), true);
            foreach($off as $hook) remove_filter($hook, '__return_false', 999);
            $done++;
        }
        wp_send_json_success([ 'done' => $done, 'errors' => $errors ]);
    }

    function status_script(){
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || !in_array($screen->id, [ 'woocommerce_page_wc-orders', 'edit-shop_order' ], true) || !current_user_can('edit_shop_orders')) return;
        ?>
        <div class="vk-status-bar" hidden><span class="vk-status-count"></span><button type="button" class="button button-primary vk-status-save">Státuszok mentése</button><button type="button" class="button vk-status-cancel">Mégse</button></div>
        <script>
        jQuery(function($){
            var $bar = $('.vk-status-bar'), nonce = <?php echo wp_json_encode(wp_create_nonce('vk_orders_status')); ?>;
            function changed(){ return $('.vk-status-select').filter(function(){ return this.value !== $(this).data('orig'); }); }
            function refresh(){
                var n = changed().length;
                $('.vk-status-select').each(function(){ $(this).closest('tr').toggleClass('vk-status-changed', this.value !== $(this).data('orig')); });
                $bar.prop('hidden', n === 0).find('.vk-status-count').text(n + ' rendelés státusza módosult');
            }
            $(document).on('click mousedown', '.vk-status-wrap, .vk-notify-wrap', function(e){ e.stopPropagation(); });
            $(document).on('change', '.vk-status-select', refresh);
            $bar.on('click', '.vk-status-cancel', function(){ $('.vk-status-select').each(function(){ this.value = $(this).data('orig'); }); refresh(); });
            $bar.on('click', '.vk-status-save', function(){
                var data = {}, notify = {};
                changed().each(function(){
                    var id = $(this).data('order');
                    data[id] = this.value;
                    var $n = $('.vk-notify[data-order="' + id + '"]');
                    notify[id] = $n.length ? ($n.prop('checked') ? 1 : 0) : 1;
                });
                var $btn = $(this).prop('disabled', true).text('Mentés…');
                $.post(ajaxurl, { action: 'vk_orders_status', nonce: nonce, changes: JSON.stringify(data), notify: JSON.stringify(notify) }).done(function(r){
                    if (r && r.success){ window.location.reload(); return; }
                    window.alert((r && r.data && r.data.message) || 'A mentés nem sikerült.');
                    $btn.prop('disabled', false).text('Státuszok mentése');
                }).fail(function(){ window.alert('A mentés nem sikerült (kapcsolati hiba).'); $btn.prop('disabled', false).text('Státuszok mentése'); });
            });
            $(window).on('beforeunload', function(){ if (changed().length && !$('.vk-status-save').prop('disabled')) return 'Nem mentett státuszváltozások.'; });
        });
        </script>
        <?php
    }

    function gross_headers($order){
        echo '<th class="vk-gross">Bruttó egységár</th><th class="vk-gross">Bruttó összeg</th>';
    }

    function item_measures($item_id, $item, $product){
        if (!is_admin() || !$item instanceof \WC_Order_Item_Product || !$product instanceof \WC_Product) return;
        $parts = [];
        $dims = array_filter([ $product->get_length(), $product->get_width(), $product->get_height() ], function($v){ return $v !== '' && (float)$v > 0; });
        // Egész számok, felfelé kerekítve (Dávid, 2026-11-27: a futárnak innen másolják át; kevesebbet ne adjanak meg).
        if (count($dims) === 3) $parts[] = 'Méret: '.implode(' × ', array_map(function($v){ return (int)ceil((float)$v - 1e-9); }, $dims)).' '.get_option('woocommerce_dimension_unit', 'cm');
        $weight = $product->get_weight();
        if ($weight !== '' && (float)$weight > 0) $parts[] = 'Súly: '.(int)ceil((float)$weight - 1e-9).' '.get_option('woocommerce_weight_unit', 'kg');
        if ($parts) echo '<div class="vk-item-measures" style="color:#646970;font-size:12px;margin-top:2px">'.esc_html(implode(' · ', $parts)).'</div>';
    }

    function gross_values($product, $item, $item_id = 0){
        $unit = $total = '';
        if ($item instanceof \WC_Order_Item_Product || $item instanceof \WC_Order_Item_Shipping || $item instanceof \WC_Order_Item_Fee){
            $order = $item->get_order();
            $args = [ 'currency' => $order ? $order->get_currency() : '' ];
            $gross = (float)$item->get_total() + (float)$item->get_total_tax();
            $qty = $item instanceof \WC_Order_Item_Product ? max(1, (float)$item->get_quantity()) : 1;
            $total = wc_price($gross, $args);
            $unit = $item instanceof \WC_Order_Item_Product ? wc_price($gross / $qty, $args) : '';
        }
        echo '<td class="vk-gross" width="1%">'.$unit.'</td><td class="vk-gross" width="1%"><strong>'.$total.'</strong></td>';
    }

    function styles(){
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || !in_array($screen->id, [ 'woocommerce_page_wc-orders', 'edit-shop_order', 'shop_order' ], true)) return;
        echo '<style>
            /* Szállítási mód a rendeléslistában. */
            .column-vk_shipping { width: 11rem; }
            .vk-ship { display: inline-block; padding: 1px 7px; border-radius: 10px; font-size: 12px; line-height: 1.6; background: #f0f0f1; }
            .vk-ship-pickup { background: #e7f2e8; color: #1e6a2e; }
            .vk-ship-point { background: #fcf0e3; color: #8a4b00; }
            .vk-ship-home { background: #e7f0f8; color: #1d4f7a; }
            /* Rendelés szerkesztése: nagyobb kép és betű, bruttó oszlopok (ügyfélkérés, 2026-11). */
            #woocommerce-order-items .woocommerce_order_items td, #woocommerce-order-items .woocommerce_order_items th { font-size: 14.5px; }
            #woocommerce-order-items .woocommerce_order_items td.thumb { width: 84px; }
            #woocommerce-order-items .woocommerce_order_items_wrapper table.woocommerce_order_items td.thumb .wc-order-item-thumbnail { width: 72px; height: 72px; background: #fff; }
            #woocommerce-order-items .woocommerce_order_items_wrapper table.woocommerce_order_items td.thumb .wc-order-item-thumbnail img { object-fit: contain; }
            #woocommerce-order-items .woocommerce_order_items td.name .wc-order-item-name { font-size: 15.5px; font-weight: 600; }
            #woocommerce-order-items .woocommerce_order_items td.vk-gross, #woocommerce-order-items .woocommerce_order_items th.vk-gross { text-align: right; white-space: nowrap; padding-left: 14px; }
            #woocommerce-order-items .woocommerce_order_items td.vk-gross strong { color: #1d2327; }
            .wp-list-table .column-vk_items { width: 32%; }
            .vk-order-items-count { margin-bottom: .2rem; color: #6b7280; font-size: 12px; }
            .vk-order-items { max-height: 7.6rem; overflow-y: auto; padding-right: .3rem; overscroll-behavior: contain; }
            .vk-order-item { display: flex; align-items: center; gap: .5rem; padding: .2rem 0; line-height: 1.3; }
            .vk-order-item + .vk-order-item { border-top: 1px solid #f0f0f1; }
            .vk-order-item img, .vk-order-item-noimg { flex: 0 0 32px; width: 32px; height: 32px; object-fit: contain; border: 1px solid #e3e5e8; border-radius: 3px; background: #fff; }
            .vk-order-item small { color: #6b7280; }
            /* Nagyobb betű, jobban elváló sorok (ügyfélkérés). */
            .wp-list-table.orders td, .wp-list-table.posts td, .wp-list-table th { font-size: 15px; }
            .wp-list-table.orders tbody td, .wp-list-table.posts tbody td { padding-top: 14px; padding-bottom: 14px; border-bottom: 1px solid #c9ced6; }
            .wp-list-table.orders tbody tr:nth-child(odd) td, .wp-list-table.posts tbody tr:nth-child(odd) td { background: #f6f7f9; }
            .wp-list-table.orders tbody tr:hover td, .wp-list-table.posts tbody tr:hover td { background: #eef4fb; }
            .wp-list-table .column-order_number a strong, .wp-list-table .column-order_number a { font-size: 15px; }
            .vk-order-item { font-size: 14px; }
            /* Státusz a listában: választó (a WooCommerce saját jelölése helyett). */
            .column-order_status mark.order-status { display: none; }
            .column-order_status { width: 13rem; }
            .column-vk_notify { width: 7rem; }
            .vk-notify-wrap { display: inline-flex; align-items: center; gap: 6px; font-size: 14px; cursor: pointer; }
            .vk-notify-wrap input { margin: 0; }
            .vk-status-select { width: 100%; max-width: 12.5rem; font-size: 14px; border-radius: 4px; border-left-width: 5px; }
            .vk-status-select.status-processing { border-left-color: #2e7d32; background-color: #eef7ee; }
            .vk-status-select.status-new-order { border-left-color: #dc2626; background-color: #fdecec; font-weight: 600; }
            mark.order-status.status-new-order { background: #fdecec; color: #b91c1c; }
            .vk-status-select.status-completed { border-left-color: #1565c0; background-color: #eaf2fb; }
            .vk-status-select.status-on-hold { border-left-color: #f0a500; background-color: #fff7e6; }
            .vk-status-select.status-pending { border-left-color: #9e9e9e; }
            .vk-status-select.status-supplier-ordered { border-left-color: #0e7490; background-color: #e6f6f8; }
            mark.order-status.status-supplier-ordered { background: #e6f6f8; color: #0e7490; }
            .vk-status-select.status-shipped { border-left-color: #6d28d9; background-color: #f3eefe; }
            .vk-status-select.status-partial { border-left-color: #d97706; background-color: #fff4e5; }
            .vk-status-select.status-cancelled, .vk-status-select.status-failed, .vk-status-select.status-refunded { border-left-color: #c62828; background-color: #fbeeee; }
            tr.vk-status-changed td { background: #fff3c4 !important; }
            .vk-status-bar { position: fixed; z-index: 9999; left: 50%; bottom: 20px; transform: translateX(-50%); display: flex; align-items: center; gap: 10px; padding: 10px 14px; background: #1d2327; color: #fff; border-radius: 6px; box-shadow: 0 6px 24px rgba(0,0,0,.25); font-size: 14px; }
            .vk-status-bar[hidden] { display: none; }
        </style>';
    }
}
