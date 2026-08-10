/**
 * B2B SEARCH – FERRETERÍA v7.1 (Fix Integración de Precios por Rol / Sesión)
 *
 * Lógica híbrida:
 * - CASO A: Familia con padre 00_. Muestra la tabla con todos sus hijos ordenados por TAG.
 * - CASO B: Productos sin padre 00_. Agrupa por familia semántica y mata duplicados en loop.
 */

if ( ! defined( 'ABSPATH' ) ) exit;


/* ============================================================
 * HELPERS
 * ============================================================ */

/**
 * Ordenación natural por TAG para usort()
 */
if ( ! function_exists( 'fb2b_tag_natural_sort' ) ) {
function fb2b_tag_natural_sort( $a, $b ) {
    $tag_a = $a->tag_name ?? '';
    $tag_b = $b->tag_name ?? '';

    if ( $tag_a === '' && $tag_b !== '' ) return 1;
    if ( $tag_b === '' && $tag_a !== '' ) return -1;

    $cmp = strnatcasecmp( $tag_a, $tag_b );
    if ( $cmp === 0 ) {
        return strnatcasecmp( $a->post_title, $b->post_title );
    }
    return $cmp;
}
}

/**
 * Extrae la raíz del nombre del producto aislando medidas, diámetros y palabras clave de promo.
 */
if ( ! function_exists( 'fb2b_family_key' ) ) {
function fb2b_family_key( $title ) {
    $t = strtolower( trim( $title ) );
    
    // Limpieza de aditivos comerciales comunes
    $t = preg_replace( '/\barticolo\s+in\s+promo\b.*/i', '', $t );
    $t = preg_replace( '/\barticolo\b.*/i', '', $t );
    $t = preg_replace( '/\bpromo\s+sicilia\b.*/i', '', $t );

    // Romper por espacios y aislar términos numéricos, dimensiones (D., MT, X) o símbolos
    $words  = preg_split( '/\s+/', trim( $t ) );
    $family = [];
    
    foreach ( $words as $word ) {
        if ( preg_match( '/[\d°øØ\/xX]/', $word ) || in_array( $word, ['d.', 'd', 'mt', 'mt.'] ) ) {
            break;
        }
        $family[] = $word;
    }
    
    $key = trim( implode( ' ', $family ), " \t\n\r-_.,;()" );
    return $key ?: strtolower( trim( $title ) );
}
}


/* ============================================================
 * 1. FILTRADO AGRESIVO DE DUPLICADOS EN LA QUERY PRINCIPAL
 * ============================================================ */
add_action( 'pre_get_posts', 'fb2b_filter_search_query', 20 );

if ( ! function_exists( 'fb2b_filter_search_query' ) ) {
function fb2b_filter_search_query( WP_Query $query ) {
    if ( is_admin() || ! $query->is_main_query() || ! $query->is_search() ) return;

    global $wpdb;

    // Traemos el espectro de catálogo activo para indexarlo en memoria instantánea
    $all = $wpdb->get_results(
        "SELECT p.ID, p.post_title,
                MAX(CASE WHEN pm.meta_key = '_sku' THEN pm.meta_value END) AS sku
         FROM {$wpdb->posts} p
         LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_sku'
         WHERE p.post_type = 'product' AND p.post_status = 'publish'
         GROUP BY p.ID
         ORDER BY p.ID ASC"
    );

    if ( empty( $all ) ) return;

    $parent_map      = [];
    $ids_to_exclude  = [];
    $groups_captured = [];

    // Paso 1: Mapear estructuras organizadas por el ERP (Padres con SKU '00_')
    foreach ( $all as $prod ) {
        $sku = isset($prod->sku) ? (string) $prod->sku : '';
        if ( $sku !== '' && strpos( $sku, '00_' ) === 0 ) {
            $code = substr( $sku, 3 );
            $parent_map[ $code ] = (int) $prod->ID;
        }
    }

    // Paso 2: Filtrar los huérfanos sin duplicar filas base
    foreach ( $all as $prod ) {
        $sku = isset($prod->sku) ? (string) $prod->sku : '';

        if ( $sku !== '' && strpos( $sku, '00_' ) === 0 ) {
            continue;
        }

        $key = fb2b_family_key( $prod->post_title );

        if ( isset( $groups_captured[ $key ] ) ) {
            $ids_to_exclude[] = (int) $prod->ID;
        } else {
            $groups_captured[ $key ] = (int) $prod->ID;
        }
    }

    // Paso 3: Eliminar huérfanos que coincidan con familias estructuradas
    if ( ! empty( $parent_map ) ) {
        $parent_names = [];
        foreach ( $all as $prod ) {
            $sku = isset($prod->sku) ? (string) $prod->sku : '';
            if ( $sku !== '' && strpos( $sku, '00_' ) === 0 ) {
                $parent_names[ fb2b_family_key( $prod->post_title ) ] = true;
            }
        }
        foreach ( $all as $prod ) {
            $sku = isset($prod->sku) ? (string) $prod->sku : '';
            if ( strpos( $sku, '00_' ) !== 0 ) {
                $key = fb2b_family_key( $prod->post_title );
                if ( isset( $parent_names[ $key ] ) ) {
                    $ids_to_exclude[] = (int) $prod->ID;
                }
            }
        }
    }

    if ( ! empty( $ids_to_exclude ) ) {
        $existing = (array) $query->get( 'post__not_in' );
        $query->set( 'post__not_in', array_unique( array_merge( $existing, $ids_to_exclude ) ) );
    }
}
}


/* ============================================================
 * 1.5. EXTENDER BÚSQUEDA POR SKU (Código de Producto)
 * ============================================================ */
add_filter( 'posts_clauses', 'fb2b_extend_search_by_sku', 20, 2 );
if ( ! function_exists( 'fb2b_extend_search_by_sku' ) ) {
function fb2b_extend_search_by_sku( $clauses, $query ) {
    if ( is_admin() || ! $query->is_main_query() || ! $query->is_search() || empty( $query->get( 's' ) ) ) {
        return $clauses;
    }
    global $wpdb;

    $search_term = $wpdb->esc_like( $query->get( 's' ) );

    $clauses['join'] .= " LEFT JOIN {$wpdb->postmeta} fb2b_sku_ext ON {$wpdb->posts}.ID = fb2b_sku_ext.post_id AND fb2b_sku_ext.meta_key = '_sku' ";

    $clauses['where'] .= $wpdb->prepare(
        " OR ( fb2b_sku_ext.meta_value LIKE %s AND {$wpdb->posts}.post_type = 'product' AND {$wpdb->posts}.post_status = 'publish' )",
        '%' . $search_term . '%'
    );

    $clauses['distinct'] = 'DISTINCT';

    return $clauses;
}
}


/* ============================================================
 * 2. SETUP LAYOUT
 * ============================================================ */
add_action( 'wp', 'fb2b_setup_search_layout' );

if ( ! function_exists( 'fb2b_setup_search_layout' ) ) {
function fb2b_setup_search_layout() {
    if ( ! is_search() ) return;

    remove_action( 'woocommerce_after_shop_loop_item',       'woocommerce_template_loop_add_to_cart', 10 );
    remove_action( 'woocommerce_after_shop_loop_item_title', 'woocommerce_template_loop_price',       10 );

    add_action( 'woocommerce_after_shop_loop_item', 'fb2b_render_search_row', 5 );
    add_action( 'wp_head', 'fb2b_search_styles', 99 );
}
}


/* ============================================================
 * 3. CSS DE CONTROL E INTEGRIDAD VISUAL
 * ============================================================ */
if ( ! function_exists( 'fb2b_search_styles' ) ) {
function fb2b_search_styles() {
    echo '<!-- fb2b styles -->';
    echo '<style id="fb2b-styles">';
    echo 'body.search-results ul.products,.search-results ul.products{display:flex!important;flex-direction:column!important;width:100%!important;padding:0!important;margin:0!important;list-style:none!important}';
    echo 'body.search-results ul.products li.product{width:100%!important;max-width:100%!important;flex:0 0 100%!important;float:none!important;display:flex!important;flex-direction:row!important;align-items:flex-start!important;border:1px solid #dde1e7!important;border-radius:8px!important;padding:16px!important;margin:0 0 14px!important;background:#fff!important;box-sizing:border-box!important;box-shadow:0 1px 3px rgba(0,0,0,.06)!important}';
    echo 'body.search-results ul.products li.product.fb2b-duplicate{display:none!important}';
    echo '.fb2b-img-col{display:none!important;width:0;min-width:0;margin-right:18px;flex-shrink:0}';
    echo '.fb2b-img-link{display:block!important;width:100%;cursor:pointer}';
    echo '.fb2b-img-col img{width:100%!important;border-radius:6px;border:1px solid #eee;padding:5px;background:#fafafa;box-sizing:border-box;display:block!important}';
    echo '.fb2b-info-col{width:220px;min-width:220px;padding-right:18px;flex-shrink:0;box-sizing:border-box}';
    echo '.fb2b-product-title{font-size:13px;font-weight:700;color:#1a2332;text-transform:uppercase;line-height:1.4;margin-bottom:8px;display:block}';
    echo '.fb2b-product-link{text-decoration:none!important;color:#1a2332!important}';
    echo '.fb2b-product-link:hover .fb2b-product-title{color:#0b4074!important}';
    echo '.fb2b-brand-row{font-size:11px;color:#888;font-weight:700;text-transform:uppercase;margin-bottom:6px}';
    echo '.fb2b-brand-row span{color:#0b4074}';
    echo '.fb2b-family-code{font-size:10px;color:#bbb;font-family:monospace}';
    echo '.fb2b-variants-col{flex:1;min-width:0;border:1px solid #dde1e7;border-radius:6px;overflow:hidden}';
    echo '.fb2b-variants-col table{width:100%;border-collapse:collapse;font-size:12px;table-layout:fixed;margin:0}';
    echo '.fb2b-variants-col thead tr{background:#0b4074}';
    echo '.fb2b-variants-col th{padding:9px 10px;color:#fff;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.3px}';
    echo '.fb2b-variants-col tbody tr{border-bottom:1px solid #eef0f3}';
    echo '.fb2b-variants-col tbody tr:last-child{border-bottom:none}';
    echo '.fb2b-variants-col tbody tr:hover{background:#f7f9fc}';
    echo '.fb2b-variants-col td{padding:8px 10px;vertical-align:middle;color:#333}';
    echo '.fb2b-sku{color:#888;font-size:11px;word-break:break-all;font-family:monospace}';
    echo '.fb2b-custom-field{text-align:center;color:#555}';
    echo '.fb2b-price{font-weight:700;color:#1a6628;white-space:nowrap}';
    echo '.fb2b-price del{color:#aaa;font-size:11px;font-weight:400}';
    echo '.fb2b-btn{padding:6px 14px!important;background:#0b4074!important;color:#fff!important;border-radius:4px!important;text-decoration:none!important;font-size:14px!important;font-weight:700!important;display:inline-block!important;line-height:1!important;border:none!important;cursor:pointer!important}';
    echo '.fb2b-btn:hover{background:#0d5898!important;color:#fff!important}';
    echo '.fb2b-btn-ordinabile{padding:6px 14px!important;background:#ffcc00!important;color:#000!important;border-radius:4px!important;text-decoration:none!important;font-size:14px!important;font-weight:700!important;display:inline-block!important;line-height:1!important;border:1px solid #e6b800!important;cursor:pointer!important}';
    echo '.fb2b-btn-ordinabile:hover{background:#e6b800!important;color:#000!important}';
    echo '.fb2b-out-icon{display:inline-block;width:28px;height:28px;background:#f5f5f5;color:#c62828;border-radius:4px;font-size:16px;line-height:28px;text-align:center;font-weight:700}';
    echo '.fb2b-stepper{display:inline-flex;align-items:center;margin:0 auto 5px;border:1px solid #dde1e7;border-radius:4px;overflow:hidden;height:28px;background:#fff}';
    echo '.fb2b-step-btn{width:24px;height:100%;background:#f5f7fa;border:0;font-size:14px;font-weight:700;color:#0b4074;cursor:pointer;line-height:1;padding:0;font-family:inherit}';
    echo '.fb2b-step-btn:hover{background:#e8eef5}';
    echo '.fb2b-qty-input{width:40px;height:100%;border:0;border-left:1px solid #dde1e7;border-right:1px solid #dde1e7;text-align:center;font-size:13px;font-weight:600;color:#1a2332;-moz-appearance:textfield;padding:0;background:#fff;box-sizing:border-box}';
    echo '.fb2b-qty-input::-webkit-outer-spin-button,.fb2b-qty-input::-webkit-inner-spin-button{-webkit-appearance:none;margin:0}';
    echo '.fb2b-qty-input:focus{outline:2px solid #0b4074;outline-offset:-2px}';
    echo '.fb2b-add-btn{display:block;margin:0 auto;font-size:12px!important;padding:6px 10px!important}';
    echo '.fb2b-toast{position:fixed;top:24px;right:24px;background:#1a6628;color:#fff;padding:12px 20px;border-radius:6px;font-size:14px;font-weight:600;box-shadow:0 6px 16px rgba(0,0,0,.18);z-index:999999;opacity:0;transform:translateY(-20px);transition:opacity .25s,transform .25s;pointer-events:none;max-width:320px}';
    echo '.fb2b-toast.fb2b-toast-show{opacity:1;transform:translateY(0)}';
    echo '.fb2b-toast.fb2b-toast-error{background:#c62828}';
    echo '@media (max-width:680px){body.search-results ul.products li.product{flex-direction:column!important}.fb2b-info-col{width:100%;min-width:0;padding-right:0;margin-bottom:12px}.fb2b-img-col{width:100%;min-width:0;max-width:110px;margin:0 0 12px}}';
    echo '</style>';
}
}


/* ============================================================
 * 4. RENDERIZADO EN TABLA UNIFICADA
 * ============================================================ */
if ( ! function_exists( 'fb2b_render_search_row' ) ) {
function fb2b_render_search_row() {
    global $product;
    if ( ! ( $product instanceof WC_Product ) ) return;

    static $rendered_keys = [];

    $sku        = (string) $product->get_sku();
    $is_parent  = ( $sku !== '' && strpos( $sku, '00_' ) === 0 );
    $render_key = $is_parent ? $sku : fb2b_family_key( $product->get_name() );

    if ( isset( $rendered_keys[ $render_key ] ) ) {
        echo '<script>(function(){var items=document.querySelectorAll(".products .product");if(items.length)items[items.length-1].classList.add("fb2b-duplicate");})();</script>';
        return;
    }
    $rendered_keys[ $render_key ] = true;

    global $wpdb;

    // ---- CASO A: Padre Estructurado 00_ ----
    if ( $is_parent ) {
        $parent_name  = $product->get_name();
        $like_base    = '%' . $wpdb->esc_like( $parent_name ) . '%';

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT p.ID, p.post_title,
                    MAX(CASE WHEN pm.meta_key = '_sku' THEN pm.meta_value END) AS sku,
                    (SELECT t.name FROM {$wpdb->term_relationships} tr 
                     JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                     JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
                     WHERE tr.object_id = p.ID AND tt.taxonomy = 'product_tag' LIMIT 1) AS tag_name
             FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_sku'
             WHERE p.post_title LIKE %s
               AND p.post_type   = 'product'
               AND p.post_status = 'publish'
             GROUP BY p.ID
             HAVING sku IS NOT NULL AND sku != '' AND sku NOT LIKE '00\_%'
             LIMIT 500",
            $like_base
        ) );

        usort( $rows, 'fb2b_tag_natural_sort' );

    // ---- CASO B: Agrupación Dinámica de Huérfanos ----
    } else {
        $family_key = fb2b_family_key( $product->get_name() );
        $like       = '%' . $wpdb->esc_like( $family_key ) . '%';

        $candidates = $wpdb->get_results( $wpdb->prepare(
            "SELECT p.ID, p.post_title,
                    MAX(CASE WHEN pm.meta_key = '_sku' THEN pm.meta_value END) AS sku,
                    (SELECT t.name FROM {$wpdb->term_relationships} tr 
                     JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                     JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
                     WHERE tr.object_id = p.ID AND tt.taxonomy = 'product_tag' LIMIT 1) AS tag_name
             FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_sku'
             WHERE p.post_title LIKE %s
               AND p.post_type   = 'product'
               AND p.post_status = 'publish'
             GROUP BY p.ID
             HAVING sku IS NULL OR sku NOT LIKE '00\_%'
             LIMIT 400",
            $like
        ) );

        $rows = array_values( array_filter( $candidates, function( $v ) use ( $family_key ) {
            return fb2b_family_key( $v->post_title ) === $family_key;
        } ) );

        usort( $rows, 'fb2b_tag_natural_sort' );
    }

    $display_title = $is_parent
        ? $product->get_name()
        : strtoupper( fb2b_family_key( $product->get_name() ) );
    
    $product_permalink = esc_url( $product->get_permalink() );
    ?>

    <div class="fb2b-img-col">
        <a href="<?php echo $product_permalink; ?>" class="fb2b-img-link" title="<?php echo esc_attr( $display_title ); ?>">
            <?php echo $product->get_image( 'woocommerce_thumbnail' ); ?>
        </a>
    </div>

    <div class="fb2b-info-col">
        <a href="<?php echo $product_permalink; ?>" class="fb2b-product-link">
            <div class="fb2b-product-title"><?php echo esc_html( $display_title ); ?></div>
        </a>
        <?php if ( $is_parent ) : ?>
            <div class="fb2b-family-code"><?php echo esc_html( $sku ); ?></div>
        <?php endif; ?>
    </div>

    <div class="fb2b-variants-col">
        <?php if ( empty( $rows ) ) : ?>
            <p style="padding:14px; color:#888; font-size:12px; margin:0;">
                Nessuna variante trovata.
            </p>
        <?php else : ?>
        <table>
            <thead>
                <tr>
                    <th style="width:11%">Cod.</th>
                    <th style="width:16%">Codice Barra</th>
                    <th style="width:10%; text-align:center">Conf.</th>
                    <th style="width:10%; text-align:center">Box</th>
                    <th style="text-align:center">Riferimento</th>
                    <th style="width:13%; text-align:center">Prezzo</th>
                    <th style="width:10%;text-align:center">Disp.</th>
                    <th style="width:18%; text-align:center">Aggiungi</th>
                </tr>
            </thead>
            <tbody>
            <?php
            foreach ( $rows as $v ) :
                $id = (int) $v->ID;
                $_lp = wc_get_product( $id );
                if ( ! $_lp ) continue;

                $sku_v     = isset( $v->sku ) && $v->sku !== '' ? $v->sku : '#' . $id;
                $can_buy   = $_lp->is_purchasable();
                $stock_qty = $_lp->get_stock_quantity();
                
                $tiene_stock_fisico = ( $stock_qty !== null && $stock_qty > 0 );
                $is_backorder        = $can_buy && ! $tiene_stock_fisico && $_lp->backorders_allowed();
                $can_buy_oos         = $can_buy && ! $tiene_stock_fisico && ! $is_backorder;

                $barcode = get_post_meta($id, 'meta__product_barcode', true);
                if ( empty($barcode) ) {
                    $barcode = get_post_meta($id, 'meta_product_barcode', true);
                }

                $libero_1 = get_post_meta($id, 'meta_easyfatt_libero_1', true);
                $libero_2 = get_post_meta($id, 'meta_easyfatt_libero_2', true);
                $libero_3 = get_post_meta($id, 'meta_easyfatt_libero_3', true);

                $stock_qty_display = $stock_qty;
                if ( $stock_qty_display === null || $stock_qty_display === '' ) {
                    $stock_qty_display = $tiene_stock_fisico ? 'Disponibile' : '0';
                }

                // CORRECCIÓN CLAVE: Usar la API oficial de WooCommerce para respetar precios por rol/sesión
                $price_html = $_lp->get_price_html();
                if ( empty( $price_html ) ) {
                    $price_html = '–';
                }

                $cart_url = esc_url( $_lp->add_to_cart_url() );
            ?>
            <tr>
                <td class="fb2b-sku"><?php echo esc_html( $sku_v ); ?></td>
                <td style="color: #555;"><?php echo esc_html( $barcode ); ?></td>
                <td class="fb2b-custom-field"><?php echo esc_html( $libero_1 ); ?></td>
                <td class="fb2b-custom-field"><?php echo esc_html( $libero_2 ); ?></td>
                <td class="fb2b-custom-field" style="text-align:center; font-weight: 500; color:#1a2332;">
                    <?php echo esc_html( $libero_3 ); ?>
                </td>
                <td style="text-align:center">
                    <span class="fb2b-price"><?php echo $price_html; ?></span>
                </td>
                
                <td class="fbpi-custom-field" style="text-align:center;font-weight:600;color:#1a2332">
                    <?php echo esc_html( $stock_qty_display ); ?>
                </td>                

                <td style="text-align:center">
                    <?php if ( $tiene_stock_fisico && $can_buy || $is_backorder || $can_buy_oos ) :
                        $btn_class = ( $tiene_stock_fisico && $can_buy ) ? 'fb2b-btn' : 'fb2b-btn-ordinabile';
                    ?>
                        <div class="fb2b-stepper">
                            <button type="button" class="fb2b-step-btn" data-step="-1" aria-label="Diminuisci">−</button>
                            <input type="number" min="1" step="1" value="1"
                                   class="fb2b-qty-input" aria-label="Quantità">
                            <button type="button" class="fb2b-step-btn" data-step="1" aria-label="Aumenta">+</button>
                        </div>
                        <a href="<?php echo $cart_url; ?>"
                           class="<?php echo $btn_class; ?> add_to_cart_button ajax_add_to_cart fb2b-add-btn"
                           data-product_id="<?php echo $id; ?>"
                           data-quantity="1" rel="nofollow">Aggiungi</a>
                    <?php else : ?>
                        <span class="fb2b-out-icon">–</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    <?php
}
}


/* ============================================================
 * 5. COMPATIBILIDAD CON SOPORTE DE STOCK
 * ============================================================ */
add_filter( 'woocommerce_is_purchasable', 'fb2b_force_purchasable_if_backorder', 10, 2 );
if ( ! function_exists( 'fb2b_force_purchasable_if_backorder' ) ) {
function fb2b_force_purchasable_if_backorder( $purchasable, $product ) {
    if ( ! $product ) return $purchasable;
    if ( $product->backorders_allowed() ) return true;
    return $purchasable;
}
}

add_filter( 'woocommerce_add_to_cart_validation', 'fb2b_allow_backorder_add_to_cart', 10, 3 );
if ( ! function_exists( 'fb2b_allow_backorder_add_to_cart' ) ) {
function fb2b_allow_backorder_add_to_cart( $passed, $product_id, $quantity ) {
    $product = wc_get_product( $product_id );
    if ( $product && $product->backorders_allowed() ) {
        wc_clear_notices();
        return true;
    }
    return $passed;
}
}


/* ============================================================
 * 6. STEPPER DE CANTIDAD + TOAST PARA SEARCH B2B
 * ============================================================ */
add_action( 'wp_footer', 'fb2b_search_qty_script' );
if ( ! function_exists( 'fb2b_search_qty_script' ) ) {
function fb2b_search_qty_script() {
    if ( ! is_search() ) return;
    ?>
    <script>
    jQuery(function($){
        // Stepper +/-, actualiza también el data-quantity del botón hermano
        $(document).off('click', '.fb2b-step-btn').on('click.fb2b-step','.fb2b-step-btn',function(){
            var $b=$(this), step=parseInt($b.data('step'),10)||0,
                $i=$b.siblings('.fb2b-qty-input'),
                v=(parseInt($i.val(),10)||1)+step;
            v = v<1?1:v;
            $i.val(v);
            var $btn = $i.closest('td').find('.fb2b-add-btn');
            if ( !$btn.length ) $btn = $b.closest('td').find('.fb2b-add-btn');
            if ( $btn.length ) $btn.attr('data-quantity', v);
        });
        // Saneado del input y sincronizar el data-quantity para teclado/cambios manuales
        $(document).off('change.fb2b-input blur.fb2b-input', '.fb2b-qty-input').on('change.fb2b-input blur.fb2b-input','.fb2b-qty-input',function(){
            var $i = $(this);
            var v=parseInt($i.val(),10);
            v = isNaN(v)||v<1?1:v;
            $i.val(v);
            var $btn = $i.closest('td').find('.fb2b-add-btn');
            if ( !$btn.length ) $btn = $i.parent().siblings('.fb2b-add-btn');
            if ( $btn.length ) $btn.attr('data-quantity', v);
        });
        // Antes del clic (desktop/touch/pointer), copiar qty al data-quantity del botón
        $(document).off('mousedown.fb2b-add touchstart.fb2b-add pointerdown.fb2b-add', '.fb2b-add-btn').on('mousedown.fb2b-add touchstart.fb2b-add pointerdown.fb2b-add','.fb2b-add-btn',function(){
            var $b=$(this),
                qty=parseInt($b.siblings('.fb2b-stepper').find('.fb2b-qty-input').val(),10)||1;
            $b.attr('data-quantity',qty);
        });
        // Respaldo: al hacer click también sincronizamos (por compatibilidad)
        $(document).off('click.fb2b-add', '.fb2b-add-btn').on('click.fb2b-add','.fb2b-add-btn',function(){
            var $b=$(this),
                qty=parseInt($b.attr('data-quantity'),10) || (parseInt($b.siblings('.fb2b-stepper').find('.fb2b-qty-input').val(),10)||1);
            $b.attr('data-quantity',qty);
        });
        // Toast en éxito y error (WooCommerce refresca el contador vía fragments)
        $(document.body).off('added_to_cart.fb2b wc_add_to_cart_error.fb2b').on('added_to_cart.fb2b',function(e,frag,hash,$btn){
            var q=($btn&&$btn.attr('data-quantity'))||1;
            fb2bToast('Aggiunto al carrello ('+q+' pz.)');
        });
        $(document.body).on('wc_add_to_cart_error.fb2b',function(){
            fb2bToast("Errore: impossibile aggiungere al carrello",true);
        });
        function fb2bToast(msg,err){
            var $t=$('.fb2b-toast');
            if(!$t.length) $t=$('<div class="fb2b-toast"/>').appendTo('body');
            $t.text(msg).toggleClass('fb2b-toast-error',!!err);
            $t.removeClass('fb2b-toast-show');
            $t[0].offsetWidth;
            $t.addClass('fb2b-toast-show');
            clearTimeout(window._fb2bToastT);
            window._fb2bToastT=setTimeout(function(){$t.removeClass('fb2b-toast-show')},2500);
        }
    });
    </script>
    <?php
}
}


/* ============================================================
 * 7. OCULTAR STOCK BADGE Y PRECIO EN PRODUCTOS PADRE 00_
 * ============================================================ */

/**
 * Devuelve string vacío en woocommerce_get_stock_html cuando el SKU empieza por '00_'.
 * Neutraliza el badge "Agotado" / "In stock" en la página individual y en cualquier
 * otro contexto donde WooCommerce renderice el HTML de stock.
 */
add_filter( 'woocommerce_get_stock_html', 'fb2b_hide_stock_html_for_parents', 10, 2 );
if ( ! function_exists( 'fb2b_hide_stock_html_for_parents' ) ) {
function fb2b_hide_stock_html_for_parents( $html, $product ) {
    if ( ! $product ) return $html;
    $sku = (string) $product->get_sku();
    if ( $sku !== '' && strpos( $sku, '00_' ) === 0 ) {
        return '';
    }
    return $html;
}
}

/**
 * Elimina el precio del summary de la página individual cuando el SKU empieza por '00_'.
 */
add_action( 'woocommerce_single_product_summary', 'fb2b_hide_price_for_parents', 1 );
if ( ! function_exists( 'fb2b_hide_price_for_parents' ) ) {
function fb2b_hide_price_for_parents() {
    global $product;
    if ( ! ( $product instanceof WC_Product ) ) return;
    $sku = (string) $product->get_sku();
    if ( $sku !== '' && strpos( $sku, '00_' ) === 0 ) {
        remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_price', 10 );
    }
}
}