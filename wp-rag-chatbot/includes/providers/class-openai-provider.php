<?php
/**
 * OpenAI LLM Provider
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_RAG_OpenAI_Provider extends WP_RAG_LLM_Provider {

    private $api_base = 'https://api.openai.com/v1';

    public function get_name() {
        return 'OpenAI';
    }

    public function get_models() {
        return [
            'gpt-4o'       => 'GPT-4o (Latest)',
            'gpt-4o-mini'  => 'GPT-4o Mini (Fast & Cheap)',
            'gpt-4-turbo'  => 'GPT-4 Turbo',
            'gpt-3.5-turbo'=> 'GPT-3.5 Turbo',
        ];
    }

    public function get_embedding_models() {
        return [
            'text-embedding-3-small' => 'Embedding 3 Small (Best value)',
            'text-embedding-3-large' => 'Embedding 3 Large (Highest quality)',
            'text-embedding-ada-002' => 'Ada 002 (Legacy)',
        ];
    }

    public function supports_embeddings() {
        return true;
    }

    public function chat(array $messages, array $options = []) {
        $validation = $this->validate_api_key();
        if ($validation !== true) {
            return $validation;
        }

        $model = $options['model'] ?? get_option('wp_rag_model', 'gpt-4o-mini');
        $temperature = $options['temperature'] ?? 0.3;
        $max_tokens = $options['max_tokens'] ?? 1500;

        $body = [
            'model'       => $model,
            'messages'    => $messages,
            'temperature' => $temperature,
            'max_tokens'  => $max_tokens,
        ];

        $response = $this->http_request(
            $this->api_base . '/chat/completions',
            [
                'Authorization' => 'Bearer ' . $this->api_key,
                'Content-Type'  => 'application/json',
            ],
            $body
        );

        if (isset($response['error'])) {
            return $response;
        }

        return [
            'content' => $response['choices'][0]['message']['content'] ?? '',
            'usage'   => $response['usage'] ?? [],
        ];
    }

    public function embed(array $texts, $model = '') {
        $validation = $this->validate_api_key();
        if ($validation !== true) {
            return $validation;
        }

        if (empty($model)) {
            $model = get_option('wp_rag_embedding_model', 'text-embedding-3-small');
        }

        $body = [
            'model' => $model,
            'input' => $texts,
        ];

        // Request reduced dimensions for storage efficiency
        if (strpos($model, 'text-embedding-3') !== false) {
            $body['dimensions'] = 512;
        }

        $response = $this->http_request(
            $this->api_base . '/embeddings',
            [
                'Authorization' => 'Bearer ' . $this->api_key,
                'Content-Type'  => 'application/json',
            ],
            $body
        );

        if (isset($response['error'])) {
            return $response;
        }

        $embeddings = [];
        if (isset($response['data'])) {
            foreach ($response['data'] as $item) {
                $embeddings[] = $item['embedding'];
            }
        }

        return ['embeddings' => $embeddings];
    }
}
