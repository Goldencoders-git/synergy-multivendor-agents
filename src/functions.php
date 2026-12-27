<?php


/**
 *
 * @since 1.0.0
 *
 * @param string $name
 * @param array  $args
 *
 * @return void
 */
function synergy_representative_get_template( $name, $args = [] ) {
    synergy_get_template( "$name.php", $args );
}

function synergy_get_template( $template_name, $args = [] ) {
    if ( $args && is_array( $args ) ) {
        extract( $args ); // phpcs:ignore
    }

    $located = SYNERGY_REPRESENTATIVE_VIEWS.'/'.$template_name;
    // var_dump($located);wp_die();
    if ( ! file_exists( $located ) ) {
        _doing_it_wrong( __FUNCTION__, sprintf( '<code>%s</code> does not exist.', esc_html( $located ) ), '2.1' );

        return;
    }

    //do_action( 'synergy_before_template_part', $template_name, $template_path, $located, $args );

    include $located;

    //do_action( 'synergy_after_template_part', $template_name, $template_path, $located, $args );
}

function synergy_is_representative_enabled( $user_id ) {
    $selling = get_user_meta( $user_id, 'synergy_enable_selling', true );

    if ( $selling === 'yes' ) {
        return true;
    }

    return false;
}

/* =========================================================================
 * Global helpers (Phase 1 repair).
 *
 * These helpers were referenced across the representative module and its
 * templates but had no definition in this plugin (they had drifted to the
 * retired parent-suite implementation). Every implementation below is
 * derived from surviving in-repo evidence, not invented:
 *  - synergy_get_option: field-keyed option groups; contract fixed by
 *    RepresentativeAdmin::add_default_representative_permitted_admin_roles()
 *    (get_option/update_option('synergy_representative_setting', [...]) —
 *    one WP option per group whose array holds one entry per field key).
 *  - synergy_is_user_representative: role check for the 'representative'
 *    role added by Plugin::user_roles() and granted by
 *    synergy_user_update_to_representative() (mirrors the surrounding
 *    in_array( 'customer', (array) $user->roles, true ) style).
 *  - synergy_is_user_representative_active: the activation switch the
 *    admin AJAX handler RepresentativeAjax::process_represetative_status
 *    toggles with meta 'synergy_enable_selling' ("Activated/Deactivated
 *    successfully"); single-sourced with synergy_is_representative_enabled
 *    so there is exactly one meaning for "representative is enabled".
 *  - synergy_user_roles: the full WP role map (slug => readable name);
 *    consumed by RepresentativeAdmin to render the permitted-admin-roles
 *    choice list (implode of labels).
 *  - synergy_get_representative_base_url: page option
 *    'synergy_representative_pages' as written by setup_pages(); falls
 *    back to the WooCommerce my-account endpoint base.
 *  - getTarikh: the Shamsi-calendar factory used by the list tables and
 *    dashboard templates; SMA\Tarikh is the surviving implementation.
 * ========================================================================= */

if ( ! function_exists( 'synergy_get_option' ) ) {
    /**
     * Read a single field from a field-keyed option group.
     *
     * @param string $key     Field key inside the group array.
     * @param string $group   Option name of the field-keyed group.
     * @param mixed  $default Value when the group or the key is absent.
     *
     * @return mixed
     */
    function synergy_get_option( $key, $group, $default = false ) {
        $group_values = get_option( $group, [] );

        if ( ! is_array( $group_values ) ) {
            return $default;
        }

        return array_key_exists( $key, $group_values ) ? $group_values[ $key ] : $default;
    }
}

if ( ! function_exists( 'synergy_is_user_representative' ) ) {
    /**
     * Whether the user holds the representative role.
     *
     * @param int $user_id
     *
     * @return bool
     */
    function synergy_is_user_representative( $user_id ) {
        if ( null === $user_id || empty( $user_id ) ) {
            return false;
        }

        $user = get_userdata( $user_id );

        if ( ! $user ) {
            return false;
        }

        return in_array( 'representative', (array) $user->roles, true );
    }
}

if ( ! function_exists( 'synergy_is_user_representative_active' ) ) {
    /**
     * Whether the representative account is on the admin activation switch
     * (meta 'synergy_enable_selling' === 'yes'). Single-sourced with
     * synergy_is_representative_enabled().
     *
     * @param int $user_id
     *
     * @return bool
     */
    function synergy_is_user_representative_active( $user_id ) {
        return synergy_is_representative_enabled( $user_id );
    }
}

if ( ! function_exists( 'synergy_user_roles' ) ) {
    /**
     * Map of the installed WP roles (slug => readable name).
     *
     * @return array
     */
    function synergy_user_roles() {
        if ( function_exists( 'wp_roles' ) ) {
            $roles_object = wp_roles();
            if ( $roles_object && method_exists( $roles_object, 'get_names' ) ) {
                return (array) $roles_object->get_names();
            }
        }

        if ( class_exists( 'WP_Roles' ) ) {
            $roles_object = new WP_Roles();
            return (array) $roles_object->get_names();
        }

        return [];
    }
}

if ( ! function_exists( 'synergy_get_representative_base_url' ) ) {
    /**
     * Base URL of the representative dashboard page.
     *
     * Resolved from the page option written by setup_pages()
     * ('synergy_representative_pages' => [ 'representative' => page_id ]);
     * falls back to the WooCommerce my-account representative endpoint.
     *
     * @param int|null $user_id Kept for signature compatibility with the
     *                          surviving call site.
     *
     * @return string
     */
    function synergy_get_representative_base_url( $user_id = null ) {
        $pages   = get_option( 'synergy_representative_pages', [] );
        $page_id = ( is_array( $pages ) && isset( $pages['representative'] ) ) ? (int) $pages['representative'] : 0;

        if ( $page_id > 0 ) {
            $permalink = get_permalink( $page_id );
            if ( is_string( $permalink ) && '' !== $permalink ) {
                return $permalink;
            }
        }

        if ( function_exists( 'wc_get_page_permalink' ) ) {
            $my_account_url = wc_get_page_permalink( 'myaccount' );
            if ( is_string( $my_account_url ) && '' !== $my_account_url ) {
                return trim( $my_account_url, '/' ) . '/representative';
            }
        }

        if ( function_exists( 'home_url' ) ) {
            return home_url( '/representative' );
        }

        return '/representative';
    }
}

if ( ! function_exists( 'getTarikh' ) ) {
    /**
     * Shamsi calendar factory (call sites use the fluent
     * getTarikh()->tarikhshamsi( ... ) form).
     *
     * @return \SMA\Tarikh
     */
    function getTarikh() {
        if ( ! class_exists( '\SMA\Tarikh' ) ) {
            require_once SYNERGY_REPRESENTATIVE_INCLUDES . '/Tarikh.php';
        }

        return new \SMA\Tarikh();
    }
}

if ( ! function_exists( 'synergy_safe_list_orderby' ) ) {
    /**
     * Whitelisted ORDER BY column for list-table SQL (B4, Phase 1).
     *
     * List tables inject the admin's column-sort request straight into
     * SQL; only a column emitted by the table's own get_sortable_columns()
     * may be used, everything else answers the table's default column.
     *
     * @param array  $allowed_columns Allowed column names (from
     *                              the table's sortable map keys).
     * @param mixed  $raw             Raw $_GET orderby value.
     * @param string $default         Default column name.
     *
     * @return string
     */
    function synergy_safe_list_orderby( $allowed_columns, $raw, $default ) {
        $raw_value = is_string( $raw ) ? strtolower( trim( $raw ) ) : '';
        $allowed   = array_map( 'strtolower', (array) $allowed_columns );

        return in_array( $raw_value, $allowed, true ) ? $raw_value : $default;
    }
}

if ( ! function_exists( 'synergy_safe_list_order' ) ) {
    /**
     * Whitelisted ASC/DESC direction for list-table SQL (B4, Phase 1).
     *
     * @param mixed  $raw     Raw $_GET order value.
     * @param string $default Default direction (normalized to ASC/DESC).
     *
     * @return string
     */
    function synergy_safe_list_order( $raw, $default = 'DESC' ) {
        $raw_value = is_string( $raw ) ? strtoupper( trim( $raw ) ) : '';
        if ( in_array( $raw_value, array( 'ASC', 'DESC' ), true ) ) {
            return $raw_value;
        }

        $default_value = is_string( $default ) ? strtoupper( trim( $default ) ) : '';
        return in_array( $default_value, array( 'ASC', 'DESC' ), true ) ? $default_value : 'DESC';
    }
}

/**
 * Get page permalink based on context
 *
 * @param string $page
 * @param string $context
 * @param string $subpage
 *
 * @return string url of the page
 */
function synergy_get_page_url( $page, $context = 'synergy', $subpage = '' ) {
    if ( $context === 'woocommerce' ) {
        $page_id = wc_get_page_id( $page );
    } 

    $url = get_permalink( $page_id );

    return apply_filters( 'synergy_get_page_url', $url, $page_id, $context, $subpage );
}

function synergy_is_user_seller( $user_id ) {
    if ( ! user_can( $user_id, 'synergyAgent' ) ) {
        return false;
    }

    return true;
}

function get_customer_total_completed_order($user_id = null) {
    if(is_null($user_id)){
        return 0;
    }
    // R-16 (HPOS): read orders through the WooCommerce CRUD/query API, which
    // works on both HPOS custom order tables and legacy post storage. The
    // previous get_posts() meta_key query skipped every order on HPOS sites.
    $total = 0;
    if ( function_exists( 'wc_get_orders' ) ) {
        $order_ids = wc_get_orders( array(
            'limit'    => -1,
            'customer' => (int) $user_id,
            'status'   => array( 'completed' ),
            'return'   => 'ids',
        ) );
        foreach ( (array) $order_ids as $order_id ) {
            $order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order_id ) : null;
            if ( $order ) {
                $total += (float) $order->get_total();
            }
        }
    }

    return $total;
}

function get_customer_total_hold_order($user_id = null) {
    if(is_null($user_id)){
        return 0;
    }
    // R-16 (HPOS): WooCommerce CRUD/query API (status slug 'on-hold').
    $total = 0;
    if ( function_exists( 'wc_get_orders' ) ) {
        $order_ids = wc_get_orders( array(
            'limit'    => -1,
            'customer' => (int) $user_id,
            'status'   => array( 'on-hold' ),
            'return'   => 'ids',
        ) );
        foreach ( (array) $order_ids as $order_id ) {
            $order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order_id ) : null;
            if ( $order ) {
                $total += (float) $order->get_total();
            }
        }
    }

    return $total;
}

function get_customer_total_processing_order($user_id = null) {
    if(is_null($user_id)){
        return 0;
    }
    // R-16 (HPOS): WooCommerce CRUD/query API (status slug 'processing').
    $total = 0;
    if ( function_exists( 'wc_get_orders' ) ) {
        $order_ids = wc_get_orders( array(
            'limit'    => -1,
            'customer' => (int) $user_id,
            'status'   => array( 'processing' ),
            'return'   => 'ids',
        ) );
        foreach ( (array) $order_ids as $order_id ) {
            $order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order_id ) : null;
            if ( $order ) {
                $total += (float) $order->get_total();
            }
        }
    }

    return $total;
}

function get_customer_total_commission($user_id = null) {
    if(is_null($user_id)){
        return 0;
    }

    /* Legacy withdraw retirement (2026-12-17): read the customer's completed
     * orders through wc_get_orders(), which works with both HPOS (custom
     * order tables, enabled on this site — get_posts on shop_order returns
     * nothing there) and legacy post storage. Same semantics: completed
     * orders of the customer only, summed with the existing commission
     * calculation, which is unchanged. */
    $total = 0;
    if ( function_exists( 'wc_get_orders' ) ) {
        $order_ids = wc_get_orders( array(
            'limit'    => -1,
            'customer' => (int) $user_id,
            'status'   => array( 'completed' ),
            'return'   => 'ids',
        ) );
        foreach ( (array) $order_ids as $order_id ) {
            $total += get_customer_order_commission( (int) $order_id );
        }
        return $total;
    }

    $customer_orders = get_posts( array(
        'numberposts' => - 1,
        'meta_key'    => '_customer_user',
        'meta_value'  => $user_id,
        'post_type'   => array( 'shop_order' ),
        'post_status' => array( 'wc-completed' ),
        'orderby' => array('post_date' => 'ASC')
    ) );

    foreach ( $customer_orders as $customer_order ) {
        $order = wc_get_order( $customer_order );
        $total += get_customer_order_commission($order->get_id());
    }

    return $total;
}

function get_customer_order_commission($order_id = null) {
    if(is_null($order_id)){
        return 0;
    }

    $order = wc_get_order($order_id);
    if ( ! $order ) {
        // Phase 1: crash guard — an unknown/deleted order id cannot produce
        // commission rows (previously a member-call fatal on false).
        return 0;
    }
    $items = $order->get_items();
    $total = 0;
    $vendor_permitted_roles = synergy_get_option( 'representative_permitted_admin_roles', 'synergy_representative_setting', [] );
    $vendor_permitted_role_array = [];
    if ( is_array( $vendor_permitted_roles ) ) {
        foreach ( $vendor_permitted_roles as $v ) {
            if ( isset( $v['id'] ) ) {
                $vendor_permitted_role_array[] = $v['id'];
            }
        }
    }
    $global_commision_type = synergy_get_option( 'representative_commission_type', 'synergy_representative_setting', 'administrator' );
    $vendor_commision_value = synergy_get_option( 'representative_commission', 'synergy_representative_setting', 'administrator' );
    $settings = get_option( 'representative-product-settings' );
    foreach ( $items as $item_id => $item ) {
        $product        = $item->get_product();
        if ( ! $product ) {
            // Deleted product: nothing can be attributed to the row.
            continue; // Phase 1: crash guard (member calls on false).
        }
        $product_cats  = wp_get_post_terms($product->get_id(), 'product_cat');
        $product_cat_id  = count($product_cats) > 0 ? $product_cats[0]->term_id : null;
        $vendor_id = get_post_field( 'post_author', $product->get_id() );
        $vendor = get_userdata( $vendor_id );
        $active_price   = $product->get_price(); // The product active raw price
        $regular_price  = $product->get_sale_price(); // The product raw sale price
        $sale_price     = $product->get_regular_price(); // The product raw regular price
        $product_name   = $item->get_name(); // Get the item name (product name)
        $item_quantity  = $item->get_quantity(); // Get the item quantity
        $item_subtotal  = $item->get_subtotal(); // Get the item line total non discounted
        $item_total     = $item->get_total(); // Get the item line total discounted
        ////// process category commision
        $row_total = 0;
        // Phase 1 (Bug C): the per-item setting is reset for EVERY item so a
        // categorized item's values can never leak into a later
        // uncategorized item, and an uncategorized first item never reads an
        // undefined variable.
        $setting = null;
        if ( $vendor && count(array_intersect($vendor->roles, $vendor_permitted_role_array )) > 0 ) {
            // Phase 1: $vendor may be false (deleted/absent author) — the
            // guard above fails closed to 0 rows instead of a fatal.
            if ( ! is_null( $product_cat_id ) ) {
                $setting = isset( $settings[ $product_cat_id ] ) ? $settings[ $product_cat_id ] : null;
            }
            if ( ! is_null( $setting ) ) {
                // Phase 1: missing keys are notice-safe; absent 'amount' /
                // 'min' collapse to 0 and absent 'type' to no-commission —
                // numerically identical to the pre-hardening loose-compare
                // outcome without the undefined-index warnings.
                $type = $setting['type'] ?? '';
                $amount = $setting['amount'] ?? 0;
                // Phase 1 (Bug A): the threshold key is 'min', not 'amount' —
                // reading 'amount' twice made the minimum threshold always
                // equal to the commission amount.
                $min = $setting['min'] ?? 0;

            } else {
                $type = $global_commision_type;
                $amount = $vendor_commision_value;
                $min = 0;
            }
            if($item_quantity > $min) {
                if ($type == 'percent' ) {
                    $row_total = $item_total * ($amount / 100);

                } elseif ($type == 'fixed') {
                    $row_total = $amount;
                }
            }
            $total += $row_total;
        }

    }

    return $total;
}

function get_customer_total_withdraws($user_id = null) {
    if(is_null($user_id)){
        return 0;
    }
    $withdraws = get_posts( array(
        'numberposts' => - 1,
        'meta_query' => array(
            'relation'    => 'AND',
            'representative_withdraw_user'    => array(
                'key' => 'representative_withdraw_user',
                'type'    => 'NUMBER',
                'compare' => '==',
                'value' =>  $user_id
            ),
            'representative_withdraw_status'   => array(
                'key'     => 'representative_withdraw_status',
                'type'    => 'NUMBER',
                'compare' => '==',
                'value' => 3
            ),
        ),
        'post_type'   => array( 'rep_withdraw_type' ),
        'post_status' => array( 'publish' ),
        'orderby' => array('post_date' => 'ASC')
    ) );

    $total = 0;
    foreach ( $withdraws as $withdraw ) {
        $amount = get_post_meta($withdraw->ID, 'representative_withdraw_amount', true);
        $total += $amount;
    }

    return $total;
}

function get_customer_processing_withdraws($user_id = null) {
    if(is_null($user_id)){
        return 0;
    }
    $withdraws = get_posts( array(
        'numberposts' => - 1,
        'meta_query' => array(
            'relation'    => 'AND',
            'representative_withdraw_user'    => array(
                'key' => 'representative_withdraw_user',
                'type'    => 'NUMBER',
                'compare' => '==',
                'value' =>  $user_id
            ),
            'representative_withdraw_status'   => array(
                'key'     => 'representative_withdraw_status',
                'type'    => 'NUMBER',
                'compare' => '<=',
                'value' => 2
            ),
        ),
        'post_type'   => array( 'rep_withdraw_type' ),
        'post_status' => array( 'publish' ),
        'orderby' => array('post_date' => 'ASC')
    ) );

    $total = 0;
    foreach ( $withdraws as $withdraw ) {
        $amount = get_post_meta($withdraw->ID, 'representative_withdraw_amount', true);
        $total += $amount;
    }

    return $total;
}

function get_representative_remain($user_id = null) {
    if(is_null($user_id)){
        return 0;
    }

    $total = get_customer_total_commission($user_id);
    $payment = get_customer_total_withdraws($user_id);

    return $total - $payment;
}

function get_representative_withdrawable_remain($user_id = null) {
    if(is_null($user_id)){
        return 0;
    }

    $total = get_customer_total_commission($user_id);
    $processing = get_customer_processing_withdraws($user_id);
    $payment = get_customer_total_withdraws($user_id);

    return $total - $processing - $payment;
}

function get_withdraw_status_list() {
    return [
        1 => __('Submited','synergy-ma-trans'),
        2 => __('Approved','synergy-ma-trans'),
        3 => __('Paid','synergy-ma-trans'),
        4 => __('Rejected','synergy-ma-trans')
    ];
}

function get_withdraw_status($key = null) {
    if(!is_null($key) && !empty($key)){
        $statuses = get_withdraw_status_list();
        return $statuses[$key];
    }
    return '---';
}

function setup_pages() {
    $meta_key = '_wp_page_template';

    // return if pages were created before
    $page_created = get_option( 'synergy_representative_page_created', false );

    if ( $page_created ) {
        return;
    }

    $pages = [
        [
            'post_title' => __( 'Representative Dashboard', 'synergy-mv' ),
            'slug'       => 'representative',
            'page_id'    => 'representative',
            'content'    => '',
        ],
    ];

    $synergy_page_settings = [];

    if ( $pages ) {
        foreach ( $pages as $page ) {
            $page_id = create_page( $page );

            if ( $page_id ) {
                $synergy_page_settings[ $page['page_id'] ] = $page_id;

                if ( isset( $page['child'] ) && count( $page['child'] ) > 0 ) {
                    foreach ( $page['child'] as $child_page ) {
                        $child_page_id = create_page( $child_page );

                        if ( $child_page_id ) {
                            $synergy_page_settings[ $child_page['page_id'] ] = $child_page_id;

                            wp_update_post(
                                [
                                    'ID'          => $child_page_id,
                                    'post_parent' => $page_id,
                                ]
                            );
                        }
                    }
                }
            }
        }
    }

    update_option( 'synergy_representative_pages', $synergy_page_settings );
    update_option( 'synergy_representative_page_created', true );
}

function create_page( $page ) {
    $meta_key = '_wp_page_template';
    $page_obj = get_page_by_path( $page['post_title'] );

    if ( ! $page_obj ) {
        $page_id = wp_insert_post(
            [
                'post_title'     => $page['post_title'],
                'post_name'      => $page['slug'],
                'post_content'   => $page['content'],
                'post_status'    => 'publish',
                'post_type'      => 'page',
                'comment_status' => 'closed',
            ]
        );

        if ( $page_id && ! is_wp_error( $page_id ) ) {
            if ( isset( $page['template'] ) ) {
                update_post_meta( $page_id, $meta_key, $page['template'] );
            }

            return $page_id;
        }
    }

    return false;
}

if ( ! function_exists( 'synergy_user_update_to_representative' ) ) {

    function synergy_user_update_to_representative( $user ) {
        if ( ! is_a( $user, WP_User::class ) || synergy_is_user_seller( $user->ID ) || synergy_is_user_representative( $user->ID ) ) {
            return;
        }

        // Preserve existing roles: only the plain "customer" role is removed.
        // Unrelated and privileged roles (administrator, shop_manager, ...)
        // are intentionally kept so conversion can never strip or escalate
        // them (SEC-005).
        if ( in_array( 'customer', (array) $user->roles, true ) ) {
            $user->remove_role( 'customer' );
        }

        // Add role
        $user->add_role( 'representative' );

        do_action( 'synergy_new_representative_created', $user->ID, [] );
    }
}


if ( ! function_exists( 'synergy_get_ir_states' ) ) {

    function synergy_get_ir_states() {
        return [
            'ADL'=>'اردبیل',
            'ESF'=>'اصفهان',
            'ABZ'=>'البرز',
            'ILM'=>'ایلام',
            'EAZ'=>'آذربایجان شرقی',
            'WAZ'=>'آذربایجان غربی',
            'BHR'=>'بوشهر',
            'THR'=>'تهران',
            'CHB'=>'چهارمحال و بختیاری',
            'SKH'=>'خراسان جنوبی',
            'RKH'=>'خراسان رضوی',
            'NKH'=>'خراسان شمالی',
            'KHZ'=>'خوزستان',
            'ZJN'=>'زنجان',
            'SMN'=>'سمنان',
            'SBN'=>'سیستان و بلوچستان',
            'FRS'=>'فارس',
            'GZN'=>'قزوین',
            'QHM'=>'قم',
            'KRD'=>'کردستان',
            'KRN'=>'کرمان',
            'KRH'=>'کرمانشاه',
            'KBD'=>'کهگیلویه و بویراحمد',
            'GLS'=>'گلستان',
            'GIL'=>'گیلان',
            'LRS'=>'لرستان',
            'MZN'=>'مازندران',
            'MKZ'=>'مرکزی',
            'HRZ'=>'هرمزگان',
            'HDN'=>'همدان',
            'YZD'=>'یزد'
        ];
    }
}

function get_state_by_code($code){
    $states = synergy_get_ir_states();
    return $states[$code] ?? '0';
}

/* Note (Phase 1): the dead withdraw-method registration scaffold
 * (`synergy_withdraw_register_methods` / `synergy_withdraw_method_bank`)
 * was removed here. It had zero callers in the tree (no hook, no
 * autoload, no runtime reference) and `synergy_withdraw_method_bank`
 * was never implemented; the withdrawal flow uses its own helpers.
 */

/**
 * Function current_datetime() compatibility for wp version < 5.3
 *
 * @since 3.1.1
 *
 * @return DateTimeImmutable
 */
function synergy_current_datetime() {
    if ( function_exists( 'current_datetime' ) ) {
        return current_datetime();
    }

    return new DateTimeImmutable( 'now', synergy_wp_timezone() );
}

/**
 * Function wp_timezone() compatibility for wp version < 5.3
 *
 * @since 3.1.1
 *
 * @return DateTimeZone
 */
function synergy_wp_timezone() {
    if ( function_exists( 'wp_timezone' ) ) {
        return wp_timezone();
    }

    return new DateTimeZone( synergy_wp_timezone_string() );
}

/**
 * Function wp_timezone_string() compatibility for wp version < 5.3
 *
 * @since 3.1.1
 *
 * @return string
 */
function synergy_wp_timezone_string() {
    if ( function_exists( 'wp_timezone_string' ) ) {
        return wp_timezone_string();
    }

    $timezone_string = get_option( 'timezone_string' );

    if ( $timezone_string ) {
        return $timezone_string;
    }

    $offset  = (float) get_option( 'gmt_offset' );
    $hours   = (int) $offset;
    $minutes = ( $offset - $hours );

    $sign      = ( $offset < 0 ) ? '-' : '+';
    $abs_hour  = abs( $hours );
    $abs_mins  = abs( $minutes * 60 );
    $tz_offset = sprintf( '%s%02d:%02d', $sign, $abs_hour, $abs_mins );

    return $tz_offset;
}

/*
 * SEC-018 remediation note (Phase 1.5): the global capability grant that used
 * to live at this site (a global user_has_cap filter registration whose
 * callback "set_user_cap" granted manage_woocommerce to every manage_options
 * holder) was REMOVED on 2026-10-28. A capability holder must not receive
 * manage_woocommerce implicitly merely by holding manage_options: the
 * customers/bot REST gates of this plugin (CustomersApi, UpdateProductByBotApi)
 * and every other manage_woocommerce-gated surface must be reached only by
 * users (or roles) that legitimately hold that capability (shop_manager,
 * WooCommerce-managed administrator caps). Explicit capability grants for this
 * plugin's own integration surface are made at runtime by
 * SMA\Plugin::user_roles() (synergyAgent + synergy_view_* caps), which is and
 * remains unaffected. See tests/security-phase1-static.php (SEC-018 assertions)
 * and tests/integration/CapabilityGrantTest.php (behavioral regression).
 */
