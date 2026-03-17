<?php
require_once 'config.php';
$userToken = getUserToken();

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: index.php'); exit; }

$db   = getDB();
$stmt = $db->prepare("SELECT * FROM conversions WHERE id = ? AND user_token = ?");
$stmt->execute([$id, $userToken]);
$row  = $stmt->fetch(PDO::FETCH_ASSOC);

if ($row) {
    $pdfFile = UPLOAD_DIR . $row['safe_filename'] . '.pdf';
    if (file_exists($pdfFile)) unlink($pdfFile);

    if ($row['output_html']) {
        $htmlFile = OUTPUT_DIR . $row['output_html'];
        if (file_exists($htmlFile)) unlink($htmlFile);
    }

    foreach (glob(IMAGES_DIR . $row['safe_filename'] . '_*') as $img) {
        unlink($img);
    }

    $stmt = $db->prepare("DELETE FROM conversions WHERE id = ? AND user_token = ?");
    $stmt->execute([$id, $userToken]);
}

header('Location: index.php');
exit;
