<?php
/**
 * Site Content Processor — extracts WordPress content for RAG ingestion
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_RAG_Site_Content_Processor {

    private $doc_processor;
    private $embedding_engine;

    public function __construct() {
        $this->doc_processor = new WP_RAG_Document_Processor();
        $this->embedding_engine = new WP_RAG_Embedding_Engine();
    }

    /**
     * Full sync of all site content
     * @return array ['success' => bool, 'synced' => int, 'errors' => array]
     */
    public function sync_all() {
        $synced = 0;
        $errors = [];

        // Sync site info
        $result = $this->sync_site_info();
        if ($result['success']) {
            $synced++;
        } elseif (!empty($result['error'])) {
            $errors[] = 'Site info: ' . $result['error'];
        }

        // Get configured post types
        $sync_types = array_map('trim', explode(',', get_option('wp_rag_sync_post_types', 'post,page')));

        foreach ($sync_types as $post_type) {
            if (empty($post_type)) continue;
            if (!post_type_exists($post_type)) continue;

            $posts = get_posts([
                'post_type'      => $post_type,
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'fields'         => 'ids',
            ]);

            foreach ($posts as $post_id) {
                $result = $this->sync_post($post_id);
                if ($result['success']) {
                    $synced++;
                } elseif (!empty($result['error'])) {
                    $errors[] = "Post #{$post_id}: " . $result['error'];
                }
            }
        }

        return [
            'success' => true,
            'synced'  => $synced,
            'errors'  => $errors,
        ];
    }

    /**
     * Sync site-level metadata as a document
     * @return array ['success' => bool, 'error' => string]
     */
    public function sync_site_info() {
        global $wpdb;

        $site_name = get_bloginfo('name');
        $site_desc = get_bloginfo('description');
        $site_url = home_url();
        $admin_email = get_bloginfo('admin_email');

        // Build site info text
        $info_text = "Website Name: {$site_name}\n";
        $info_text .= "Website Description: {$site_desc}\n";
        $info_text .= "Website URL: {$site_url}\n";

        if (!empty($admin_email)) {
            $info_text .= "Contact Email: {$admin_email}\n";
        }

        // Add navigation menu items if available
        $menus = wp_get_nav_menus();
        if (!empty($menus)) {
            $info_text .= "\nWebsite Navigation:\n";
            foreach ($menus as $menu) {
                $items = wp_get_nav_menu_items($menu->term_id);
                if (!empty($items)) {
                    $info_text .= "{$menu->name}: ";
                    $titles = [];
                    foreach ($items as $item) {
                        $titles[] = $item->title;
                    }
                    $info_text .= implode(', ', $titles) . "\n";
                }
            }
        }

        $sections = [
            [
                'type'    => 'heading',
                'heading' => "About {$site_name}",
                'content' => "About {$site_name}",
            ],
            [
                'type'    => 'paragraph',
                'heading' => "About {$site_name}",
                'content' => $info_text,
            ],
        ];

        if (empty(trim($info_text))) {
            return ['success' => false, 'error' => 'No site information available'];
        }

        return $this->process_content(
            "Site Information - {$site_name}",
            'site-info',
            'site_info',
            null,
            $sections
        );
    }

    /**
     * Sync a single post/page/product
     * @param int $post_id WordPress post ID
     * @return array ['success' => bool, 'error' => string]
     */
    public function sync_post($post_id) {
        $post = get_post($post_id);
        if (!$post) {
            return ['success' => false, 'error' => 'Post not found'];
        }

        if ($post->post_status !== 'publish') {
            return ['success' => false, 'error' => 'Post is not published'];
        }

        // Determine source type
        $source = $this->get_source_type($post->post_type);

        // Extract content into sections
        $sections = $this->extract_post_content($post);

        if (empty($sections)) {
            return ['success' => false, 'error' => 'No text content found in post'];
        }

        return $this->process_content(
            $post->post_title,
            $post->post_name ?: "post-{$post_id}",
            $source,
            $post_id,
            $sections
        );
    }

    /**
     * Remove a post's document and chunks from RAG index
     * @param int $post_id WordPress post ID
     */
    public function delete_post_document($post_id) {
        global $wpdb;

        $docs_table = $wpdb->prefix . 'rag_documents';
        $chunks_table = $wpdb->prefix . 'rag_chunks';

        $doc = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id FROM $docs_table WHERE source_id = %d AND source != 'upload'",
                $post_id
            ),
            ARRAY_A
        );

        if ($doc) {
            $wpdb->delete($chunks_table, ['document_id' => $doc['id']], ['%d']);
            $wpdb->delete($docs_table, ['id' => $doc['id']], ['%d']);
        }
    }

    /**
     * Get sync status information
     * @return array Status data
     */
    public function get_sync_status() {
        global $wpdb;

        $docs_table = $wpdb->prefix . 'rag_documents';
        $chunks_table = $wpdb->prefix . 'rag_chunks';

        // Count documents by source
        $breakdown = $wpdb->get_results(
            "SELECT source, COUNT(*) as count, SUM(chunk_count) as total_chunks
             FROM $docs_table
             WHERE source != 'upload'
             GROUP BY source",
            ARRAY_A
        );

        $total_documents = 0;
        $total_chunks = 0;
        $by_source = [];

        foreach ($breakdown as $row) {
            $total_documents += intval($row['count']);
            $total_chunks += intval($row['total_chunks']);
            $by_source[$row['source']] = [
                'documents' => intval($row['count']),
                'chunks'    => intval($row['total_chunks']),
            ];
        }

        return [
            'last_sync'       => get_option('wp_rag_last_sync', ''),
            'total_documents' => $total_documents,
            'total_chunks'    => $total_chunks,
            'by_source'       => $by_source,
        ];
    }

    /**
     * Process content through the chunking and embedding pipeline
     * @param string $title Document title
     * @param string $slug Filename/slug identifier
     * @param string $source Source type (site_post, site_page, etc.)
     * @param int|null $source_id WordPress post ID or null
     * @param array $sections Sections array for chunking
     * @return array ['success' => bool, 'error' => string]
     */
    private function process_content($title, $slug, $source, $source_id, $sections) {
        global $wpdb;

        $docs_table = $wpdb->prefix . 'rag_documents';
        $chunks_table = $wpdb->prefix . 'rag_chunks';

        // Find existing document
        $existing = $this->find_existing_document($source, $source_id);

        if ($existing) {
            // Delete old chunks and update document
            $wpdb->delete($chunks_table, ['document_id' => $existing['id']], ['%d']);
            $wpdb->update(
                $docs_table,
                [
                    'title'         => sanitize_text_field($title),
                    'status'        => 'pending',
                    'error_message' => null,
                ],
                ['id' => $existing['id']],
                ['%s', '%s', '%s'],
                ['%d']
            );
            $document_id = $existing['id'];
        } else {
            // Insert new document
            $wpdb->insert(
                $docs_table,
                [
                    'title'     => sanitize_text_field($title),
                    'filename'  => sanitize_file_name($slug),
                    'file_path' => '',
                    'file_size' => 0,
                    'status'    => 'pending',
                    'source'    => $source,
                    'source_id' => $source_id,
                ],
                ['%s', '%s', '%s', '%d', '%s', '%s', '%d']
            );
            $document_id = $wpdb->insert_id;

            if (!$document_id) {
                return ['success' => false, 'error' => 'Failed to create document record'];
            }
        }

        // Chunk the content using the existing algorithm
        $chunks = $this->doc_processor->chunk_text($sections);

        if (empty($chunks)) {
            $wpdb->update(
                $docs_table,
                ['status' => 'error', 'error_message' => 'No chunks generated from content'],
                ['id' => $document_id],
                ['%s', '%s'],
                ['%d']
            );
            return ['success' => false, 'error' => 'No chunks generated from content'];
        }

        // Store chunks
        foreach ($chunks as $index => $chunk) {
            $wpdb->insert(
                $chunks_table,
                [
                    'document_id' => $document_id,
                    'chunk_index' => $index,
                    'content'     => $chunk['content'],
                    'heading'     => $chunk['heading'],
                    'token_count' => $chunk['token_count'],
                ],
                ['%d', '%d', '%s', '%s', '%d']
            );
        }

        // Update document with chunk count
        $wpdb->update(
            $docs_table,
            [
                'chunk_count' => count($chunks),
                'status'      => 'chunked',
            ],
            ['id' => $document_id],
            ['%d', '%s'],
            ['%d']
        );

        // Generate embeddings
        $embed_result = $this->embedding_engine->embed_document($document_id);

        if (!$embed_result['success']) {
            return [
                'success' => false,
                'error'   => 'Chunked but embedding failed: ' . ($embed_result['error'] ?? 'Unknown error'),
                'chunks'  => count($chunks),
            ];
        }

        return ['success' => true, 'chunks' => count($chunks), 'embedded' => $embed_result['embedded']];
    }

    /**
     * Extract content from a WordPress post into sections
     * @param WP_Post $post
     * @return array Sections array
     */
    private function extract_post_content($post) {
        $sections = [];
        $title = $post->post_title;

        // Title as heading
        $sections[] = [
            'type'    => 'heading',
            'heading' => $title,
            'content' => $title,
        ];

        // Main content — strip shortcodes and HTML
        $content = $post->post_content;
        $content = strip_shortcodes($content);
        $content = wp_strip_all_tags($content);
        $content = html_entity_decode($content, ENT_QUOTES, 'UTF-8');
        $content = preg_replace('/\n{3,}/', "\n\n", $content);
        $content = trim($content);

        if (!empty($content)) {
            // Split into paragraphs
            $paragraphs = preg_split('/\n\n+/', $content);
            foreach ($paragraphs as $paragraph) {
                $paragraph = trim($paragraph);
                if (!empty($paragraph)) {
                    $sections[] = [
                        'type'    => 'paragraph',
                        'heading' => $title,
                        'content' => $paragraph,
                    ];
                }
            }
        }

        // Excerpt if available and not already covered
        if (!empty($post->post_excerpt)) {
            $excerpt = wp_strip_all_tags($post->post_excerpt);
            $excerpt = html_entity_decode($excerpt, ENT_QUOTES, 'UTF-8');
            if (!empty(trim($excerpt))) {
                $sections[] = [
                    'type'    => 'paragraph',
                    'heading' => "{$title} - Summary",
                    'content' => trim($excerpt),
                ];
            }
        }

        // Categories and tags
        $taxonomies = $this->get_post_taxonomies($post);
        if (!empty($taxonomies)) {
            $sections[] = [
                'type'    => 'paragraph',
                'heading' => "{$title} - Classification",
                'content' => $taxonomies,
            ];
        }

        // WooCommerce product data
        if ($post->post_type === 'product' && post_type_exists('product')) {
            $product_sections = $this->extract_product_data($post);
            $sections = array_merge($sections, $product_sections);
        }

        return $sections;
    }

    /**
     * Extract WooCommerce product-specific data
     * @param WP_Post $post
     * @return array Additional sections
     */
    private function extract_product_data($post) {
        $sections = [];
        $title = $post->post_title;
        $product_info = [];

        $regular_price = get_post_meta($post->ID, '_regular_price', true);
        $sale_price = get_post_meta($post->ID, '_sale_price', true);
        $sku = get_post_meta($post->ID, '_sku', true);
        $stock_status = get_post_meta($post->ID, '_stock_status', true);

        if (!empty($regular_price)) {
            $product_info[] = "Regular Price: {$regular_price}";
        }
        if (!empty($sale_price)) {
            $product_info[] = "Sale Price: {$sale_price}";
        }
        if (!empty($sku)) {
            $product_info[] = "SKU: {$sku}";
        }
        if (!empty($stock_status)) {
            $product_info[] = "Stock Status: {$stock_status}";
        }

        // Short description
        $short_desc = $post->post_excerpt;
        if (!empty($short_desc)) {
            $short_desc = strip_shortcodes($short_desc);
            $short_desc = wp_strip_all_tags($short_desc);
            $short_desc = html_entity_decode($short_desc, ENT_QUOTES, 'UTF-8');
            if (!empty(trim($short_desc))) {
                $product_info[] = "Short Description: " . trim($short_desc);
            }
        }

        // Product categories
        $product_cats = wp_get_post_terms($post->ID, 'product_cat', ['fields' => 'names']);
        if (!is_wp_error($product_cats) && !empty($product_cats)) {
            $product_info[] = "Product Categories: " . implode(', ', $product_cats);
        }

        if (!empty($product_info)) {
            $sections[] = [
                'type'    => 'paragraph',
                'heading' => "{$title} - Product Details",
                'content' => implode("\n", $product_info),
            ];
        }

        return $sections;
    }

    /**
     * Get taxonomy terms for a post
     * @param WP_Post $post
     * @return string Formatted taxonomy string
     */
    private function get_post_taxonomies($post) {
        $parts = [];

        $categories = wp_get_post_categories($post->ID, ['fields' => 'names']);
        if (!empty($categories) && !is_wp_error($categories)) {
            $parts[] = "Categories: " . implode(', ', $categories);
        }

        $tags = wp_get_post_tags($post->ID, ['fields' => 'names']);
        if (!empty($tags) && !is_wp_error($tags)) {
            $parts[] = "Tags: " . implode(', ', $tags);
        }

        return implode('. ', $parts);
    }

    /**
     * Map WordPress post type to source type
     * @param string $post_type
     * @return string Source type
     */
    private function get_source_type($post_type) {
        switch ($post_type) {
            case 'post':    return 'site_post';
            case 'page':    return 'site_page';
            case 'product': return 'site_product';
            default:        return 'site_cpt';
        }
    }

    /**
     * Find existing document by source and source_id
     * @param string $source Source type
     * @param int|null $source_id Post ID or null
     * @return array|null Document row or null
     */
    private function find_existing_document($source, $source_id) {
        global $wpdb;
        $docs_table = $wpdb->prefix . 'rag_documents';

        if ($source_id === null) {
            return $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT * FROM $docs_table WHERE source = %s AND source_id IS NULL",
                    $source
                ),
                ARRAY_A
            );
        }

        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM $docs_table WHERE source = %s AND source_id = %d",
                $source,
                $source_id
            ),
            ARRAY_A
        );
    }
}
