<?php
// index.php
// Clean, fully commented file manager (upload, delete, list) + improved drag/drop JS.

// SECURITY NOTE:
// - This example is designed for demonstration and local/small-team usage.
// - Validate and sanitize file contents, enforce auth, and avoid publicly writing
// files in production without proper checks.
// - If files are served from a different origin/port, make sure the file-serving
// endpoint includes a CORS header like: Access-Control-Allow-Origin: *
// (see comments below).

// ---------------------------
// Configuration & bootstrapping
// ---------------------------
header('Content-Type: text/html; charset=utf-8');

// Optional: Allow same-origin fetches to fetch blobs during drag operations.
// If files in `uploads/` are served from a different origin (including different port),
// you must add Access-Control-Allow-Origin header to those responses. Adding here
// helps for simple single-host setups and XHR/Fetch from same origin.
header('Access-Control-Allow-Origin: *');

$uploadDirectory = 'uploads/'; // Directory to store uploaded files
$fileList = []; // Will hold file metadata for JS
$maxUploadBytes = 5 * 1024 * 1024; // 5 MB (change if you need larger files)

// Ensure upload directory exists (create with safe permissions)
if (!is_dir($uploadDirectory)) {
    mkdir($uploadDirectory, 0755, true);
}

// ---------------------------
// DELETE handler (HTTP DELETE)
// ---------------------------
if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    // Read raw body (application/x-www-form-urlencoded expected)
    parse_str(file_get_contents("php://input"), $deleteRequestData);
    $requestedFile = $deleteRequestData['fileName'] ?? '';
    header('Content-Type: application/json');
    
    // Sanitize filename (prevent directory traversal)
    $safeFileName = basename($requestedFile);
    $targetPath = $uploadDirectory . $safeFileName;
    
    if ($safeFileName === '' || !is_file($targetPath)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'File not found or invalid request.']);
        exit;
    }
    
    if (unlink($targetPath)) {
        echo json_encode(['success' => true, 'message' => 'File deleted successfully.']);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to delete file.']);
    }
    exit;
}

// ---------------------------
// POST handler (file uploads)
// ---------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Return JSON by default for upload API
    header('Content-Type: application/json');
    $incomingFiles = $_FILES['uploadedFiles'] ?? null;
    $uploadedFilesResponse = [];
    $hadUploadError = false;
    
    // The HTML input uses uploadedFiles[] for multiple files
    if ($incomingFiles && is_array($incomingFiles) && isset($incomingFiles['name'])) {
        $count = count($incomingFiles['name']);
        for ($i = 0; $i < $count; $i++) {
            $originalName = $incomingFiles['name'][$i];
            $safeName = basename($originalName);
            $tmpPath = $incomingFiles['tmp_name'][$i];
            $size = (int)$incomingFiles['size'][$i];
            $error = (int)$incomingFiles['error'][$i];
            
            // Basic validations
            if ($error !== UPLOAD_ERR_OK) {
                $hadUploadError = true;
                continue;
            }
            
            if ($size > $maxUploadBytes) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => "File exceeds maximum size ({$safeName})"]);
                exit;
            }
            
            // Ensure unique filename if collision — append timestamp
            $targetPath = $uploadDirectory . $safeName;
            if (file_exists($targetPath)) {
                $pathInfo = pathinfo($safeName);
                $uniqueName = $pathInfo['filename'] . '-' . time() . (isset($pathInfo['extension']) ? '.' . $pathInfo['extension'] : '');
                $targetPath = $uploadDirectory . $uniqueName;
                $safeName = $uniqueName;
            }
            
            if (move_uploaded_file($tmpPath, $targetPath)) {
                $uploadedFilesResponse[] = [
                    'name' => $safeName,
                    'mtime' => filemtime($targetPath),
                    'size' => filesize($targetPath),
                    'type' => mime_content_type($targetPath)
                ];
            } else {
                $hadUploadError = true;
            }
        }
    }
    
    if ($hadUploadError && empty($uploadedFilesResponse)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Server error: files not saved.']);
        exit;
    }
    
    echo json_encode(['success' => true, 'files' => $uploadedFilesResponse]);
    exit;
}

// ---------------------------
// GET (listing files)
// ---------------------------
if (is_dir($uploadDirectory)) {
    $allFiles = scandir($uploadDirectory);
    $detailed = [];
    foreach ($allFiles as $file) {
        if ($file === '.' || $file === '..') continue;
        $fullPath = $uploadDirectory . $file;
        if (is_file($fullPath)) {
            $detailed[] = [
                'name' => $file,
                'mtime' => filemtime($fullPath),
                'size' => filesize($fullPath),
                'type' => mime_content_type($fullPath)
            ];
        }
    }
    
    // Sort by modification time, newest first
    usort($detailed, function ($a, $b) {
        return $b['mtime'] - $a['mtime'];
    });
    $fileList = $detailed;
}

// Prepare JSON for inline JS consumption
$jsonFileList = json_encode($fileList, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>TravHub File Manager</title>
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* ------------------------------------- Global Theme Variables -------------------------------------- */
        :root {
            --primary-color: #4361ee;
            --primary-hover: #3a56d4;
            --success-color: #06d6a0;
            --danger-color: #ef476f;
            --warning-color: #ffd166;
            --info-color: #118ab2;
            --border-color: #e2e8f0;
            --light-background: #f8fafc;
            --card-background: #ffffff;
            --text-dark: #1e293b;
            --text-muted: #64748b;
            --text-light: #94a3b8;
            --radius-lg: 16px;
            --radius-md: 12px;
            --radius-sm: 8px;
            --shadow-soft: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
            --shadow-medium: 0 10px 15px -3px rgba(0, 0, 0, 0.07), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --shadow-button: 0 2px 6px rgba(0, 0, 0, 0.12);
            --shadow-button-hover: 0 8px 15px rgba(0, 0, 0, 0.15);
            --transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }

        /* ------------------------------------- Reset -------------------------------------- */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', system-ui, -apple-system, sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            color: var(--text-dark);
            line-height: 1.6;
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
        }

        /* ------------------------------------- Cards & Header -------------------------------------- */
        .header {
            background: var(--card-background);
            border-radius: var(--radius-lg);
            padding: 32px;
            box-shadow: var(--shadow-medium);
            margin-bottom: 24px;
            text-align: center;
            border: 1px solid rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
        }

        .header h1 {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 8px;
            background: linear-gradient(135deg, var(--primary-color), var(--info-color));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .header p {
            color: var(--text-muted);
            font-size: 1.1rem;
            font-weight: 400;
        }

        .card {
            background: var(--card-background);
            border-radius: var(--radius-lg);
            border: 1px solid rgba(255, 255, 255, 0.8);
            padding: 24px;
            box-shadow: var(--shadow-soft);
            margin-bottom: 24px;
            backdrop-filter: blur(10px);
        }

        .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
            padding-bottom: 16px;
            border-bottom: 1px solid var(--border-color);
        }

        .card-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--text-dark);
            display: flex;
            align-items: center;
            gap: 12px;
        }

        /* ------------------------------------- Buttons (Modern + Calming) -------------------------------------- */
        .btn {
            background: var(--primary-color);
            color: #fff;
            padding: 12px 24px;
            border: none;
            border-radius: var(--radius-md);
            font-size: 15px;
            font-weight: 500;
            cursor: pointer;
            transition: var(--transition);
            box-shadow: var(--shadow-button);
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn:hover {
            background: var(--primary-hover);
            transform: translateY(-2px);
            box-shadow: var(--shadow-button-hover);
        }

        .btn:active {
            transform: scale(0.98);
        }

        .btn-success {
            background: var(--success-color);
        }

        .btn-success:hover {
            background: #05c290;
        }

        .btn-outline {
            background: transparent;
            color: var(--primary-color);
            border: 1px solid var(--primary-color);
        }

        .btn-outline:hover {
            background: rgba(67, 97, 238, 0.05);
        }

        .btn-sm {
            padding: 8px 16px;
            font-size: 14px;
        }

        /* ------------------------------------- Upload Zone -------------------------------------- */
        .upload-drop-zone {
            border: 2px dashed #cbd5e1;
            background: #fafafa;
            border-radius: var(--radius-md);
            padding: 40px 20px;
            text-align: center;
            transition: var(--transition);
            position: relative;
        }

        .upload-drop-zone.highlight {
            border-color: var(--primary-color);
            background: #f0f9ff;
        }

        .upload-drop-zone.highlight-internal {
            border-color: var(--success-color);
            background: #f0fdf4;
        }

        .upload-drop-zone-icon {
            font-size: 48px;
            margin-bottom: 16px;
            color: var(--text-light);
        }

        .upload-drop-zone.highlight .upload-drop-zone-icon {
            color: var(--primary-color);
        }

        /* ------------------------------------- File List -------------------------------------- */
        .file-grid {
            display: grid;
            gap: 16px;
        }

        .file-item {
            display: flex;
            align-items: center;
            background: #fff;
            padding: 16px;
            border: 1px solid var(--border-color);
            border-radius: var(--radius-md);
            cursor: grab;
            transition: var(--transition);
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
        }

        .file-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            border-color: var(--primary-color);
        }

        .file-item.dragging {
            opacity: 0.6;
            transform: scale(0.99);
            border-style: dashed;
        }

        .file-icon {
            width: 52px;
            height: 52px;
            background: linear-gradient(135deg, #f0f4ff, #e6eeff);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-sm);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 16px;
            font-size: 20px;
            flex-shrink: 0;
        }

        .file-info {
            flex: 1;
            min-width: 0;
        }

        .file-name {
            font-weight: 600;
            color: var(--text-dark);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-bottom: 4px;
        }

        .file-meta {
            font-size: 13px;
            color: var(--text-muted);
            display: flex;
            gap: 16px;
        }

        .file-actions {
            display: flex;
            gap: 8px;
        }

        .action-button {
            padding: 8px 12px;
            border-radius: var(--radius-sm);
            background: #fff;
            border: 1px solid var(--border-color);
            cursor: pointer;
            font-size: 13px;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .action-button:hover {
            background: #f1f5f9;
            transform: translateY(-1px);
        }

        .action-button.view {
            color: var(--info-color);
            border-color: rgba(17, 138, 178, 0.2);
        }

        .action-button.download {
            color: var(--success-color);
            border-color: rgba(6, 214, 160, 0.2);
        }

        .action-button.delete {
            color: var(--danger-color);
            border-color: rgba(239, 71, 111, 0.2);
        }

        /* ------------------------------------- Status Messages -------------------------------------- */
        .status-info, .status-success, .status-error {
            padding: 12px 16px;
            border-radius: var(--radius-sm);
            margin-top: 12px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .status-info {
            color: var(--info-color);
            background: #f0f9ff;
            border: 1px solid #bae6fd;
        }

        .status-success {
            color: var(--success-color);
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
        }

        .status-error {
            color: var(--danger-color);
            background: #fef2f2;
            border: 1px solid #fecaca;
        }

        /* ------------------------------------- Badges -------------------------------------- */
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 500;
        }

        .badge-primary {
            background: rgba(67, 97, 238, 0.1);
            color: var(--primary-color);
        }

        .badge-success {
            background: rgba(6, 214, 160, 0.1);
            color: var(--success-color);
        }

        .badge-new {
            background: rgba(239, 71, 111, 0.1);
            color: var(--danger-color);
            font-size: 11px;
            padding: 4px 8px;
        }

        /* ------------------------------------- Responsive Layout -------------------------------------- */
        @media (max-width: 768px) {
            .file-item {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .file-icon {
                margin-bottom: 12px;
                margin-right: 0;
            }
            
            .file-actions {
                width: 100%;
                justify-content: flex-end;
                margin-top: 12px;
            }
            
            .card-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 16px;
            }
            
            .header h1 {
                font-size: 2rem;
            }
        }

        /* ------------------------------------- Utility Classes -------------------------------------- */
        .hidden {
            display: none;
        }

        .text-center {
            text-align: center;
        }

        .mt-4 {
            margin-top: 16px;
        }

        .mb-4 {
            margin-bottom: 16px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📁 TravHub File Manager</h1>
            <p>Upload, manage, and organize your files with ease</p>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">
                    <span>📤 Upload Files</span>
                </h2>
                <button id="btnToggleUpload" class="btn">
                    <span>➕ Add Files</span>
                </button>
            </div>
            
            <div id="uploadSection" class="hidden" style="display:none">
                <div id="dropZone" class="upload-drop-zone" style="margin-top:12px">
                    <div class="upload-drop-zone-icon">📁</div>
                    <p><span id="triggerFileBrowse" style="color:var(--primary-color);font-weight:600;cursor:pointer">Drag and drop files here or click to browse</span></p>
                    <input type="file" id="inputFiles" multiple style="display:none" />
                    <div id="uploadStatus" class="status-info">
                        <span>📝 No files selected</span>
                    </div>
                    <div style="margin-top:16px">
                        <button id="btnUpload" class="btn btn-success" disabled>
                            <span>📤 Upload Files</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">
                    <span>📋 File List</span>
                </h2>
                <div id="fileCount" class="badge badge-primary">0 files</div>
            </div>
            
            <div id="fileGrid" class="file-grid"></div>
        </div>
    </div>

    <script>
        /* ============================ Client-side file manager code ============================ */
        // Data injected from PHP
        const INITIAL_FILES = <?php echo $jsonFileList ?? '[]'; ?>;
        const UPLOAD_DIR = '<?php echo addslashes($uploadDirectory); ?>';
        const MAX_UPLOAD_SIZE_BYTES = <?php echo $maxUploadBytes; ?>; // 5MB

        // DOM elements
        const btnToggleUpload = document.getElementById('btnToggleUpload');
        const uploadSection = document.getElementById('uploadSection');
        const dropZone = document.getElementById('dropZone');
        const fileInput = document.getElementById('inputFiles');
        const triggerFileBrowse = document.getElementById('triggerFileBrowse');
        const uploadStatus = document.getElementById('uploadStatus');
        const btnUploadNow = document.getElementById('btnUpload');
        const fileGrid = document.getElementById('fileGrid');
        const fileCountBadge = document.getElementById('fileCount');

        // State
        let uploadQueue = []; // Array<File> pending upload
        let dragOriginInfo = null; // Info while dragging from file list
        const blobCache = new Map(); // Cache for fetched Blobs: key = fileUrl -> { blob, mimeType, fetchedAt }

        // Utility: format bytes
        function humanFileSize(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }

        // Utility: format timestamp (PHP provided mtime is seconds)
        function formatTimestamp(seconds) {
            const d = new Date(seconds * 1000);
            return d.toLocaleDateString() + ' ' + d.toLocaleTimeString();
        }

        // Update file count
        function refreshFileCount() {
            const count = fileGrid.children.length;
            fileCountBadge.textContent = `${count} file${count !== 1 ? 's' : ''}`;
        }

        // Show status message
        function showUploadStatus(message, type = 'info') {
            let icon = '📝';
            if (type === 'success') icon = '✅';
            if (type === 'error') icon = '❌';
            
            uploadStatus.innerHTML = `<span>${icon} ${message}</span>`;
            uploadStatus.className = (type === 'info' ? 'status-info' : (type === 'success' ? 'status-success' : 'status-error'));
        }

        // Open in new tab
        function openFile(fileUrl) {
            window.open(fileUrl, '_blank');
        }

        // Download via anchor
        function downloadFile(fileUrl, fileName) {
            const a = document.createElement('a');
            a.href = fileUrl;
            a.download = fileName;
            a.target = '_blank';
            document.body.appendChild(a);
            a.click();
            a.remove();
        }

        // Delete file (calls PHP DELETE)
        function deleteFile(fileName, listItemElement) {
            if (!confirm(`Are you sure you want to delete "${fileName}"?`)) return;
            
            const xhr = new XMLHttpRequest();
            xhr.open('DELETE', window.location.href, true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.onload = function() {
                if (xhr.status === 200) {
                    listItemElement.remove();
                    refreshFileCount();
                    showUploadStatus(`File "${fileName}" deleted.`, 'success');
                } else {
                    let err = xhr.responseText;
                    try {
                        err = JSON.parse(xhr.responseText).message;
                    } catch (e) {}
                    alert('Error deleting file: ' + err);
                }
            };
            xhr.onerror = function() {
                alert('Network error while deleting file.');
            };
            xhr.send(`fileName=${encodeURIComponent(fileName)}`);
        }

        /* --------------------------- FILE ICON helper (small) --------------------------- */
        function buildFileIconHTML(mimeType, fileName, fileUrl) {
            if (mimeType && mimeType.startsWith('image/')) {
                return `<img src="${fileUrl}" alt="${fileName}" style="width:100%;height:100%;object-fit:cover;border-radius:var(--radius-sm)" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex'">` +
                    `<div class="file-icon-placeholder" style="display:none">🖼️</div>`;
            }
            
            const map = {
                pdf: '📄',
                doc: '📝',
                docx: '📝',
                zip: '📦',
                rar: '📦',
                xls: '📊',
                xlsx: '📊',
                txt: '📄',
                csv: '📊'
            };
            
            for (const key in map) {
                if ((mimeType && mimeType.includes(key)) || fileName.toLowerCase().endsWith('.' + key)) {
                    return `<div>${map[key]}</div>`;
                }
            }
            
            return `<div>📁</div>`;
        }

        /* ============================ PREFETCH & attach File to DataTransfer ============================ */
        // Prefetch a file blob and cache it
        async function fetchAndCacheBlob(fileUrl, fileName) {
            try {
                // reuse cached if recent
                const cached = blobCache.get(fileUrl);
                if (cached && (Date.now() - cached.fetchedAt) < (5 * 60 * 1000)) { // 5 minutes
                    return cached;
                }
                
                const resp = await fetch(fileUrl, { credentials: 'same-origin' });
                if (!resp.ok) throw new Error('Fetch failed: ' + resp.status);
                const blob = await resp.blob();
                const entry = {
                    blob,
                    mimeType: blob.type || 'application/octet-stream',
                    fetchedAt: Date.now(),
                    name: fileName
                };
                blobCache.set(fileUrl, entry);
                return entry;
            } catch (err) {
                console.warn('fetchAndCacheBlob error', err, fileUrl);
                return null;
            }
        }

        function tryAttachFileToDataTransfer(dataTransfer, fileName, blob, mimeType, fileUrl) {
            try {
                const file = new File([blob], fileName, {
                    type: mimeType || 'application/octet-stream',
                    lastModified: Date.now()
                });
                
                // Preferred (modern): dataTransfer.items.add(file)
                if (dataTransfer.items && typeof dataTransfer.items.add === 'function') {
                    try {
                        dataTransfer.items.add(file);
                        return true;
                    } catch (err) {
                        console.warn('dataTransfer.items.add failed:', err);
                    }
                }
                
                // Fallback: set DownloadURL and text/uri-list; some apps accept these
                try {
                    dataTransfer.setData('DownloadURL', `${mimeType || 'application/octet-stream'}:${fileName}:${fileUrl}`);
                } catch (e) { /* ignore */ }
                
                try {
                    const blobUrl = URL.createObjectURL(blob);
                    dataTransfer.setData('text/uri-list', blobUrl);
                    dataTransfer.setData('text/plain', blobUrl);
                } catch (e) { /* ignore */ }
                
                return false;
            } catch (err) {
                console.error('tryAttachFileToDataTransfer error', err);
                return false;
            }
        }

        /* ============================ Rendering file list & wiring drag events ============================ */
        function renderFileList(filesArray, markAsNew = false) {
            filesArray.forEach(file => {
                const fileUrl = UPLOAD_DIR + file.name;
                const item = document.createElement('div');
                item.className = 'file-item';
                item.draggable = true;
                item.setAttribute('data-file-url', fileUrl);
                item.setAttribute('data-file-name', file.name);
                item.setAttribute('data-file-type', file.type || 'application/octet-stream');
                
                item.innerHTML = `
                    <div class="file-icon">${buildFileIconHTML(file.type || '', file.name, fileUrl)}</div>
                    <div class="file-info">
                        <div class="file-name">${file.name}${markAsNew ? ' <span class="badge badge-new">NEW</span>' : ''}</div>
                        <div class="file-meta">
                            <span>Size: ${humanFileSize(file.size)}</span>
                            <span>Modified: ${formatTimestamp(file.mtime)}</span>
                            <span>Type: ${file.type || '—'}</span>
                        </div>
                    </div>
                    <div class="file-actions">
                        <button class="action-button view">
                            <span>👁️ View</span>
                        </button>
                        <button class="action-button download">
                            <span>📥 Download</span>
                        </button>
                        <button class="action-button delete">
                            <span>🗑️ Delete</span>
                        </button>
                    </div>
                `;
                
                // Buttons
                item.querySelector('.view').addEventListener('click', () => openFile(fileUrl));
                item.querySelector('.download').addEventListener('click', () => downloadFile(fileUrl, file.name));
                item.querySelector('.delete').addEventListener('click', (e) => deleteFile(file.name, item));
                
                // --- Drag & Drop wiring for both external and internal usage ---
                // Prefetch on mousedown/touchstart so the blob is ready on dragstart
                item.addEventListener('mousedown', () => {
                    fetchAndCacheBlob(fileUrl, file.name).catch(() => {});
                }, { passive: true });
                
                item.addEventListener('touchstart', () => {
                    fetchAndCacheBlob(fileUrl, file.name).catch(() => {});
                }, { passive: true });
                
                // dragstart: set both URL data and attempt to attach real File
                item.addEventListener('dragstart', async (ev) => {
                    ev.stopPropagation();
                    const dt = ev.dataTransfer;
                    const fileName = item.getAttribute('data-file-name');
                    const fileType = item.getAttribute('data-file-type') || 'application/octet-stream';
                    
                    // Provide basic fallback data (URL) so that environments that can't accept File can at least get a link
                    dt.setData('text/uri-list', fileUrl);
                    dt.setData('text/plain', fileUrl);
                    dt.setData('DownloadURL', `${fileType}:${fileName}:${fileUrl}`);
                    dt.effectAllowed = 'copyMove';
                    
                    // Add an internal mark for internal drop recognition
                    dt.setData('application/x-internal-file', JSON.stringify({
                        fileName,
                        fileUrl,
                        fileType,
                        internalTransfer: true
                    }));
                    
                    // Visual feedback
                    item.classList.add('dragging');
                    
                    // Try to attach real File object from cache (or fetch if missing)
                    let cached = blobCache.get(fileUrl);
                    if (!cached) {
                        cached = await fetchAndCacheBlob(fileUrl, fileName);
                    }
                    
                    if (cached && cached.blob) {
                        tryAttachFileToDataTransfer(dt, fileName, cached.blob, cached.mimeType, fileUrl);
                        console.debug('Attempted to attach File object for', fileName);
                    } else {
                        console.debug('No blob available to attach for', fileName);
                    }
                });
                
                item.addEventListener('dragend', () => {
                    item.classList.remove('dragging');
                });
                
                fileGrid.appendChild(item);
            });
            
            refreshFileCount();
        }

        /* ============================ Internal drop zone handling ============================ */
        function initializeDropZone() {
            // Prevent default behaviour on these events for proper drop handling
            ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(name => {
                dropZone.addEventListener(name, (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                }, false);
            });
            
            dropZone.addEventListener('dragover', (ev) => {
                const types = Array.from(ev.dataTransfer.types || []);
                const isInternal = types.includes('application/x-internal-file');
                dropZone.classList.toggle('highlight-internal', isInternal);
                dropZone.classList.toggle('highlight', !isInternal);
                ev.dataTransfer.dropEffect = 'copy';
            });
            
            dropZone.addEventListener('dragleave', (ev) => {
                dropZone.classList.remove('highlight', 'highlight-internal');
            });
            
            dropZone.addEventListener('drop', async (ev) => {
                dropZone.classList.remove('highlight', 'highlight-internal');
                
                // Internal drop first
                const internalPayload = ev.dataTransfer.getData('application/x-internal-file');
                if (internalPayload) {
                    try {
                        const info = JSON.parse(internalPayload);
                        const { fileUrl, fileName } = info;
                        
                        // Use cached blob if present, else fetch now
                        let cached = blobCache.get(fileUrl);
                        if (!cached) {
                            cached = await fetchAndCacheBlob(fileUrl, fileName);
                        }
                        
                        if (cached && cached.blob) {
                            const fileObj = new File([cached.blob], fileName, {
                                type: cached.mimeType || 'application/octet-stream',
                                lastModified: Date.now()
                            });
                            enqueueFilesForUpload([fileObj]);
                            return;
                        } else {
                            showUploadStatus(`Failed to fetch internal file "${fileName}"`, 'error');
                            return;
                        }
                    } catch (err) {
                        console.error('Internal drop parse error', err);
                    }
                }
                
                // If user dropped files from desktop
                const droppedFiles = ev.dataTransfer.files;
                if (droppedFiles && droppedFiles.length > 0) {
                    enqueueFilesForUpload(Array.from(droppedFiles));
                    return;
                }
                
                // Fallback: try to use text/uri-list or text/plain
                const uri = ev.dataTransfer.getData('text/uri-list') || ev.dataTransfer.getData('text/plain');
                if (uri && uri.startsWith('http')) {
                    try {
                        const resp = await fetch(uri);
                        if (resp.ok) {
                            const blob = await resp.blob();
                            const inferredName = (uri.split('/').pop().split('?')[0]) || 'download';
                            const fileFromUri = new File([blob], inferredName, {
                                type: blob.type || 'application/octet-stream'
                            });
                            enqueueFilesForUpload([fileFromUri]);
                            return;
                        }
                    } catch (err) {
                        console.warn('Could not fetch URI dropped', err);
                    }
                }
                
                showUploadStatus('Drop not recognized', 'error');
            });
        }

        /* ============================ Upload queue helpers ============================ */
        function enqueueFilesForUpload(filesArray) {
            const validFiles = [];
            const tooLarge = [];
            
            for (const f of filesArray) {
                if (f.size > MAX_UPLOAD_SIZE_BYTES) {
                    tooLarge.push(`${f.name} (${humanFileSize(f.size)})`);
                } else {
                    validFiles.push(f);
                }
            }
            
            if (tooLarge.length > 0 && validFiles.length === 0) {
                showUploadStatus('Files too large: ' + tooLarge.join(', '), 'error');
                return;
            }
            
            if (tooLarge.length > 0) {
                showUploadStatus('Some files too large: ' + tooLarge.join(', '), 'error');
            }
            
            uploadQueue = uploadQueue.concat(validFiles);
            const totalSize = uploadQueue.reduce((s, f) => s + f.size, 0);
            showUploadStatus(`Ready to upload: ${uploadQueue.length} files (${humanFileSize(totalSize)})`, 'success');
            btnUploadNow.disabled = uploadQueue.length === 0;
        }

        /* ============================ Perform upload to server ============================ */
        function performUpload() {
            if (uploadQueue.length === 0) return;
            
            showUploadStatus('Uploading...', 'info');
            btnUploadNow.disabled = true;
            
            const fd = new FormData();
            uploadQueue.forEach(f => fd.append('uploadedFiles[]', f));
            
            const xhr = new XMLHttpRequest();
            xhr.open('POST', window.location.href, true);
            
            xhr.upload.onprogress = (ev) => {
                if (ev.lengthComputable) {
                    const pct = (ev.loaded / ev.total) * 100;
                    showUploadStatus(`Uploading... ${pct.toFixed(1)}%`, 'info');
                }
            };
            
            xhr.onload = function() {
                btnUploadNow.disabled = false;
                try {
                    const resp = JSON.parse(xhr.responseText);
                    if (xhr.status === 200 && resp.success) {
                        showUploadStatus('Upload successful!', 'success');
                        // Add new files to UI marked as NEW
                        if (Array.isArray(resp.files) && resp.files.length > 0) {
                            renderFileList(resp.files, true);
                        }
                        uploadQueue = [];
                        btnUploadNow.disabled = true;
                        uploadSection.style.display = 'none';
                    } else {
                        showUploadStatus('Upload failed: ' + (resp.error || 'Unknown error'), 'error');
                    }
                } catch (err) {
                    console.warn('Upload response parse error', err);
                    showUploadStatus('Upload finished — refresh to see new files', 'success');
                    setTimeout(() => window.location.reload(), 1000);
                }
            };
            
            xhr.onerror = function() {
                btnUploadNow.disabled = false;
                showUploadStatus('Network error during upload', 'error');
            };
            
            xhr.send(fd);
        }

        /* ============================ Small helpers for UI wiring ============================ */
        btnToggleUpload.addEventListener('click', () => {
            const shown = uploadSection.style.display !== 'none';
            uploadSection.style.display = shown ? 'none' : 'block';
            
            if (!shown) {
                // Reset queue when opening
                uploadQueue = [];
                showUploadStatus('No files selected', 'info');
                btnUploadNow.disabled = true;
            }
        });
        
        triggerFileBrowse.addEventListener('click', () => fileInput.click());
        
        fileInput.addEventListener('change', (ev) => {
            const files = Array.from(ev.target.files || []);
            enqueueFilesForUpload(files);
        });
        
        // Prevent page default drag-and-drop behaviour (for file drops outside drop zone)
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(evt => {
            window.addEventListener(evt, (e) => {
                // Only prevent when drop not inside dropZone
                if (!dropZone.contains(e.target)) {
                    e.preventDefault();
                    e.stopPropagation();
                }
            }, false);
        });
        
        // Wire upload button
        btnUploadNow.addEventListener('click', performUpload);
        
        // Initialize file list & drop zone
        if (Array.isArray(INITIAL_FILES) && INITIAL_FILES.length > 0) {
            renderFileList(INITIAL_FILES, false);
        }
        
        initializeDropZone();
    </script>
</body>
</html>