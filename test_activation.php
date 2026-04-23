<?php

define('ABSPATH', __DIR__ . '/');
define('WP_RAG_VERSION', '1.0.0');

// Mock WP Functions
function plugin_dir_path() { return __DIR__ . '/wp-rag-chatbot/'; }
function plugin_dir_url() { return 'http://localhost/'; }
function plugin_basename() { return 'wp-rag-chatbot.php'; }
function register_activation_hook() {}
function register_deactivation_hook() {}
function add_action() {}
function add_filter() {}
function is_admin() { return true; }
function wp_create_nonce() { return 'nonce'; }
function rest_url() { return 'http://localhost/wp-json/'; }
function esc_url_raw($url) { return $url; }
function get_option($key, $default = false) { return $default; }
function add_option() {}
function update_option() {}
function flush_rewrite_rules() {}

// Mock WP DB
class wpdb_mock {
    public $prefix = 'wp_';
    public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
    public function query() {}
}
$GLOBALS['wpdb'] = new wpdb_mock();

// Mock upgrade functions
if (!file_exists(__DIR__ . '/wp-admin/includes')) {
    mkdir(__DIR__ . '/wp-admin/includes', 0777, true);
}
file_put_contents(__DIR__ . '/wp-admin/includes/upgrade.php', '<?php function dbDelta() {} ?>');

// Include
require 'wp-rag-chatbot/wp-rag-chatbot.php';

// Try activating
$plugin = WP_RAG_Chatbot::get_instance();
$plugin->activate();
echo "Activated successfully.\n";
