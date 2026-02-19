<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap wp-rag-admin">
    <h1 class="wp-rag-page-title">
        <span class="dashicons dashicons-media-document"></span>
        Documents
    </h1>

    <div class="wp-rag-card">
        <h2 class="wp-rag-card-title">Upload New Document</h2>
        <div class="wp-rag-upload-area" id="upload-area">
            <div class="wp-rag-upload-icon">
                <span class="dashicons dashicons-cloud-upload"></span>
            </div>
            <p class="wp-rag-upload-text">Drag & drop a DOCX file here, or click to browse</p>
            <p class="wp-rag-upload-hint">Supported format: .docx (max 50MB)</p>
            <input type="file" id="document-upload" accept=".docx" style="display: none;">
        </div>
        <div class="wp-rag-upload-progress" id="upload-progress" style="display: none;">
            <div class="wp-rag-progress-bar">
                <div class="wp-rag-progress-fill" id="upload-progress-fill"></div>
            </div>
            <p class="wp-rag-progress-text" id="upload-progress-text">Uploading...</p>
        </div>
    </div>

    <div class="wp-rag-card">
        <h2 class="wp-rag-card-title">Uploaded Documents</h2>
        <table class="wp-rag-table" id="documents-table">
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Filename</th>
                    <th>Chunks</th>
                    <th>Status</th>
                    <th>Uploaded</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="documents-table-body">
                <tr>
                    <td colspan="6" class="wp-rag-empty">Loading documents...</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>
