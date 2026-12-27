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
        // D-07: seed the defaults ONCE, on first use. A present option is
        // never rewritten — an administrator who clears the role list keeps
        // that decision, and no write happens on ordinary admin requests.
        $existing = get_option( 'synergy_representative_setting', false );
        if ( false !== $existing ) {
            return;
        }

        $option = [];
        $option['representative_permitted_admin_roles'][] =  [
            'id'       => 'administrator',
            'value'    => esc_html__( ucfirst( 'administrator' ), 'synergy-ma-trans' ),
            'must_use' => true,
            'desc'     => esc_html__( '(This is must use item)', 'synergy-ma-trans' ),
        ];

        update_option( 'synergy_representative_setting', $option, false );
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
				esc_html__('Synergy Commerce Partners', 'synergy-ma-trans'),
				esc_html__('Synergy Commerce Partners', 'synergy-ma-trans'),
                'manage_options',
                "synergy-systems",
                [$this, 'admin_represetative_dashboard_page'],
                'dashicons-palmtree',
                28
            );
        }

        /* PO-ADMIN-NAV-01 / PO-LEGACY-01: ONE administration entry point.
         * The classic list screens (representatives, representative-
         * verifications, representatives-withdraw) are retired. Their
         * workflows live in the React application (routes #/representatives,
         * #/verifications, #/withdraws); their backend handlers stay.
         * No submenu is registered here any more. */
    }

    /**
     * Product entry page (page=synergy-systems).
     *
     * The old PHP landing rendered the signed-in administrator's OWN
     * customer metrics plus a broken verifications link (blueprint D-01,
     * D-02). The single product entry now mounts the React administration
     * application, so one shell and one data source serve the entry point.
     *
     * @return void
     */
    function admin_represetative_dashboard_page() {
        if ( class_exists( '\\SMA\\AdminApp\\AdminAppAssets' ) ) {
            ( new \SMA\AdminApp\AdminAppAssets() )->render_app_page();
            return;
        }

        include(SYNERGY_REPRESENTATIVE_VIEWS . '/admin/dashboard-grid.php');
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

    /**
     * Retained backend helper: the number of representatives with a submitted
     * verification document. The retired menu badge no longer calls it; the
     * verification queue in the React application reads the same records
     * through the REST contract.
     *
     * @return int
     */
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
