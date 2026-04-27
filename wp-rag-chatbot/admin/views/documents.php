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
        <h2 class="wp-rag-card-title">
            <span class="dashicons dashicons-admin-site"></span>
            Site Content Sync
        </h2>
        <p class="description">Sync your WordPress posts, pages, and other content so the chatbot can answer questions about your site.</p>
        <div id="site-sync-status">
            <p>Loading sync status...</p>
        </div>
        <div style="margin-top: 16px; display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
            <button type="button" class="wp-rag-btn wp-rag-btn-primary" id="sync-site-content-btn">
                <span class="dashicons dashicons-update" style="font-size: 16px; width: 16px; height: 16px; margin-right: 4px;"></span>
                Sync Site Content
            </button>
            <button type="button" class="wp-rag-btn wp-rag-btn-danger" id="delete-site-content-btn">
                Remove All Site Content
            </button>
            <span id="sync-progress-text" style="display: none; color: #666; font-size: 13px;"></span>
        </div>
    </div>

    <div class="wp-rag-card">
        <h2 class="wp-rag-card-title">All Documents</h2>
        <table class="wp-rag-table" id="documents-table">
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Filename</th>
                    <th>Chunks</th>
                    <th>Status</th>
                    <th>Source</th>
                    <th>Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="documents-table-body">
                <tr>
                    <td colspan="7" class="wp-rag-empty">Loading documents...</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>
