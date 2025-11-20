<?php
// index.php

// ==========================================
// PHP UPLOAD, DELETE & FILE LISTING LOGIC
// ==========================================

$uploadDirectory = 'uploads/';
$currentFilesList = [];
$apiResponse = [];

// Create upload directory if it doesn't exist
if (!is_dir($uploadDirectory)) {
    mkdir($uploadDirectory, 0777, true);
}

// ==========================================
// DELETE FILE HANDLER (DELETE Request)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    parse_str(file_get_contents("php://input"), $deleteRequestData);
    $fileNameToDelete = $deleteRequestData['fileName'] ?? '';
    $filePathToDelete = $uploadDirectory . basename($fileNameToDelete);

    header('Content-Type: application/json');

    if (!empty($fileNameToDelete) && is_file($filePathToDelete)) {
        if (unlink($filePathToDelete)) {
            echo json_encode(['success' => true, 'message' => 'File deleted successfully.']);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to delete file.']);
        }
    } else {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'File not found or invalid request.']);
    }
    exit;
}

// ==========================================
// FILE UPLOAD HANDLER (POST Request)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');

    $uploadedFiles = $_FILES['uploadedFiles'] ?? null;
    $successfullyUploadedFiles = [];
    $uploadErrorOccurred = false;
    $maximumFileSize = 500 * 1024 * 1024; // 5MB

    if ($uploadedFiles !== null && is_array($uploadedFiles) && isset($uploadedFiles['name'])) {
        for ($fileIndex = 0; $fileIndex < count($uploadedFiles['name']); $fileIndex++) {
            $currentFileName = basename($uploadedFiles['name'][$fileIndex]);
            $targetFilePath = $uploadDirectory . $currentFileName;
            $currentFileSize = $uploadedFiles['size'][$fileIndex];
            $temporaryFileName = $uploadedFiles['tmp_name'][$fileIndex];
            $currentFileError = $uploadedFiles['error'][$fileIndex];

            if ($currentFileError === UPLOAD_ERR_OK && $currentFileSize <= $maximumFileSize) {
                if (move_uploaded_file($temporaryFileName, $targetFilePath)) {
                    $successfullyUploadedFiles[] = [
                        'name' => $currentFileName,
                        'mtime' => filemtime($targetFilePath),
                        'size' => $currentFileSize,
                        'type' => mime_content_type($targetFilePath)
                    ];
                } else {
                    $uploadErrorOccurred = true;
                }
            } else if ($currentFileSize > $maximumFileSize) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'File size exceeds 5MB limit: ' . $currentFileName]);
                exit;
            } else {
                $uploadErrorOccurred = true;
            }
        }
    }

    if ($uploadErrorOccurred && empty($successfullyUploadedFiles)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'No files were uploaded due to an unknown server error.']);
        exit;
    }

    echo json_encode(['success' => true, 'files' => $successfullyUploadedFiles]);
    exit;
}

// ==========================================
// FILE LISTING & SORTING (GET Request)
// ==========================================
if (is_dir($uploadDirectory)) {
    $scannedDirectoryFiles = scandir($uploadDirectory);
    $filesWithDetailedInfo = [];

    foreach ($scannedDirectoryFiles as $file) {
        if ($file !== '.' && $file !== '..') {
            $fullFilePath = $uploadDirectory . $file;
            if (is_file($fullFilePath)) {
                $filesWithDetailedInfo[] = [
                    'name' => $file,
                    'mtime' => filemtime($fullFilePath),
                    'size' => filesize($fullFilePath),
                    'type' => mime_content_type($fullFilePath)
                ];
            }
        }
    }

    // Sort files by modification time (newest first)
    usort($filesWithDetailedInfo, function ($firstFile, $secondFile) {
        return $secondFile['mtime'] - $firstFile['mtime'];
    });

    $currentFilesList = $filesWithDetailedInfo;
}

$jsonFileListData = json_encode($currentFilesList);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Professional File Manager</title>
    <style>
        :root {
            --primary-color: #2563eb;
            --primary-dark: #1d4ed8;
            --secondary-color: #64748b;
            --success-color: #10b981;
            --danger-color: #ef4444;
            --warning-color: #f59e0b;
            --light-background: #f8fafc;
            --dark-text: #1e293b;
            --border-color: #e2e8f0;
            --shadow-light: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
            --shadow-large: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: #f1f5f9;
            color: #334155;
            line-height: 1.6;
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .header {
            background: white;
            border-radius: 12px;
            padding: 30px;
            margin-bottom: 24px;
            box-shadow: var(--shadow-light);
            border: 1px solid var(--border-color);
        }

        .header h1 {
            font-size: 28px;
            font-weight: 700;
            color: var(--dark-text);
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .header p {
            color: var(--secondary-color);
            font-size: 16px;
        }

        .card {
            background: white;
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 24px;
            box-shadow: var(--shadow-light);
            border: 1px solid var(--border-color);
        }

        .button {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            font-weight: 500;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.2s ease;
            text-decoration: none;
            background: var(--primary-color);
            color: white;
            border: 1px solid var(--primary-color);
        }

        .button:hover {
            background: var(--primary-dark);
            transform: translateY(-1px);
            box-shadow: var(--shadow-light);
        }

        .button-outline {
            background: transparent;
            color: var(--primary-color);
            border: 1px solid var(--border-color);
        }

        .button-outline:hover {
            background: var(--light-background);
            border-color: var(--primary-color);
        }

        .button-success {
            background: var(--success-color);
            border-color: var(--success-color);
        }

        .button-danger {
            background: var(--danger-color);
            border-color: var(--danger-color);
        }

        .button:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        .upload-drop-zone {
            border: 2px dashed #cbd5e1;
            border-radius: 8px;
            padding: 40px 20px;
            text-align: center;
            cursor: pointer;
            margin-top: 16px;
            background: #fafafa;
            transition: all 0.3s ease;
        }

        .upload-drop-zone.highlight {
            border-color: var(--primary-color);
            background: #f0f9ff;
            border-width: 3px;
        }

        .upload-drop-zone.highlight-internal {
            border-color: var(--success-color);
            background: #f0fdf4;
            border-width: 3px;
        }

        .file-select-trigger {
            color: var(--primary-color);
            font-weight: 600;
            font-size: 16px;
        }

        .upload-status {
            margin: 16px 0;
            padding: 12px;
            border-radius: 6px;
            background: #f8fafc;
            border: 1px solid var(--border-color);
        }

        .file-grid {
            display: grid;
            gap: 16px;
        }

        .file-item {
            display: flex;
            align-items: center;
            padding: 16px;
            background: white;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            transition: all 0.2s ease;
            cursor: grab;
        }

        .file-item:active {
            cursor: grabbing;
        }

        .file-item:hover {
            border-color: var(--primary-color);
            box-shadow: var(--shadow-light);
        }

        .file-item.dragging {
            opacity: 0.6;
            background: #e0f2fe;
            border: 2px dashed var(--primary-color);
            transform: scale(0.98);
        }

        .file-icon {
            width: 48px;
            height: 48px;
            margin-right: 16px;
            border-radius: 6px;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f8fafc;
            border: 1px solid var(--border-color);
            flex-shrink: 0;
        }

        .file-icon img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .file-icon .icon-placeholder {
            font-size: 20px;
        }

        .file-info {
            flex: 1;
            min-width: 0;
        }

        .file-name {
            font-weight: 600;
            color: var(--dark-text);
            margin-bottom: 4px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .file-meta {
            display: flex;
            gap: 16px;
            font-size: 12px;
            color: var(--secondary-color);
        }

        .file-actions {
            display: flex;
            gap: 8px;
            align-items: center;
            flex-shrink: 0;
        }

        .action-button {
            padding: 6px 12px;
            border: 1px solid var(--border-color);
            border-radius: 6px;
            background: white;
            color: var(--secondary-color);
            cursor: pointer;
            font-size: 12px;
            font-weight: 500;
            transition: all 0.2s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .action-button:hover {
            background: var(--light-background);
            border-color: var(--primary-color);
            color: var(--primary-color);
        }

        .action-button.danger:hover {
            background: #fef2f2;
            border-color: var(--danger-color);
            color: var(--danger-color);
        }

        .new-upload-badge {
            background: var(--success-color);
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
            margin-left: 8px;
        }

        .hidden {
            display: none !important;
        }

        .file-count-badge {
            background: var(--light-background);
            color: var(--secondary-color);
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 500;
        }

        .section-title {
            font-size: 18px;
            font-weight: 600;
            color: var(--dark-text);
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .drag-handle {
            color: #cbd5e1;
            margin-right: 12px;
            cursor: grab;
            flex-shrink: 0;
            padding: 8px;
            border-radius: 4px;
            transition: all 0.2s ease;
            user-select: none;
        }

        .drag-handle:hover {
            background: var(--light-background);
            color: var(--primary-color);
        }

        .drag-handle:active {
            cursor: grabbing;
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

        .status-info {
            color: var(--primary-color);
            background: #f0f9ff;
            border: 1px solid #bae6fd;
        }

        @media (max-width: 768px) {
            .file-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 12px;
            }

            .file-actions {
                width: 100%;
                justify-content: flex-end;
            }

            .file-meta {
                flex-wrap: wrap;
                gap: 8px;
            }
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <h1>📁 File Manager</h1>
            <p>Upload, manage, and organize your files with ease</p>
        </div>

        <div class="card">
            <button id="addFilesButton" class="button">➕ Add Files</button>
            <div id="fileUploadSection" class="hidden">
                <h3 class="section-title">Upload Files</h3>
                <div id="uploadDropZone" class="upload-drop-zone">
                    <p style="margin-bottom: 12px;">
                        <span id="fileSelectTrigger" class="file-select-trigger">Drag and drop files here or click to browse</span>
                    </p>
                    <input type="file" id="fileInputElement" multiple accept="*" style="display: none;">
                    <div id="uploadStatus" class="upload-status status-info">No files selected</div>
                    <button id="uploadButton" class="button button-success" disabled>📤 Upload Files</button>
                </div>
            </div>
        </div>

        <div class="card">
            <h2 class="section-title">
                📋 File List
                <span class="file-count-badge" id="fileCountDisplay">0 files</span>
            </h2>
            <div class="file-grid" id="fileListContainer"></div>
        </div>
    </div>

    <script>
        // ==========================================
        // APPLICATION CONSTANTS AND INITIALIZATION
        // ==========================================
        const INITIAL_FILE_LIST = <?php echo $jsonFileListData; ?>;
        const UPLOAD_DIRECTORY = '<?php echo $uploadDirectory; ?>';
        const MAXIMUM_FILE_SIZE = 500 * 1024 * 1024; // 5MB

        document.addEventListener('DOMContentLoaded', initializeFileManager);

        function initializeFileManager() {
            // ==========================================
            // DOM ELEMENT REFERENCES
            // ==========================================
            const addFilesButton = document.getElementById('addFilesButton');
            const fileUploadSection = document.getElementById('fileUploadSection');
            const uploadDropZone = document.getElementById('uploadDropZone');
            const fileInputElement = document.getElementById('fileInputElement');
            const fileSelectTrigger = document.getElementById('fileSelectTrigger');
            const uploadButton = document.getElementById('uploadButton');
            const uploadStatus = document.getElementById('uploadStatus');
            const fileListContainer = document.getElementById('fileListContainer');
            const fileCountDisplay = document.getElementById('fileCountDisplay');

            // ==========================================
            // APPLICATION STATE
            // ==========================================
            let filesPendingUpload = [];
            let draggedFileInformation = null;

            // ==========================================
            // FILE ICON AND DISPLAY UTILITIES
            // ==========================================
            function getFileIconHTML(fileType, fileName, fileUrl) {
                if (fileType.startsWith('image/')) {
                    return `
                        <img src="${fileUrl}" alt="${fileName}" 
                             onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                        <div class="icon-placeholder" style="display: none;">🖼️</div>
                    `;
                }

                const iconMap = {
                    'application/pdf': '📄',
                    'word': '📝',
                    'document': '📝',
                    'zip': '📦',
                    'compressed': '📦',
                    'excel': '📊',
                    'spreadsheet': '📊'
                };

                for (const [key, icon] of Object.entries(iconMap)) {
                    if (fileType.includes(key) || fileName.includes(`.${key}`)) {
                        return `<div class="icon-placeholder">${icon}</div>`;
                    }
                }

                if (fileName.endsWith('.txt')) {
                    return '<div class="icon-placeholder">📄</div>';
                }

                return '<div class="icon-placeholder">📁</div>';
            }

            function formatFileSize(bytes) {
                if (bytes === 0) return '0 Bytes';
                const kilobyte = 1024;
                const sizeUnits = ['Bytes', 'KB', 'MB', 'GB'];
                const unitIndex = Math.floor(Math.log(bytes) / Math.log(kilobyte));
                return parseFloat((bytes / Math.pow(kilobyte, unitIndex)).toFixed(2)) + ' ' + sizeUnits[unitIndex];
            }

            function formatTimestamp(timestamp) {
                const date = new Date(timestamp * 1000);
                return date.toLocaleDateString() + ' ' + date.toLocaleTimeString();
            }

            function updateFileCountDisplay() {
                const fileCount = fileListContainer.children.length;
                fileCountDisplay.textContent = `${fileCount} file${fileCount !== 1 ? 's' : ''}`;
            }

            function setUploadStatus(message, type = 'info') {
                uploadStatus.textContent = message;
                uploadStatus.className = `upload-status status-${type}`;
            }

            // ==========================================
            // FILE OPERATIONS
            // ==========================================
            function openFileInNewTab(fileUrl) {
                window.open(fileUrl, '_blank');
            }

            function downloadFile(fileUrl, fileName) {
                const downloadLink = document.createElement('a');
                downloadLink.href = fileUrl;
                downloadLink.download = fileName;
                downloadLink.target = '_blank';
                document.body.appendChild(downloadLink);
                downloadLink.click();
                document.body.removeChild(downloadLink);
            }

            function deleteFile(fileName, fileListItem) {
                if (!confirm(`Are you sure you want to delete "${fileName}"?`)) return;

                const deleteRequest = new XMLHttpRequest();
                deleteRequest.open('DELETE', window.location.href, true);
                deleteRequest.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');

                deleteRequest.onload = function() {
                    if (deleteRequest.status === 200) {
                        fileListItem.remove();
                        updateFileCountDisplay();
                        setUploadStatus(`File "${fileName}" deleted successfully`, 'success');
                    } else {
                        let errorMessage = deleteRequest.responseText;
                        try {
                            errorMessage = JSON.parse(deleteRequest.responseText).message;
                        } catch (error) {
                            // Use raw response if JSON parsing fails
                        }
                        alert(`Error deleting file: ${errorMessage}`);
                    }
                };

                deleteRequest.onerror = function() {
                    alert('Network error, failed to delete file.');
                };

                deleteRequest.send(`fileName=${encodeURIComponent(fileName)}`);
            }

            // ==========================================
            // EXTERNAL APP DRAG & DROP (Solution 1)
            // ==========================================
            async function fetchFileFromServer(fileUrl, fileName) {
                try {
                    const response = await fetch(fileUrl);
                    if (!response.ok) throw new Error('Network response was not ok');

                    const fileBlob = await response.blob();
                    return new File([fileBlob], fileName, {
                        type: fileBlob.type,
                        lastModified: Date.now()
                    });
                } catch (error) {
                    console.error('Error fetching file for drag operation:', error);
                    return null;
                }
            }

            function setupExternalFileDrag(fileItem, fileUrl, fileName, fileType) {
                fileItem.addEventListener('dragstart', async (dragEvent) => {
                    dragEvent.stopPropagation();

                    // Set basic drag data for URL-based transfers
                    dragEvent.dataTransfer.setData('text/uri-list', fileUrl);
                    dragEvent.dataTransfer.setData('text/plain', fileUrl);
                    dragEvent.dataTransfer.setData('DownloadURL', `application/octet-stream:${fileName}:${fileUrl}`);
                    dragEvent.dataTransfer.effectAllowed = 'copyMove';

                    // Add visual feedback
                    fileItem.classList.add('dragging');

                    try {
                        // Fetch actual file for external applications
                        const fileObject = await fetchFileFromServer(fileUrl, fileName);

                        if (fileObject) {
                            // Provide actual File object for external apps
                            const dataTransfer = dragEvent.dataTransfer;

                            // Modern browsers with DataTransferItemList
                            if (dataTransfer.items) {
                                dataTransfer.items.add(fileObject);
                            }

                            // Legacy support with DataTransfer files
                            dataTransfer.files = [fileObject];

                            console.log('File ready for external drag:', fileName, fileObject.size, fileObject.type);
                        }
                    } catch (error) {
                        console.warn('Could not load file for external drag operation:', error);
                    }
                });

                fileItem.addEventListener('dragend', (dragEvent) => {
                    fileItem.classList.remove('dragging');
                });
            }

            // ==========================================
            // INTERNAL DRAG & DROP (Solution 2)
            // ==========================================
            function initializeInternalDragDrop() {
                // Track drag start from file list
                fileListContainer.addEventListener('dragstart', (dragEvent) => {
                    const draggedFileItem = dragEvent.target.closest('.file-item');
                    if (!draggedFileItem) return;

                    const fileName = draggedFileItem.getAttribute('data-file-name');
                    const fileUrl = draggedFileItem.getAttribute('data-file-url');

                    if (fileName && fileUrl) {
                        draggedFileInformation = {
                            fileName,
                            fileUrl
                        };

                        // Set data for internal transfer recognition
                        dragEvent.dataTransfer.setData('application/x-internal-file', JSON.stringify({
                            fileName: fileName,
                            fileUrl: fileUrl,
                            internalTransfer: true
                        }));

                        dragEvent.dataTransfer.effectAllowed = 'copy';
                        draggedFileItem.classList.add('dragging');
                    }
                });

                fileListContainer.addEventListener('dragend', (dragEvent) => {
                    const draggedFileItem = dragEvent.target.closest('.file-item');
                    if (draggedFileItem) {
                        draggedFileItem.classList.remove('dragging');
                    }
                    draggedFileInformation = null;
                });

                // Enhanced drop zone handling
                uploadDropZone.addEventListener('dragover', (dragEvent) => {
                    dragEvent.preventDefault();
                    dragEvent.stopPropagation();

                    // Check if it's an internal file drag
                    const isInternalDrag = dragEvent.dataTransfer.types.includes('application/x-internal-file');

                    if (isInternalDrag) {
                        uploadDropZone.classList.add('highlight-internal');
                        dragEvent.dataTransfer.dropEffect = 'copy';
                    } else {
                        uploadDropZone.classList.add('highlight');
                    }
                });

                uploadDropZone.addEventListener('dragleave', (dragEvent) => {
                    if (!uploadDropZone.contains(dragEvent.relatedTarget)) {
                        uploadDropZone.classList.remove('highlight', 'highlight-internal');
                    }
                });

                uploadDropZone.addEventListener('drop', async (dropEvent) => {
                    dropEvent.preventDefault();
                    dropEvent.stopPropagation();
                    uploadDropZone.classList.remove('highlight', 'highlight-internal');

                    // Handle internal file drop first
                    const internalDragData = dropEvent.dataTransfer.getData('application/x-internal-file');

                    if (internalDragData) {
                        try {
                            const fileInfo = JSON.parse(internalDragData);
                            await processInternalFileDrop(fileInfo);
                            return;
                        } catch (error) {
                            console.error('Error processing internal file drop:', error);
                            setUploadStatus('Error processing file drop', 'error');
                        }
                    }

                    // Handle regular file drops (from desktop)
                    const droppedFiles = dropEvent.dataTransfer.files;
                    if (droppedFiles.length > 0) {
                        processSelectedFiles(droppedFiles);
                    }
                });
            }

            async function processInternalFileDrop(fileInfo) {
                const {
                    fileName,
                    fileUrl
                } = fileInfo;

                try {
                    setUploadStatus(`Processing "${fileName}"...`, 'info');

                    // Fetch the file from server
                    const response = await fetch(fileUrl);
                    if (!response.ok) throw new Error('Failed to fetch file from server');

                    const fileBlob = await response.blob();

                    // Create a File object from the blob
                    const fileObject = new File([fileBlob], fileName, {
                        type: fileBlob.type,
                        lastModified: Date.now()
                    });

                    // Add to upload queue
                    if (fileObject.size <= MAXIMUM_FILE_SIZE) {
                        filesPendingUpload.push(fileObject);
                        const totalSize = filesPendingUpload.reduce((total, file) => total + file.size, 0);
                        setUploadStatus(`Ready to upload: ${filesPendingUpload.length} files (${formatFileSize(totalSize)})`, 'success');
                        uploadButton.disabled = false;
                    } else {
                        setUploadStatus(`File too large: "${fileName}" (${formatFileSize(fileObject.size)})`, 'error');
                    }

                } catch (error) {
                    console.error('Error handling internal file drop:', error);
                    setUploadStatus(`Failed to process "${fileName}"`, 'error');
                }
            }

            // ==========================================
            // FILE LIST MANAGEMENT
            // ==========================================
            function updateFileListDisplay(filesData, markAsNew = false) {
                filesData.forEach(file => {
                    const fileUrl = UPLOAD_DIRECTORY + file.name;
                    const fileIconHTML = getFileIconHTML(file.type, file.name, fileUrl);

                    const fileItem = document.createElement('div');
                    fileItem.className = 'file-item';
                    fileItem.draggable = true;
                    fileItem.setAttribute('data-file-url', fileUrl);
                    fileItem.setAttribute('data-file-name', file.name);
                    fileItem.setAttribute('data-file-type', file.type);

                    fileItem.innerHTML = `
                        <div class="drag-handle" title="Drag to other apps or upload area">⋮⋮</div>
                        <div class="file-icon">
                            ${fileIconHTML}
                        </div>
                        <div class="file-info">
                            <div class="file-name">
                                ${file.name}
                                ${markAsNew ? '<span class="new-upload-badge">NEW</span>' : ''}
                            </div>
                            <div class="file-meta">
                                <span>Size: ${formatFileSize(file.size)}</span>
                                <span>Modified: ${formatTimestamp(file.mtime)}</span>
                                <span>Type: ${file.type}</span>
                            </div>
                        </div>
                        <div class="file-actions">
                            <button class="action-button" onclick="window.fileManager.openFileInNewTab('${fileUrl}')">
                                👁️ View
                            </button>
                            <button class="action-button" onclick="window.fileManager.downloadFile('${fileUrl}', '${file.name}')">
                                📥 Download
                            </button>
                            <button class="action-button danger" onclick="window.fileManager.deleteFile('${file.name}', this.closest('.file-item'))">
                                🗑️ Delete
                            </button>
                        </div>
                    `;

                    // Setup drag handlers for both external and internal operations
                    setupExternalFileDrag(fileItem, fileUrl, file.name, file.type);

                    if (markAsNew) {
                        fileListContainer.prepend(fileItem);
                    } else {
                        fileListContainer.appendChild(fileItem);
                    }
                });
                updateFileCountDisplay();
            }

            // ==========================================
            // FILE UPLOAD HANDLING
            // ==========================================
            function processSelectedFiles(fileList) {
                filesPendingUpload = [];
                let totalFileSize = 0;
                let hasValidFiles = true;
                const oversizedFiles = [];

                for (let i = 0; i < fileList.length; i++) {
                    const file = fileList[i];
                    if (file.size > MAXIMUM_FILE_SIZE) {
                        oversizedFiles.push(`${file.name} (${formatFileSize(file.size)})`);
                        hasValidFiles = false;
                    } else {
                        filesPendingUpload.push(file);
                        totalFileSize += file.size;
                    }
                }

                if (!hasValidFiles) {
                    if (filesPendingUpload.length > 0) {
                        setUploadStatus(
                            `Some files too large: ${oversizedFiles.join(', ')}\n` +
                            `Ready: ${filesPendingUpload.length} files (${formatFileSize(totalFileSize)})`,
                            'error'
                        );
                    } else {
                        setUploadStatus(`Files too large: ${oversizedFiles.join(', ')}`, 'error');
                    }
                } else if (filesPendingUpload.length > 0) {
                    setUploadStatus(`Ready to upload: ${filesPendingUpload.length} files (${formatFileSize(totalFileSize)})`, 'success');
                } else {
                    setUploadStatus('No files selected', 'info');
                }

                uploadButton.disabled = filesPendingUpload.length === 0;
            }

            function uploadPendingFiles() {
                if (filesPendingUpload.length === 0) return;

                setUploadStatus('Uploading files...', 'info');
                uploadButton.disabled = true;

                const formData = new FormData();
                filesPendingUpload.forEach((file) => {
                    formData.append('uploadedFiles[]', file);
                });

                const uploadRequest = new XMLHttpRequest();
                uploadRequest.open('POST', window.location.href, true);

                uploadRequest.onload = function() {
                    uploadButton.disabled = false;

                    try {
                        const responseData = JSON.parse(uploadRequest.responseText);

                        if (uploadRequest.status === 200 && responseData.success) {
                            setUploadStatus('Upload successful!', 'success');
                            updateFileListDisplay(responseData.files, true);
                            fileUploadSection.classList.add('hidden');
                            filesPendingUpload = [];
                        } else {
                            setUploadStatus(`Upload failed: ${responseData.error || 'Unknown error'}`, 'error');
                        }
                    } catch (error) {
                        console.error('Parse error:', error, 'Response:', uploadRequest.responseText);
                        setUploadStatus('Upload successful! Refreshing file list...', 'success');

                        // If parsing fails but upload worked, reload to show new files
                        setTimeout(() => {
                            window.location.reload();
                        }, 1000);
                    }
                };

                uploadRequest.onerror = function() {
                    uploadButton.disabled = false;
                    setUploadStatus('Network error, upload failed', 'error');
                };

                uploadRequest.upload.onprogress = function(progressEvent) {
                    if (progressEvent.lengthComputable) {
                        const percentComplete = (progressEvent.loaded / progressEvent.total) * 100;
                        setUploadStatus(`Uploading... ${percentComplete.toFixed(1)}%`, 'info');
                    }
                };

                uploadRequest.send(formData);
            }

            // ==========================================
            // EVENT LISTENER SETUP
            // ==========================================
            addFilesButton.addEventListener('click', () => {
                fileUploadSection.classList.toggle('hidden');
                filesPendingUpload = [];
                setUploadStatus('No files selected', 'info');
                uploadButton.disabled = true;
            });

            fileSelectTrigger.addEventListener('click', () => fileInputElement.click());
            fileInputElement.addEventListener('change', (event) => processSelectedFiles(event.target.files));

            // Drag and drop event prevention
            ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
                uploadDropZone.addEventListener(eventName, preventEventDefaults, false);
            });

            function preventEventDefaults(event) {
                event.preventDefault();
                event.stopPropagation();
            }

            uploadButton.addEventListener('click', uploadPendingFiles);

            // ==========================================
            // INITIALIZATION
            // ==========================================
            if (Array.isArray(INITIAL_FILE_LIST)) {
                updateFileListDisplay(INITIAL_FILE_LIST, false);
            }

            initializeInternalDragDrop();

            // ==========================================
            // GLOBAL ACCESS FOR HTML EVENT HANDLERS
            // ==========================================
            window.fileManager = {
                openFileInNewTab,
                downloadFile,
                deleteFile
            };
        }
    </script>
</body>

</html>