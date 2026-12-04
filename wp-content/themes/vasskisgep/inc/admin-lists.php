<?php

namespace VasskisgepTheme;

/**
 * Admin listák kényelmi funkciói (Dávid, 2026-11-09):
 *  – Termékkategóriák: szűrés gyártóra (a gyártó termékeit tartalmazó kategóriák, a szülőikkel együtt, hogy a fa
 *    megmaradjon), főágra, ingyenes szállításra és üres / nem üres kategóriára.
 *  – Terméklista: a legutóbbi szűrés (kategória, gyártó, készlet, keresés, oldal …) megmarad; a termék szerkesztése
 *    után a „Vissza a szűrt listához” gomb és a Termékek menüpont is oda visz vissza. Az „Összes” link alaphelyzetbe áll.
 */
class AdminLists {
    const LIST_META = 'vk_products_list_query';
    const CAT_FILTERS = [ 'vk_brand', 'vk_root', 'vk_free', 'vk_empty' ];

    private static $instance;
    static function get_instance(){
        if (is_null(self::$instance)){
            self::$instance = new self();
        }
        return self::$instance;
    }

    function __construct(){
        if (!is_admin()) return;
        add_filter('get_terms_args', [$this, 'category_filter_args'], 10, 2);
        add_action('admin_footer-edit-tags.php', [$this, 'category_filter_form']);
        add_action('load-edit.php', [$this, 'remember_or_restore_list']);
        // Kategóriák sorrendje számmal (Dávid, 2026-11-10: mint a régi adminban; a főág az alkategóriáival együtt mozog).
        add_filter('manage_edit-product_cat_columns', [$this, 'category_columns'], 20);
        add_filter('manage_product_cat_custom_column', [$this, 'category_column'], 10, 3);
        add_action('wp_ajax_vk_cat_order', [$this, 'ajax_category_order']);
        add_filter('edit_product_cat_per_page', function($n){ return (int)$n === 20 ? 400 : $n; });
        // Gép-kategória tartozékai (több is; a gyártói oldal típusválasztójában és a kategóriaoldalon látszanak).
        add_action('product_cat_edit_form_fields', [$this, 'accessory_fields'], 30);
        add_action('edited_product_cat', [$this, 'save_accessories']);
        // Gyártói oldal csempéinek sorrendje gyártónként (a márka szerkesztésénél).
        add_action('product_brand_edit_form_fields', [$this, 'brand_order_fields'], 20);
        add_action('edited_product_brand', [$this, 'save_brand_order']);
        // Gyártók sorrendje (Termékek → Gyártók „Sorrend” oszlop; Dávid, 2026-11-19).
        add_filter('manage_edit-product_brand_columns', [$this, 'brand_columns'], 20);
        add_filter('manage_product_brand_custom_column', [$this, 'brand_column'], 10, 3);
        add_action('wp_ajax_vk_brand_order', [$this, 'ajax_brand_order']);
        add_action('admin_footer-edit-tags.php', [$this, 'brand_order_script']);
        // Kategória: kiemelt akció a menüben / csak a gyártói oldalon.
        add_action('product_cat_edit_form_fields', [$this, 'special_fields'], 40);
        add_action('product_cat_add_form_fields', [$this, 'special_add_fields'], 40);
        add_action('edited_product_cat', [$this, 'save_special']);
        add_action('created_product_cat', [$this, 'save_special']);
        // Rendelés: telefonszám másolása a futárszolgálatokhoz (+36 nélkül, egybeírva).
        add_action('admin_footer', [$this, 'phone_copy_script']);
        // Táblázat a klasszikus szerkesztőben (termékleírás; Dávid, 2026-11-10): a TinyMCE 4 hivatalos table bővítménye
        // (assets/tinymce-table, LGPL, a WordPress TinyMCE 4.9.11-ével egyező verzió).
        add_filter('mce_external_plugins', function($plugins){
            $plugins['table'] = get_stylesheet_directory_uri().'/assets/tinymce-table/plugin.min.js';
            return $plugins;
        });
        add_filter('mce_buttons_2', function($buttons){
            if (!in_array('table', $buttons, true)) $buttons[] = 'table';
            return $buttons;
        });
        add_filter('tiny_mce_before_init', function($init){
            // A táblázat menü a sor végén magyarul is érthető legyen; új táblázat szegéllyel, teljes szélességben.
            $init['table_default_attributes'] = wp_json_encode([ 'border' => '1' ]);
            $init['table_default_styles'] = wp_json_encode([ 'width' => '100%', 'border-collapse' => 'collapse' ]);
            return $init;
        });
        // Termék szerkesztése: kereső a kategória-listában (Dávid, 2026-11-10).
        add_action('admin_footer-post.php', [$this, 'category_search_script']);
        // Kapcsolódó termékek (keresztértékesítés) és ajánlott termékek sorrendje húzással (Dávid, 2026-11-28: a régi
        // webshopban a kártyák jobbra-balra húzhatók voltak). A webshop a mentett sorrendben mutatja őket.
        add_action('admin_enqueue_scripts', function(){ $s = function_exists('get_current_screen') ? get_current_screen() : null; if ($s && $s->id === 'product') wp_enqueue_script('jquery-ui-sortable'); });
        add_action('admin_footer-post.php', [$this, 'linked_products_sort_script']);
        add_action('admin_footer-post-new.php', [$this, 'linked_products_sort_script']);
        add_action('admin_footer-post-new.php', [$this, 'category_search_script']);
        add_action('edit_form_top', [$this, 'back_button']);
    }

    private static function is_category_screen(){
        global $pagenow;
        return $pagenow === 'edit-tags.php' && ($_GET['taxonomy'] ?? '') === 'product_cat';
    }

    /* ---------- Termékkategóriák szűrése ---------- */

    /** A szűrőnek megfelelő kategóriák azonosítói (a szülőikkel), vagy null, ha nincs szűrés. */
    static function filtered_category_ids(){
        $brand = (int)($_GET['vk_brand'] ?? 0);
        $root = (int)($_GET['vk_root'] ?? 0);
        $free = !empty($_GET['vk_free']);
        $empty = sanitize_key($_GET['vk_empty'] ?? '');
        if (!$brand && !$root && !$free && !in_array($empty, [ 'yes', 'no' ], true)) return null;

        $all = get_terms([ 'taxonomy' => 'product_cat', 'hide_empty' => false, 'fields' => 'id=>parent', 'vk_unfiltered' => 1 ]);
        if (is_wp_error($all)) return null;
        $match = array_keys($all);
        if ($brand){
            global $wpdb;
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT tt2.term_id FROM {$wpdb->term_relationships} r1
                 JOIN {$wpdb->term_taxonomy} tt1 ON tt1.term_taxonomy_id = r1.term_taxonomy_id AND tt1.taxonomy = 'product_brand' AND tt1.term_id = %d
                 JOIN {$wpdb->term_relationships} r2 ON r2.object_id = r1.object_id
                 JOIN {$wpdb->term_taxonomy} tt2 ON tt2.term_taxonomy_id = r2.term_taxonomy_id AND tt2.taxonomy = 'product_cat'", $brand));
            $match = array_values(array_intersect($match, array_map('intval', $ids)));
        }
        if ($root){
            $match = array_values(array_filter($match, function($id) use ($root){ return $id === $root || in_array($root, array_map('intval', get_ancestors($id, 'product_cat')), true); }));
        }
        if ($free){
            $match = array_values(array_filter($match, function($id){ return get_term_meta($id, Shipping::FREE_TERM, true) === 'yes'; }));
        }
        if ($empty === 'yes' || $empty === 'no'){
            $counts = get_terms([ 'taxonomy' => 'product_cat', 'hide_empty' => false, 'fields' => 'id=>count', 'vk_unfiltered' => 1 ]);
            $match = array_values(array_filter($match, function($id) use ($counts, $empty){
                $n = (int)get_term_meta($id, 'product_count_product_cat', true) ?: (int)($counts[$id] ?? 0);
                return $empty === 'yes' ? $n === 0 : $n > 0;
            }));
        }
        // A fa megmaradjon: a találatok szülői is kellenek (a lista csak a szülő alatt mutatja a gyereket).
        $out = [];
        foreach($match as $id){
            $out[$id] = true;
            foreach(get_ancestors($id, 'product_cat') as $a) $out[(int)$a] = true;
        }
        return array_keys($out);
    }

    /** A kategórialista lekérdezése (csak a lista és a darabszáma: a „page” kulcsot csak a lista adja, a szülő-választó nem). */
    function category_filter_args($args, $taxonomies){
        if (!self::is_category_screen() || !empty($args['vk_unfiltered']) || (!isset($args['page']) && ($args['fields'] ?? '') !== 'count')) return $args;
        if (!in_array('product_cat', (array)$taxonomies, true)) return $args;
        $ids = self::filtered_category_ids();
        if ($ids === null) return $args;
        $args['include'] = $ids ?: [ 0 ];
        return $args;
    }

    function category_filter_form(){
        if (!self::is_category_screen()) return;
        $brands = taxonomy_exists('product_brand') ? get_terms([ 'taxonomy' => 'product_brand', 'hide_empty' => true, 'orderby' => 'name' ]) : [];
        $roots = get_terms([ 'taxonomy' => 'product_cat', 'parent' => 0, 'hide_empty' => false, 'orderby' => 'name', 'vk_unfiltered' => 1 ]);
        $brand = (int)($_GET['vk_brand'] ?? 0);
        $root = (int)($_GET['vk_root'] ?? 0);
        $empty = sanitize_key($_GET['vk_empty'] ?? '');
        $active = $brand || $root || !empty($_GET['vk_free']) || $empty !== '';
        ob_start();
        echo '<form method="get" class="vk-cat-filter"><input type="hidden" name="taxonomy" value="product_cat"><input type="hidden" name="post_type" value="product">';
        echo '<select name="vk_brand"><option value="">Gyártó szerint</option>';
        foreach(is_array($brands) ? $brands : [] as $b) echo '<option value="'.(int)$b->term_id.'"'.selected($brand, (int)$b->term_id, false).'>'.esc_html($b->name).'</option>';
        echo '</select> <select name="vk_root"><option value="">Főág szerint</option>';
        foreach(is_array($roots) ? $roots : [] as $r) echo '<option value="'.(int)$r->term_id.'"'.selected($root, (int)$r->term_id, false).'>'.esc_html($r->name).'</option>';
        echo '</select> <select name="vk_empty"><option value="">Termékszám</option><option value="no"'.selected($empty, 'no', false).'>Van terméke</option><option value="yes"'.selected($empty, 'yes', false).'>Üres kategória</option></select>';
        echo ' <label class="vk-cat-filter-free"><input type="checkbox" name="vk_free" value="1"'.checked(!empty($_GET['vk_free']), true, false).'> Ingyenes szállítás</label>';
        echo ' <button type="submit" class="button">Szűrés</button>';
        if ($active) echo ' <a class="button-link" href="'.esc_url(admin_url('edit-tags.php?taxonomy=product_cat&post_type=product')).'">Szűrés törlése</a>';
        echo '</form>';
        $form = ob_get_clean();
        ?>
        <style>
            .column-vk_order { width: 7rem; }
            .vk-cat-order { width: 4.2rem; }
            .vk-cat-order-of { margin-left: 4px; color: #646970; }
            .vk-cat-order.is-busy { opacity: .5; }
            .vk-cat-filter { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin: 0 0 8px; }
            .vk-cat-filter-free { display: inline-flex; align-items: center; gap: 4px; }
        </style>
        <script>
        (function(){
            var html = <?php echo wp_json_encode($form); ?>;
            var target = document.querySelector('#col-right .col-wrap form#posts-filter') || document.querySelector('#posts-filter');
            if (!target) return;
            var box = document.createElement('div');
            box.innerHTML = html;
            target.parentNode.insertBefore(box.firstChild, target);
        })();
        (function(){
            var nonce = <?php echo wp_json_encode(wp_create_nonce('vk_cat_order')); ?>;
            function save(input){
                var pos = parseInt(input.value, 10), old = parseInt(input.getAttribute('data-old'), 10);
                if (!pos || pos === old || input.classList.contains('is-busy')) return;
                input.classList.add('is-busy'); input.disabled = true;
                var body = new URLSearchParams({ action: 'vk_cat_order', nonce: nonce, term: input.getAttribute('data-term'), pos: pos });
                fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: body }).then(function(r){ return r.json(); }).then(function(r){
                    if (!r || !r.success){ alert((r && r.data && r.data.message) || 'Nem sikerült menteni.'); input.value = old; input.disabled = false; input.classList.remove('is-busy'); return; }
                    location.reload();
                }).catch(function(){ alert('Nem sikerült menteni (kapcsolati hiba).'); input.value = old; input.disabled = false; input.classList.remove('is-busy'); });
            }
            document.addEventListener('keydown', function(e){
                if (e.key === 'Enter' && e.target.classList && e.target.classList.contains('vk-cat-order')){ e.preventDefault(); save(e.target); }
            });
            document.addEventListener('change', function(e){ if (e.target.classList && e.target.classList.contains('vk-cat-order')) save(e.target); });
            // A sorban kattintás (Gyors szerkesztés stb.) ne nyíljon meg a mezőre kattintva.
            document.addEventListener('click', function(e){ if (e.target.classList && e.target.classList.contains('vk-cat-order')) e.stopPropagation(); }, true);
        })();
        </script>
        <?php
    }

    /* ---------- Kategóriák sorrendje ---------- */

    /** A szülő alatti kategóriák a megjelenítési sorrendben (a WooCommerce „order” mezője, azonosnál név szerint). */
    static function siblings($parent){
        $terms = get_terms([ 'taxonomy' => 'product_cat', 'parent' => (int)$parent, 'hide_empty' => false, 'vk_unfiltered' => 1 ]);
        if (is_wp_error($terms)) return [];
        usort($terms, function($a, $b){
            return [ (int)get_term_meta($a->term_id, 'order', true), $a->name ] <=> [ (int)get_term_meta($b->term_id, 'order', true), $b->name ];
        });
        return $terms;
    }

    function category_columns($columns){
        $out = [];
        foreach($columns as $key => $label){
            if ($key === 'name') $out['vk_order'] = 'Sorrend';
            $out[$key] = $label;
        }
        return $out;
    }

    function category_column($content, $column, $term_id){
        if ($column !== 'vk_order') return $content;
        static $positions = [];
        $term = get_term($term_id, 'product_cat');
        if (!$term || is_wp_error($term)) return $content;
        if (!isset($positions[$term->parent])){
            $positions[$term->parent] = [];
            foreach(self::siblings($term->parent) as $i => $t) $positions[$term->parent][(int)$t->term_id] = $i + 1;
        }
        $pos = $positions[$term->parent][(int)$term_id] ?? 0;
        $max = count($positions[$term->parent]);
        return '<input type="number" class="vk-cat-order" min="1" max="'.(int)$max.'" value="'.(int)$pos.'" data-term="'.(int)$term_id.'" data-old="'.(int)$pos.'" title="Sorszám a '.($term->parent ? 'szülő kategórián belül' : 'főágak között').' (1–'.(int)$max.'). Átírás után Enter: az alkategóriák vele együtt mozognak.">'
            .'<span class="vk-cat-order-of">/ '.(int)$max.'</span>';
    }

    function ajax_category_order(){
        $term_id = (int)($_POST['term'] ?? 0);
        $pos = (int)($_POST['pos'] ?? 0);
        if (!check_ajax_referer('vk_cat_order', 'nonce', false) || !current_user_can('manage_product_terms')) wp_send_json_error([ 'message' => 'Nincs jogosultság.' ], 403);
        $term = get_term($term_id, 'product_cat');
        if (!$term || is_wp_error($term) || $pos < 1) wp_send_json_error([ 'message' => 'Hibás adat.' ], 400);
        $ids = array_map(function($t){ return (int)$t->term_id; }, self::siblings($term->parent));
        $ids = array_values(array_diff($ids, [ $term_id ]));
        array_splice($ids, min($pos, count($ids) + 1) - 1, 0, [ $term_id ]);
        // A testvérek újraszámozása 0-tól (a WooCommerce húzásos rendezése is így tárolja).
        foreach($ids as $i => $id) update_term_meta($id, 'order', $i);
        if (function_exists('wc_delete_product_transients')) wc_delete_product_transients();
        wp_send_json_success([ 'position' => array_search($term_id, $ids, true) + 1 ]);
    }

    /* ---------- Gép-kategória tartozékai ---------- */

    /** A Tartozékok ág kategóriái (a legfinomabb szintig), behúzással. [term_id => címke] */
    private static function accessory_options(){
        $root = null;
        foreach(get_terms([ 'taxonomy' => 'product_cat', 'parent' => 0, 'hide_empty' => false, 'vk_unfiltered' => 1 ]) ?: [] as $t) if ($t->name === 'Tartozékok') $root = $t;
        if (!$root) return [];
        $out = [];
        $walk = function($parent, $depth) use (&$walk, &$out){
            foreach(self::siblings($parent) as $t){
                $out[(int)$t->term_id] = str_repeat('— ', $depth).$t->name;
                $walk($t->term_id, $depth + 1);
            }
        };
        $walk($root->term_id, 0);
        return $out;
    }

    function accessory_fields($term){
        $chain = array_reverse(get_ancestors($term->term_id, 'product_cat'));
        $root = $chain ? get_term($chain[0], 'product_cat') : $term;
        if ($root && !is_wp_error($root) && in_array($root->name, [ 'Tartozékok', 'Alkatrészek és karbantartás' ], true)) return;
        $current = array_map(function($t){ return (int)$t->term_id; }, Catalog::accessory_terms($term));
        $options = self::accessory_options();
        if (!$options) return;
        wp_nonce_field('vk_accessories', 'vk_accessories_nonce');
        echo '<tr class="form-field"><th scope="row">Tartozékok ehhez a géphez</th><td>';
        echo '<input type="search" class="vk-acc-search" placeholder="Keresés a tartozék-kategóriák között…" style="width:100%;max-width:420px;margin-bottom:6px">';
        echo '<div class="vk-acc-list" style="max-height:260px;overflow:auto;border:1px solid #dcdcde;padding:6px 10px;background:#fff;max-width:520px">';
        foreach($options as $id => $label){
            echo '<label style="display:block;margin:2px 0"><input type="checkbox" name="vk_accessories[]" value="'.(int)$id.'"'.checked(in_array($id, $current, true), true, false).'> '.esc_html($label).'</label>';
        }
        echo '</div><p class="description">A kiválasztott tartozék-kategóriák a gyártói oldalon ennek a gépnek a típusválasztójában és a kategória oldalán is csempeként látszanak (a sor végén). Egy tartozék-kategória több géphez is hozzáadható.</p>';
        echo '<input type="hidden" name="vk_accessories_present" value="1">';
        echo '<script>(function(){var i=document.querySelector(".vk-acc-search");if(!i)return;i.addEventListener("keydown",function(e){if(e.key==="Enter")e.preventDefault();});i.addEventListener("input",function(){var q=i.value.trim().toLowerCase();document.querySelectorAll(".vk-acc-list label").forEach(function(l){l.style.display=!q||l.textContent.toLowerCase().indexOf(q)!==-1||l.querySelector("input").checked?"block":"none";});});})();</script>';
        echo '</td></tr>';
    }

    function save_accessories($term_id){
        if (empty($_POST['vk_accessories_present']) || !isset($_POST['vk_accessories_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['vk_accessories_nonce'])), 'vk_accessories') || !current_user_can('manage_product_terms')) return;
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['vk_accessories'] ?? [])))));
        update_term_meta($term_id, Catalog::ACCESSORIES, $ids);
    }

    /* ---------- Gyártói oldal: csempék sorrendje gyártónként ---------- */

    function brand_order_fields($term){
        $groups = Catalog::brand_categories($term);
        if (count($groups) < 2) return;
        $mode = (string)get_term_meta($term->term_id, Catalog::TILE_MODE, true);
        echo '<tr class="form-field"><th scope="row">Kategória-csempék sorrendje<br><small style="font-weight:400">a gyártó oldalán</small></th><td>';
        wp_nonce_field('vk_tile_order', 'vk_tile_nonce');
        echo '<p><select name="vk_tile_mode" id="vk-tile-mode">'
            .'<option value=""'.selected($mode, '', false).'>A kategóriák sorrendje szerint (Termékek → Kategóriák)</option>'
            .'<option value="count"'.selected($mode, 'count', false).'>Termékszám szerint (a legtöbb terméket tartalmazó elöl)</option>'
            .'<option value="custom"'.selected($mode, 'custom', false).'>Egyedi sorrend (lent, számokkal)</option>'
            .'</select></p>';
        if (function_exists('wp_enqueue_media')) wp_enqueue_media();
        $own = (array)get_term_meta($term->term_id, Catalog::TILE_IMAGES, true);
        echo '<table class="widefat striped" style="max-width:720px"><thead><tr><th style="width:90px">Sorrend</th><th>Csempe</th><th style="width:70px">Termék</th><th style="width:200px">Kép</th></tr></thead><tbody>';
        $i = 0;
        foreach($groups as $gid => $g){
            $cat = get_term($gid, 'product_cat');
            if (!$cat || is_wp_error($cat)) continue;
            $i++;
            $set = (int)($own[$gid] ?? 0);
            $thumb = $g['image'] ? wp_get_attachment_image((int)$g['image'], [ 48, 48 ], false, [ 'style' => 'width:48px;height:48px;object-fit:contain;vertical-align:middle' ]) : '';
            echo '<tr><td><input type="number" min="1" name="vk_tile_order['.(int)$gid.']" value="'.$i.'" class="vk-tile-pos" style="width:70px"><input type="hidden" name="vk_tile_old['.(int)$gid.']" value="'.$i.'"></td><td>'.esc_html($cat->name).'</td><td>'.(int)$g['count'].'</td>'
                .'<td class="vk-tile-img"><span class="vk-tile-img-preview">'.$thumb.'</span> <input type="hidden" name="vk_tile_image['.(int)$gid.']" value="'.$set.'">'
                .'<button type="button" class="button button-small vk-tile-img-pick">'.($set ? 'Csere' : 'Kép választása').'</button>'
                .($set ? ' <button type="button" class="button-link vk-tile-img-clear">automatikus</button>' : ' <small style="color:#646970">automatikus</small>').'</td></tr>';
        }
        echo '</tbody></table><p class="description">A mostani sorrend látszik. Ha átírod a számokat, a sorrend „Egyedi” lesz; mentés: „Frissítés” lent. Ez csak ennél a gyártónál számít, a többi gyártó és a kategóriák sorrendje nem változik.<br>Kép: ha nem választasz, a rendszer a gyártó egyik termékének képét teszi a csempére (ez a termékek változásával cserélődhet); a választott kép marad.</p>';
        echo '<script>jQuery(function($){$(document).on("click",".vk-tile-img-pick",function(e){e.preventDefault();var td=$(this).closest("td");var f=wp.media({title:"Csempe képe",button:{text:"Kiválasztás"},library:{type:"image"},multiple:false});f.on("select",function(){var a=f.state().get("selection").first().toJSON();td.find("input").val(a.id);var u=(a.sizes&&a.sizes.thumbnail?a.sizes.thumbnail.url:a.url);td.find(".vk-tile-img-preview").html("<img src=\""+u+"\" style=\"width:48px;height:48px;object-fit:contain;vertical-align:middle\" alt=\"\">");td.find(".vk-tile-img-pick").text("Csere");});f.open();});$(document).on("click",".vk-tile-img-clear",function(e){e.preventDefault();var td=$(this).closest("td");td.find("input").val("0");td.find(".vk-tile-img-preview").html("");$(this).replaceWith("<small style=\"color:#646970\">automatikus (mentés után)</small>");});});</script>';
        echo '<script>document.addEventListener("input",function(e){if(e.target.classList&&e.target.classList.contains("vk-tile-pos")){var s=document.getElementById("vk-tile-mode");if(s)s.value="custom";}});</script>';
        echo '</td></tr>';
    }

    function save_brand_order($term_id){
        if (!isset($_POST['vk_tile_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['vk_tile_nonce'])), 'vk_tile_order') || !current_user_can('manage_product_terms')) return;
        if (isset($_POST['vk_tile_image'])){
            $images = [];
            foreach((array)$_POST['vk_tile_image'] as $gid => $image) if ((int)$image > 0) $images[(int)$gid] = (int)$image;
            if ($images) update_term_meta($term_id, Catalog::TILE_IMAGES, $images);
            else delete_term_meta($term_id, Catalog::TILE_IMAGES);
            if (function_exists('wp_cache_set_terms_last_changed')) wp_cache_set_terms_last_changed();
            Shop::flush_block_cache();
        }
        $mode = sanitize_key(wp_unslash($_POST['vk_tile_mode'] ?? ''));
        if (!in_array($mode, [ '', 'count', 'custom' ], true)) $mode = '';
        if ($mode === '') delete_term_meta($term_id, Catalog::TILE_MODE);
        else update_term_meta($term_id, Catalog::TILE_MODE, $mode);
        if ($mode === 'custom'){
            $positions = [];
            $i = 0;
            $old = (array)($_POST['vk_tile_old'] ?? []);
            foreach((array)($_POST['vk_tile_order'] ?? []) as $gid => $pos){
                $pos = max(1, (int)$pos);
                $was = (int)($old[$gid] ?? $pos);
                // Azonos számnál: a hátrébb tett elem a helyén lévő mögé, az előrébb tett elé kerül.
                $tie = $pos === $was ? 1 : ($pos > $was ? 2 : 0);
                $positions[(int)$gid] = [ $pos, $tie, $i++ ];
            }
            uasort($positions, function($a, $b){ return $a <=> $b; });
            update_term_meta($term_id, Catalog::TILE_ORDER, array_keys($positions));
        }
    }

    /* ---------- Gyártók sorrendje ---------- */

    function brand_columns($columns){
        $out = [];
        foreach($columns as $key => $label){
            if ($key === 'name') $out['vk_brand_order'] = 'Sorrend';
            $out[$key] = $label;
        }
        return $out;
    }

    function brand_column($content, $column, $term_id){
        if ($column !== 'vk_brand_order') return $content;
        static $positions = null;
        if ($positions === null){
            $positions = [];
            foreach(Catalog::sorted_brands(false) as $i => $b) $positions[(int)$b->term_id] = $i + 1;
        }
        $pos = $positions[(int)$term_id] ?? 0;
        $max = count($positions);
        return '<input type="number" class="vk-brand-order" min="1" max="'.(int)$max.'" value="'.(int)$pos.'" data-term="'.(int)$term_id.'" data-old="'.(int)$pos.'" style="width:64px" title="Sorszám a menü Gyártók fülén és a Gyártók oldalon (1–'.(int)$max.'). Átírás után Enter.">'
            .'<span style="color:#646970"> / '.(int)$max.'</span>';
    }

    function ajax_brand_order(){
        $term_id = (int)($_POST['term'] ?? 0);
        $pos = (int)($_POST['pos'] ?? 0);
        if (!check_ajax_referer('vk_brand_order', 'nonce', false) || !current_user_can('manage_product_terms')) wp_send_json_error([ 'message' => 'Nincs jogosultság.' ], 403);
        $term = get_term($term_id, 'product_brand');
        if (!$term || is_wp_error($term) || $pos < 1) wp_send_json_error([ 'message' => 'Hibás adat.' ], 400);
        $ids = array_map(function($t){ return (int)$t->term_id; }, Catalog::sorted_brands(false));
        $ids = array_values(array_diff($ids, [ $term_id ]));
        array_splice($ids, min($pos, count($ids) + 1) - 1, 0, [ $term_id ]);
        foreach($ids as $i => $id) update_term_meta($id, Catalog::BRAND_ORDER, $i + 1);
        Shop::flush_block_cache();
        MegaMenu::flush();
        wp_send_json_success([ 'position' => array_search($term_id, $ids, true) + 1 ]);
    }

    function brand_order_script(){
        if (($_GET['taxonomy'] ?? '') !== 'product_brand') return;
        ?>
        <style>.column-vk_brand_order { width: 7rem; } .vk-brand-order.is-busy { opacity: .5; }</style>
        <script>
        (function(){
            var nonce = <?php echo wp_json_encode(wp_create_nonce('vk_brand_order')); ?>;
            function save(input){
                var pos = parseInt(input.value, 10), old = parseInt(input.getAttribute('data-old'), 10);
                if (!pos || pos === old || input.classList.contains('is-busy')) return;
                input.classList.add('is-busy'); input.disabled = true;
                var body = new URLSearchParams({ action: 'vk_brand_order', nonce: nonce, term: input.getAttribute('data-term'), pos: pos });
                fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: body }).then(function(r){ return r.json(); }).then(function(r){
                    if (!r || !r.success){ alert((r && r.data && r.data.message) || 'Nem sikerült menteni.'); input.value = old; input.disabled = false; input.classList.remove('is-busy'); return; }
                    location.reload();
                }).catch(function(){ alert('Nem sikerült menteni (kapcsolati hiba).'); input.value = old; input.disabled = false; input.classList.remove('is-busy'); });
            }
            document.addEventListener('keydown', function(e){ if (e.key === 'Enter' && e.target.classList && e.target.classList.contains('vk-brand-order')){ e.preventDefault(); save(e.target); } });
            document.addEventListener('change', function(e){ if (e.target.classList && e.target.classList.contains('vk-brand-order')) save(e.target); });
            document.addEventListener('click', function(e){ if (e.target.classList && e.target.classList.contains('vk-brand-order')) e.stopPropagation(); }, true);
        })();
        </script>
        <?php
    }

    /* ---------- Kategória: kiemelt akció a menüben / csak a gyártói oldalon ---------- */

    function special_fields($term){
        $promo = get_term_meta($term->term_id, Catalog::PROMO, true) === 'yes';
        $until = (string)get_term_meta($term->term_id, Catalog::PROMO_UNTIL, true);
        $only = get_term_meta($term->term_id, Catalog::BRAND_ONLY, true) === 'yes';
        wp_nonce_field('vk_cat_special', 'vk_cat_special_nonce');
        echo '<tr class="form-field"><th scope="row">Kiemelt akció</th><td><label><input type="checkbox" name="vk_promo_menu" value="yes"'.checked($promo, true, false).'> Kiemelt akció a Termékek menüben</label>'
            .'<p><label>Eddig látszik: <input type="date" name="vk_promo_until" value="'.esc_attr($until).'" style="width:auto"></label></p>'
            .'<p class="description">A menü fülsorának végén narancs gombként látszik, ha van benne termék (a kategória képe, pl. az akció logója, a név előtt). Az akció végén vedd ki a pipát, vagy add meg a dátumot: utána magától eltűnik. A termékeket a terméklistában csoportos szerkesztéssel teheted bele.</p></td></tr>';
        echo '<tr class="form-field"><th scope="row">Csak gyártói oldal</th><td><label><input type="checkbox" name="vk_brand_only" value="yes"'.checked($only, true, false).'> Csak a gyártó oldalán látszik</label>'
            .'<p class="description">A menüben és a kategóriaoldalak csempéi között nem jelenik meg, a gyártó oldalán viszont csempe lesz belőle (pl. Cedrus: Lombfúvók és lombszívók).</p></td></tr>';
    }

    function special_add_fields(){
        wp_nonce_field('vk_cat_special', 'vk_cat_special_nonce');
        echo '<div class="form-field"><label><input type="checkbox" name="vk_promo_menu" value="yes"> Kiemelt akció a Termékek menüben</label><p>Narancs gombként a menü fülsorának végén, ha van benne termék (pl. Orange Week akció). Lejárat a szerkesztésnél adható meg.</p></div>';
    }

    function save_special($term_id){
        if (!isset($_POST['vk_cat_special_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['vk_cat_special_nonce'])), 'vk_cat_special') || !current_user_can('manage_product_terms')) return;
        if (!empty($_POST['vk_promo_menu'])) update_term_meta($term_id, Catalog::PROMO, 'yes'); else delete_term_meta($term_id, Catalog::PROMO);
        $until = sanitize_text_field(wp_unslash($_POST['vk_promo_until'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $until)) update_term_meta($term_id, Catalog::PROMO_UNTIL, $until); elseif (isset($_POST['vk_promo_until'])) delete_term_meta($term_id, Catalog::PROMO_UNTIL);
        if (isset($_POST['vk_promo_until'])){
            if (!empty($_POST['vk_brand_only'])) update_term_meta($term_id, Catalog::BRAND_ONLY, 'yes'); else delete_term_meta($term_id, Catalog::BRAND_ONLY);
        }
        MegaMenu::flush();
        Shop::flush_block_cache();
    }

    /* ---------- Termék szerkesztése: kapcsolódó termékek sorrendje ---------- */

    function linked_products_sort_script(){
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->id !== 'product') return;
        ?>
        <style>
            #crosssell_ids + .select2 .select2-selection__choice, #upsell_ids + .select2 .select2-selection__choice { cursor: move; }
            .vk-sort-hint { display: block; color: #646970; font-size: 12px; margin-top: 4px; }
        </style>
        <script>
        jQuery(function($){
            if (!$.fn.sortable) return;
            function sortable($select){
                var $box = $select.next('.select2-container').find('ul.select2-selection__rendered');
                if (!$box.length || $box.data('vkSortable')) return;
                $box.data('vkSortable', 1).sortable({
                    items: 'li.select2-selection__choice', tolerance: 'pointer', containment: 'parent',
                    stop: function(){
                        // Az <option>-ök sorrendje = a mentett sorrend (az űrlap ebben a sorrendben küldi).
                        $box.find('li.select2-selection__choice').each(function(){
                            var data = $(this).data('data') || {}, id = data.id, title = $.trim($(this).attr('title') || $(this).text().replace(/^×/, ''));
                            var $opt = id ? $select.find('option[value="' + id + '"]') : $select.find('option').filter(function(){ return $.trim($(this).text()) === title; });
                            if ($opt.length) $select.append($opt.first());
                        });
                    }
                });
                if (!$select.parent().find('.vk-sort-hint').length) $select.parent().append('<span class="vk-sort-hint">A sorrend húzással állítható; a termékoldalon ebben a sorrendben jelennek meg.</span>');
            }
            function init(){ sortable($('#crosssell_ids')); sortable($('#upsell_ids')); }
            init();
            $(document.body).on('wc-enhanced-select-init', init);
            $('#crosssell_ids, #upsell_ids').on('change', function(){ var $s = $(this); setTimeout(function(){ $s.next('.select2-container').find('ul.select2-selection__rendered').data('vkSortable', 0); sortable($s); }, 50); });
            setTimeout(init, 800);
        });
        </script>
        <?php
    }

    /* ---------- Termék szerkesztése: kategória-kereső ---------- */

    function category_search_script(){
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->id !== 'product') return;
        ?>
        <style>
            .vk-cat-search { width: 100%; margin: 4px 0 8px; }
            #product_catchecklist li.vk-hide { display: none; }
            #product_catchecklist li.vk-hit > label { background: #fff3c4; }
            #product_cat-all { max-height: 420px; }
        </style>
        <script>
        (function(){
            var box = document.getElementById('product_cat-all');
            var list = document.getElementById('product_catchecklist');
            if (!box || !list) return;
            var input = document.createElement('input');
            input.type = 'search'; input.className = 'vk-cat-search'; input.placeholder = 'Kategória keresése…';
            box.parentNode.insertBefore(input, box);
            var norm = function(t){ return (t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); };
            input.addEventListener('keydown', function(e){ if (e.key === 'Enter') e.preventDefault(); });
            input.addEventListener('input', function(){
                var q = norm(input.value.trim());
                var items = list.querySelectorAll('li');
                items.forEach(function(li){ li.classList.remove('vk-hide', 'vk-hit'); });
                if (!q) return;
                items.forEach(function(li){ li.classList.add('vk-hide'); });
                items.forEach(function(li){
                    var label = li.querySelector(':scope > label');
                    if (!label || norm(label.textContent).indexOf(q) === -1) return;
                    li.classList.add('vk-hit');
                    // A találat, a szülei és az alkategóriái látszanak.
                    li.classList.remove('vk-hide');
                    li.querySelectorAll('li').forEach(function(c){ c.classList.remove('vk-hide'); });
                    var p = li.parentElement;
                    while (p && p !== list){ if (p.tagName === 'LI') p.classList.remove('vk-hide'); p = p.parentElement; }
                });
            });
        })();
        </script>
        <?php
    }

    /* ---------- Rendelés: telefonszám másolása ---------- */

    function phone_copy_script(){
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || !in_array($screen->id, [ 'shop_order', 'edit-shop_order', 'woocommerce_page_wc-orders' ], true)) return;
        ?>
        <style>
            .vk-phone-copy { display: inline-flex; align-items: center; justify-content: center; width: 22px; height: 22px; margin-left: 6px; padding: 0; border: 1px solid #c3c4c7; border-radius: 4px; background: #fff; color: #2271b1; cursor: pointer; vertical-align: middle; }
            .vk-phone-copy:hover { border-color: #2271b1; }
            .vk-phone-copy.is-done { border-color: #00a32a; color: #00a32a; }
            .vk-phone-copy svg { width: 13px; height: 13px; }
        </style>
        <script>
        (function(){
            // +36 után egybeírva (pl. +36 30 304 1524 → 303041524); 06-tal kezdődőnél a 06 nélkül; külföldi számnál + és a számjegyek.
            function courierNumber(raw){
                var d = String(raw || '').replace(/[^\d+]/g, '');
                if (/^\+36/.test(d)) return d.slice(3);
                if (/^0036/.test(d)) return d.slice(4);
                if (/^36\d{8,9}$/.test(d)) return d.slice(2);
                if (/^06/.test(d)) return d.slice(2);
                return d;
            }
            var icon = '<svg viewBox="0 0 16 16" fill="none" aria-hidden="true"><rect x="5" y="5" width="9" height="9" rx="1.5" stroke="currentColor" stroke-width="1.5"/><path d="M3 11V3a1 1 0 0 1 1-1h7" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>';
            function copy(text, btn){
                var done = function(){ btn.classList.add('is-done'); btn.title = 'Másolva: ' + text; setTimeout(function(){ btn.classList.remove('is-done'); btn.title = 'Telefonszám másolása (+36 nélkül, egybeírva): ' + text; }, 1500); };
                if (navigator.clipboard && window.isSecureContext){ navigator.clipboard.writeText(text).then(done); return; }
                var t = document.createElement('textarea'); t.value = text; document.body.appendChild(t); t.select(); try { document.execCommand('copy'); done(); } catch(e){} t.remove();
            }
            function add(root){
                (root || document).querySelectorAll('a[href^="tel:"]').forEach(function(a){
                    if (a.dataset.vkCopy) return;
                    a.dataset.vkCopy = '1';
                    var num = courierNumber(a.getAttribute('href').slice(4) || a.textContent);
                    if (!num) return;
                    var b = document.createElement('button');
                    b.type = 'button'; b.className = 'vk-phone-copy'; b.innerHTML = icon;
                    b.title = 'Telefonszám másolása (+36 nélkül, egybeírva): ' + num;
                    b.addEventListener('click', function(e){ e.preventDefault(); e.stopPropagation(); copy(num, b); });
                    a.insertAdjacentElement('afterend', b);
                });
            }
            // E-mail cím másolása is (Dávid, 2026-11-11).
            function addMail(){
                document.querySelectorAll('a[href^="mailto:"]').forEach(function(a){
                    if (a.dataset.vkCopy || a.closest('#wpadminbar, .order_notes, .woocommerce-order-data__meta')) return;
                    a.dataset.vkCopy = '1';
                    var mail = decodeURIComponent(a.getAttribute('href').slice(7).split('?')[0]).trim();
                    if (!mail) return;
                    var b = document.createElement('button');
                    b.type = 'button'; b.className = 'vk-phone-copy'; b.innerHTML = icon;
                    b.title = 'E-mail cím másolása: ' + mail;
                    b.addEventListener('click', function(e){ e.preventDefault(); e.stopPropagation(); copy(mail, b); setTimeout(function(){ b.title = 'E-mail cím másolása: ' + mail; }, 1600); });
                    a.insertAdjacentElement('afterend', b);
                });
            }
            add(); addMail();
            new MutationObserver(function(){ add(); addMail(); }).observe(document.body, { childList: true, subtree: true });
        })();
        </script>
        <?php
    }

    /* ---------- Terméklista: a szűrés megmarad ---------- */

    /** A terméklista lekérdezése, a műveleti paraméterek nélkül. */
    private static function list_query(){
        $skip = [ 'action', 'action2', '_wpnonce', '_wp_http_referer', 'bulk_edit', 'post', 'ids', 'trashed', 'untrashed', 'deleted', 'locked', 'skipped', 'updated', 'message', 'vk_publish_done', 'vk_publish_mode', 'vk_free_done', 'vk_free_mode', 'vk_season_done', 'vk_list' ];
        $query = [];
        foreach($_GET as $key => $value){
            if (in_array($key, $skip, true) || is_array($value)) continue;
            $query[sanitize_key($key)] = sanitize_text_field(wp_unslash($value));
        }
        return $query;
    }

    function remember_or_restore_list(){
        if (($_GET['post_type'] ?? '') !== 'product' || !current_user_can('edit_products')) return;
        $user = get_current_user_id();
        $query = self::list_query();
        // A Termékek menüpont (paraméter nélkül) egy termék szerkesztése után a legutóbbi szűrt listára visz.
        $referer = (string)wp_get_referer();
        if (count($query) === 1 && empty($_GET['action']) && strpos($referer, 'post.php') !== false && $_SERVER['REQUEST_METHOD'] === 'GET'){
            $saved = get_user_meta($user, self::LIST_META, true);
            if (is_array($saved) && count($saved) > 1){
                wp_safe_redirect(add_query_arg(array_map('rawurlencode', $saved), admin_url('edit.php')));
                exit;
            }
        }
        update_user_meta($user, self::LIST_META, $query);
    }

    /** A termék szerkesztésekor: „Vissza a szűrt listához” (ha volt szűrés). */
    function back_button($post){
        if (!$post || $post->post_type !== 'product') return;
        $saved = get_user_meta(get_current_user_id(), self::LIST_META, true);
        if (!is_array($saved) || count($saved) <= 1) return;
        $url = add_query_arg(array_map('rawurlencode', $saved), admin_url('edit.php'));
        echo '<p class="vk-back-to-list" style="margin:8px 0 0"><a class="button" href="'.esc_url($url).'">← Vissza a szűrt terméklistához</a></p>';
    }
}
