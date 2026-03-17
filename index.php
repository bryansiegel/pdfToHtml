<?php
require_once 'config.php';
$userToken = getUserToken(); // sets cookie if new visitor
$db = getDB();

// Fetch only this user's conversions
$stmt = $db->prepare("SELECT * FROM conversions WHERE user_token = ? ORDER BY upload_date DESC LIMIT 50");
$stmt->execute([$userToken]);
$conversions = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CCSD PDF to HTML Converter</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { background-color: #f8f9fa; }
        .header-bar { background-color: #003087; color: #fff; padding: 18px 0; margin-bottom: 32px; }
        .header-bar h1 { font-size: 1.6rem; font-weight: 700; margin: 0; }
        .header-bar p { margin: 4px 0 0; opacity: .8; font-size: .9rem; }
        .upload-card { border: 2px dashed #003087; border-radius: 12px; background: #fff; }
        .upload-card:hover { border-color: #0056b3; }
        .drop-zone { cursor: pointer; padding: 40px 20px; text-align: center; }
        .drop-zone i { font-size: 3rem; color: #003087; }
        .status-badge-complete { background-color: #198754; }
        .status-badge-error   { background-color: #dc3545; }
        .status-badge-processing { background-color: #ffc107; color:#000; }
        .status-badge-pending { background-color: #6c757d; }
        #drop-overlay { display:none; position:fixed; inset:0; background:rgba(0,48,135,.15); z-index:9999;
            align-items:center; justify-content:center; font-size:2rem; color:#003087; font-weight:700; }
    </style>
</head>
<body>

<div id="drop-overlay"><i class="bi bi-file-earmark-pdf me-2"></i> Drop PDF to upload</div>

<div class="header-bar">
    <div class="container">
        <h1><i class="bi bi-file-earmark-pdf me-2"></i>CCSD PDF to HTML Converter</h1>
        <p>Upload a PDF and download a clean HTML version with images</p>
    </div>
</div>

<div class="container pb-5">

    <?php if (!empty($_GET['success'])): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle me-2"></i>PDF converted successfully!
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <?php if (!empty($_GET['error'])): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="bi bi-exclamation-triangle me-2"></i><?= htmlspecialchars($_GET['error']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <!-- Upload Card -->
    <div class="row justify-content-center mb-4">
        <div class="col-lg-7">
            <div class="upload-card">
                <form action="convert.php" method="post" enctype="multipart/form-data" id="upload-form">
                    <div class="drop-zone" id="drop-zone">
                        <i class="bi bi-cloud-arrow-up mb-3 d-block"></i>
                        <h5 class="mb-1">Drag & drop a PDF here</h5>
                        <p class="text-muted mb-3">or click to browse</p>
                        <input type="file" name="pdf_file" id="pdf_file" accept=".pdf" class="d-none" required>
                        <button type="button" class="btn btn-outline-primary" onclick="document.getElementById('pdf_file').click()">
                            <i class="bi bi-folder2-open me-1"></i> Browse PDF
                        </button>
                        <div id="file-name" class="mt-3 text-success fw-semibold"></div>
                    </div>
                    <div class="border-top px-4 py-3 bg-light rounded-bottom d-flex align-items-center justify-content-between">
                        <small class="text-muted">Max file size: 50 MB &nbsp;&bull;&nbsp; PDF files only</small>
                        <button type="submit" class="btn btn-primary" id="convert-btn" disabled>
                            <i class="bi bi-lightning-charge me-1"></i> Convert
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Conversion History -->
    <div class="card shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="bi bi-clock-history me-2"></i>Conversion History</h5>
            <?php if (!empty($conversions)): ?>
            <a href="clear.php" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete all history and files?')">
                <i class="bi bi-trash me-1"></i> Clear All
            </a>
            <?php endif; ?>
        </div>
        <div class="card-body p-0">
            <?php if (empty($conversions)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-inbox display-4 d-block mb-2"></i>
                    No conversions yet. Upload a PDF to get started.
                </div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>File</th>
                            <th>Date</th>
                            <th>Size</th>
                            <th>Pages</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($conversions as $row): ?>
                        <tr>
                            <td>
                                <i class="bi bi-file-earmark-pdf text-danger me-1"></i>
                                <?= htmlspecialchars($row['original_filename']) ?>
                            </td>
                            <td><?= date('M j, Y g:i A', strtotime($row['upload_date'])) ?></td>
                            <td><?= $row['file_size'] ? number_format($row['file_size'] / 1024, 1) . ' KB' : '-' ?></td>
                            <td><?= $row['page_count'] ?: '-' ?></td>
                            <td>
                                <span class="badge status-badge-<?= $row['status'] ?>">
                                    <?= ucfirst($row['status']) ?>
                                </span>
                                <?php if ($row['status'] === 'error' && $row['error_message']): ?>
                                    <i class="bi bi-info-circle text-danger ms-1" title="<?= htmlspecialchars($row['error_message']) ?>" data-bs-toggle="tooltip"></i>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($row['status'] === 'complete' && $row['output_html']): ?>
                                    <a href="view.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-primary me-1" target="_blank">
                                        <i class="bi bi-eye"></i> View
                                    </a>
                                    <a href="download.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-success">
                                        <i class="bi bi-download"></i> Download
                                    </a>
                                <?php elseif ($row['status'] === 'error'): ?>
                                    <span class="text-danger small"><?= htmlspecialchars(substr($row['error_message'] ?? '', 0, 60)) ?></span>
                                <?php else: ?>
                                    <span class="text-muted small">-</span>
                                <?php endif; ?>
                                <a href="delete.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-danger ms-1"
                                   onclick="return confirm('Delete this record?')">
                                    <i class="bi bi-trash"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const fileInput = document.getElementById('pdf_file');
const convertBtn = document.getElementById('convert-btn');
const fileNameDiv = document.getElementById('file-name');
const dropZone = document.getElementById('drop-zone');
const overlay = document.getElementById('drop-overlay');
const form = document.getElementById('upload-form');

fileInput.addEventListener('change', function () {
    if (this.files.length) {
        fileNameDiv.textContent = this.files[0].name;
        convertBtn.disabled = false;
    }
});

dropZone.addEventListener('click', function(e) {
    if (e.target !== document.querySelector('button[onclick]')) {
        fileInput.click();
    }
});

document.body.addEventListener('dragover', function(e) {
    e.preventDefault();
    overlay.style.display = 'flex';
});
document.body.addEventListener('dragleave', function(e) {
    if (!e.relatedTarget) overlay.style.display = 'none';
});
document.body.addEventListener('drop', function(e) {
    e.preventDefault();
    overlay.style.display = 'none';
    const files = e.dataTransfer.files;
    if (files.length && files[0].type === 'application/pdf') {
        const dt = new DataTransfer();
        dt.items.add(files[0]);
        fileInput.files = dt.files;
        fileNameDiv.textContent = files[0].name;
        convertBtn.disabled = false;
    }
});

form.addEventListener('submit', function() {
    convertBtn.disabled = true;
    convertBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Converting...';
});

// Bootstrap tooltips
document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => new bootstrap.Tooltip(el));
</script>
</body>
</html>
