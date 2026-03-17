<?php
require_once 'config.php';
$userToken = getUserToken();

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: index.php'); exit; }

$db   = getDB();
$stmt = $db->prepare("SELECT * FROM conversions WHERE id = ? AND user_token = ? AND status = 'complete'");
$stmt->execute([$id, $userToken]);
$row  = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row || !$row['output_html']) {
    header('Location: index.php?error=' . urlencode('File not found.'));
    exit;
}

$htmlFile = OUTPUT_DIR . $row['output_html'];
if (!file_exists($htmlFile)) {
    header('Location: index.php?error=' . urlencode('HTML file missing on disk.'));
    exit;
}

// Offer the file as a download using the original PDF name (with .html extension)
$downloadName = pathinfo($row['original_filename'], PATHINFO_FILENAME) . '.html';

header('Content-Type: text/html; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . addslashes($downloadName) . '"');
header('Content-Length: ' . filesize($htmlFile));
header('Cache-Control: no-store, no-cache, must-revalidate');
readfile($htmlFile);
exit;
