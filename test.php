<?php
define('ABSPATH', __DIR__ . '/');
define('WP_RAG_VERSION', '1.0.0');
define('WP_RAG_PLUGIN_DIR', __DIR__ . '/wp-rag-chatbot/');
define('WP_RAG_PLUGIN_URL', 'http://localhost/');
define('WP_RAG_PLUGIN_BASENAME', 'wp-rag-chatbot.php');

function plugin_dir_path() { return __DIR__ . '/wp-rag-chatbot/'; }
function plugin_dir_url() { return 'http://localhost/'; }
function plugin_basename() { return 'wp-rag-chatbot.php'; }
function register_activation_hook() {}
function register_deactivation_hook() {}
function add_action() {}
function add_filter() {}
function is_admin() { return true; }

require 'wp-rag-chatbot/wp-rag-chatbot.php';

echo "All included successfully.\n";
