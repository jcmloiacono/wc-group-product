/**
 * B2B PRODOTTI INTERNI – Tabla de hijos en single product page de productos 00_
 *
 * - Solo se activa cuando el producto actual tiene SKU que empieza por '00_'
 * - Renderiza una tabla con todos los productos hijos (mismo nombre, SKU sin 00_)
 * - Cada fila incluye: Cod., Codice Barra, Conf., Box, Riferimento, Prezzo, Aggiungi
 * - La columna "Aggiungi" tiene stepper (− / input / +) + botón "Aggiungi" vía AJAX
 * - Oculta el botón "Añadir al carrito" por defecto del 00_ (no se compra directo)
 * - Toast en éxito / error de add-to-cart
 */

if ( ! defined( 'ABSPATH' ) ) exit;


/* ============================================================
 * 1. OCULTAR "AÑADIR AL CARRITO" POR DEFECTO DEL 00_
 * ============================================================ */
add_action( 'woocommerce_single_product_summary', 'fbpi_remove_add_to_cart_for_parents', 1 );
if ( ! function_exists( 'fbpi_remove_add_to_cart_for_parents' ) ) {
function fbpi_remove_add_to_cart_for_parents() {
    global $product;
    if ( ! ( $product instanceof WC_Product ) ) return;
    $sku = (string) $product->get_sku();
    if ( strpos( $sku, '00_' ) === 0 ) {
        remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30 );
    }
}
}


/* ============================================================
 * 1.5. BODY CLASS PARA PRODUCTOS 00_ (usado por CSS para ocultar
 *       el botón "Preventivare" del plugin ELEX Request a Quote)
 * ============================================================ */
add_filter( 'body_class', 'fbpi_body_class_for_parents' );
if ( ! function_exists( 'fbpi_body_class_for_parents' ) ) {
function fbpi_body_class_for_parents( $classes ) {
    if ( ! is_product() ) return $classes;
    global $product;
    if ( ! ( $product instanceof WC_Product ) ) return $classes;
    $sku = (string) $product->get_sku();
    if ( strpos( $sku, '00_' ) === 0 ) {
        $classes[] = 'fbpi-is-parent';
    }
    return $classes;
}
}


/* ============================================================
 * 2. RENDERIZAR TABLA DE HIJOS EN SINGLE PRODUCT PAGE
 * ============================================================ */
add_action( 'woocommerce_single_product_summary', 'fbpi_render_children_on_single', 6 );
if ( ! function_exists( 'fbpi_render_children_on_single' ) ) {
function fbpi_render_children_on_single() {
    global $product;
    if ( ! ( $product instanceof WC_Product ) ) return;

    $sku = (string) $product->get_sku();
    if ( strpos( $sku, '00_' ) !== 0 ) return;

    global $wpdb;
    $parent_name = $product->get_name();
    $like_base   = '%' . $wpdb->esc_like( $parent_name ) . '%';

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

    if ( empty( $rows ) ) return;

    usort( $rows, function( $a, $b ) {
        $ta = $a->tag_name ?? '';
        $tb = $b->tag_name ?? '';
        if ( $ta === '' && $tb !== '' ) return  1;
        if ( $tb === '' && $ta !== '' ) return -1;
        $cmp = strnatcasecmp( $ta, $tb );
        return $cmp === 0 ? strnatcasecmp( $a->post_title, $b->post_title ) : $cmp;
    } );
    ?>

    <div class="fbpi-summary-wrap">
        <h3 class="fbpi-heading">Varianti di “<?php echo esc_html( $parent_name ); ?>”</h3>

        <div class="fbpi-table-scroll">
        <table class="fbpi-table">
            <thead>
                <tr>
                    <th style="width:11%">Cod.</th>
                    <th style="width:16%">Codice Barra</th>
                    <th style="width:8%;text-align:center">Conf.</th>
                    <th style="width:8%;text-align:center">Box</th>
                    <th style="text-align:center">Riferimento</th>
                    <th style="width:13%;text-align:center">Prezzo</th>
                    <th style="width:10%;text-align:center">Disp.</th>
                    <th style="width:20%;text-align:center">Aggiungi</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $rows as $v ) :
                $id = (int) $v->ID;
                $_lp = wc_get_product( $id );
                if ( ! $_lp ) continue;

                $sku_v = ( isset( $v->sku ) && $v->sku !== '' ) ? $v->sku : '#' . $id;
                $can_buy   = $_lp->is_purchasable();
                $stock_qty = $_lp->get_stock_quantity();

                $tiene_stock_fisico = ( $stock_qty !== null && $stock_qty > 0 );
                $is_backorder       = $can_buy && ! $tiene_stock_fisico && $_lp->backorders_allowed();
                $can_buy_oos        = $can_buy && ! $tiene_stock_fisico && ! $is_backorder;

                $barcode  = get_post_meta( $id, 'meta__product_barcode', true );
                if ( empty( $barcode ) ) {
                    $barcode = get_post_meta( $id, 'meta_product_barcode', true );
                }
                $libero_1 = get_post_meta( $id, 'meta_easyfatt_libero_1', true );
                $libero_2 = get_post_meta( $id, 'meta_easyfatt_libero_2', true );
                $libero_3 = get_post_meta( $id, 'meta_easyfatt_libero_3', true );

                $price_html = $_lp->get_price_html();
                if ( empty( $price_html ) ) $price_html = '–';

                $stock_qty_display = $stock_qty;
                if ( $stock_qty_display === null || $stock_qty_display === '' ) {
                    $stock_qty_display = $tiene_stock_fisico ? 'Disponibile' : '0';
                }

                $cart_url  = esc_url( $_lp->add_to_cart_url() );
                $btn_class = ( $tiene_stock_fisico && $can_buy ) ? 'fb2b-btn' : 'fb2b-btn-ordinabile';
            ?>
            <tr>
                <td class="fbpi-sku"><?php echo esc_html( $sku_v ); ?></td>
                <td style="color:#555"><?php echo esc_html( $barcode ); ?></td>
                <td class="fbpi-custom-field" style="text-align:center"><?php echo esc_html( $libero_1 ); ?></td>
                <td class="fbpi-custom-field" style="text-align:center"><?php echo esc_html( $libero_2 ); ?></td>
                <td class="fbpi-custom-field" style="text-align:center;font-weight:500;color:#1a2332">
                    <?php echo esc_html( $libero_3 ); ?>
                </td>
                <td style="text-align:center">
                    <span class="fbpi-price"><?php echo $price_html; ?></span>
                </td>
                <td class="fbpi-custom-field" style="text-align:center;font-weight:600;color:#1a2332">
                    <?php echo esc_html( $stock_qty_display ); ?>
                </td>
                <td style="text-align:center">
                    <?php if ( $tiene_stock_fisico && $can_buy || $is_backorder || $can_buy_oos ) : ?>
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
        </div>
    </div>
    <?php
}
}


/* ============================================================
 * 3. CSS – estilos de tabla, stepper, botón y toast
 * ============================================================ */
add_action( 'wp_head', 'fbpi_styles', 99 );
if ( ! function_exists( 'fbpi_styles' ) ) {
function fbpi_styles() {
    echo '<!-- fbpi styles -->';
    echo '<style id="fbpi-styles">';
    echo '.fbpi-summary-wrap{width:100%;margin:14px 0;clear:both;box-sizing:border-box}';
    echo '.fbpi-heading{font-size:15px;font-weight:700;color:#1a2332;margin:0 0 10px;padding-bottom:6px;border-bottom:2px solid #0b4074}';
    echo '.fbpi-table-scroll{width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch}';
    echo '.fbpi-table{min-width:680px;width:100%;border-collapse:collapse;font-size:11px;table-layout:fixed;background:#fff;border:1px solid #dde1e7;border-radius:6px;overflow:hidden;margin:0 0 14px}';
    echo '.fbpi-table thead tr{background:#0b4074}';
    echo '.fbpi-table th{padding:9px 10px;color:#fff;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.3px}';
    echo '.fbpi-table tbody tr{border-bottom:1px solid #eef0f3}';
    echo '.fbpi-table tbody tr:last-child{border-bottom:none}';
    echo '.fbpi-table tbody tr:hover{background:#f7f9fc}';
    echo '.fbpi-table td{padding:8px 10px;vertical-align:middle;color:#333}';
    echo '.fbpi-sku{color:#888;font-size:11px;word-break:break-all;font-family:monospace}';
    echo '.fbpi-name-link{text-decoration:none;color:#1a2332;font-weight:600}';
    echo '.fbpi-name-link:hover{color:#0b4074}';
    echo '.fbpi-price{font-weight:700;color:#1a6628;white-space:nowrap}';
    echo '.fbpi-price del{color:#aaa;font-size:11px;font-weight:400}';
    echo '.fbpi-custom-field{text-align:center;color:#555}';
    echo 'body.fbpi-is-parent .add_to_quote,body.fbpi-is-parent button.add_to_quote{display:none!important;visibility:hidden!important}';
    echo 'body.fbpi-is-parent .elex-raq-toast-container{display:none!important}';
    echo '.fb2b-stepper{display:inline-flex;align-items:center;margin:0 auto 5px;border:1px solid #dde1e7;border-radius:4px;overflow:hidden;height:28px;background:#fff}';
    echo '.fb2b-step-btn{width:24px;height:100%;background:#f5f7fa;border:0;font-size:14px;font-weight:700;color:#0b4074;cursor:pointer;line-height:1;padding:0;font-family:inherit}';
    echo '.fb2b-step-btn:hover{background:#e8eef5}';
    echo '.fb2b-qty-input{width:40px;height:100%;border:0;border-left:1px solid #dde1e7;border-right:1px solid #dde1e7;text-align:center;font-size:13px;font-weight:600;color:#1a2332;-moz-appearance:textfield;padding:0;background:#fff;box-sizing:border-box}';
    echo '.fb2b-qty-input::-webkit-outer-spin-button,.fb2b-qty-input::-webkit-inner-spin-button{-webkit-appearance:none;margin:0}';
    echo '.fb2b-qty-input:focus{outline:2px solid #0b4074;outline-offset:-2px}';
    echo '.fb2b-btn{padding:6px 14px!important;background:#0b4074!important;color:#fff!important;border-radius:4px!important;text-decoration:none!important;font-size:12px!important;font-weight:700!important;display:inline-block!important;line-height:1!important;border:none!important;cursor:pointer!important}';
    echo '.fb2b-btn:hover{background:#0d5898!important;color:#fff!important}';
    echo '.fb2b-btn-ordinabile{padding:6px 14px!important;background:#ffcc00!important;color:#000!important;border-radius:4px!important;text-decoration:none!important;font-size:12px!important;font-weight:700!important;display:inline-block!important;line-height:1!important;border:1px solid #e6b800!important;cursor:pointer!important}';
    echo '.fb2b-btn-ordinabile:hover{background:#e6b800!important;color:#000!important}';
    echo '.fb2b-out-icon{display:inline-block;width:28px;height:28px;background:#f5f5f5;color:#c62828;border-radius:4px;font-size:16px;line-height:28px;text-align:center;font-weight:700}';
    echo '.fb2b-add-btn{display:block;margin:0 auto}';
    echo '.fb2b-toast{position:fixed;top:24px;right:24px;background:#1a6628;color:#fff;padding:12px 20px;border-radius:6px;font-size:14px;font-weight:600;box-shadow:0 6px 16px rgba(0,0,0,.18);z-index:999999;opacity:0;transform:translateY(-20px);transition:opacity .25s,transform .25s;pointer-events:none;max-width:320px}';
    echo '.fb2b-toast.fb2b-toast-show{opacity:1;transform:translateY(0)}';
    echo '.fb2b-toast.fb2b-toast-error{background:#c62828}';
    echo '@media (max-width:680px){.fbpi-table{font-size:11px}.fbpi-table th,.fbpi-table td{padding:6px}.fb2b-stepper,.fb2b-add-btn{transform:scale(.95)}.fbpi-single-wrap{padding:0 10px}}';
    echo '</style>';
}
}


/* ============================================================
 * 4. JS – stepper, sync data-quantity, toast
 * ============================================================ */
add_action( 'wp_footer', 'fbpi_qty_script' );
if ( ! function_exists( 'fbpi_qty_script' ) ) {
function fbpi_qty_script() {
    if ( ! is_product() ) return;
    ?>
    <script>
    jQuery(function($){
        // Stepper +/-, actualiza también el data-quantity del botón hermano
        $(document).off('click.fb2b-step', '.fb2b-step-btn').on('click.fb2b-step','.fb2b-step-btn',function(){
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
        // Toast en éxito y error
        $(document.body).off('added_to_cart.fbpi wc_add_to_cart_error.fbpi').on('added_to_cart.fbpi',function(e,frag,hash,$btn){
            var q=($btn&&$btn.attr('data-quantity'))||1;
            fbpiToast('Aggiunto al carrello ('+q+' pz.)');
        });
        $(document.body).on('wc_add_to_cart_error.fbpi',function(){
            fbpiToast("Errore: impossibile aggiungere al carrello",true);
        });
        function fbpiToast(msg,err){
            var $t=$('.fb2b-toast');
            if(!$t.length) $t=$('<div class="fb2b-toast"/>').appendTo('body');
            $t.text(msg).toggleClass('fb2b-toast-error',!!err);
            $t.removeClass('fb2b-toast-show');
            $t[0].offsetWidth;
            $t.addClass('fb2b-toast-show');
            clearTimeout(window._fbpiToastT);
            window._fbpiToastT=setTimeout(function(){$t.removeClass('fb2b-toast-show')},2500);
        }
    });
    </script>
    <?php
}
}
