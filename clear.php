<?php
require_once 'config.php';
$userToken = getUserToken();

$db = getDB();

// Fetch only this user's records so we can delete their files
$stmt = $db->prepare("SELECT safe_filename, output_html FROM conversions WHERE user_token = ?");
$stmt->execute([$userToken]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($rows as $row) {
    $pdfFile = UPLOAD_DIR . $row['safe_filename'] . '.pdf';
    if (file_exists($pdfFile)) unlink($pdfFile);

    if ($row['output_html']) {
        $htmlFile = OUTPUT_DIR . $row['output_html'];
        if (file_exists($htmlFile)) unlink($htmlFile);
    }

    foreach (glob(IMAGES_DIR . $row['safe_filename'] . '_*') as $img) {
        unlink($img);
    }
}

$stmt = $db->prepare("DELETE FROM conversions WHERE user_token = ?");
$stmt->execute([$userToken]);

header('Location: index.php');
exit;
