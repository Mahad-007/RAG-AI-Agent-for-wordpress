<?php
/**
 * Plugin Name: WP RAG Chatbot
 * Plugin URI: 
 * Description: AI-powered RAG chatbot that answers from your documents with lead capture.
 * Version: 1.1.0
 * Author: Muhammad Ahmad Saleem
 * License:
 * Text Domain: wp-rag-chatbot
 * Requires at least: 6.0
 * Requires PHP: 8.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('WP_RAG_VERSION')) {
    define('WP_RAG_VERSION', '1.1.0');
}
if (!defined('WP_RAG_PLUGIN_DIR')) {
    define('WP_RAG_PLUGIN_DIR', plugin_dir_path(__FILE__));
}
if (!defined('WP_RAG_PLUGIN_URL')) {
    define('WP_RAG_PLUGIN_URL', plugin_dir_url(__FILE__));
}
if (!defined('WP_RAG_PLUGIN_BASENAME')) {
    define('WP_RAG_PLUGIN_BASENAME', plugin_basename(__FILE__));
}

// Include files
require_once WP_RAG_PLUGIN_DIR . 'includes/providers/class-llm-provider.php';
require_once WP_RAG_PLUGIN_DIR . 'includes/providers/class-openai-provider.php';
require_once WP_RAG_PLUGIN_DIR . 'includes/providers/class-anthropic-provider.php';
require_once WP_RAG_PLUGIN_DIR . 'includes/providers/class-google-provider.php';
require_once WP_RAG_PLUGIN_DIR . 'includes/providers/class-openrouter-provider.php';
require_once WP_RAG_PLUGIN_DIR . 'includes/class-document-processor.php';
require_once WP_RAG_PLUGIN_DIR . 'includes/class-site-content-processor.php';
require_once WP_RAG_PLUGIN_DIR . 'includes/class-embedding-engine.php';
require_once WP_RAG_PLUGIN_DIR . 'includes/class-rag-engine.php';
require_once WP_RAG_PLUGIN_DIR . 'includes/class-conversation-manager.php';
require_once WP_RAG_PLUGIN_DIR . 'includes/class-rest-api.php';
require_once WP_RAG_PLUGIN_DIR . 'admin/class-admin-pages.php';

/**
 * Main plugin class
 */
if (!class_exists('WP_RAG_Chatbot')) {
class WP_RAG_Chatbot
{

    private static $instance = null;

    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        register_activation_hook(__FILE__, [$this, 'activate']);
        register_deactivation_hook(__FILE__, [$this, 'deactivate']);

        add_action('init', [$this, 'init']);
        add_action('rest_api_init', [$this, 'register_rest_routes']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_assets']);

        // Ensure DOCX uploads are allowed
        add_filter('upload_mimes', [$this, 'allow_docx_upload']);

        // Auto-sync site content when posts are saved or deleted
        add_action('save_post', [$this, 'handle_post_save'], 10, 2);
        add_action('before_delete_post', [$this, 'handle_post_delete']);

        if (is_admin()) {
            $admin = new WP_RAG_Admin_Pages();
            $admin->init();
        }
    }

    /**
     * Allow DOCX file uploads
     */
    public function allow_docx_upload($mimes)
    {
        if (!is_array($mimes)) {
            $mimes = [];
        }
        $mimes['docx'] = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        return $mimes;
    }

    /**
     * Plugin activation — create database tables
     */
    public function activate()
    {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $sql = [];

        // Documents table
        $table_documents = $wpdb->prefix . 'rag_documents';
        $sql[] = "CREATE TABLE $table_documents (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            title varchar(255) NOT NULL,
            filename varchar(255) NOT NULL,
            file_path varchar(500) NOT NULL,
            file_size bigint(20) unsigned DEFAULT 0,
            chunk_count int(11) unsigned DEFAULT 0,
            status varchar(20) DEFAULT 'pending',
            source varchar(20) DEFAULT 'upload',
            source_id bigint(20) unsigned DEFAULT NULL,
            error_message text DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY status (status),
            KEY source (source),
            KEY source_id (source_id)
        ) $charset_collate;";

        // Chunks table with embeddings
        $table_chunks = $wpdb->prefix . 'rag_chunks';
        $sql[] = "CREATE TABLE $table_chunks (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            document_id bigint(20) unsigned NOT NULL,
            chunk_index int(11) unsigned NOT NULL,
            content text NOT NULL,
            heading varchar(500) DEFAULT '',
            token_count int(11) unsigned DEFAULT 0,
            embedding longblob DEFAULT NULL,
            embedding_model varchar(100) DEFAULT '',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY document_id (document_id),
            KEY chunk_index (chunk_index)
        ) $charset_collate;";

        // Conversations table
        $table_conversations = $wpdb->prefix . 'rag_conversations';
        $sql[] = "CREATE TABLE $table_conversations (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            session_id varchar(64) NOT NULL,
            lead_id bigint(20) unsigned DEFAULT NULL,
            message_count int(11) unsigned DEFAULT 0,
            lead_asked tinyint(1) DEFAULT 0,
            ip_address varchar(45) DEFAULT '',
            user_agent varchar(500) DEFAULT '',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY session_id (session_id),
            KEY lead_id (lead_id),
            KEY created_at (created_at)
        ) $charset_collate;";

        // Messages table
        $table_messages = $wpdb->prefix . 'rag_messages';
        $sql[] = "CREATE TABLE $table_messages (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            conversation_id bigint(20) unsigned NOT NULL,
            role varchar(20) NOT NULL,
            content text NOT NULL,
            sources text DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY conversation_id (conversation_id),
            KEY created_at (created_at)
        ) $charset_collate;";

        // Leads table
        $table_leads = $wpdb->prefix . 'rag_leads';
        $sql[] = "CREATE TABLE $table_leads (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            conversation_id bigint(20) unsigned DEFAULT NULL,
            session_id varchar(64) DEFAULT '',
            phone varchar(20) DEFAULT '',
            name varchar(100) DEFAULT '',
            email varchar(255) DEFAULT '',
            ip_address varchar(45) DEFAULT '',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY conversation_id (conversation_id),
            KEY created_at (created_at)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        foreach ($sql as $query) {
            dbDelta($query);
        }

        // Set default options
        $defaults = [
            'wp_rag_provider' => 'openai',
            'wp_rag_model' => 'gpt-4o-mini',
            'wp_rag_embedding_model' => 'text-embedding-3-small',
            'wp_rag_api_key_openai' => '',
            'wp_rag_api_key_anthropic' => '',
            'wp_rag_api_key_google' => '',
            'wp_rag_api_key_openrouter' => '',
            'wp_rag_company_phone' => '',
            'wp_rag_widget_color' => '#6C63FF',
            'wp_rag_widget_position' => 'bottom-right',
            'wp_rag_widget_welcome' => 'Hi there! 👋 How can I help you today?',
            'wp_rag_bot_name' => 'AI Assistant',
            'wp_rag_lead_trigger' => 3,
            'wp_rag_auto_sync' => '0',
            'wp_rag_sync_post_types' => 'post,page',
        ];

        foreach ($defaults as $key => $value) {
            if (false === get_option($key)) {
                add_option($key, $value);
            }
        }

        update_option('wp_rag_db_version', WP_RAG_VERSION);
        flush_rewrite_rules();
    }

    /**
     * Plugin deactivation
     */
    public function deactivate()
    {
        flush_rewrite_rules();
    }

    /**
     * Initialize plugin
     */
    public function init()
    {
        $this->maybe_upgrade_db();
    }

    /**
     * Upgrade database schema for existing installations
     */
    private function maybe_upgrade_db()
    {
        $current_version = get_option('wp_rag_db_version', '1.0.0');

        if (version_compare($current_version, '1.1.0', '<')) {
            global $wpdb;
            $table = $wpdb->prefix . 'rag_documents';

            // Check if columns already exist before adding
            $columns = $wpdb->get_col("DESCRIBE $table", 0);

            if (!in_array('source', $columns)) {
                $wpdb->query("ALTER TABLE $table ADD COLUMN source varchar(20) DEFAULT 'upload' AFTER status");
                $wpdb->query("ALTER TABLE $table ADD INDEX source (source)");
                // Backfill existing uploaded documents
                $wpdb->query("UPDATE $table SET source = 'upload' WHERE source IS NULL");
            }

            if (!in_array('source_id', $columns)) {
                $wpdb->query("ALTER TABLE $table ADD COLUMN source_id bigint(20) unsigned DEFAULT NULL AFTER source");
                $wpdb->query("ALTER TABLE $table ADD INDEX source_id (source_id)");
            }

            // Add new default options
            if (false === get_option('wp_rag_auto_sync')) {
                add_option('wp_rag_auto_sync', '0');
            }
            if (false === get_option('wp_rag_sync_post_types')) {
                add_option('wp_rag_sync_post_types', 'post,page');
            }

            update_option('wp_rag_db_version', '1.1.0');
        }
    }

    /**
     * Handle post save — auto-sync if enabled
     */
    public function handle_post_save($post_id, $post)
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (wp_is_post_revision($post_id)) return;
        if (get_option('wp_rag_auto_sync', '0') !== '1') return;

        // Check if post type is in the configured sync list
        $sync_types = array_map('trim', explode(',', get_option('wp_rag_sync_post_types', 'post,page')));
        if (!in_array($post->post_type, $sync_types)) return;

        $processor = new WP_RAG_Site_Content_Processor();

        if ($post->post_status === 'publish') {
            $processor->sync_post($post_id);
        } else {
            // Post was unpublished — remove stale content
            $processor->delete_post_document($post_id);
        }
    }

    /**
     * Handle post deletion — remove from RAG index
     */
    public function handle_post_delete($post_id)
    {
        $processor = new WP_RAG_Site_Content_Processor();
        $processor->delete_post_document($post_id);
    }

    /**
     * Register REST API routes
     */
    public function register_rest_routes()
    {
        $rest_api = new WP_RAG_REST_API();
        $rest_api->register_routes();
    }

    /**
     * Enqueue frontend chat widget assets
     */
    public function enqueue_frontend_assets()
    {
        if (is_admin()) {
            return;
        }

        $widget_color = get_option('wp_rag_widget_color', '#6C63FF');
        $widget_position = get_option('wp_rag_widget_position', 'bottom-right');
        $welcome_message = get_option('wp_rag_widget_welcome', 'Hi there! 👋 How can I help you today?');
        $bot_name = get_option('wp_rag_bot_name', 'AI Assistant');
        $lead_trigger = intval(get_option('wp_rag_lead_trigger', 3));
        $company_phone = get_option('wp_rag_company_phone', '');

        wp_enqueue_style(
            'wp-rag-chat-widget',
            WP_RAG_PLUGIN_URL . 'assets/css/chat-widget.css',
            [],
            filemtime(WP_RAG_PLUGIN_DIR . 'assets/css/chat-widget.css')
        );

        wp_enqueue_script(
            'wp-rag-chat-widget',
            WP_RAG_PLUGIN_URL . 'assets/js/chat-widget.js',
            [],
            filemtime(WP_RAG_PLUGIN_DIR . 'assets/js/chat-widget.js'),
            true
        );

        wp_localize_script('wp-rag-chat-widget', 'wpRagChatbot', [
            'restUrl' => esc_url_raw(rest_url('rag-chatbot/v1/')),
            'nonce' => wp_create_nonce('wp_rest'),
            'widgetColor' => sanitize_hex_color($widget_color),
            'widgetPosition' => $widget_position,
            'welcomeMessage' => esc_html($welcome_message),
            'botName' => esc_html($bot_name),
            'leadTrigger' => $lead_trigger,
            'companyPhone' => esc_html($company_phone),
        ]);
    }

    /**
     * Get LLM provider instance
     */
    public static function get_provider($provider_name = null)
    {
        if (!$provider_name) {
            $provider_name = get_option('wp_rag_provider', 'openai');
        }

        switch ($provider_name) {
            case 'anthropic':
                $api_key = get_option('wp_rag_api_key_anthropic', '');
                return new WP_RAG_Anthropic_Provider($api_key);
            case 'google':
                $api_key = get_option('wp_rag_api_key_google', '');
                return new WP_RAG_Google_Provider($api_key);
            case 'openrouter':
                $api_key = get_option('wp_rag_api_key_openrouter', '');
                return new WP_RAG_OpenRouter_Provider($api_key);
            case 'openai':
            default:
                $api_key = get_option('wp_rag_api_key_openai', '');
                return new WP_RAG_OpenAI_Provider($api_key);
        }
    }

    /**
     * Get embedding provider (falls back to OpenAI for providers without embedding support)
     */
    public static function get_embedding_provider()
    {
        $provider_name = get_option('wp_rag_provider', 'openai');

        if ($provider_name === 'anthropic') {
            // Anthropic doesn't have embeddings, fall back
            $api_key = get_option('wp_rag_api_key_openrouter', '');
            if (!empty($api_key)) {
                return new WP_RAG_OpenRouter_Provider($api_key);
            }
            $api_key = get_option('wp_rag_api_key_openai', '');
            if (!empty($api_key)) {
                return new WP_RAG_OpenAI_Provider($api_key);
            }
            $api_key = get_option('wp_rag_api_key_google', '');
            if (!empty($api_key)) {
                return new WP_RAG_Google_Provider($api_key);
            }
            // No embedding-capable provider has a valid API key
            return null;
        }

        return self::get_provider($provider_name);
    }
}
}

// Initialize the plugin
WP_RAG_Chatbot::get_instance();
