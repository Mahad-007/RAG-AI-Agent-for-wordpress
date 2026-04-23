<?php
/**
 * Embedding Engine — generates and stores vector embeddings
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_RAG_Embedding_Engine
{

    /**
     * Generate embeddings for all chunks of a document
     * @param int $document_id
     * @return array ['success' => bool, 'embedded' => int, 'error' => string]
     */
    public function embed_document($document_id)
    {
        global $wpdb;

        $chunks_table = $wpdb->prefix . 'rag_chunks';
        $docs_table = $wpdb->prefix . 'rag_documents';

        // Get chunks without embeddings
        $chunks = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, content, heading FROM $chunks_table WHERE document_id = %d AND embedding IS NULL ORDER BY chunk_index ASC",
                $document_id
            ),
            ARRAY_A
        );

        if (empty($chunks)) {
            // Check if already embedded
            $count = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM $chunks_table WHERE document_id = %d AND embedding IS NOT NULL",
                    $document_id
                )
            );
            if ($count > 0) {
                return ['success' => true, 'embedded' => intval($count), 'message' => 'Already embedded'];
            }
            return ['success' => false, 'error' => 'No chunks found for this document'];
        }

        // Get the embedding provider
        $provider = WP_RAG_Chatbot::get_embedding_provider();

        if ($provider === null) {
            $wpdb->update(
                $docs_table,
                ['status' => 'chunked'],
                ['id' => $document_id],
                ['%s'],
                ['%d']
            );
            return [
                'success' => false,
                'error' => 'No embedding provider configured. Please add an API key for OpenAI, Google, or OpenRouter in Settings.',
            ];
        }

        // Process chunks in batches to avoid API rate limits
        $batch_size = 20;
        $total_embedded = 0;

        for ($i = 0; $i < count($chunks); $i += $batch_size) {
            $batch = array_slice($chunks, $i, $batch_size);
            $texts = [];

            foreach ($batch as $chunk) {
                // Prepend heading for better semantic context
                $text = '';
                if (!empty($chunk['heading'])) {
                    $text = $chunk['heading'] . ': ';
                }
                $text .= $chunk['content'];
                $texts[] = $text;
            }

            // Generate embeddings
            $result = $provider->embed($texts);

            if (isset($result['error'])) {
                // Update document status to error
                $wpdb->update(
                    $docs_table,
                    [
                        'status' => 'error',
                        'error_message' => $result['error'],
                    ],
                    ['id' => $document_id],
                    ['%s', '%s'],
                    ['%d']
                );
                return ['success' => false, 'error' => $result['error'], 'embedded' => $total_embedded];
            }

            if (empty($result['embeddings'])) {
                continue;
            }

            // Store embeddings as packed binary
            foreach ($result['embeddings'] as $j => $embedding) {
                $chunk_id = $batch[$j]['id'];
                $binary = $this->pack_embedding($embedding);
                $model = get_option('wp_rag_embedding_model', 'text-embedding-3-small');

                $wpdb->update(
                    $chunks_table,
                    [
                        'embedding' => $binary,
                        'embedding_model' => $model,
                    ],
                    ['id' => $chunk_id],
                    ['%s', '%s'],
                    ['%d']
                );

                $total_embedded++;
            }

            // Small delay between batches to respect rate limits
            if ($i + $batch_size < count($chunks)) {
                usleep(200000); // 200ms
            }
        }

        // Update document status
        $wpdb->update(
            $docs_table,
            ['status' => 'processed'],
            ['id' => $document_id],
            ['%s'],
            ['%d']
        );

        return ['success' => true, 'embedded' => $total_embedded];
    }

    /**
     * Generate embedding for a single text (for queries)
     * @param string $text
     * @return array|false Embedding vector or false on error
     */
    public function embed_query($text)
    {
        $provider = WP_RAG_Chatbot::get_embedding_provider();
        $result = $provider->embed([$text]);

        if (isset($result['error']) || empty($result['embeddings'])) {
            return false;
        }

        return $result['embeddings'][0];
    }

    /**
     * Find similar chunks using cosine similarity
     * @param array $query_embedding Query vector
     * @param int $top_k Number of results
     * @param array $document_ids Optional filter by documents
     * @return array Ranked chunks with similarity scores
     */
    public function find_similar($query_embedding, $top_k = 5, $document_ids = [])
    {
        global $wpdb;

        $chunks_table = $wpdb->prefix . 'rag_chunks';
        $docs_table = $wpdb->prefix . 'rag_documents';

        // Build query
        $where = "c.embedding IS NOT NULL";
        if (!empty($document_ids)) {
            $placeholders = implode(',', array_fill(0, count($document_ids), '%d'));
            $where .= $wpdb->prepare(" AND c.document_id IN ($placeholders)", ...$document_ids);
        }

        $rows = $wpdb->get_results(
            "SELECT c.id, c.content, c.heading, c.embedding, c.document_id, d.title as document_title
             FROM $chunks_table c
             JOIN $docs_table d ON c.document_id = d.id
             WHERE $where AND d.status = 'processed'",
            ARRAY_A
        );

        if (empty($rows)) {
            return [];
        }

        // Compute cosine similarity for each chunk
        $scored = [];
        foreach ($rows as $row) {
            $chunk_embedding = $this->unpack_embedding($row['embedding']);
            if (empty($chunk_embedding)) {
                continue;
            }

            $similarity = $this->cosine_similarity($query_embedding, $chunk_embedding);
            $scored[] = [
                'id' => $row['id'],
                'content' => $row['content'],
                'heading' => $row['heading'],
                'document_id' => $row['document_id'],
                'document_title' => $row['document_title'],
                'similarity' => $similarity,
            ];
        }

        // Sort by similarity descending
        usort($scored, function ($a, $b) {
            return $b['similarity'] <=> $a['similarity'];
        });

        // Return top-K
        return array_slice($scored, 0, $top_k);
    }

    /**
     * Compute cosine similarity between two vectors
     */
    private function cosine_similarity($a, $b)
    {
        $dot = 0;
        $norm_a = 0;
        $norm_b = 0;
        $len = min(count($a), count($b));

        for ($i = 0; $i < $len; $i++) {
            $dot += $a[$i] * $b[$i];
            $norm_a += $a[$i] * $a[$i];
            $norm_b += $b[$i] * $b[$i];
        }

        $norm_a = sqrt($norm_a);
        $norm_b = sqrt($norm_b);

        if ($norm_a == 0 || $norm_b == 0) {
            return 0;
        }

        return $dot / ($norm_a * $norm_b);
    }

    /**
     * Pack an embedding array into binary string for storage
     */
    public function pack_embedding($embedding)
    {
        $packed = '';
        foreach ($embedding as $val) {
            $packed .= pack('f', $val);
        }
        return $packed;
    }

    /**
     * Unpack binary string back to embedding array
     */
    public function unpack_embedding($binary)
    {
        if (empty($binary)) {
            return [];
        }

        $floats = [];
        $len = strlen($binary);
        for ($i = 0; $i < $len; $i += 4) {
            $unpacked = unpack('f', substr($binary, $i, 4));
            $floats[] = $unpacked[1];
        }
        return $floats;
    }
}
