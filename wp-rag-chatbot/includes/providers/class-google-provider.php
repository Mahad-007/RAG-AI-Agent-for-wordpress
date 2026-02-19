<?php
/**
 * Google Gemini LLM Provider
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_RAG_Google_Provider extends WP_RAG_LLM_Provider {

    private $api_base = 'https://generativelanguage.googleapis.com/v1beta';

    public function get_name() {
        return 'Google';
    }

    public function get_models() {
        return [
            'gemini-2.0-flash'    => 'Gemini 2.0 Flash (Latest)',
            'gemini-1.5-pro'      => 'Gemini 1.5 Pro',
            'gemini-1.5-flash'    => 'Gemini 1.5 Flash (Fast)',
        ];
    }

    public function get_embedding_models() {
        return [
            'text-embedding-004' => 'Text Embedding 004',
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

        $model = $options['model'] ?? get_option('wp_rag_model', 'gemini-2.0-flash');
        $temperature = $options['temperature'] ?? 0.3;
        $max_tokens = $options['max_tokens'] ?? 1500;

        // Convert messages to Gemini format
        $system_instruction = '';
        $contents = [];

        foreach ($messages as $msg) {
            if ($msg['role'] === 'system') {
                $system_instruction .= $msg['content'] . "\n";
            } else {
                $role = $msg['role'] === 'assistant' ? 'model' : 'user';
                $contents[] = [
                    'role'  => $role,
                    'parts' => [['text' => $msg['content']]],
                ];
            }
        }

        $body = [
            'contents'         => $contents,
            'generationConfig' => [
                'temperature'     => $temperature,
                'maxOutputTokens' => $max_tokens,
            ],
        ];

        if (!empty($system_instruction)) {
            $body['systemInstruction'] = [
                'parts' => [['text' => trim($system_instruction)]],
            ];
        }

        $url = $this->api_base . '/models/' . $model . ':generateContent?key=' . $this->api_key;

        $response = $this->http_request(
            $url,
            ['Content-Type' => 'application/json'],
            $body
        );

        if (isset($response['error'])) {
            $error_msg = is_array($response['error'])
                ? ($response['error']['message'] ?? 'Google API error')
                : $response['error'];
            return ['error' => $error_msg];
        }

        $content = '';
        if (isset($response['candidates'][0]['content']['parts'])) {
            foreach ($response['candidates'][0]['content']['parts'] as $part) {
                if (isset($part['text'])) {
                    $content .= $part['text'];
                }
            }
        }

        return [
            'content' => $content,
            'usage'   => $response['usageMetadata'] ?? [],
        ];
    }

    public function embed(array $texts, $model = '') {
        $validation = $this->validate_api_key();
        if ($validation !== true) {
            return $validation;
        }

        if (empty($model)) {
            $model = 'text-embedding-004';
        }

        $embeddings = [];

        // Google embeds one text at a time (or use batchEmbed)
        $requests = [];
        foreach ($texts as $text) {
            $requests[] = [
                'model'   => 'models/' . $model,
                'content' => ['parts' => [['text' => $text]]],
            ];
        }

        $url = $this->api_base . '/models/' . $model . ':batchEmbedContents?key=' . $this->api_key;

        $response = $this->http_request(
            $url,
            ['Content-Type' => 'application/json'],
            ['requests' => $requests]
        );

        if (isset($response['error'])) {
            $error_msg = is_array($response['error'])
                ? ($response['error']['message'] ?? 'Google Embedding API error')
                : $response['error'];
            return ['error' => $error_msg];
        }

        if (isset($response['embeddings'])) {
            foreach ($response['embeddings'] as $emb) {
                $embeddings[] = $emb['values'];
            }
        }

        return ['embeddings' => $embeddings];
    }
}
