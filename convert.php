<?php
require_once 'config.php';
$userToken = getUserToken();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

if (!isset($_FILES['pdf_file']) || $_FILES['pdf_file']['error'] !== UPLOAD_ERR_OK) {
    $errCodes = [
        UPLOAD_ERR_INI_SIZE   => 'File exceeds server upload limit.',
        UPLOAD_ERR_FORM_SIZE  => 'File exceeds form size limit.',
        UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded.',
        UPLOAD_ERR_NO_FILE    => 'No file was uploaded.',
        UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder.',
        UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
    ];
    $code = $_FILES['pdf_file']['error'] ?? UPLOAD_ERR_NO_FILE;
    redirect('index.php', false, $errCodes[$code] ?? 'Upload failed.');
}

$file     = $_FILES['pdf_file'];
$origName = basename($file['name']);
$ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

if ($ext !== 'pdf') {
    redirect('index.php', false, 'Only PDF files are allowed.');
}

if ($file['size'] > MAX_FILE_SIZE) {
    redirect('index.php', false, 'File exceeds the 50 MB limit.');
}

// Verify it's actually a PDF (magic bytes)
$fh = fopen($file['tmp_name'], 'rb');
$magic = fread($fh, 5);
fclose($fh);
if ($magic !== '%PDF-') {
    redirect('index.php', false, 'Uploaded file does not appear to be a valid PDF.');
}

$db = getDB();

// Insert pending record
$stmt = $db->prepare("INSERT INTO conversions (user_token, original_filename, safe_filename, file_size, status) VALUES (?, ?, ?, ?, 'pending')");
$safeBase = preg_replace('/[^a-zA-Z0-9_\-]/', '_', pathinfo($origName, PATHINFO_FILENAME));
$safeBase = substr($safeBase, 0, 80);
$uniqueId = uniqid($safeBase . '_', true);
$stmt->execute([$userToken, $origName, $uniqueId, $file['size']]);
$id = $db->lastInsertId();

// Save uploaded PDF
$pdfPath = UPLOAD_DIR . $uniqueId . '.pdf';
if (!move_uploaded_file($file['tmp_name'], $pdfPath)) {
    updateStatus($db, $id, 'error', 'Failed to save uploaded file.');
    redirect('index.php', false, 'Failed to save uploaded file.');
}

updateStatus($db, $id, 'processing');

$outputBase  = OUTPUT_DIR . $uniqueId;
$outputHtml  = $outputBase . '.html';
$outputXml   = $outputBase . '.xml';

// Run pdftohtml in XML mode — gives us exact position data for every text element and image
$cmd = sprintf(
    '%s -xml -nodrm %s %s 2>&1',
    escapeshellarg(PDFTOHTML_BIN),
    escapeshellarg($pdfPath),
    escapeshellarg($outputBase)
);
exec($cmd, $cmdOutput, $returnCode);

if ($returnCode !== 0 || !file_exists($outputXml)) {
    $errMsg = implode("\n", $cmdOutput);
    updateStatus($db, $id, 'error', 'Conversion failed: ' . $errMsg);
    redirect('index.php', false, 'Conversion failed. Check the server log.');
}

// Get page count via pdfinfo
$pageCount = null;
$infoCmd   = sprintf('/usr/bin/pdfinfo %s 2>/dev/null', escapeshellarg($pdfPath));
exec($infoCmd, $infoOut);
foreach ($infoOut as $line) {
    if (preg_match('/^Pages:\s+(\d+)/i', $line, $m)) {
        $pageCount = (int)$m[1];
        break;
    }
}

// Build clean HTML from the XML layout data, detecting real paragraphs by position
$html = buildHtmlFromXml($outputXml, $uniqueId);
if (!$html) {
    updateStatus($db, $id, 'error', 'Failed to parse PDF layout XML.');
    redirect('index.php', false, 'Failed to parse PDF layout.');
}

file_put_contents($outputHtml, $html);

// Clean up the XML file — we don't need it anymore
if (file_exists($outputXml)) unlink($outputXml);

$stmt = $db->prepare("UPDATE conversions SET status='complete', output_html=?, page_count=? WHERE id=?");
$stmt->execute([$uniqueId . '.html', $pageCount, $id]);

redirect('index.php', true);

// ── Helpers ──────────────────────────────────────────────────────────────────

/**
 * Parse the pdftohtml XML output and reconstruct HTML with real paragraph detection.
 *
 * Strategy:
 *  - Collect all text and image elements with their y-positions.
 *  - Sort by top (y) then left (x).
 *  - Group text lines into paragraphs: if the gap between the bottom of the
 *    previous line and the top of the next line exceeds 40% of the line height,
 *    treat it as a paragraph break. Larger gaps (e.g. half a page) are paragraph
 *    breaks too — typical paragraph spacing is 1.2–1.5× line height, so a 40%
 *    threshold reliably separates normal line-wrapping from paragraph boundaries.
 *  - Images are flushed as <img> tags at their natural position in the flow.
 *  - Bold/italic markup inside text nodes is preserved.
 */
function buildHtmlFromXml(string $xmlFile, string $uniqueId): string
{
    libxml_use_internal_errors(true);
    $xml = simplexml_load_file($xmlFile);
    if (!$xml) return '';

    // Collect font metadata keyed by id
    $fonts = [];
    foreach ($xml->page as $page) {
        foreach ($page->fontspec as $fs) {
            $fonts[(string)$fs['id']] = (int)$fs['size'];
        }
    }

    // Determine the dominant (body) font size so we can tag headings
    $fontSizeCounts = array_fill_keys(array_values($fonts), 0);
    foreach ($xml->page as $page) {
        foreach ($page->text as $t) {
            $fid = (string)$t['font'];
            $sz  = $fonts[$fid] ?? 12;
            $fontSizeCounts[$sz] = ($fontSizeCounts[$sz] ?? 0) + 1;
        }
    }
    arsort($fontSizeCounts);
    $bodyFontSize = (int)array_key_first($fontSizeCounts) ?: 12;

    $body = '';

    foreach ($xml->page as $page) {
        // Build a flat list of items (text + image) with position info
        $items = [];

        foreach ($page->text as $text) {
            $fid     = (string)$text['font'];
            $fontSize = $fonts[$fid] ?? $bodyFontSize;
            $top     = (int)$text['top'];
            $height  = (int)$text['height'] ?: $fontSize;

            // Extract inner markup (preserves <b>, <i>, <a> child tags)
            $rawXml  = $text->asXML();
            preg_match('/<text[^>]*>(.*?)<\/text>/si', $rawXml, $m);
            $content = trim($m[1] ?? '');

            if ($content === '') continue;

            $items[] = [
                'type'      => 'text',
                'top'       => $top,
                'left'      => (int)$text['left'],
                'height'    => $height,
                'font_size' => $fontSize,
                'content'   => $content,
            ];
        }

        foreach ($page->image as $img) {
            $srcName  = (string)$img['src'];
            $srcPath  = OUTPUT_DIR . basename($srcName);
            $destName = $uniqueId . '_' . basename($srcName);
            $destPath = IMAGES_DIR . $destName;

            if (file_exists($srcPath)) {
                rename($srcPath, $destPath);
            }

            $items[] = [
                'type'   => 'image',
                'top'    => (int)$img['top'],
                'left'   => (int)$img['left'],
                'width'  => (int)$img['width'],
                'height' => (int)$img['height'],
                'src'    => IMAGES_WEB . $destName,
            ];
        }

        // Sort by vertical position, then horizontal
        usort($items, fn($a, $b) => $a['top'] <=> $b['top'] ?: $a['left'] <=> $b['left']);

        // Walk items, grouping text into paragraphs
        $paraLines  = [];
        $paraFontSz = $bodyFontSize;
        $prevItem   = null;

        $flush = function () use (&$paraLines, &$paraFontSz, &$body, $bodyFontSize) {
            if (empty($paraLines)) return;
            $text = trim(implode(' ', $paraLines));
            if ($text === '') { $paraLines = []; return; }

            // Use heading tags for text significantly larger than the body font
            if ($paraFontSz >= $bodyFontSize + 4) {
                $level = $paraFontSz >= $bodyFontSize + 10 ? 1
                       : ($paraFontSz >= $bodyFontSize + 6  ? 2 : 3);
                $body .= "<h{$level}>{$text}</h{$level}>\n";
            } else {
                $body .= "<p>{$text}</p>\n";
            }

            $paraLines  = [];
            $paraFontSz = $bodyFontSize;
        };

        foreach ($items as $item) {
            if ($item['type'] === 'image') {
                $flush();
                $body .= sprintf(
                    '<img src="%s" width="%d" height="%d" alt="">%s',
                    htmlspecialchars($item['src']),
                    $item['width'],
                    $item['height'],
                    "\n"
                );
                $prevItem = $item;
                continue;
            }

            // Determine if this line starts a new paragraph
            if ($prevItem !== null && $prevItem['type'] === 'text') {
                $prevBottom = $prevItem['top'] + $prevItem['height'];
                $gap        = $item['top'] - $prevBottom;
                $lineH      = max($prevItem['height'], $item['height'], 1);

                // Gap > 40% of line height = paragraph break
                if ($gap > $lineH * 0.4) {
                    $flush();
                }
            }

            $paraLines[]  = $item['content'];
            $paraFontSz   = max($paraFontSz, $item['font_size']);
            $prevItem     = $item;
        }

        $flush();
    }

    $title = pathinfo($uniqueId, PATHINFO_FILENAME);

    return <<<HTML
    <!DOCTYPE html>
    <html lang="en">
    <head>
    <meta charset="UTF-8">
    <title>{$title}</title>
    </head>
    <body>
    {$body}
    </body>
    </html>
    HTML;
}

function updateStatus(PDO $db, int $id, string $status, string $errMsg = ''): void
{
    $stmt = $db->prepare("UPDATE conversions SET status=?, error_message=? WHERE id=?");
    $stmt->execute([$status, $errMsg ?: null, $id]);
}

function redirect(string $url, bool $success = false, string $error = ''): void
{
    $qs = $success ? '?success=1' : '?error=' . urlencode($error);
    header('Location: ' . $url . $qs);
    exit;
}
