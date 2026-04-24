<?php
/**
 * Gateway Duitku untuk LearnPress (admin-only placeholder).
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('LP_Gateway_Abstract')) {
    return;
}

    if (!class_exists('LP_Gateway_Duitku')) {
    class LP_Gateway_Duitku extends LP_Gateway_Abstract {
        public $id = 'duitku';

        public function __construct() {
            $this->method_title = __('Duitku', 'vd-learn-press-duitku');
            $this->method_description = __('Make a payment with Duitku.', 'vd-learn-press-duitku');

            parent::__construct();

            $this->title = $this->settings->get('title', $this->method_title);
            $this->description = $this->settings->get('description', $this->method_description);
            $this->enabled = $this->settings->get('enable', 'no');
        }

        // Ambil nomor telepon customer jika tersedia.
        protected function get_customer_phone($order) {
            $user_id = (int) $order->get_user_id();
            if ($user_id > 0) {
                $phone = get_user_meta($user_id, 'billing_phone', true);
                if (!$phone) {
                    $phone = get_user_meta($user_id, 'phone', true);
                }
                if (!$phone) {
                    $phone = get_user_meta($user_id, 'mobile', true);
                }

                return (string) $phone;
            }

            return '';
        }

        public function get_settings(): array {
            return array(
                array(
                    'type'  => 'title',
                    'title' => __('Duitku', 'vd-learn-press-duitku'),
                ),
                array(
                    'title'   => __('Enable', 'vd-learn-press-duitku'),
                    'id'      => '[enable]',
                    'default' => 'no',
                    'type'    => 'checkbox',
                ),
                array(
                    'title'   => __('Title', 'vd-learn-press-duitku'),
                    'id'      => '[title]',
                    'default' => $this->method_title,
                    'type'    => 'text',
                ),
                array(
                    'title'   => __('Description', 'vd-learn-press-duitku'),
                    'id'      => '[description]',
                    'default' => $this->method_description,
                    'type'    => 'textarea',
                ),
                array(
                    'type' => 'sectionend',
                ),
            );
        }

        // Proses pembayaran: buat invoice Duitku memakai Velocity Addon.
        public function process_payment($order_id) {
            // Get order dari learnpress
            $order = learn_press_get_order($order_id);
            if (!$order) {
                return array(
                    'result'  => 'fail',
                    'message' => __('Order tidak valid.', 'vd-learn-press-duitku'),
                );
            }

            // Cek apakah velocity addon sudah aktif atau belum
            // (baru di cek ketika Velocity_Addons_Duitku !exists, maka yang munculdi notice adalah addon belum active)
            if (!class_exists('Velocity_Addons_Duitku')) {
                return array(
                    'result'  => 'fail',
                    'message' => __('Velocity Addon belum aktif.', 'vd-learn-press-duitku'),
                );
            }

            // Ambil data Duitku dari Velocity_Addons_Duitku::options()
            // Fungsinya: ambil callback_url, return_url, dll
            $options = array();
            if (method_exists('Velocity_Addons_Duitku', 'options')) {
                $options = Velocity_Addons_Duitku::options();
            }

            // Siapkan data customer dan item
            $email = $order->get_user_email();
            if (!$email) {
                $email = $order->get_checkout_email();
            }

            $customer_name = $order->get_customer_name();
            $phone = $this->get_customer_phone($order);

            $name_parts = preg_split('/\s+/', trim($customer_name));
            $first_name = $name_parts[0] ?? '';
            $last_name = '';
            if (count($name_parts) > 1) {
                $last_name = implode(' ', array_slice($name_parts, 1));
            }

            $order_items = $order->get_items();
            $item_details = array();
            if ($order_items) {
                foreach ($order_items as $item) {
                    $item_name = $item['name'] ?? __('Course', 'vd-learn-press-duitku');
                    $quantity = isset($item['quantity']) ? (int) $item['quantity'] : 1;
                    $total = isset($item['total']) ? (float) $item['total'] : (float) $order->get_total();
                    $price = $quantity > 0 ? (int) round($total / $quantity) : (int) round($total);

                    $item_details[] = array(
                        'name'     => $item_name,
                        'price'    => $price,
                        'quantity' => $quantity > 0 ? $quantity : 1,
                    );
                }
            } else {
                $item_details[] = array(
                    'name'     => $order->get_title(),
                    'price'    => (int) round($order->get_total()),
                    'quantity' => 1,
                );
            }

            $address = array(
                'firstName'   => $first_name,
                'lastName'    => $last_name,
                'address'     => '',
                'city'        => '',
                'postalCode'  => '',
                'phone'       => $phone,
                'countryCode' => 'ID',
            );

            $customer_detail = array(
                'firstName'       => $first_name,
                'lastName'        => $last_name,
                'email'           => $email,
                'phoneNumber'     => $phone,
                'billingAddress'  => $address,
                'shippingAddress' => $address,
            );
            // Ambil data selesai

            // Buat payload sesuai format duitku
            $params = array(
                'paymentAmount'   => (int) round($order->get_total()),
                'merchantOrderId' => (string) $order_id,
                'productDetails'  => $order->get_title(),
                'additionalParam' => '',
                'merchantUserInfo'=> (string) $order->get_user_id(),
                'customerVaName'  => $customer_name ? $customer_name : $email,
                'email'           => $email ? $email : '',
                'phoneNumber'     => $phone ? $phone : '',
                'itemDetails'     => $item_details,
                'customerDetail'  => $customer_detail,
                'callbackUrl'     => $options['callback_url'] ?? '',
                'returnUrl'       => $options['return_url'] ?? '',
            );

            // Panggil Velocity_Addons_Duitku->createInvoice(...)
            $duitku = new Velocity_Addons_Duitku();
            $result = $duitku->createInvoice($params);

            if (is_wp_error($result)) {
                return array(
                    'result'  => 'fail',
                    'message' => $result->get_error_message(),
                );
            }

            // Simpan reference dan paymentUrl ke meta order
            $payment_url = $result['paymentUrl'] ?? '';
            $reference = $result['reference'] ?? '';

            if (!$payment_url) {
                return array(
                    'result'  => 'fail',
                    'message' => __('Gagal mendapatkan URL pembayaran Duitku.', 'vd-learn-press-duitku'),
                );
            }

            update_post_meta($order_id, '_duitku_reference', $reference);
            update_post_meta($order_id, '_duitku_payment_url', $payment_url);

            // Status order diset pending, dan siapkan popup Duitku (tanpa redirect)
            $order->update_status(LP_ORDER_PENDING);
            $order->add_note(__('Invoice Duitku dibuat, menunggu pembayaran.', 'vd-learn-press-duitku'));

            // Static +7 hours from current time (per request).
            $base_ts = current_time('timestamp', true);
            $ts_plus_7 = $base_ts + (7 * HOUR_IN_SECONDS);
            $now_local = gmdate('Y-m-d H:i:s', $ts_plus_7);
            $now_gmt = gmdate('Y-m-d H:i:s', $ts_plus_7);
            wp_update_post(array(
                'ID'                => $order_id,
                'edit_date'         => true,
                'post_date'         => $now_local,
                'post_date_gmt'     => $now_gmt,
                'post_modified'     => $now_local,
                'post_modified_gmt' => $now_gmt,
            ));

            return array(
                'result'            => 'success',
                'duitku_reference'  => $reference,
            );
        }
    }
}
