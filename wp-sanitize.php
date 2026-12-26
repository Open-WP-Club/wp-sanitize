<?php
/*
 * Plugin Name:             WP Data Sanitizer
 * Plugin URI:              https://github.com/Open-WP-Club/wp-internal-linking
 * Description:             Sanitizes data for staging environments with various options and batching, including WooCommerce support
 * Version:                 1.1.1
 * Author:                  Open WP Club
 * Author URI:              https://openwpclub.com
 * License:                 GPL-2.0 License
 * Requires Plugins:        
 * Requires at least:       6.0
 * Requires PHP:            7.4
 * Tested up to:            7.1.4
 */

if (!defined('ABSPATH')) exit; // Exit if accessed directly

class WP_Data_Sanitizer
{
    private static $instance = null;
    private $options;
    private $excluded_roles = array('administrator', 'editor', 'author', 'contributor', 'shop_manager');

    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_action('admin_menu', array($this, 'add_plugin_page'));
        add_action('admin_init', array($this, 'page_init'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        add_action('wp_ajax_sanitize_batch', array($this, 'sanitize_batch'));
    }

    public function add_plugin_page()
    {
        add_management_page(
            'WP Data Sanitizer',
            'Data Sanitizer',
            'manage_options',
            'wp-data-sanitizer',
            array($this, 'create_admin_page')
        );
    }

    public function create_admin_page()
    {
        $this->options = get_option('wp_data_sanitizer_options');
?>
        <div class="wrap">
            <h1 class="wp-heading-inline">WP Data Sanitizer</h1>
            <hr class="wp-header-end">

            <div class="notice notice-warning">
                <p><strong>Warning:</strong> This plugin will modify your database. Please make sure you have a backup before proceeding.</p>
            </div>

            <div class="card">
                <form method="post" action="options.php">
                    <?php
                    settings_fields('wp_data_sanitizer_options_group');
                    do_settings_sections('wp-data-sanitizer-admin');
                    submit_button('Save Settings');
                    ?>
                </form>
            </div>

            <div class="card">
                <h2 class="title">Run Sanitization</h2>
                <p>Click the button below to start the sanitization process:</p>
                <button id="start-sanitization" class="button button-primary">Start Sanitization</button>
                <div id="sanitization-progress" style="display:none; margin-top: 20px;">
                    <div class="progress-bar-wrapper">
                        <div id="sanitization-bar"></div>
                    </div>
                    <p id="sanitization-status"></p>
                </div>
            </div>
        </div>
<?php
    }

    public function page_init()
    {
        register_setting(
            'wp_data_sanitizer_options_group',
            'wp_data_sanitizer_options',
            array($this, 'sanitize')
        );

        add_settings_section(
            'wp_data_sanitizer_setting_section',
            'Sanitization Options',
            array($this, 'section_info'),
            'wp-data-sanitizer-admin'
        );

        add_settings_field(
            'sanitize_emails',
            'Sanitize Emails',
            array($this, 'checkbox_callback'),
            'wp-data-sanitizer-admin',
            'wp_data_sanitizer_setting_section',
            array('sanitize_emails')
        );

        add_settings_field(
            'sanitize_usernames',
            'Sanitize Usernames',
            array($this, 'checkbox_callback'),
            'wp-data-sanitizer-admin',
            'wp_data_sanitizer_setting_section',
            array('sanitize_usernames')
        );

        add_settings_field(
            'sanitize_comments',
            'Sanitize Comments',
            array($this, 'checkbox_callback'),
            'wp-data-sanitizer-admin',
            'wp_data_sanitizer_setting_section',
            array('sanitize_comments')
        );

        if ($this->is_woocommerce_active()) {
            add_settings_field(
                'sanitize_wc_orders',
                'Sanitize WooCommerce Orders',
                array($this, 'checkbox_callback'),
                'wp-data-sanitizer-admin',
                'wp_data_sanitizer_setting_section',
                array('sanitize_wc_orders')
            );
            add_settings_field(
                'sanitize_wc_reviews',
                'Sanitize WooCommerce Product Reviews',
                array($this, 'checkbox_callback'),
                'wp-data-sanitizer-admin',
                'wp_data_sanitizer_setting_section',
                array('sanitize_wc_reviews')
            );
            add_settings_field(
                'sanitize_wc_coupons',
                'Sanitize WooCommerce Coupons',
                array($this, 'checkbox_callback'),
                'wp-data-sanitizer-admin',
                'wp_data_sanitizer_setting_section',
                array('sanitize_wc_coupons')
            );
            if (class_exists('WC_Subscriptions')) {
                add_settings_field(
                    'sanitize_wc_subscriptions',
                    'Sanitize WooCommerce Subscriptions',
                    array($this, 'checkbox_callback'),
                    'wp-data-sanitizer-admin',
                    'wp_data_sanitizer_setting_section',
                    array('sanitize_wc_subscriptions')
                );
            }
        }
    }

    public function sanitize($input)
    {
        $new_input = array();
        $new_input['sanitize_emails'] = isset($input['sanitize_emails']) ? true : false;
        $new_input['sanitize_usernames'] = isset($input['sanitize_usernames']) ? true : false;
        $new_input['sanitize_comments'] = isset($input['sanitize_comments']) ? true : false;
        $new_input['sanitize_wc_orders'] = isset($input['sanitize_wc_orders']) ? true : false;
        $new_input['sanitize_wc_reviews'] = isset($input['sanitize_wc_reviews']) ? true : false;
        $new_input['sanitize_wc_coupons'] = isset($input['sanitize_wc_coupons']) ? true : false;
        $new_input['sanitize_wc_subscriptions'] = isset($input['sanitize_wc_subscriptions']) ? true : false;
        return $new_input;
    }

    public function section_info()
    {
        echo 'Choose which data to sanitize:';
    }

    public function checkbox_callback($args)
    {
        $option = $args[0];
        echo '<input type="checkbox" id="' . esc_attr($option) . '" name="wp_data_sanitizer_options[' . esc_attr($option) . ']" value="1" ' . checked(! empty($this->options[$option]), true, false) . '/>';
    }

    public function enqueue_admin_scripts($hook)
    {
        if ('tools_page_wp-data-sanitizer' !== $hook) {
            return;
        }
        wp_enqueue_script('wp-data-sanitizer-admin-js', plugins_url('assets/js/admin.js', __FILE__), array('jquery'), '1.2.0', true);
        wp_localize_script('wp-data-sanitizer-admin-js', 'wpDataSanitizer', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('wp_data_sanitizer_nonce')
        ));
        wp_enqueue_style('wp-data-sanitizer-admin-css', plugins_url('assets/css/admin.css', __FILE__), array(), '1.2.0');
    }

    public function sanitize_batch()
    {
        check_ajax_referer('wp_data_sanitizer_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        global $wpdb;
        $options = get_option('wp_data_sanitizer_options');
        $batch_size = 100;
        $offset = isset($_POST['offset']) ? intval($_POST['offset']) : 0;

        $total = 0;
        $processed = 0;
        $error_log = array();

        try {
            if ($options['sanitize_emails'] || $options['sanitize_usernames']) {
                $total += $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users}");
                $users = $wpdb->get_results($wpdb->prepare("SELECT ID, user_email FROM {$wpdb->users} LIMIT %d, %d", $offset, $batch_size));
                foreach ($users as $user) {
                    $user_obj = new WP_User($user->ID);
                    $user_roles = $user_obj->roles;

                    $should_sanitize = !array_intersect($user_roles, $this->excluded_roles);

                    if ($should_sanitize) {
                        if ($options['sanitize_emails']) {
                            $sanitized_email = md5($user->user_email) . '@example.com';
                            $result = $wpdb->update($wpdb->users, array('user_email' => $sanitized_email), array('ID' => $user->ID));
                            if ($result === false) {
                                $error_log[] = "Failed to update email for user ID: " . $user->ID;
                            }
                        }

                        if ($options['sanitize_usernames']) {
                            $result = $wpdb->update(
                                $wpdb->users,
                                array('user_login' => 'user_' . $user->ID, 'display_name' => 'User ' . $user->ID),
                                array('ID' => $user->ID)
                            );
                            if ($result === false) {
                                $error_log[] = "Failed to update username for user ID: " . $user->ID;
                            }
                        }
                    } else {
                        $error_log[] = "Skipped sanitization for user ID: " . $user->ID . " (excluded role)";
                    }

                    $processed++;
                }
            }

            if ($options['sanitize_comments']) {
                $total += $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->comments}");
                $comments = $wpdb->get_results($wpdb->prepare("SELECT comment_ID FROM {$wpdb->comments} LIMIT %d, %d", $offset, $batch_size));
                foreach ($comments as $comment) {
                    $result = $wpdb->update(
                        $wpdb->comments,
                        array('comment_content' => 'Sanitized comment ' . $comment->comment_ID),
                        array('comment_ID' => $comment->comment_ID)
                    );
                    if ($result === false) {
                        $error_log[] = "Failed to update content for comment ID: " . $comment->comment_ID;
                    }
                    $processed++;
                }
            }

            if ($this->is_woocommerce_active()) {
                if ($options['sanitize_wc_orders']) {
                    $this->sanitize_wc_orders_batch($offset, $batch_size, $total, $processed, $error_log);
                }
                if ($options['sanitize_wc_reviews']) {
                    $this->sanitize_wc_reviews_batch($offset, $batch_size, $total, $processed, $error_log);
                }
                if ($options['sanitize_wc_coupons']) {
                    $this->sanitize_wc_coupons_batch($offset, $batch_size, $total, $processed, $error_log);
                }
                if ($options['sanitize_wc_subscriptions'] && class_exists('WC_Subscriptions')) {
                    $this->sanitize_wc_subscriptions_batch($offset, $batch_size, $total, $processed, $error_log);
                }
            }

            $progress = ($offset + $processed) / $total * 100;
            $done = ($offset + $processed) >= $total;

            wp_send_json(array(
                'processed' => $processed,
                'total' => $total,
                'progress' => $progress,
                'done' => $done,
                'error_log' => $error_log,
                'last_offset' => $offset,
                'next_offset' => $offset + $processed
            ));
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => $e->getMessage(),
                'last_offset' => $offset,
                'processed' => $processed,
                'error_log' => $error_log
            ));
        }
    }

    private function sanitize_wc_order($order_id)
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        // Sanitize billing information
        $order->set_billing_first_name('John');
        $order->set_billing_last_name('Doe');
        $order->set_billing_company('Example Company');
        $order->set_billing_address_1('123 Main St');
        $order->set_billing_address_2('');
        $order->set_billing_city('Anytown');
        $order->set_billing_state('CA');
        $order->set_billing_postcode('12345');
        $order->set_billing_country('US');
        $order->set_billing_email('john.doe' . $order_id . '@example.com');
        $order->set_billing_phone('555-123-4567');

        // Sanitize shipping information
        $order->set_shipping_first_name('Jane');
        $order->set_shipping_last_name('Doe');
        $order->set_shipping_company('Example Company');
        $order->set_shipping_address_1('456 Elm St');
        $order->set_shipping_address_2('');
        $order->set_shipping_city('Othertown');
        $order->set_shipping_state('NY');
        $order->set_shipping_postcode('67890');
        $order->set_shipping_country('US');

        $order->save();
    }

  private function sanitize_wc_orders_batch($offset, $batch_size, &$total, &$processed, &$error_log)
  {
    global $wpdb;
    $total += $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders");
    $orders = $wpdb->get_results($wpdb->prepare("SELECT id FROM {$wpdb->prefix}wc_orders LIMIT %d, %d", $offset, $batch_size));
    foreach ($orders as $order) {
      $this->sanitize_wc_order($order->id);
      $processed++;
    }
  }

  private function sanitize_wc_reviews_batch($offset, $batch_size, &$total, &$processed, &$error_log)
  {
    $args = array(
      'post_type' => 'product',
      'status' => 'approve',
      'number' => $batch_size,
      'offset' => $offset,
    );
    $total += get_comments(array_merge($args, array('count' => true)));
    $reviews = get_comments($args);

    foreach ($reviews as $review) {
      $sanitized_content = 'Sanitized review for product ID: ' . $review->comment_post_ID;
      $result = wp_update_comment(array(
        'comment_ID' => $review->comment_ID,
        'comment_content' => $sanitized_content,
        'comment_author' => 'Anonymous',
        'comment_author_email' => 'anonymous' . $review->comment_ID . '@example.com',
      ));
      if ($result === false) {
        $error_log[] = "Failed to update review ID: " . $review->comment_ID;
      }
      $processed++;
    }
  }

  private function sanitize_wc_coupons_batch($offset, $batch_size, &$total, &$processed, &$error_log)
  {
    $args = array(
      'post_type' => 'shop_coupon',
      'posts_per_page' => $batch_size,
      'offset' => $offset,
    );
    $total += wp_count_posts('shop_coupon')->publish;
    $coupons = get_posts($args);

    foreach ($coupons as $coupon) {
      $sanitized_code = 'SANITIZED_' . $coupon->ID;
      $result = wp_update_post(array(
        'ID' => $coupon->ID,
        'post_title' => $sanitized_code,
        'post_name' => sanitize_title($sanitized_code),
      ));
      if ($result === 0) {
        $error_log[] = "Failed to update coupon ID: " . $coupon->ID;
      } else {
        update_post_meta($coupon->ID, 'coupon_amount', '0');
        update_post_meta($coupon->ID, 'customer_email', array());
      }
      $processed++;
    }
  }

  private function sanitize_wc_subscriptions_batch($offset, $batch_size, &$total, &$processed, &$error_log)
  {
    if (!class_exists('WC_Subscriptions')) {
      return;
    }

    $args = array(
      'post_type' => 'shop_subscription',
      'posts_per_page' => $batch_size,
      'offset' => $offset,
    );
    $total += wp_count_posts('shop_subscription')->publish;
    $subscriptions = get_posts($args);

    foreach ($subscriptions as $subscription) {
      $wc_subscription = wcs_get_subscription($subscription->ID);
      if ($wc_subscription) {
        $wc_subscription->set_billing_first_name('John');
        $wc_subscription->set_billing_last_name('Doe');
        $wc_subscription->set_billing_company('Example Company');
        $wc_subscription->set_billing_address_1('123 Main St');
        $wc_subscription->set_billing_city('Anytown');
        $wc_subscription->set_billing_state('CA');
        $wc_subscription->set_billing_postcode('12345');
        $wc_subscription->set_billing_country('US');
        $wc_subscription->set_billing_email('john.doe' . $subscription->ID . '@example.com');
        $wc_subscription->set_billing_phone('555-123-4567');
        $result = $wc_subscription->save();
        if (is_wp_error($result)) {
          $error_log[] = "Failed to update subscription ID: " . $subscription->ID . ". Error: " . $result->get_error_message();
        }
      } else {
        $error_log[] = "Failed to get subscription object for ID: " . $subscription->ID;
      }
      $processed++;
    }
  }

  private function is_woocommerce_active()
  {
    return class_exists('WooCommerce');
  }
}

$wp_data_sanitizer = WP_Data_Sanitizer::get_instance();