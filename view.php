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

$content = file_get_contents($htmlFile);

// Extract only the inner body content for the Copy HTML feature
preg_match('/<body[^>]*>(.*?)<\/body>/si', $content, $bodyMatch);
$innerBody = trim($bodyMatch[1] ?? $content);

// Strip all HTML tags for the raw text payload
$rawText = strip_tags($innerBody);
// Collapse excess whitespace/blank lines
$rawText = preg_replace('/\n{3,}/', "\n\n", $rawText);
$rawText = trim($rawText);

// Escape both payloads for embedding in hidden textareas
$copyPayload    = htmlspecialchars($innerBody, ENT_QUOTES, 'UTF-8');
$copyRawPayload = htmlspecialchars($rawText,   ENT_QUOTES, 'UTF-8');

$banner = '<div style="background:#003087;color:#fff;padding:10px 16px;font-family:sans-serif;font-size:14px;position:sticky;top:0;z-index:999;">
  <strong>CCSD PDF to HTML Converter</strong> &mdash; Preview: ' . htmlspecialchars($row['original_filename']) . '
  &nbsp;&nbsp;
  <a href="download.php?id=' . $id . '" style="color:#ffd700;">Download HTML</a>
  &nbsp;|&nbsp;
  <button onclick="copySource(this,\'copy-source\')" style="background:none;border:1px solid #ffd700;color:#ffd700;padding:2px 10px;border-radius:4px;cursor:pointer;font-size:14px;">Copy HTML</button>
  &nbsp;|&nbsp;
  <button onclick="copySource(this,\'copy-raw\')" style="background:none;border:1px solid #ffd700;color:#ffd700;padding:2px 10px;border-radius:4px;cursor:pointer;font-size:14px;">Copy Raw Code</button>
  &nbsp;|&nbsp;
  <a href="index.php" style="color:#ffd700;">Back</a>
</div>
<textarea id="copy-source" style="display:none;">' . $copyPayload . '</textarea>
<textarea id="copy-raw" style="display:none;">' . $copyRawPayload . '</textarea>
<script>
function copySource(btn, sourceId) {
  var text = document.getElementById(sourceId).value;
  navigator.clipboard.writeText(text).then(function() {
    var orig = btn.textContent;
    btn.textContent = "Copied!";
    btn.style.borderColor = "#90ee90";
    btn.style.color = "#90ee90";
    setTimeout(function() {
      btn.textContent = orig;
      btn.style.borderColor = "#ffd700";
      btn.style.color = "#ffd700";
    }, 2000);
  });
}
</script>';

// Insert banner right after <body>
$content = preg_replace('/<body[^>]*>/i', '$0' . $banner, $content, 1);

echo $content;
