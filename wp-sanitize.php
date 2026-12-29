<?php
/*
 * Plugin Name:             WP Data Sanitizer
 * Plugin URI:              https://github.com/Open-WP-Club/wp-sanitize
 * Description:             Sanitizes data for staging environments with various options and batching, including WooCommerce support
 * Version:                 1.2.0
 * Author:                  Open WP Club
 * Author URI:              https://openwpclub.com
 * License:                 GPL-2.0 License
 * Requires at least:       6.8
 * Requires PHP:            8.2
 * Tested up to:            7.1.4
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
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

        register_setting(
            'wp_data_sanitizer_options_group',
            'wp_data_sanitizer_keep_data',
            array(
                'type'              => 'string',
                'default'           => 'no',
                'sanitize_callback' => static fn( $value ) => 'yes' === $value ? 'yes' : 'no',
            )
        );
        add_settings_field(
            'wp_data_sanitizer_keep_data',
            __( 'Uninstall', 'wp-sanitize' ),
            static function () {
                printf(
                    '<label><input type="checkbox" name="wp_data_sanitizer_keep_data" value="yes" %1$s /> %2$s</label><p class="description">%3$s</p>',
                    checked( 'yes', get_option( 'wp_data_sanitizer_keep_data' ), false ),
                    esc_html__( 'Keep data when the plugin is deleted', 'wp-sanitize' ),
                    esc_html__( 'When unticked, deleting the plugin from the Plugins screen also removes its settings and data.', 'wp-sanitize' )
                );
            },
            'wp-data-sanitizer-admin',
            'wp_data_sanitizer_setting_section'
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
        wp_enqueue_script('wp-data-sanitizer-admin-js', plugins_url('assets/js/admin.js', __FILE__), array('jquery'), '1.2.1', true);
        wp_localize_script('wp-data-sanitizer-admin-js', 'wpDataSanitizer', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('wp_data_sanitizer_nonce')
        ));
        wp_enqueue_style('wp-data-sanitizer-admin-css', plugins_url('assets/css/admin.css', __FILE__), array(), '1.2.1');
    }

    /**
     * The enabled steps, in the order they run. Each step pages through its
     * own items, so one data type never shifts the offset of another.
     *
     * @return string[]
     */
    private function enabled_steps($options)
    {
        $options = is_array($options) ? $options : array();
        $on = function ($key) use ($options) {
            return !empty($options[$key]);
        };
        $steps = array();
        if ($on('sanitize_emails') || $on('sanitize_usernames')) {
            $steps[] = 'users';
        }
        if ($on('sanitize_comments')) {
            $steps[] = 'comments';
        }
        if ($this->is_woocommerce_active()) {
            if ($on('sanitize_wc_orders')) {
                $steps[] = 'wc_orders';
            }
            if ($on('sanitize_wc_reviews')) {
                $steps[] = 'wc_reviews';
            }
            if ($on('sanitize_wc_coupons')) {
                $steps[] = 'wc_coupons';
            }
            if ($on('sanitize_wc_subscriptions') && class_exists('WC_Subscriptions')) {
                $steps[] = 'wc_subscriptions';
            }
        }
        return $steps;
    }

    public function sanitize_batch()
    {
        check_ajax_referer('wp_data_sanitizer_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        $options = get_option('wp_data_sanitizer_options');
        $steps = $this->enabled_steps($options);
        $batch_size = 100;
        $step = isset($_POST['step']) ? absint($_POST['step']) : 0;
        $offset = isset($_POST['offset']) ? absint($_POST['offset']) : 0;
        $error_log = array();

        if (!isset($steps[$step])) {
            wp_send_json(array('done' => true, 'progress' => 100, 'processed' => 0, 'total' => 0, 'error_log' => $error_log));
        }

        try {
            $count = $this->run_step($steps[$step], $options, $offset, $batch_size, $error_log);

            // Progress: the finished steps plus this one's offset.
            $total = 0;
            $before = 0;
            foreach ($steps as $i => $name) {
                $step_total = $this->count_step($name);
                $total += $step_total;
                if ($i < $step) {
                    $before += $step_total;
                }
            }
            $done_items = $before + $offset + $count;

            if ($count < $batch_size) {
                $step++;
                $offset = 0;
            } else {
                $offset += $count;
            }
            $done = !isset($steps[$step]);

            wp_send_json(array(
                'processed' => $done_items,
                'total' => $total,
                'progress' => $done ? 100 : ($total > 0 ? min(99, $done_items / $total * 100) : 0),
                'done' => $done,
                'error_log' => $error_log,
                'step' => $step,
                'offset' => $offset,
            ));
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => $e->getMessage(),
                'step' => $step,
                'offset' => $offset,
                'error_log' => $error_log,
            ));
        }
    }

    /**
     * Sanitize one batch of a step.
     *
     * @return int how many items the batch read; fewer than $limit ends the step
     */
    private function run_step($step, $options, $offset, $limit, &$error_log)
    {
        switch ($step) {
            case 'users':
                return $this->sanitize_users_batch($options, $offset, $limit, $error_log);
            case 'comments':
                return $this->sanitize_comments_batch($offset, $limit, $error_log);
            case 'wc_orders':
                return $this->sanitize_orders_batch('shop_order', $offset, $limit, $error_log);
            case 'wc_reviews':
                return $this->sanitize_wc_reviews_batch($offset, $limit, $error_log);
            case 'wc_coupons':
                return $this->sanitize_wc_coupons_batch($offset, $limit, $error_log);
            case 'wc_subscriptions':
                return $this->sanitize_orders_batch('shop_subscription', $offset, $limit, $error_log);
        }
        return 0;
    }

    private function count_step($step)
    {
        global $wpdb;
        switch ($step) {
            case 'users':
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users}");
            case 'comments':
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->comments}");
            case 'wc_orders':
            case 'wc_subscriptions':
                $result = wc_get_orders(array(
                    'type' => $step === 'wc_orders' ? 'shop_order' : 'shop_subscription',
                    'status' => 'any',
                    'limit' => 1,
                    'paginate' => true,
                    'return' => 'ids',
                ));
                return (int) $result->total;
            case 'wc_reviews':
                return (int) get_comments(array('post_type' => 'product', 'count' => true));
            case 'wc_coupons':
                $query = new WP_Query(array('post_type' => 'shop_coupon', 'post_status' => 'any', 'posts_per_page' => 1, 'fields' => 'ids'));
                return (int) $query->found_posts;
        }
        return 0;
    }

    private function sanitize_users_batch($options, $offset, $limit, &$error_log)
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $users = $wpdb->get_results($wpdb->prepare("SELECT ID, user_email FROM {$wpdb->users} ORDER BY ID LIMIT %d, %d", $offset, $limit));
        foreach ($users as $user) {
            $user_obj = new WP_User($user->ID);
            if (array_intersect($user_obj->roles, $this->excluded_roles)) {
                $error_log[] = "Skipped sanitization for user ID: " . $user->ID . " (excluded role)";
                continue;
            }

            if (!empty($options['sanitize_emails'])) {
                $sanitized_email = md5($user->user_email) . '@example.com';
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $result = $wpdb->update($wpdb->users, array('user_email' => $sanitized_email), array('ID' => $user->ID));
                if ($result === false) {
                    $error_log[] = "Failed to update email for user ID: " . $user->ID;
                }
            }

            if (!empty($options['sanitize_usernames'])) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $result = $wpdb->update(
                    $wpdb->users,
                    array('user_login' => 'user_' . $user->ID, 'display_name' => 'User ' . $user->ID),
                    array('ID' => $user->ID)
                );
                if ($result === false) {
                    $error_log[] = "Failed to update username for user ID: " . $user->ID;
                }
            }
            clean_user_cache($user_obj);
        }
        return count($users);
    }

    private function sanitize_comments_batch($offset, $limit, &$error_log)
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $comments = $wpdb->get_results($wpdb->prepare("SELECT comment_ID FROM {$wpdb->comments} ORDER BY comment_ID LIMIT %d, %d", $offset, $limit));
        foreach ($comments as $comment) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $result = $wpdb->update(
                $wpdb->comments,
                array('comment_content' => 'Sanitized comment ' . $comment->comment_ID),
                array('comment_ID' => $comment->comment_ID)
            );
            if ($result === false) {
                $error_log[] = "Failed to update content for comment ID: " . $comment->comment_ID;
            }
            clean_comment_cache($comment->comment_ID);
        }
        return count($comments);
    }

    private function sanitize_wc_order($order)
    {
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
        $order->set_billing_email('john.doe' . $order->get_id() . '@example.com');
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
        $order->set_customer_ip_address('127.0.0.1');
        $order->set_customer_user_agent('');

        $order->save();
    }

    /**
     * Orders or subscriptions, read through WooCommerce so it works with both
     * HPOS and posts storage. Refunds are left out: they have no addresses.
     */
    private function sanitize_orders_batch($type, $offset, $limit, &$error_log)
    {
        $ids = wc_get_orders(array(
            'type' => $type,
            'status' => 'any',
            'limit' => $limit,
            'offset' => $offset,
            'orderby' => 'ID',
            'order' => 'ASC',
            'return' => 'ids',
        ));
        foreach ($ids as $id) {
            $order = wc_get_order($id);
            if (!$order || !method_exists($order, 'set_billing_first_name')) {
                $error_log[] = "Failed to load order ID: " . $id;
                continue;
            }
            $this->sanitize_wc_order($order);
        }
        return count($ids);
    }

  private function sanitize_wc_reviews_batch($offset, $limit, &$error_log)
  {
    $reviews = get_comments(array(
      'post_type' => 'product',
      'number' => $limit,
      'offset' => $offset,
      'orderby' => 'comment_ID',
      'order' => 'ASC',
    ));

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
    }
    return count($reviews);
  }

  private function sanitize_wc_coupons_batch($offset, $limit, &$error_log)
  {
    $coupons = get_posts(array(
      'post_type' => 'shop_coupon',
      'post_status' => 'any',
      'posts_per_page' => $limit,
      'offset' => $offset,
      'orderby' => 'ID',
      'order' => 'ASC',
    ));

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
    }
    return count($coupons);
  }

  private function is_woocommerce_active()
  {
    return class_exists('WooCommerce');
  }
}

$wp_data_sanitizer = WP_Data_Sanitizer::get_instance();