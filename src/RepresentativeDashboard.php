<?php
namespace SMA;


/**
 * Class representativeDashboard
 */
class RepresentativeDashboard {

    /**
     * Class constructor
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function __construct() {
        add_action( 'init', [ $this, 'register_representative_endpoint' ] );
        add_action( 'woocommerce_account_menu_items', [ $this, 'place_representative_menu' ] );
        add_filter( 'query_vars', [ $this, 'synergy_representative_query_vars'], 0 );
        add_action( 'woocommerce_account_representative_endpoint', [ $this, 'representative_content' ] );
        add_action( 'woocommerce_account_representative-documents_endpoint', [$this, 'representative_documents_content']);
        if(synergy_is_representative_enabled(get_current_user_id())) {
            add_action('woocommerce_account_representative-withdraw-list_endpoint', [$this, 'representative_withdraw_list_content']);
            add_action('woocommerce_account_representative-withdraw-archive_endpoint', [$this, 'representative_withdraw_archive_content']);
            add_action('woocommerce_account_representative-withdraw-new_endpoint', [$this, 'representative_withdraw_new_content']);
            add_action('woocommerce_account_representative-orders_endpoint', [$this, 'representative_orders_content']);
        }

        add_action( 'admin_post_representative_verify_personal', [ $this, 'representative_verify_personal'] );
        add_action( 'admin_post_representative_verify_address', [ $this, 'representative_verify_address'] );

        add_action( 'synergy_representative_dashboard_link', [ $this, 'representative_dashboard_link' ] );
        add_action( 'woocommerce_after_my_account', [ $this, 'render_become_a_representative_section' ], 20 );
    }

    /**
     * Register representative endpoint on my-account page
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_representative_endpoint() {
        if(current_user_can('synergyAgent')) {
            add_rewrite_endpoint('representative', EP_ROOT | EP_PAGES);
            add_rewrite_endpoint('representative-documents', EP_ROOT | EP_PAGES);
            // van start selling
            add_rewrite_endpoint('representative-withdraw-list', EP_ROOT | EP_PAGES);
            add_rewrite_endpoint('representative-withdraw-archive', EP_ROOT | EP_PAGES);
            add_rewrite_endpoint('representative-withdraw-new', EP_ROOT | EP_PAGES);
            add_rewrite_endpoint('representative-orders', EP_ROOT | EP_PAGES);
        }


        flush_rewrite_rules();
    }

    /**
     * Add representative in My Account Menu
     *
     * @since 1.3.3
     *
     * @param arrat $items
     *
     * @return $items
     */
    public function place_representative_menu( $items ) {
        if(current_user_can('synergyAgent')) {
            $my_items = [
                'representative' => __('Representative Dashboard', 'synergy-ma-trans'),
                'representative-documents' => __('Representative Documents', 'synergy-ma-trans')
            ];
            if(synergy_is_representative_enabled(get_current_user_id())){
                $my_items['representative-withdraw-new'] = __('Withdraw request', 'synergy-ma-trans');
            }
            $my_items = array_slice($items, 0, 0, true) +
                $my_items +
                array_slice($items, 0, count($items), true);

            return $my_items;
        }else{
            return $items;
        }
    }

    function synergy_representative_query_vars( $vars ) {
        if(synergy_is_representative_enabled(get_current_user_id())){
            $vars[] = 'representative/withdraw/archive';
            $vars[] = 'representative/withdraw/list';
            $vars[] = 'representative/withdraw/new';
            $vars[] = 'representative/orders';
            $vars[] = 'representative';
            $vars[] = 'representative-documents';
        }


        return $vars;
    }



    /**
     * Load representative content
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function representative_content() {
        synergy_representative_get_template( 'representative-dashboard' );
    }

    public function representative_documents_content() {
        synergy_representative_get_template( 'representative-documents' );
        //synergy_representative_get_template( '_transaction_edit' );
    }

    public function representative_withdraw_list_content() {
        synergy_representative_get_template( 'representative-withdraw-list' );
    }

    public function representative_withdraw_new_content() {
        synergy_representative_get_template( 'representative-withdraw-new' );
    }

    public function representative_orders_content() {
        synergy_representative_get_template( 'representative-orders' );
    }

    public function representative_withdraw_archive_content() {
        synergy_representative_get_template( 'representative-withdraw-archive' );
    }

    /**
     * Add representative links in My Account top Menu
     */
    function representative_dashboard_link() {
        $user_id = get_current_user_id();
        $base_url = synergy_get_representative_base_url( $user_id );
        $nav_urls = [

                'orders' => [
                    'url' => wc_get_account_endpoint_url('representative-orders'),
                    'icon' => '<i class="fas fa-external-link-alt"></i>',
                    'title' => __('Orders', 'synergy-ma-trans')
                ],
                'withdarw-list' => [
                    'url' => wc_get_account_endpoint_url('representative-withdraw-list'),
                    'icon' => '<i class="fas fa-external-link-alt"></i>',
                    'title' => __('Withdraw List', 'synergy-ma-trans')
                ],
                'withdarw-archive' => [
                    'url' => wc_get_account_endpoint_url('representative-withdraw-archive'),
                    'icon' => '<i class="fas fa-external-link-alt"></i>',
                    'title' => __('Withdraw Archive', 'synergy-ma-trans')
                ],
                'withdraw-new' => [
                    'url' => wc_get_account_endpoint_url('representative-withdraw-new'),
                    'icon' => '<i class="fas fa-external-link-alt"></i>',
                    'title' => __('Withdraw Request', 'synergy-ma-trans')
                ],
        ];
        if (synergy_is_user_representative( $user_id )){ ?>
            <li class="dropdown">
                <a href="#" class="dropdown-toggle synergy-ma-trans-menu-vendor-dashboard" data-toggle="dropdown"><?php esc_html_e( 'Representative Dashboard', 'synergy-ma-trans' ); ?> <b class="caret"></b></a>

                <ul class="dropdown-menu">
                    <li><a href="<?php echo esc_url( $base_url ); ?>"><i class="fas fa-external-link-alt"></i> <?php esc_html_e( 'Dashboard', 'synergy-ma-trans' ); ?> </a></li>

                    <?php
                        if(synergy_is_representative_enabled(get_current_user_id())) {
                            echo '<li class="divider"></li>';
                            foreach ($nav_urls as $key => $item) {
                                echo wp_kses_post(sprintf('<li><a href="%s">%s &nbsp;%s</a></li>',
                                        esc_url($item['url']),
                                        $item['icon'],
                                        $item['title']
                                    )
                                );
                            }
                        }
                    ?>
                </ul>
            </li>
            <?php

        }
    }

    /**
     * Render Become A Representative Section.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function render_become_a_representative_section() {
        // If user is already a seller or representative.
        $user_id = get_current_user_id();
        if ( synergy_is_user_seller( $user_id ) || synergy_is_user_representative( $user_id ) || synergy_is_user_representative_active( $user_id ) ) {
            return;
        }

        synergy_representative_get_template( '/account/become-a-representative-section', '' );
    }

    function representative_verify_personal(){

//        var_dump($_POST);
//        var_dump($_FILES);
//        wp_die('HERE');

        global $wpdb,$userdata;
        //var_dump($_POST);wp_die();
        $form_url = wc_get_page_permalink('my-account').'/representative-documents';
        $pageid = wc_get_page_id( 'my-account' );

        //var_dump($success_form_url);wp_die();
        $status = '';
        //var_dump($_POST);wp_die();
        // REP-AUTH-2 (Phase 1.5, step 6): replace the broken
        // `!isset() && !wp_verify_nonce()` gate (which accepted any
        // present-but-invalid nonce) with a correct either/or check.
        $rep_verify_personal_nonce = isset( $_POST['rep_verify_personal_form_nonce'] ) ? sanitize_key( wp_unslash( (string) $_POST['rep_verify_personal_form_nonce'] ) ) : '';
        if ( '' === $rep_verify_personal_nonce || ! wp_verify_nonce( $rep_verify_personal_nonce, 'rep_verify_personal_form_nonce' ) ) {
            $status = 'error';
            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg( ['tab' => 'personal', 'result'=> $status], $form_url )
                )
            );
            exit();
        }

        // REP-AUTH-2: this verification form is strictly self-service (the
        // templates render it only for the current account); reject any
        // caller-supplied target id that does not match the current user —
        // previously any logged-in account could overwrite another user's
        // verification PII and disable their selling permission.
        $rep_verify_personal_target_id = ( isset( $_POST['synergy-representative-personal'] ) && is_array( $_POST['synergy-representative-personal'] ) && isset( $_POST['synergy-representative-personal']['id'] ) ) ? absint( $_POST['synergy-representative-personal']['id'] ) : 0;
        if ( $rep_verify_personal_target_id !== get_current_user_id() ) {
            $status = 'error';
            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg( ['tab' => 'personal', 'result'=> $status], $form_url )
                )
            );
            exit();
        }

        if(isset($_POST['synergy-representative-personal']) && isset($_POST['submit']) && isset($_POST['synergy-representative-personal']['id'])){
            //var_dump($_POST['synergy-represetative']);wp_die();

            $data = $_POST['synergy-representative-personal'];
            $files = $_FILES['synergy-representative-personal'];
            $phoneRegExp = '/^0[0-9]{2,}[0-9]{8}$/';
            $mobileRegExp = '/^09(0[1-2]|1[0-9]|3[0-9]|2[0-1])-?[0-9]{3}-?[0-9]{4}$/';
            $emailRegExp = '/^[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,4}$/i';
            $nationalcodeRegExp = '/^[0-9]{10}$/';
            //$shabaRegExp = '/^(?:IR)(?=.{24}$)[0-9]*$/';
            $shabaRegExp = '/^[0-9]{10}$/';
            $personalInfo = [];
            $doc = [];
            if(is_string($data)) {
                parse_str($_POST['synergy-representative-personal'], $data);
            }

            $errors = [];
            if(isset($data['id']) && $data['id'] <> ''){
                $id = sanitize_text_field($data['id']);
            }else{
                $errors['id'] = true;
            }
            if( isset($data['firstname']) && $data['firstname'] <> ''){
                $firstname = sanitize_text_field($data['firstname']);
            }else{
                $errors['firstname'] = true;
            }
            if(isset($data['lastname']) && $data['lastname'] <> ''){
                $lastname = sanitize_text_field($data['lastname']);
            }else{
                $errors['lastname'] = true;
            }
            if(isset($data['tel']) && $data['tel'] <> '' && preg_match($phoneRegExp,$data['tel'])){
                $tel = sanitize_text_field($data['tel']);
            }else{
                $errors['tel'] = true;
            }
            if(isset($data['mobile']) && $data['mobile'] <> '' && preg_match($mobileRegExp,$data['mobile'])){
                $mobile = sanitize_text_field($data['mobile']);
            }else{
                $errors['mobile'] = true;
            }
            if(isset($data['nationalcode']) && $data['nationalcode'] <> '' && preg_match($nationalcodeRegExp,$data['nationalcode'])){
                $nationalcode = sanitize_text_field($data['nationalcode']);
            }else{
                $errors['nationalcode'] = true;
            }
            if(isset($data['email']) && $data['email'] <> '' && preg_match($emailRegExp,$data['email'])){
                $email = sanitize_text_field($data['email']);
            }else{
                $errors['email'] = true;
            }
            if(isset($data['bank']) && $data['bank'] <> ''){
                $bank = sanitize_text_field($data['bank']);
            }else{
                $errors['bank'] = true;
            }
            if(isset($data['shaba']) && $data['shaba'] <> '' && preg_match($shabaRegExp,$data['shaba'])){
                $shaba = sanitize_text_field($data['shaba']);
            }else{
                $errors['shaba'] = true;
            }

            if(isset($data['type']) && $data['type'] <> ''){
                $type = sanitize_text_field($data['type']);
            }else{
                $errors['type'] = true;
            }

            if(isset($data['description']) && $data['description'] <> ''){
                $description = sanitize_text_field($data['description']);
            }else{
                $description = '';
            }
            // uncomment if multiple -- if single delete old
            $personalInfo = get_user_meta($id, 'representative_personal_info', true);
            if(isset($personalInfo['files']) && count($personalInfo['files']) > 0){
                foreach ($personalInfo['files'] as $key => $f) {
                    //if single
                    unlink($f['file']);
                    //if multiple
                    //$doc[$key] = $f;
                }
            }

            $upload = wp_upload_bits($files['name']['file'], null, file_get_contents($files['tmp_name']['file']));
            if($upload['error'] == false) {
                $name = wp_generate_uuid4();
                $doc[$name] = $upload;
            }else{
                $errors['file'] = true;
            }

            if(count($errors) == 0){
                $personalInfo = array (
                    'userId' => $id,
                    'firstname' => $firstname,
                    'lastname' => $lastname,
                    'tel' => $tel,
                    'mobile' => $mobile,
                    'nationalcode' => $nationalcode,
                    'email' => $email,
                    'bank' => $bank,
                    'shaba' => $shaba,
                    'type' => $type,
                    'description' => $description,
                    'files' => $doc
                );

                //var_dump('OUT:',$personalInfo);
                //wp_die();


                update_user_meta($id, 'first_name', $firstname);
                update_user_meta($id, 'last_name', $lastname);
                update_user_meta($id, 'representative_personal_info',  wp_slash( $personalInfo));
                update_user_meta($id, 'representative_personal_verify_status', 'submitted');
                update_user_meta($id, 'synergy_enable_selling', 'no');
                //code

                $status = 'success';
                wp_safe_redirect(
                    esc_url_raw(
                        add_query_arg( ['tab' => 'personal', 'result'=> $status], $form_url )
                    )
                );
                exit();
            }else{
                //var_dump('Errors:',$errors);wp_die();
                $status = 'error';
                wp_safe_redirect(
                    esc_url_raw(
                        add_query_arg( ['tab' => 'personal', 'result'=> $status], $form_url )
                    )
                );
                exit;
            }
        }

        exit();

    }

    function representative_verify_address(){

//        var_dump($_POST);
//        var_dump($_FILES['synergy-representative-address']);
//        wp_die('HERE');

        global $wpdb,$userdata;
        //var_dump($_POST);wp_die();
        $form_url = wc_get_page_permalink('myaccount').'/representative-documents';
        $pageid = wc_get_page_id( 'myaccount' );

        //var_dump($success_form_url);wp_die();
        $status = '';
        //var_dump($_POST);wp_die();
        // REP-AUTH-2 (Phase 1.5, step 6): replace the broken
        // `!isset() && !wp_verify_nonce()` gate (which accepted any
        // present-but-invalid nonce) with a correct either/or check.
        $rep_verify_address_nonce = isset( $_POST['rep_verify_address_form_nonce'] ) ? sanitize_key( wp_unslash( (string) $_POST['rep_verify_address_form_nonce'] ) ) : '';
        if ( '' === $rep_verify_address_nonce || ! wp_verify_nonce( $rep_verify_address_nonce, 'rep_verify_address_form_nonce' ) ) {
            $status = 'error';
            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg( ['tab' => 'address', 'result'=> $status], $form_url )
                )
            );
            exit();
        }

        // REP-AUTH-2: this verification form is strictly self-service (the
        // templates render it only for the current account); reject any
        // caller-supplied target id that does not match the current user —
        // previously any logged-in account could overwrite another user's
        // verification PII and disable their selling permission.
        $rep_verify_address_target_id = ( isset( $_POST['synergy-representative-address'] ) && is_array( $_POST['synergy-representative-address'] ) && isset( $_POST['synergy-representative-address']['id'] ) ) ? absint( $_POST['synergy-representative-address']['id'] ) : 0;
        if ( $rep_verify_address_target_id !== get_current_user_id() ) {
            $status = 'error';
            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg( ['tab' => 'address', 'result'=> $status], $form_url )
                )
            );
            exit();
        }

        if(isset($_POST['synergy-representative-address']) && isset($_POST['submit']) && isset($_POST['synergy-representative-address']['id'])){
            //var_dump($_POST['synergy-represetative']);wp_die();
            $postalcodeRegExp = '/^[0-9]{11}$/';

            $data = $_POST['synergy-representative-address'];
            $files = $_FILES['synergy-representative-address'];
            if(is_string($data)) {
                parse_str($_POST['synergy-representative-address'], $data);
            }
            $out = map_deep( $data, 'sanitize_text_field' );
            //var_dump($out);wp_die();

            $errors = [];
            if(isset($data['id']) && $data['id'] <> ''){
                $id = sanitize_text_field($data['id']);
            }else{
                $errors['id'] = true;
            }
            if( isset($data['address']) && $data['address'] <> ''){
                $address = sanitize_text_field($data['address']);
            }else{
                $errors['address'] = true;
            }
            if(isset($data['address2']) && $data['address2'] <> ''){
                $address2 = sanitize_text_field($data['address2']);
            }else{
                $address2 = '';
            }

            if(isset($data['state']) && $data['state'] <> ''){
                $state = sanitize_text_field($data['state']);
            }else{
                $errors['state'] = true;
            }
            if(isset($data['postalcode']) && $data['postalcode'] <> '' && preg_match($postalcodeRegExp,$data['postalcode'])){
                $postalcode = sanitize_text_field($data['postalcode']);
            }else{
                $errors['postalcode'] = true;
            }

            // uncomment if multiple -- if single delete old
            $personalInfo = get_user_meta($id, 'representative_address_info', true);
            if(isset($personalInfo['files']) && count($personalInfo['files']) > 0){
                foreach ($personalInfo['files'] as $key => $f) {
                    //if single
                    unlink($f['file']);
                    //if multiple
                    //$doc[$key] = $f;
                }
            }

            $upload = wp_upload_bits($files['name']['file'], null, file_get_contents($files['tmp_name']['file']));
            if($upload['error'] == false) {
                $name = wp_generate_uuid4();
                $doc[$name] = $upload;
            }else{
                $errors['file'] = true;
            }

            if(count($errors) == 0){
                $addressInfo = array (
                    'id' => $id,
                    'address' => $address,
                    'address2' => $address2,
                    'state' => $state,
                    'postalcode' => $postalcode,
                    'files' => $doc
                );

                update_user_meta($id, 'representative_address_info', wp_slash($addressInfo));
                update_user_meta($id, 'representative_address_verify_status', 'submitted');
                update_user_meta($id, 'synergy_enable_selling', 'no');

                //var_dump('OUT:',$addressInfo);
                //wp_die();

                // code

                $status = 'success';
                wp_safe_redirect(
                    esc_url_raw(
                        add_query_arg( ['tab' => 'address', 'result'=> $status], $form_url )
                    )
                );
                exit();
            }else{
                //var_dump('Errors:',$errors);wp_die();
                $status = 'error';
                wp_safe_redirect(
                    esc_url_raw(
                        add_query_arg( ['tab' => 'address', 'result'=> $status], $form_url )
                    )
                );
                exit;
            }

        }

        exit();

    }
}
