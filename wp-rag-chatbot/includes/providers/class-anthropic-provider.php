<?php
/**
 * Anthropic LLM Provider
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_RAG_Anthropic_Provider extends WP_RAG_LLM_Provider {

    private $api_base = 'https://api.anthropic.com/v1';

    public function get_name() {
        return 'Anthropic';
    }

    public function get_models() {
        return [
            'claude-sonnet-4-20250514'   => 'Claude Sonnet 4 (Latest)',
            'claude-3-5-sonnet-20241022' => 'Claude 3.5 Sonnet',
            'claude-3-5-haiku-20241022'  => 'Claude 3.5 Haiku (Fast)',
            'claude-3-haiku-20240307'    => 'Claude 3 Haiku (Cheapest)',
        ];
    }

    public function get_embedding_models() {
        return []; // Anthropic doesn't offer embeddings
    }

    public function supports_embeddings() {
        return false;
    }

    public function chat(array $messages, array $options = []) {
        $validation = $this->validate_api_key();
        if ($validation !== true) {
            return $validation;
        }

        $model = $options['model'] ?? get_option('wp_rag_model', 'claude-3-5-haiku-20241022');
        $temperature = $options['temperature'] ?? 0.3;
        $max_tokens = $options['max_tokens'] ?? 1500;

        // Anthropic uses a different message format — system is a top-level param
        $system_content = '';
        $api_messages = [];

        foreach ($messages as $msg) {
            if ($msg['role'] === 'system') {
                $system_content .= $msg['content'] . "\n";
            } else {
                $api_messages[] = [
                    'role'    => $msg['role'],
                    'content' => $msg['content'],
                ];
            }
        }

        $body = [
            'model'       => $model,
            'max_tokens'  => $max_tokens,
            'temperature' => $temperature,
            'messages'    => $api_messages,
        ];

        if (!empty($system_content)) {
            $body['system'] = trim($system_content);
        }

        $response = $this->http_request(
            $this->api_base . '/messages',
            [
                'x-api-key'         => $this->api_key,
                'anthropic-version' => '2023-06-01',
                'Content-Type'      => 'application/json',
            ],
            $body
        );

        if (isset($response['error'])) {
            // Anthropic wraps errors differently
            if (is_array($response['error'])) {
                return ['error' => $response['error']['message'] ?? 'Anthropic API error'];
            }
            return $response;
        }

        $content = '';
        if (isset($response['content'])) {
            foreach ($response['content'] as $block) {
                if ($block['type'] === 'text') {
                    $content .= $block['text'];
                }
            }
        }

        return [
            'content' => $content,
            'usage'   => $response['usage'] ?? [],
        ];
    }

    public function embed(array $texts, $model = '') {
        // Anthropic doesn't support embeddings
        return ['error' => 'Anthropic does not support embeddings. Please configure an OpenAI or Google API key for embeddings.'];
    }
}
