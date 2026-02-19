<?php
/**
 * Document Processor — DOCX parsing and text chunking
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_RAG_Document_Processor {

    private $max_chunk_tokens = 400;
    private $overlap_tokens = 50;

    /**
     * Process an uploaded DOCX file
     * @param string $file_path Full path to uploaded DOCX file
     * @param int $document_id Document ID in database
     * @return array ['success' => bool, 'chunks' => int, 'error' => string]
     */
    public function process($file_path, $document_id) {
        global $wpdb;

        // Verify file exists and is DOCX
        if (!file_exists($file_path)) {
            return ['success' => false, 'error' => 'File not found'];
        }

        $mime = wp_check_filetype(basename($file_path));
        if (!in_array($mime['type'], [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/octet-stream',
        ]) && pathinfo($file_path, PATHINFO_EXTENSION) !== 'docx') {
            return ['success' => false, 'error' => 'File must be a DOCX document'];
        }

        // Extract text from DOCX
        $extracted = $this->extract_text_from_docx($file_path);
        if (isset($extracted['error'])) {
            return ['success' => false, 'error' => $extracted['error']];
        }

        // Chunk the extracted text
        $chunks = $this->chunk_text($extracted['sections']);

        if (empty($chunks)) {
            return ['success' => false, 'error' => 'No text content found in document'];
        }

        // Delete existing chunks for this document (re-processing)
        $chunks_table = $wpdb->prefix . 'rag_chunks';
        $wpdb->delete($chunks_table, ['document_id' => $document_id], ['%d']);

        // Store chunks in database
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

        // Update document status
        $docs_table = $wpdb->prefix . 'rag_documents';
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

        return ['success' => true, 'chunks' => count($chunks)];
    }

    /**
     * Extract text from DOCX preserving structure
     */
    private function extract_text_from_docx($file_path) {
        $zip = new ZipArchive();
        if ($zip->open($file_path) !== true) {
            return ['error' => 'Could not open DOCX file'];
        }

        $xml_content = $zip->getFromName('word/document.xml');
        $zip->close();

        if ($xml_content === false) {
            return ['error' => 'Invalid DOCX format: missing document.xml'];
        }

        // Parse XML
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadXML($xml_content);
        $errors = libxml_get_errors();
        libxml_clear_errors();

        if (empty($dom->documentElement)) {
            return ['error' => 'Could not parse document XML'];
        }

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        // Extract paragraphs with their styles
        $sections = [];
        $current_heading = '';

        $paragraphs = $xpath->query('//w:body/w:p | //w:body/w:tbl');

        foreach ($paragraphs as $node) {
            if ($node->nodeName === 'w:tbl') {
                // Handle table
                $table_text = $this->extract_table($node, $xpath);
                if (!empty(trim($table_text))) {
                    $sections[] = [
                        'type'    => 'table',
                        'heading' => $current_heading,
                        'content' => trim($table_text),
                    ];
                }
            } else {
                // Handle paragraph
                $style = $this->get_paragraph_style($node, $xpath);
                $text = $this->get_paragraph_text($node, $xpath);

                if (empty(trim($text))) {
                    continue;
                }

                // Check if this is a heading
                if ($this->is_heading_style($style)) {
                    $current_heading = trim($text);
                    $sections[] = [
                        'type'    => 'heading',
                        'heading' => $current_heading,
                        'content' => trim($text),
                    ];
                } else {
                    // Check if it's a list item
                    $is_list = $this->is_list_item($node, $xpath);
                    $sections[] = [
                        'type'    => $is_list ? 'list' : 'paragraph',
                        'heading' => $current_heading,
                        'content' => trim($text),
                    ];
                }
            }
        }

        return ['sections' => $sections];
    }

    /**
     * Get paragraph text including all runs
     */
    private function get_paragraph_text($paragraph, $xpath) {
        $texts = $xpath->query('.//w:r/w:t', $paragraph);
        $result = '';

        foreach ($texts as $text_node) {
            $preserve = $text_node->getAttribute('xml:space');
            $text = $text_node->textContent;

            if ($preserve === 'preserve') {
                $result .= $text;
            } else {
                $result .= $text;
            }
        }

        // Also check for tab characters
        $tabs = $xpath->query('.//w:r/w:tab', $paragraph);
        if ($tabs->length > 0) {
            $result = str_replace("\t", ' ', $result);
        }

        return $result;
    }

    /**
     * Get paragraph style name
     */
    private function get_paragraph_style($paragraph, $xpath) {
        $style_nodes = $xpath->query('.//w:pPr/w:pStyle', $paragraph);
        if ($style_nodes->length > 0) {
            return $style_nodes->item(0)->getAttribute('w:val');
        }
        return '';
    }

    /**
     * Check if a style indicates a heading
     */
    private function is_heading_style($style) {
        if (empty($style)) {
            return false;
        }
        $style_lower = strtolower($style);
        return (
            preg_match('/^heading\d*$/i', $style_lower) ||
            preg_match('/^title$/i', $style_lower) ||
            preg_match('/^subtitle$/i', $style_lower) ||
            strpos($style_lower, 'heading') !== false
        );
    }

    /**
     * Check if paragraph is a list item
     */
    private function is_list_item($paragraph, $xpath) {
        $num_pr = $xpath->query('.//w:pPr/w:numPr', $paragraph);
        return $num_pr->length > 0;
    }

    /**
     * Extract table as formatted text
     */
    private function extract_table($table_node, $xpath) {
        $rows = $xpath->query('.//w:tr', $table_node);
        $table_text = '';

        foreach ($rows as $row) {
            $cells = $xpath->query('.//w:tc', $row);
            $row_texts = [];

            foreach ($cells as $cell) {
                $cell_paragraphs = $xpath->query('.//w:p', $cell);
                $cell_text = '';
                foreach ($cell_paragraphs as $p) {
                    $p_text = $this->get_paragraph_text($p, $xpath);
                    if (!empty(trim($p_text))) {
                        $cell_text .= trim($p_text) . ' ';
                    }
                }
                $row_texts[] = trim($cell_text);
            }

            $table_text .= implode(' | ', $row_texts) . "\n";
        }

        return $table_text;
    }

    /**
     * Chunk extracted sections into token-limited chunks with overlap
     */
    private function chunk_text($sections) {
        $chunks = [];
        $current_chunk = '';
        $current_heading = '';
        $current_tokens = 0;

        foreach ($sections as $section) {
            $section_text = $section['content'];
            $section_tokens = $this->estimate_tokens($section_text);

            // Update heading
            if ($section['type'] === 'heading') {
                $current_heading = $section['content'];
            }

            // If adding this section exceeds the limit, save current chunk and start new
            if ($current_tokens + $section_tokens > $this->max_chunk_tokens && $current_tokens > 0) {
                $chunks[] = [
                    'content'     => trim($current_chunk),
                    'heading'     => $current_heading,
                    'token_count' => $current_tokens,
                ];

                // Create overlap from the end of current chunk
                $overlap_text = $this->get_overlap_text($current_chunk);
                $current_chunk = $overlap_text . "\n" . $section_text;
                $current_tokens = $this->estimate_tokens($current_chunk);
            } else {
                if (!empty($current_chunk)) {
                    $current_chunk .= "\n" . $section_text;
                } else {
                    $current_chunk = $section_text;
                }
                $current_tokens += $section_tokens;
            }

            // Handle sections that are themselves too long
            if ($section_tokens > $this->max_chunk_tokens) {
                $sub_chunks = $this->split_long_text($section_text, $current_heading);
                foreach ($sub_chunks as $sub) {
                    $chunks[] = $sub;
                }
                $current_chunk = '';
                $current_tokens = 0;
            }
        }

        // Don't forget the last chunk
        if (!empty(trim($current_chunk))) {
            $chunks[] = [
                'content'     => trim($current_chunk),
                'heading'     => $current_heading,
                'token_count' => $current_tokens,
            ];
        }

        return $chunks;
    }

    /**
     * Get overlap text from the end of a chunk
     */
    private function get_overlap_text($text) {
        $words = explode(' ', $text);
        $overlap_word_count = max(10, intval($this->overlap_tokens * 0.75));
        $overlap_words = array_slice($words, -$overlap_word_count);
        return implode(' ', $overlap_words);
    }

    /**
     * Split a long text into multiple chunks
     */
    private function split_long_text($text, $heading) {
        $chunks = [];
        $sentences = preg_split('/(?<=[.!?])\s+/', $text);
        $current = '';
        $current_tokens = 0;

        foreach ($sentences as $sentence) {
            $sent_tokens = $this->estimate_tokens($sentence);
            if ($current_tokens + $sent_tokens > $this->max_chunk_tokens && $current_tokens > 0) {
                $chunks[] = [
                    'content'     => trim($current),
                    'heading'     => $heading,
                    'token_count' => $current_tokens,
                ];
                $current = $sentence;
                $current_tokens = $sent_tokens;
            } else {
                $current .= ' ' . $sentence;
                $current_tokens += $sent_tokens;
            }
        }

        if (!empty(trim($current))) {
            $chunks[] = [
                'content'     => trim($current),
                'heading'     => $heading,
                'token_count' => $current_tokens,
            ];
        }

        return $chunks;
    }

    /**
     * Estimate token count (rough: ~0.75 tokens per word for English)
     */
    private function estimate_tokens($text) {
        $word_count = str_word_count($text);
        return intval($word_count * 1.3);
    }
}
