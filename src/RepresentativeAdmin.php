<?php
namespace SMA;

use WP_User_Query;

/**
 * Class representativeDashboard
 */
class RepresentativeAdmin {

    /**
     * Class constructor
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function __construct() {
        add_filter( 'synergy_settings_sections', array( $this, 'render_representative_section' ) );
        add_filter( 'synergy_settings_fields', array( $this, 'render_representative_settings' ) );
        add_action( 'admin_menu', [$this, 'synergy_admin_page_menu'], 9998 );
        add_action('admin_enqueue_scripts', [$this, 'synergy_admin_custom_assets']);
        add_action( 'admin_bar_menu',  [$this, 'synergy_adminbar_child_menu_items']  , 999999 );
        $this->add_default_representative_permitted_admin_roles();
    }

    /**
     * Add store support section in synergy Settings
     *
     * @since 3.2.0
     *
     * @param array $sections
     *
     * @return array
     */
    public function render_representative_section( $sections ) {
        $sections[] = [
            'id'                   => 'synergy_representative_setting',
            'title'                => __( 'Representatives', 'synergy-ma-trans' ),
            'icon_url'             => SYNERGY_REPRESENTATIVE_ASSETS . '/images/representative.svg',
            'description'          => __( 'Representatives Settings', 'synergy-ma-trans' ),
            'settings_title'       => __( 'Representatives Settings', 'synergy-ma-trans' ),
            'settings_description' => __( 'You can configure how and where representative settings are displayed in your site.', 'synergy-ma-trans' ),
        ];

        return $sections;
    }

    /**
     * Add representative options on synergy Settings under General section
     *
     * @since 1.0.0
     *
     * @param array $settings_fields
     *
     * @return array
     */
    public function render_representative_settings( $settings_fields ) {
        $commission_types = [
            'flat'       => __( 'Flat', 'synergy-mv' ),
            'percentage' => __( 'Percentage', 'synergy-mv' ),
        ];
        $user_roles = synergy_user_roles();
        $settings_fields['synergy_representative_setting'] = [
            'representative_label' => [
                'name'    => 'representative_label',
                'desc'    => __( 'Default Representative label', 'synergy-ma-trans' ),
                'type'    => 'text',
                'label'   => __( 'Default Representative label', 'synergy-ma-trans' ),
                'default' => __( 'Representative', 'synergy-ma-trans' ),
                'tooltip' => __( 'Default Representative label', 'synergy-ma-trans' ),
            ],
            'representative_commission_type' => [
                'name'    => 'representative_commission_type',
                'desc'    => __( 'Default Representative Commission Type', 'synergy-ma-trans' ),
                'type'    => 'select',
                'options' => $commission_types,
                'label'   => __( 'Representative Commission Type', 'synergy-ma-trans' ),
                'default' => ['percentage'],
                'tooltip' => __( 'Default Representative Commission Type', 'synergy-ma-trans' ),
            ],
            'representative_commission' => [
                'name'    => 'representative_commission',
                'desc'    => __( 'Default Representative Commission', 'synergy-ma-trans' ),
                'type'    => 'number',
                'label'   => __( 'Default Representative Commission', 'synergy-ma-trans' ),
                'default' => '0',
                'tooltip' => __( 'Default Representative Commission', 'synergy-ma-trans' ),
            ],
            'representative_permitted_admin_roles' => [
                'name'    => 'representative_permitted_admins',
                'desc'    => __( 'Permitted Admin Roles for Products to sell by representatives', 'synergy-ma-trans' ) . '</br>' .implode('</br>', $user_roles),
                'type'    => 'repeatable',
                'label'   => __( 'Permitted Admin Roles', 'synergy-ma-trans' ),
                'tooltip' => __( 'Permitted Admin Roles for Products to sell by representatives', 'synergy-ma-trans' ),
            ]
        ];

        return $settings_fields;
    }

    public function add_default_representative_permitted_admin_roles() {
//        $user_roles = synergy_user_roles();
        $option = get_option( 'synergy_representative_setting', [] );

        if ( empty( $option['representative_permitted_admin_roles'] ) ) {
//                [
//                    'id'       => 'role',
//                    'value'    => esc_html__( 'Role', 'synergy-ma-trans' ),
//                    'must_use' => true,
//                    'desc'     => esc_html__( '(This is must use item)', 'synergy-ma-trans' ),
//                ]
                $option['representative_permitted_admin_roles'][] =  [
                    'id'       => 'administrator',
                    'value'    => esc_html__( ucfirst('administrator'), 'synergy-ma-trans' ),
                    'must_use' => true,
                    'desc'     => esc_html__( '(This is must use item)', 'synergy-ma-trans' ),
                ];

            update_option( 'synergy_representative_setting', $option, false );
        }
    }

    function synergy_admin_custom_assets()
    {
        if ( isset($_GET["page"]) && in_array($_GET["page"], array(
                'representatives',
                'representative-verifications',
                'representative',
                'representative-data',
                'representatives-withdraw',
                'representatives-withdraw-edit',
                'representatives-withdraw-new',
                'representatives-product-settings',
                'synergy-systems'
            )) ) {


            wp_enqueue_style('bootstrap-css', SYNERGY_REPRESENTATIVE_ASSETS . '/css/bootstrap.rtl.min.css', 'jquery', '1.0.0', 'screen');
            wp_enqueue_style('representative-admin-css', SYNERGY_REPRESENTATIVE_ASSETS . '/css/representative-admin.css', '', '1.0.0', 'screen');
            wp_enqueue_script('bootstrap-js', SYNERGY_REPRESENTATIVE_ASSETS . '/js/bootstrap.min.js');
            wp_enqueue_script('bootstrap-json-js', SYNERGY_REPRESENTATIVE_ASSETS . '/js/jquery.serializejson.min.js');
            wp_enqueue_style('training_system_admin_jgrowl_css', SYNERGY_REPRESENTATIVE_ASSETS . '/css/jquery.jgrowl.min.css', false, '1.0.0', 'screen');
            wp_enqueue_script('training_system_admin_jgrowl_js', SYNERGY_REPRESENTATIVE_ASSETS . '/js/jquery.jgrowl.min.js');
            wp_enqueue_script('representative-js', SYNERGY_REPRESENTATIVE_ASSETS . '/js/representative.js');
            wp_localize_script(
                'representative-js',
                'synergy',
                array(
                    'wait'       => __( 'wait...', 'synergy-ma-trans' ),
                    'url' => admin_url('admin-ajax.php'),
                    'successText' => __( 'Success', 'synergy-ma-trans' ),
                    // REP-AUTH-1 (Phase 1.5, step 4): the state-changing
                    // representative AJAX endpoints now require this admin
                    // nonce, minted for the same action the verification
                    // list screens already use.
                    'security' => wp_create_nonce( 'synergy_rep_admin_nonce_action' ),
                )
            );

        }
    }

    function check_my_menu_item( $handle, $sub = false ){
        if( !is_admin() || (defined('DOING_AJAX') && DOING_AJAX) ) {
            return false;
        }
        global $menu, $submenu;
        $check_menu = $sub ? $submenu : $menu;
        if( empty( $check_menu ) ) {
            return false;
        }
        foreach( $check_menu as $k => $item ){
            if( $sub ){
                foreach( $item as $sm ){
                    if($handle == $sm[2]) {
                        return true;
                    }
                }
            } else {
                if( $handle == $item[2] ) {

                    return true;
                }
            }
        }
        return false;
    }

    function synergy_admin_page_menu() {
        global $CORE;
        $check_menu = $this->check_my_menu_item('synergy-systems', false);

        if($check_menu == false) {
            add_menu_page(
                esc_html__('Synergy Systems', 'synergy-ma-trans'),
                esc_html__('Synergy Systems', 'synergy-ma-trans'),
                'manage_options',
                "synergy-systems",
                [$this, 'admin_represetative_dashboard_page'],
                'dashicons-palmtree',
                28
            );
        }
        
        $notification_count = $this->get_waiting_representatives();
        add_submenu_page(
            'synergy-systems',
            esc_html__( 'Representatives' , 'synergy-ma-trans' ),
            esc_html__('Representatives', 'synergy-ma-trans' ),
            'manage_options',
            "representatives",
            [$this, 'admin_represetative_list_page'],
            10
        );
        add_submenu_page(
            'synergy-systems',
            esc_html__( 'Representative verifications' , 'synergy-ma-trans' ),
            $notification_count ? sprintf( esc_html__('Representative verifications', 'synergy-ma-trans' ) .'<span class="awaiting-mod">%d</span>', $notification_count ) : esc_html__('Representative verifications', 'synergy-ma-trans' ),
            'manage_options',
            "representative-verifications",
            [$this, 'admin_represetative_verifications_list_page'],
            12
        );

        add_submenu_page(
            'synergy-systems',
            esc_html__( 'Representative withdraw' , 'synergy-ma-trans' ),
            esc_html__('Representative withdraw', 'synergy-ma-trans' ),
            'manage_options',
            "representatives-withdraw",
            [$this, 'admin_represetative_withdraw_page'],
            14
        );

        add_submenu_page(
            'synergy-systems',
            esc_html__( 'Commisions' , 'synergy-ma-trans' ),
            esc_html__('Commisions', 'synergy-ma-trans' ),
            'manage_options',
            "representatives-product-settings",
            [$this, 'admin_represetative_product_settings_page'],
            16
        );

        add_submenu_page(
            'synergy-systems',
            esc_html__( 'Representative Data' , 'synergy-ma-trans' ),
            esc_html__('Representative Data ', 'synergy-ma-trans' ),
            'manage_options',
            "representative-data",
            [$this, 'admin_represetative_data_page'],
            18
        );

        add_submenu_page(
            'synergy1',
            esc_html__( 'Representative withdraw edit' , 'synergy-ma-trans' ),
            esc_html__('Representative withdraw edit', 'synergy-ma-trans' ),
            'manage_options',
            "representatives-withdraw-edit",
            [$this, 'admin_represetative_withdraw_edit_page'],
            20
        );

        add_submenu_page(
            'synergy1',
            esc_html__( 'Representative withdraw new' , 'synergy-ma-trans' ),
            esc_html__('Representative withdraw new', 'synergy-ma-trans' ),
            'manage_options',
            "representatives-withdraw-new",
            [$this, 'admin_represetative_withdraw_new_page'],
            22
        );

        add_submenu_page(
            'synergy-systems',
            esc_html__( 'Managemet Admin' , 'synergy-ma-trans' ),
            esc_html__('Managemet Admin', 'synergy-ma-trans' ),
            'manage_options',
            "management",
            [$this, 'admin_represetative_test_page'],
            24
        );

        add_submenu_page(
            'synergy-systems',
            esc_html__( 'Dashboard' , 'synergy-ma-trans' ),
            esc_html__( str_repeat('- ', 1) . 'Dashboard', 'synergy-ma-trans' ),
            'manage_options',
            "management#\/",
            [$this, 'admin_empty_page'],
            26
        );

        add_submenu_page(
            'synergy-systems',
            esc_html__( 'Plans' , 'synergy-ma-trans' ),
            esc_html__( str_repeat('- ', 1) . 'Plans', 'synergy-ma-trans' ),
            'manage_options',
            "management#\/plans",
            [$this, 'admin_empty_page'],
            28
        );

        add_submenu_page(
            'synergy-systems',
            esc_html__( 'Projects' , 'synergy-ma-trans' ),
            esc_html__( str_repeat('- ', 1) . 'Projects', 'synergy-ma-trans' ),
            'manage_options',
            "management#\/projects",
            [$this, 'admin_empty_page'],
            30
        );

        add_submenu_page(
            'synergy-systems',
            esc_html__( 'Contracts' , 'synergy-ma-trans' ),
            esc_html__( str_repeat('- ', 1) . 'contracts', 'synergy-ma-trans' ),
            'manage_options',
            "management#\/contracts",
            [$this, 'admin_empty_page'],
            32
        );

        add_submenu_page(
            'synergy-systems',
            esc_html__( 'Contractors' , 'synergy-ma-trans' ),
            esc_html__( str_repeat('- ', 1) . 'Contractors', 'synergy-ma-trans' ),
            'manage_options',
            "management#\/contractors",
            [$this, 'admin_empty_page'],
            34
        );

        

        add_submenu_page(
            'synergy-systems',
            esc_html__( 'Freelance Admin' , 'synergy-ma-trans' ),
            esc_html__('Freelance Admin', 'synergy-ma-trans' ),
            'manage_options',
            "freelance",
            [$this, 'admin_represetative_test_page'],
            36
        );

        add_submenu_page(
            'synergy-systems',
            esc_html__( 'Dashboard' , 'synergy-ma-trans' ),
            esc_html__( str_repeat('- ', 1) . 'Dashboard', 'synergy-ma-trans' ),
            'manage_options',
            "freelance#\/",
            [$this, 'admin_empty_page'],
            38
        );

        add_submenu_page(
            'synergy-systems',
            esc_html__( 'Labs' , 'synergy-ma-trans' ),
            esc_html__( str_repeat('- ', 1) . 'Labs', 'synergy-ma-trans' ),
            'manage_options',
            "freelance#\/projects",
            [$this, 'admin_empty_page'],
            42
        );

        add_submenu_page(
            'synergy-systems',
            esc_html__( 'Form' , 'synergy-ma-trans' ),
            esc_html__( str_repeat('- ', 1) . 'Form', 'synergy-ma-trans' ),
            'manage_options',
            "freelance#\/form",
            [$this, 'admin_empty_page'],
            42
        );

        add_submenu_page(
            'synergy-systems',
            esc_html__( 'Transitions' , 'synergy-ma-trans' ),
            esc_html__( str_repeat('- ', 1) . 'Transitions', 'synergy-ma-trans' ),
            'manage_options',
            "freelance#\/transitions",
            [$this, 'admin_empty_page'],
            44
        );

        add_submenu_page(
            'synergy1',
            esc_html__( 'Contractors' , 'synergy-ma-trans' ),
            esc_html__( str_repeat('- ', 1) . 'Contractors', 'synergy-ma-trans' ),
            'manage_options',
            "freelance#\/contractors",
            [$this, 'admin_empty_page'],
            46
        );

        // Note (Phase 1): dead Invoice submenu entries removed here — they
        // pointed at the retired unrelated scaffolding, never at this
        // plugin's representative functionality.

    }

    function admin_empty_page() {
        
    }

    function admin_represetative_dashboard_page() {
        include(SYNERGY_REPRESENTATIVE_VIEWS . '/admin/dashboard-grid.php');
    }

    function admin_represetative_withdraw_edit_page() {
        include(SYNERGY_REPRESENTATIVE_VIEWS . '/admin/withdraw-edit.php');
    }

    function admin_represetative_withdraw_new_page() {
        include(SYNERGY_REPRESENTATIVE_VIEWS . '/admin/withdraw-new.php');
    }

    function admin_represetative_list_page(){
        $myListTable = new RepresentativeList();
        $myListTable->prepare_items();
        include(SYNERGY_REPRESENTATIVE_VIEWS . '/admin/representatitve-list.php');
    }

    function admin_represetative_verifications_list_page(){
        $myListTable = new RepresentativeVerifyList();
        $myListTable->prepare_items();
        include(SYNERGY_REPRESENTATIVE_VIEWS . '/admin/representatitve-verify-list.php');
    }

    function admin_represetative_data_page(){
        include(SYNERGY_REPRESENTATIVE_VIEWS . '/admin/representative-data.php');
    }

    function admin_represetative_withdraw_page(){
        $statuses = get_withdraw_status_list();
        $myListTable = new RepresentativeWithdrawList();
        $myListTable->prepare_items();
        include(SYNERGY_REPRESENTATIVE_VIEWS . '/admin/withdraw-list.php');
    }

    function admin_represetative_product_settings_page(){
        include(SYNERGY_REPRESENTATIVE_VIEWS . '/admin/product_settings.php');
    }    

    function admin_represetative_test_page() {
        include(SYNERGY_REPRESENTATIVE_VIEWS . '/admin/test.php');
    }

    function synergy_adminbar_child_menu_items($wp_admin_bar){
        if(\is_admin() == false){
        $wp_admin_bar->add_node(array(
            'id' => 'synergy-system-dashboard',
            'title' => '<span class="ab-icon dashicons-before dashicons-palmtree"></span>'. __('Synergy Admin', 'synergy-ma-trans'),
            'meta'  => array( 'class' => 'admin-toolbar-editor' ),
            'href' => home_url().'/wp-admin/admin.php?page=synergy-systems',
        ));
    }

    return $wp_admin_bar;
    }

    function get_waiting_representatives(){
        global $wpdb;
        // B4 (Phase 1): the capability storage key respects the site's
        // table prefix instead of hardcoding 'wp_capabilities'.
        $args = array(
            'meta_query' => array(
                'relation' => 'AND',
                array(
                    'key'     => $wpdb->prefix . 'capabilities',
                    'value'   => 'representative',
                    'compare' => 'LIKE'
                ),
                array(
                    'relation' => 'OR',
                    array(
                        'key' => 'representative_personal_verify_status',
                        'value' => 'submitted',
                        'compare' => '='
                    ),
                    array(
                        'key' => 'representative_address_verify_status',
                        'value' => 'submitted',
                        'compare' => '='
                    ),
                ),
            ),
        );
        $wp_query = new WP_User_Query($args);
        return $wp_query->get_total();

    }
}
