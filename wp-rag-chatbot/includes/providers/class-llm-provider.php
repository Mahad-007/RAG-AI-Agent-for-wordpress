<?php
/**
 * Abstract LLM Provider base class
 */

if (!defined('ABSPATH')) {
    exit;
}

abstract class WP_RAG_LLM_Provider {

    protected $api_key;

    public function __construct($api_key) {
        $this->api_key = $api_key;
    }

    /**
     * Get the provider display name
     */
    abstract public function get_name();

    /**
     * Get available chat models
     * @return array ['model-id' => 'Display Name']
     */
    abstract public function get_models();

    /**
     * Get available embedding models
     * @return array ['model-id' => 'Display Name'] or empty if not supported
     */
    abstract public function get_embedding_models();

    /**
     * Send a chat completion request
     * @param array $messages [['role' => 'user|assistant|system', 'content' => '...']]
     * @param array $options ['model' => '...', 'temperature' => 0.7, 'max_tokens' => 1000]
     * @return array ['content' => '...', 'usage' => ['prompt_tokens' => X, 'completion_tokens' => Y]]
     */
    abstract public function chat(array $messages, array $options = []);

    /**
     * Generate embeddings for texts
     * @param array $texts Array of strings to embed
     * @param string $model Embedding model to use
     * @return array Array of embedding vectors (each is array of floats)
     */
    abstract public function embed(array $texts, $model = '');

    /**
     * Check if this provider supports embeddings
     */
    abstract public function supports_embeddings();

    /**
     * Make an HTTP request
     */
    protected function http_request($url, $headers, $body, $method = 'POST') {
        $args = [
            'method'  => $method,
            'headers' => $headers,
            'body'    => is_string($body) ? $body : wp_json_encode($body),
            'timeout' => 120,
        ];

        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            return ['error' => $response->get_error_message()];
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($status_code >= 400) {
            $error_msg = isset($data['error']['message'])
                ? $data['error']['message']
                : (isset($data['error']) && is_string($data['error']) ? $data['error'] : "API Error ($status_code)");
            return ['error' => $error_msg];
        }

        return $data;
    }

    /**
     * Validate that API key is set
     */
    protected function validate_api_key() {
        if (empty($this->api_key)) {
            return ['error' => 'API key not configured for ' . $this->get_name()];
        }
        return true;
    }
}
