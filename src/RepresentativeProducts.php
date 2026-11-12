<?php

namespace SMA;

use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use WP_Query;
use stdClass;

/**
 * Class RepresetativeProducts
 */
class RepresentativeProducts
{


    function __construct(){
        add_action( 'init', [$this, 'add_new_represetative_init'] );
        add_action( 'add_meta_boxes', [$this, 'add_custom_meta_boxes_for_represetative'] );
        add_action( 'save_post', [$this, 'save_represetative_meta_data'] );
        add_action( 'admin_post_represetative_submit', [$this, 'represetative_submit'] );
        add_action( 'admin_post_represetative_submit_final', [$this, 'represetative_submit_final'] );
        add_action( 'admin_post_represetative_submit_feed', [$this, 'represetative_submit_feed'] );
        add_action( 'admin_post_represetative_delete', [$this, 'represetative_delete'] );
        //add_action( 'admin_post_nopriv_wp_meetings_submit', [$this, 'wp_meetings_submit'] );
        add_action('admin_notices', [$this, 'represetative_submit_notice'], 999);
        add_action('admin_notices', [$this, 'represetative_submit_error_notice'], 999);
        add_filter( 'wp_insert_post_empty_content', [$this, 'check_synergy_represetative'], 9, 2 );
    }

    function add_new_represetative_init() {
        $labels = array(
            'name'                  => _x( 'Represetative', 'Post type general name', 'synergy-ma-trans' ),
            'singular_name'         => _x( 'Represetative', 'Post type singular name', 'synergy-ma-trans' ),
            'menu_name'             => _x( 'Represetatives', 'Admin Menu text', 'synergy-ma-trans' ),
            'name_admin_bar'        => _x( 'Represetative', 'Add New on Toolbar', 'synergy-ma-trans' ),
            'add_new'               => __( 'Add New Represetative', 'synergy-ma-trans' ),
            'add_new_item'          => __( 'Add New Represetative', 'synergy-ma-trans' ),
            'new_item'              => __( 'New Represetative', 'synergy-ma-trans' ),
            'edit_item'             => __( 'Edit Represetative', 'synergy-ma-trans' ),
            'view_item'             => __( 'View Represetative', 'synergy-ma-trans' ),
            'all_items'             => __( 'All Represetative', 'synergy-ma-trans' ),
            'search_items'          => __( 'Search Represetatives', 'synergy-ma-trans' ),
            'parent_item_colon'     => __( 'Parent Represetatives:', 'synergy-ma-trans' ),
            'not_found'             => __( 'No Represetative found.', 'synergy-ma-trans' ),
            'not_found_in_trash'    => __( 'No Represetatives found in Trash.', 'synergy-ma-trans' ),
            'featured_image'        => _x( 'Represetative Cover Image', 'Overrides the “Featured Image” phrase for this post type. Added in 4.3', 'synergy-ma-trans' ),
            'set_featured_image'    => _x( 'Set cover image', 'Overrides the “Set featured image” phrase for this post type. Added in 4.3', 'synergy-ma-trans' ),
            'remove_featured_image' => _x( 'Remove cover image', 'Overrides the “Remove featured image” phrase for this post type. Added in 4.3', 'synergy-ma-trans' ),
            'use_featured_image'    => _x( 'Use as cover image', 'Overrides the “Use as featured image” phrase for this post type. Added in 4.3', 'synergy-ma-trans' ),
            'archives'              => _x( 'Represetative archives', 'The post type archive label used in nav menus. Default “Post Archives”. Added in 4.4', 'synergy-ma-trans' ),
            'insert_into_item'      => _x( 'Insert into Represetative', 'Overrides the “Insert into post”/”Insert into page” phrase (used when inserting media into a post). Added in 4.4', 'synergy-ma-trans' ),
            'uploaded_to_this_item' => _x( 'Uploaded to this Represetative', 'Overrides the “Uploaded to this post”/”Uploaded to this page” phrase (used when viewing media attached to a post). Added in 4.4', 'synergy-ma-trans' ),
            'filter_items_list'     => _x( 'Filter Represetatives list', 'Screen reader text for the filter links heading on the post type listing screen. Default “Filter posts list”/”Filter pages list”. Added in 4.4', 'synergy-ma-trans' ),
            'items_list_navigation' => _x( 'Represetatives list navigation', 'Screen reader text for the pagination heading on the post type listing screen. Default “Posts list navigation”/”Pages list navigation”. Added in 4.4', 'synergy-ma-trans' ),
            'items_list'            => _x( 'Represetatives list', 'Screen reader text for the items list heading on the post type listing screen. Default “Posts list”/”Pages list”. Added in 4.4', 'synergy-ma-trans' ),
        );

        $args = array(
            'labels'             => $labels,
            'public'             => true,
            'publicly_queryable' => true,
            'show_ui'            => false,
            'show_in_menu'       => false,
            'taxonomies'         => array('post_tag'),
            'query_var'          => true,
            'rewrite'            => array( 'slug' => 'represetative' ),
            'capability_type'    => 'post',
            'has_archive'        => true,
            'hierarchical'       => false,
            'menu_position'      => 5,
            'supports'           => array( 'title', 'editor','author', 'post-formats', 'custom-fields', 'publicize' ),
        );

        register_post_type( 'represetative_type', $args );
        unregister_taxonomy_for_object_type( 'category', 'represetative_type' );
        flush_rewrite_rules();
    }
    function add_custom_meta_boxes_for_represetative(){
        //fields:
        /*
        represetative_breed
        represetative_name
        represetative_description
        represetative_initial_weight
        represetative_initial_count
        represetative_total_feed_weight
        represetative_total_weight
        represetative_casualties_count
        represetative_casualties_weight
        represetative_last_age
        represetative_parent_age
        represetative_parent_name
        represetative_start_date
        represetative_status
        */
        add_meta_box(
            'represetative_breed',
            'Represetative breed',
            'represetative_breed_box_html',
            'represetative_type',                            // Post type
            'side'
        );

        add_meta_box(
            'represetative_start_date',
            'Represetative Start Date',
            'represetative_start_date_box_html',
            'represetative_type',                            // Post type
            'side'
        );
        add_meta_box(
            'represetative_name',
            'Represetative Name',
            'represetative_name_box_html',
            'represetative_type',                            // Post type
            'side'
        );
        add_meta_box(
            'represetative_description',
            'Description',
            'represetative_description_box_html',
            'represetative_type',                            // Post type
            'side'
        );
        add_meta_box(
            'represetative_initial_weight',
            'Represetative Initial Weight',
            'represetative_initial_weight_box_html',
            'represetative_type',                            // Post type
            'side'
        );
        add_meta_box(
            'represetative_initial_count',
            'Represetative Initial Count',
            'represetative_initial_count_box_html',
            'represetative_type',                            // Post type
            'side'
        );
        add_meta_box(
            'represetative_total_feed_weight',
            'Represetative Total Feed Weight',
            'represetative_total_feed_weight_box_html',
            'represetative_type',                            // Post type
            'side'
        );

        add_meta_box(
            'represetative_total_weight',
            'Represetative Total Weight',
            'represetative_total_weight_box_html',
            'represetative_type',                            // Post type
            'side'
        );

        add_meta_box(
            'represetative_casualties_count',
            'Represetative Casualties Count',
            'represetative_casualties_count_box_html',
            'represetative_type',                            // Post type
            'side'
        );

        add_meta_box(
            'represetative_casualties_weight',
            'Represetative Casualties Weight',
            'represetative_casualties_weight_box_html',
            'represetative_type',                            // Post type
            'side'
        );

        add_meta_box(
            'represetative_last_age',
            'Represetative Last Age',
            'represetative_last_age_box_html',
            'represetative_type',                            // Post type
            'side'
        );

        add_meta_box(
            'represetative_parent_age',
            'Represetative Parent Age',
            'represetative_parent_age_box_html',
            'represetative_type',                            // Post type
            'side'
        );

        add_meta_box(
            'represetative_parent_name',
            'Represetative Parent Name',
            'represetative_parent_name_box_html',
            'represetative_type',                            // Post type
            'side'
        );

        add_meta_box(
            'represetative_kill_age',
            'Represetative Kill Age',
            'represetative_kill_age_box_html',
            'represetative_type',                            // Post type
            'side'
        );
        add_meta_box(
            'represetative_status',
            'Represetative Status',
            'represetative_status_box_html',
            'represetative_type',                            // Post type
            'side'
        );
        add_meta_box(
            'represetative_feeds',
            'Represetative Feeds',
            'represetative_feeds_box_html',
            'represetative_type',                            // Post type
            'side'
        );


    }


    function represetative_breed_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_breed', true);
        ?>
        <input name="synergy-represetative[breed]" id="represetative_breed_field" class="postbox" value="<?php echo esc_attr( $value ) ?>" />
        <?php
    }

    function represetative_name_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_name', true);
        ?>
        <input name="synergy-represetative[name]" id="represetative_name_field" class="postbox" value="<?php echo esc_attr( $value ) ?>" />
        <?php
    }

    function represetative_description_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_description', true);
        ?>
        <input name="synergy-represetative[description]" id="represetative_description_field" class="postbox" value="<?php echo esc_attr( $value ) ?>" />
        <?php
    }

    function represetative_initial_weight_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_initial_weight', true);
        ?>
        <input name="synergy-represetative[initial-weight]" id="represetative_initial_weight_field" class="postbox" value="<?php echo esc_attr( $value ) ?>" />
        <?php
    }

    function represetative_initial_count_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_initial_count', true);
        ?>
        <input name="synergy-represetative[initial-count]" id="represetative_initial_count_field" class="postbox" value="<?php echo esc_attr( $value ) ?>" />
        <?php
    }

    function represetative_total_feed_weight_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_total_feed_weight', true);
        ?>
        <input name="synergy-represetative[total-feed-weight]" id="represetative_total_feed_weight_field" class="postbox" value="<?php echo esc_attr( $value ) ?>" />
        <?php
    }

    function represetative_total_weight_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_total_weight', true);
        ?>
        <input name="synergy-represetative[total-weight]" id="represetative_total_weight_field" class="postbox" value="<?php echo esc_attr( $value ) ?>" />
        <?php
    }

    function represetative_casualties_count_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_casualties_count', true);
        ?>
        <input name="synergy-represetative[casualties-count]" id="represetative_casualties_count_field" class="postbox" value="<?php echo esc_attr( $value ) ?>" />
        <?php
    }

    function represetative_casualties_weight_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_casualties_weight', true);
        ?>
        <input name="synergy-represetative[casualties-weight]" id="represetative_casualties_weight_field" class="postbox" value="<?php echo esc_attr( $value ) ?>" />
        <?php
    }

    function represetative_last_age_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_last_age', true);
        ?>
        <input name="synergy-represetative[last-age]" id="represetative_last_age_field" class="postbox" value="<?php echo esc_attr( $value ) ?>" />
        <?php
    }

    function represetative_parent_age_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_parent_age', true);
        ?>
        <input name="synergy-represetative[parent-age]" id="represetative_parent_age_field" class="postbox" value="<?php echo esc_attr( $value ) ?>" />
        <?php
    }

    function represetative_parent_name_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_parent_name', true);
        ?>
        <input name="synergy-represetative[parent-name]" id="represetative_parent_name_field" class="postbox" value="<?php echo esc_attr( $value ) ?>" />
        <?php
    }

    function represetative_start_date_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_start_date', true);
        ?>
        <input name="synergy-represetative[start-date]" id="represetative_start_date_field" class="postbox" value="<?php echo esc_attr( $value ) ?>" />
        <?php
    }

    function represetative_kill_age_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_kill_age', true);
        ?>
        <input name="synergy-represetative[kill-age]" id="represetative_kill_age_field" class="postbox" value="<?php echo esc_attr( $value ) ?>" />
        <?php
    }

    function represetative_feeds_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_feeds', true);
        ?>
        <input name="synergy-represetative[feeds]" id="represetative_feeds_field" class="postbox" value="<?php echo esc_attr( ( is_scalar( $value ) || null === $value ) ? (string) $value : '' ) ?>" />
        <?php
    }

    function represetative_status_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_status', true);
        ?>
        <input name="synergy-represetative[status]" id="represetative_status_field" class="postbox" value="<?php echo esc_attr( $value ) ?>" />
        <?php
    }


    function save_represetative_meta_data($post_id){

        if ( isset( $_POST['synergy-represetative']['breed'] ) ) {
            update_post_meta(
                $post_id,
                'represetative_breed',
                sanitize_text_field( $_POST['synergy-represetative']['breed'] )

            );
        }
        if ( isset( $_POST['synergy-represetative']['name'] ) ) {
            update_post_meta(
                $post_id,
                'represetative_name',
                sanitize_text_field( $_POST['synergy-represetative']['name'] )

            );
        }
        if ( isset( $_POST['synergy-represetative']['description'] ) ) {
            update_post_meta(
                $post_id,
                'represetative_description',
                sanitize_text_field( $_POST['synergy-represetative']['description'] )

            );
        }
        if ( isset( $_POST['synergy-represetative']['initial-weight'] ) ) {
            update_post_meta(
                $post_id,
                'represetative_initial_weight',
                sanitize_text_field( $_POST['synergy-represetative']['initial-weight'] )

            );
        }
        if ( isset( $_POST['synergy-represetative']['initial-count'] ) ) {
            update_post_meta(
                $post_id,
                'represetative_initial_count',
                sanitize_text_field( $_POST['synergy-represetative']['initial-count'] )

            );
        }
        if ( isset( $_POST['synergy-represetative']['total-feed-weight'] ) ) {
            update_post_meta(
                $post_id,
                'represetative_total_feed_weight',
                sanitize_text_field( $_POST['synergy-represetative']['total-feed-weight'] )

            );
        }
        if ( isset( $_POST['synergy-represetative']['total-weight'] ) ) {
            update_post_meta(
                $post_id,
                'represetative_total_weight',
                sanitize_text_field( $_POST['synergy-represetative']['total-weight'] )

            );
        }
        if ( isset( $_POST['synergy-represetative']['casualties-count'] ) ) {
            update_post_meta(
                $post_id,
                'represetative_casualties_count',
                sanitize_text_field( $_POST['synergy-represetative']['casualties-count'] )

            );
        }
        if ( isset( $_POST['synergy-represetative']['casualties-weight'] ) ) {
            update_post_meta(
                $post_id,
                'represetative_casualties_weight',
                sanitize_text_field( $_POST['synergy-represetative']['casualties-weight'] )

            );
        }
        if ( isset( $_POST['synergy-represetative']['last-age'] ) ) {
            update_post_meta(
                $post_id,
                'represetative_last_age',
                sanitize_text_field( $_POST['synergy-represetative']['last-age'] )

            );
        }
        if ( isset( $_POST['synergy-represetative']['parent-age'] ) ) {
            update_post_meta(
                $post_id,
                'represetative_parent_age',
                sanitize_text_field( $_POST['synergy-represetative']['parent-age'] )

            );
        }
        if ( isset( $_POST['synergy-represetative']['parent-name'] ) ) {
            update_post_meta(
                $post_id,
                'represetative_parent_name',
                sanitize_text_field( $_POST['synergy-represetative']['parent-name'] )

            );
        }
        if ( isset( $_POST['synergy-represetative']['start-date'] ) ) {
            update_post_meta(
                $post_id,
                'represetative_start_date',
                sanitize_text_field( $_POST['synergy-represetative']['start-date'] )

            );
        }
        if ( isset( $_POST['synergy-represetative']['kill-age'] ) ) {
            update_post_meta(
                $post_id,
                'represetative_kill_age',
                sanitize_text_field( $_POST['synergy-represetative']['kill-age'] )

            );
        }
        if ( isset( $_POST['synergy-represetative']['feeds'] ) ) {
            update_post_meta(
                $post_id,
                'represetative_feeds',
                sanitize_text_field( $_POST['synergy-represetative']['feeds'] )

            );
        }
        if ( isset( $_POST['synergy-represetative']['status'] ) ) {
            update_post_meta(
                $post_id,
                'represetative_status',
                sanitize_text_field( $_POST['synergy-represetative']['status'] )

            );
        }


    }
    function represetative_submit_notice(){
        global $pagenow;
        if ( $pagenow == 'admin.php' && $_GET['page'] == 'synergy-represetative' && isset($_GET['status']) && $_GET['status'] == 'success' ) {
            echo '<div class="notice notice-success is-dismissible">
             <p>'.__('Your data saved! :)', 'synergy-ma-trans').'</p>
         </div>';
        }
    }

    function represetative_submit_error_notice(){
        global $pagenow;
        if ( $pagenow == 'admin.php' && $_GET['page'] == 'synergy-represetative' && isset($_GET['status']) && $_GET['status'] == 'error' ) {
            echo '<div class="notice notice-error is-dismissible">
             <p>'.__('Your data has errors', 'synergy-ma-trans').'! :(</p>
         </div>';
        }
    }

    function represetative_submit(){

        global $wpdb,$userdata;
        //var_dump($_POST);wp_die();
        if(isset($_POST['synergy-represetative']['id'])){
            $form_url = wc_get_page_permalink('myaccount').'/calculator/?action=edit&did='.$_POST['synergy-represetative']['id'];
        }else{
            $form_url = wc_get_page_permalink('myaccount').'/calculator/?action=new';
        }
        $pageid = wc_get_page_id( 'myaccount' );

        //var_dump($success_form_url);wp_die();
        $status = '';
        //var_dump($_POST);wp_die();
        if(isset($_POST['synergy-represetative']['id'])) {
            // B2 (Phase 1): correct either/or nonce gate. The previously
            // broken `!isset() && !wp_verify_nonce()` form accepted any
            // present-but-invalid nonce (missing field short-circuited the
            // second check to a REDUCE-nothing error).
            $edit_rep_nonce = isset( $_POST['synergy_edit_represetative_nonce'] ) ? sanitize_key( wp_unslash( (string) $_POST['synergy_edit_represetative_nonce'] ) ) : '';
            if ( '' === $edit_rep_nonce || ! wp_verify_nonce( $edit_rep_nonce, 'synergy_edit_represetative_nonce' ) ) {
                $status = 'error';
            }
        }else{
            // B2 (Phase 1): same corrected gate for the new-record form.
            $new_rep_nonce = isset( $_POST['synergy_new_represetative_nonce'] ) ? sanitize_key( wp_unslash( (string) $_POST['synergy_new_represetative_nonce'] ) ) : '';
            if ( '' === $new_rep_nonce || ! wp_verify_nonce( $new_rep_nonce, 'synergy_new_represetative_nonce' ) ) {
                $status = 'error';
            }
        }
        if ( 'error' === $status ) {
            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg('status', $status, $form_url)
                )
            );
            exit();
        }
        if(isset($_POST['synergy-represetative']) && isset($_POST['synergy-represetative']['submit'])){
            //var_dump($_POST['synergy-represetative']);wp_die();

            $data = $_POST['synergy-represetative'];
            //var_dump($data);wp_die();
            if(is_string($data)) {
                parse_str($_POST['synergy-represetative'], $data);
            }

            $title = sanitize_text_field( $data['name'] );
            $content = sanitize_text_field( $data['description'] );
            //var_dump($data);die();
            // B2 (Phase 1): the update branch may only target the caller's
            // OWN record of the exact post type. The previous code passed
            // any caller-supplied id straight into wp_update_post.
            $rep_post_target = false;
            if( isset($data['id']) ){
                $rep_post_target = $this->resolve_represetative_owned_post( $data['id'] );
                if ( false === $rep_post_target ) {
                    $status = 'error';
                    wp_safe_redirect(
                        esc_url_raw(
                            add_query_arg('status', $status, $form_url)
                        )
                    );
                    exit();
                }
            }
            if( false !== $rep_post_target ){
                $wordpress_post = array(
                    'ID'           => (int) $rep_post_target->ID,
                    'post_title'   => $title,
                    'post_content' => $content,
                    'post_status'  => 'publish',
                    'post_type'    => 'represetative_type'
                );
                $postId = wp_update_post( $wordpress_post );
            }else{
                $wordpress_post = array(
                    'post_title'   => $title,
                    'post_content' => $content,
                    'post_status'  => 'publish',
                    'post_type'    => 'represetative_type'
                );
                $postId = wp_insert_post( $wordpress_post );
            }
            $success_form_url = wc_get_page_permalink('myaccount').'/calculator/?action=view&did='.$postId ;
                update_post_meta($postId, 'represetative_breed', sanitize_text_field( $data['breed'] ));
                update_post_meta($postId, 'represetative_name', $title);
                update_post_meta($postId, 'represetative_description',$content);
                update_post_meta($postId, 'represetative_initial_weight',sanitize_text_field( $data['initial-weight'] ));
                update_post_meta($postId, 'represetative_initial_count',sanitize_text_field( $data['initial-count'] ));
                update_post_meta($postId, 'represetative_parent_age',sanitize_text_field( $data['parent-age'] ));
                update_post_meta($postId, 'represetative_parent_name',sanitize_text_field( $data['parent-name'] ));
                update_post_meta($postId, 'represetative_start_date', sanitize_text_field( $data['start-date'] ));
                if(get_post_meta($postId, 'represetative_status', true) <> 2) {
                    update_post_meta($postId, 'represetative_status', 1);
                }


            // code
            $status = 'success';
            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg( 'status', $status, $success_form_url )
                )
            );
            exit();

        }
        $status = 'error';
        wp_safe_redirect(
            esc_url_raw(
                add_query_arg( 'status', $status, $form_url )
            )
        );
        exit();

    }

    function represetative_submit_final(){

        global $wpdb,$userdata;
        //var_dump($_POST);wp_die();
        $final_did = ( isset($_POST['synergy-represetative']['id']) && is_scalar( $_POST['synergy-represetative']['id'] ) && ctype_digit( trim( (string) $_POST['synergy-represetative']['id'] ) ) ) ? trim( (string) $_POST['synergy-represetative']['id'] ) : '';
        $form_url = wc_get_page_permalink('myaccount').'/calculator/?action=editfinal&did='.$final_did;
        $pageid = wc_get_page_id( 'myaccount' );

        //var_dump($success_form_url);wp_die();
        $status = '';
        //var_dump($_POST);wp_die();
        // B2 (Phase 1): correct either/or nonce gate (the broken
        // !isset() && !wp_verify_nonce() form let any present-but-invalid
        // nonce through).
        $final_rep_nonce = isset( $_POST['synergy_represetative_final_nonce'] ) ? sanitize_key( wp_unslash( (string) $_POST['synergy_represetative_final_nonce'] ) ) : '';
        if ( '' === $final_rep_nonce || ! wp_verify_nonce( $final_rep_nonce, 'synergy_represetative_final_nonce' ) ) {
            $status = 'error';
            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg( 'status', $status, $form_url )
                )
            );
            exit();
        }

        if(isset($_POST['synergy-represetative']) && isset($_POST['synergy-represetative']['submit']) && isset($_POST['synergy-represetative']['id'])){
            //var_dump($_POST['synergy-represetative']);wp_die();

            $data = $_POST['synergy-represetative'];
            //var_dump($data);wp_die();
            if(is_string($data)) {
                parse_str($_POST['synergy-represetative'], $data);
            }

            //var_dump($data);die();

            // B2 (Phase 1): strict target validation + ownership — only the
            // caller's own 'represetative_type' record may be finalized;
            // previously ANY post id could be updated here.
            $rep_post_target = $this->resolve_represetative_owned_post( $data['id'] );
            if ( false === $rep_post_target ) {
                $status = 'error';
                wp_safe_redirect(
                    esc_url_raw(
                        add_query_arg( 'status', $status, $form_url )
                    )
                );
                exit();
            }

            $wordpress_post = array(
                'ID'           => (int) $rep_post_target->ID,
                'post_status'  => 'publish',
                'post_type'    => 'represetative_type'
            );
            $postId = wp_update_post( $wordpress_post );
            $success_form_url = wc_get_page_permalink('myaccount').'/calculator/?action=final&did='.$postId ;


            update_post_meta($postId, 'represetative_total_feed_weight',sanitize_text_field( $data['total-feed-weight'] ));
            update_post_meta($postId, 'represetative_total_weight',sanitize_text_field( $data['total-weight'] ));
            update_post_meta($postId, 'represetative_casualties_count',sanitize_text_field( $data['casualties-count'] ));
            update_post_meta($postId, 'represetative_casualties_weight',sanitize_text_field( $data['casualties-weight'] ));
            update_post_meta($postId, 'represetative_kill_age',sanitize_text_field( $data['kill-age'] ));
            update_post_meta($postId, 'represetative_description', sanitize_text_field( $data['description'] ));
            update_post_meta($postId, 'represetative_status', 2);


            // code
            $status = 'success';
            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg( 'status', $status, $success_form_url )
                )
            );
            exit();

        }
        $status = 'error';
        wp_safe_redirect(
            esc_url_raw(
                add_query_arg( 'status', $status, $form_url )
            )
        );
        exit();

    }



    function represetative_submit_feed(){

        global $wpdb,$userdata;
        //var_dump($_POST);wp_die();
        $feed_did = ( isset($_POST['synergy-feed']['id']) && is_scalar( $_POST['synergy-feed']['id'] ) && ctype_digit( trim( (string) $_POST['synergy-feed']['id'] ) ) ) ? trim( (string) $_POST['synergy-feed']['id'] ) : '';
        $form_url = wc_get_page_permalink('myaccount').'/calculator/?action=feed&did='.$feed_did;
        $pageid = wc_get_page_id( 'myaccount' );

        //var_dump($success_form_url);wp_die();
        $status = '';
        //var_dump($_POST);wp_die();
        // B2 (Phase 1): correct either/or nonce gate (the broken
        // !isset() && !wp_verify_nonce() form let any present-but-invalid
        // nonce through).
        $feed_rep_nonce = isset( $_POST['synergy_represetative_feed_nonce'] ) ? sanitize_key( wp_unslash( (string) $_POST['synergy_represetative_feed_nonce'] ) ) : '';
        if ( '' === $feed_rep_nonce || ! wp_verify_nonce( $feed_rep_nonce, 'synergy_represetative_feed_nonce' ) ) {
            $status = 'error';
            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg( 'status', $status, $form_url )
                )
            );
            exit();
        }

        if(isset($_POST['synergy-feed']) && isset($_POST['synergy-feed']['submit']) && isset($_POST['synergy-feed']['id'])){
            //var_dump($_POST['synergy-represetative']);wp_die();

            $data = $_POST['synergy-feed'];
            if(is_string($data)) {
                parse_str($_POST['synergy-feed'], $data);
            }
            $out = map_deep( $data, 'sanitize_text_field' );
            //var_dump($out);wp_die();
            // B2 (Phase 1): strict target validation + ownership — only the
            // caller's own 'represetative_type' record may receive feed
            // data; previously ANY post id could be updated here.
            $rep_post_target = $this->resolve_represetative_owned_post( $data['id'] );
            if ( false === $rep_post_target ) {
                $status = 'error';
                wp_safe_redirect(
                    esc_url_raw(
                        add_query_arg( 'status', $status, $form_url )
                    )
                );
                exit();
            }

            $wordpress_post = array(
                'ID'           => (int) $rep_post_target->ID,
                'post_status'  => 'publish',
                'post_type'    => 'represetative_type'
            );
            $postId = wp_update_post( $wordpress_post );
            $success_form_url = wc_get_page_permalink('myaccount').'/calculator/?action=feed&did='.$postId ;


            update_post_meta($postId, 'represetative_feeds', $out );


            // code
            $status = 'success';
            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg( 'status', $status, $success_form_url )
                )
            );
            exit();

        }
        $status = 'error';
        wp_safe_redirect(
            esc_url_raw(
                add_query_arg( 'status', $status, $form_url )
            )
        );
        exit();

    }

    function check_synergy_represetative( $status, $post ) {
        //var_dump($post);

        if(!isset($_POST['synergy-represetative']['name']) && !empty($_POST['synergy-represetative']['name']) && $_POST['synergy-represetative']['name'] == 'test'){
            return true;
        }

        return false;
    }

    /**
     * Strictly resolve a caller-supplied id to the caller's OWN
     * 'represetative_type' record (B2, Phase 1).
     *
     * The id must be a scalar digit string, the post must exist, its type
     * must be exactly 'represetative_type', and its author must be the
     * current user. Anything else fails closed to false, and callers answer
     * with the standard error redirect BEFORE any write is performed.
     *
     * @param mixed $raw_id Caller-supplied record id.
     *
     * @return object|false The post row when owned, else false.
     */
    private function resolve_represetative_owned_post( $raw_id ) {
        if ( is_array( $raw_id ) || is_object( $raw_id ) || is_bool( $raw_id ) || is_null( $raw_id ) ) {
            return false;
        }

        $value = trim( (string) $raw_id );
        if ( '' === $value || ! ctype_digit( $value ) || (int) $value < 1 ) {
            return false;
        }

        $post = get_post( (int) $value );
        if ( ! $post || 'represetative_type' !== $post->post_type ) {
            return false;
        }

        if ( (int) $post->post_author !== get_current_user_id() ) {
            return false;
        }

        return $post;
    }

    function represetative_delete(){
        if( current_user_can( 'manage_options' ) ) {
            if (isset($_POST['synergy-represetative-delete']) && isset($_POST['synergy-represetative-delete']['id']) && is_numeric($_POST['synergy-represetative-delete']['id'])) {
                $id = $_POST['synergy-represetative-delete']['id'];
                global $wpdb;
                //delete all represetative items
                //compares:
                /*
                =
                !=
                >
                >=
                <
                <=
                LIKE
                NOT LIKE
                IN
                NOT IN
                BETWEEN
                NOT BETWEEN
                NOT EXISTS
                */
                $args = array(
                    'post_type' 		=> 'represetative_item_type',
                    'posts_per_page' 	=> -1,
                    'post_status'		=> 'publish',
                    'meta_query' => array(
                        'relation' => 'AND',
                        array(
                            'represetative_id'    => array(
                                'key' => 'represetative_id',
                                //'type'    => 'STRING',
                                //'compare' => 'EQUAL',
                                'value' => $id
                            ),
                        )
                    ),
                    'meta_key' => 'represetative_type'
                );
                $wp_query = new WP_Query($args);
                $represetativeItems = $wpdb->get_results($wp_query->request);
                foreach($represetativeItems as $represetativeItem){
                    $metas = get_post_meta($represetativeItem->ID);
                    foreach ($metas as $key => $val) {
                        delete_post_meta($represetativeItem->ID, $key);
                    }
                    //var_dump($metas);wp_die();

                    wp_delete_post($represetativeItem->ID);
                }

                //delete metas
                $metas = get_post_meta($id);
                foreach ($metas as $key => $val) {
                    delete_post_meta($id, $key);
                }

                //var_dump($metas);wp_die();

                wp_delete_post($id);
            }

            $success_form_url = wc_get_page_permalink('myaccount').'/calculator/?action=list' ;
            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg('status', 'success', $success_form_url)
                )
            );
        }
        exit();

    }

	
}


