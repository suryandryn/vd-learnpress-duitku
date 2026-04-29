<?php

// Public: tempat logic sisi front-end (enqueue asset publik, UI pembayaran, dsb).
class VD_Learnpress_Duitku_Public {
    protected $plugin_name;
    protected $version;

    public function __construct($plugin_name, $version) {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
    }

    public function enqueue_styles() {
        // Placeholder for public styles.
    }

    public function enqueue_scripts() {
        $is_checkout = function_exists('learn_press_is_checkout') && learn_press_is_checkout();
        $is_profile_order_detail = false;

        if (function_exists('learn_press_is_profile') && learn_press_is_profile() && class_exists('LP_Profile')) {
            $profile = LP_Profile::instance();
            if ($profile && method_exists($profile, 'get_view_order')) {
                $order = $profile->get_view_order();
                if ($order) {
                    $is_profile_order_detail = true;
                }
            }
        }

        if (! $is_checkout && ! $is_profile_order_detail) {
            return;
        }

        $script_src = $this->get_duitku_pop_script();
        $rest_url = rest_url('vd-lp-duitku/v1/redirect-target');
        $rest_nonce = wp_create_nonce('wp_rest');
        $fallback_url = home_url('/courses/');
        $script_version = $this->version;
        $script_path = plugin_dir_path(__FILE__) . 'js/vd-duitku-popup.js';
        if (file_exists($script_path)) {
            $script_version = $this->version . '.' . filemtime($script_path);
        }

        wp_enqueue_script(
            'vd-duitku-popup',
            plugin_dir_url(__FILE__) . 'js/vd-duitku-popup.js',
            array('lp-checkout'),
            $script_version,
            true
        );

        wp_add_inline_script(
            'vd-duitku-popup',
            'window.vdDuitkuPopup=window.vdDuitkuPopup||{};window.vdDuitkuPopup.language="id";window.vdDuitkuPopup.scriptSrc=' . wp_json_encode($script_src) . ';window.vdDuitkuPopup.restUrl=' . wp_json_encode($rest_url) . ';window.vdDuitkuPopup.nonce=' . wp_json_encode($rest_nonce) . ';window.vdDuitkuPopup.fallbackUrl=' . wp_json_encode($fallback_url) . ';',
            'before'
        );
    }

    private function get_duitku_pop_script() {
        $mode = 'sandbox';

        if (class_exists('Velocity_Addons_Duitku') && method_exists('Velocity_Addons_Duitku', 'options')) {
            $options = Velocity_Addons_Duitku::options();
            if (! empty($options['mode'])) {
                $mode = (string) $options['mode'];
            }
        }

        if ($mode === 'production' || $mode === 'prod' || $mode === 'live') {
            return 'https://app-prod.duitku.com/lib/js/duitku.js';
        }

        return 'https://app-sandbox.duitku.com/lib/js/duitku.js';
    }

    public function render_profile_pay_button($order) {
        if (! $order instanceof LP_Order) {
            return;
        }

        $current_user_id = get_current_user_id();
        if (! $current_user_id) {
            return;
        }

        $is_admin = class_exists('\LearnPress\Models\UserModel')
            ? current_user_can(\LearnPress\Models\UserModel::ROLE_ADMINISTRATOR)
            : current_user_can('administrator');

        if (! $is_admin && (int) $order->get_user_id() !== (int) $current_user_id) {
            return;
        }

        // if (! function_exists('learn_press_is_profile') || ! learn_press_is_profile()) {
        //     return;
        // }

        $payment_method = '';
        if (method_exists($order, 'get_data')) {
            $payment_method = $order->get_data('payment_method', '');
        }
        if (! $payment_method) {
            $payment_method = get_post_meta($order->get_id(), '_payment_method', true);
        }

        if ($payment_method !== 'duitku') {
            return;
        }

        if ($order->get_status() !== 'pending') {
            return;
        }

        $reference = get_post_meta($order->get_id(), '_duitku_reference', true);
        if (! $reference) {
            return;
        }

        echo '<tr class="lp-order-duitku-pay">';
        echo '<th scope="row">' . esc_html__('Payment', 'vd-learn-press-duitku') . '</th>';
        echo '<td><button type="button" class="lp-button vd-duitku-pay btn btn-primary rounded-0" style="border-radius: 0px !important" data-duitku-reference="' . esc_attr($reference) . '">'
            . esc_html__('Pay Now', 'vd-learn-press-duitku') . '</button></td>';
        echo '</tr>';
    }
}
