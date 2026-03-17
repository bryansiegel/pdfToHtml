# CCSD PDF to HTML Converter

A PHP web application that converts PDF files to clean, vanilla HTML with images extracted and stored in a dedicated folder. Built with Bootstrap 5 and backed by MySQL. Designed to support large organizations — each user's conversion history is private and isolated via a browser cookie.

---

## Requirements

| Requirement | Version |
|---|---|
| PHP | 8.0 or higher |
| MySQL | 5.7 or higher |
| poppler-utils | Any recent version |
| Web Server | Apache / Nginx |

### PHP Extensions Required
- `pdo` and `pdo_mysql`
- `gd`

---

## Installation

### 1. Install poppler-utils

`pdftohtml` and `pdfinfo` are part of the `poppler-utils` package and must be installed on the server.

**Ubuntu / Debian:**
```bash
sudo apt-get update
sudo apt-get install -y poppler-utils
```

**CentOS / RHEL:**
```bash
sudo yum install -y poppler-utils
```

**Verify the install:**
```bash
which pdftohtml
pdftohtml -v
```

---

### 2. Upload the Application

Upload all application files to your web root (or a subdirectory). The folder structure must be preserved:

```
pdfToHtml/
├── config.php
├── index.php
├── convert.php
├── view.php
├── download.php
├── delete.php
├── clear.php
├── README.md
├── uploads/
├── output/
└── images/
```

---

### 3. Set Directory Permissions

The following directories must be writable by the web server:

```bash
chmod 777 uploads/ output/ images/
```

Or, if you prefer tighter permissions using your web server's user (e.g. `www-data` on Ubuntu):

```bash
chown www-data:www-data uploads/ output/ images/
chmod 755 uploads/ output/ images/
```

---

### 4. Create the MySQL Database

Log in to MySQL and run the following:

```sql
CREATE DATABASE IF NOT EXISTS ccsd_pdf_converter;

USE ccsd_pdf_converter;

CREATE TABLE IF NOT EXISTS conversions (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  user_token        VARCHAR(64) NOT NULL DEFAULT '',
  original_filename VARCHAR(255) NOT NULL,
  safe_filename     VARCHAR(255) NOT NULL,
  output_html       VARCHAR(255),
  upload_date       DATETIME DEFAULT CURRENT_TIMESTAMP,
  status            ENUM('pending','processing','complete','error') DEFAULT 'pending',
  file_size         INT,
  page_count        INT,
  error_message     TEXT,
  INDEX idx_user_token (user_token)
);
```

---

### 5. Configure the Application

Copy the example environment file and fill in your values:

```bash
cp .env.example .env
```

Edit `.env`:

```env
DB_HOST=localhost
DB_USER=your_db_user
DB_PASS=your_db_password
DB_NAME=ccsd_pdf_converter
```

`config.php` reads from `.env` automatically on every request. The `.env` file is excluded from version control — never commit it.

If you need to adjust the upload size limit or the path to `pdftohtml`, edit these constants directly in `config.php`:

```php
define('MAX_FILE_SIZE', 50 * 1024 * 1024); // Max upload size (default: 50 MB)
define('PDFTOHTML_BIN', '/usr/bin/pdftohtml'); // Path to pdftohtml binary
```

To find the correct path to `pdftohtml` on your server:
```bash
which pdftohtml
```

---

### 6. Configure PHP Upload Limits (if needed)

If you plan to upload large PDFs, make sure your `php.ini` settings allow it:

```ini
upload_max_filesize = 50M
post_max_size       = 55M
max_execution_time  = 120
```

These can be set in `php.ini`, `.htaccess`, or a `php.ini` file in the app root.

**Example `.htaccess` override:**
```apacheconf
php_value upload_max_filesize 50M
php_value post_max_size 55M
php_value max_execution_time 120
```

---

## How It Works

### User Identification (Cookie-Based)

On first visit, the application generates a cryptographically random 64-character token and stores it in a browser cookie named `ccsd_user_token` with a 1-year expiry. This token identifies the user across sessions without requiring a login.

- Every conversion record is saved with the user's token.
- Each user can only see, view, download, and delete their own conversions.
- No employee can access another employee's history — even by guessing a record ID.
- The cookie is set with `HttpOnly` and `SameSite=Lax` flags for security.
- No personal data is collected. The token is anonymous and random.

This design scales to any number of users without any account management overhead.

---

### Upload & Validation

1. The user selects a PDF via the upload form on `index.php` (drag & drop is also supported).
2. The file is validated:
   - Must have a `.pdf` extension
   - Must not exceed the configured size limit (default 50 MB)
   - Magic bytes are checked to confirm it is a real PDF (`%PDF-`)
3. The file is saved to the `uploads/` directory with a unique ID prefix to prevent filename collisions.

### Conversion

4. A record is inserted into the `conversions` table (tied to the user's token) with a status of `pending`, then updated to `processing`.
5. `pdftohtml` is run in XML mode via PHP's `exec()`:
   ```
   pdftohtml -xml -nodrm input.pdf outputbase
   ```
   - `-xml` — outputs a structured XML file with exact position coordinates for every text element and image on every page
   - `-nodrm` — ignores DRM restrictions
6. Page count is retrieved using `pdfinfo` (also part of poppler-utils).

### Paragraph Detection

7. The XML output is parsed by `buildHtmlFromXml()`. Each text element includes `top` (y-position) and `height` (line height) attributes. The function:
   - Sorts all text and image elements by vertical position (then horizontal).
   - Groups consecutive text lines into a paragraph as long as the gap between them is ≤ 40% of the line height — which is consistent with normal line spacing.
   - When the gap exceeds 40% of the line height, a new `<p>` tag is started — this matches how paragraph spacing works in typical PDFs.
   - Detects headings by comparing font size to the dominant body font size. Text that is 4+ px larger becomes `<h3>`, 6+ px becomes `<h2>`, 10+ px becomes `<h1>`.
   - Preserves inline `<b>` and `<i>` markup found within text nodes.

### Image Handling

8. Images referenced in the XML are moved from the `output/` directory to the `images/` folder and their `src` paths are updated accordingly.
9. Images are placed inline in the HTML at their natural position in the document flow.

### Output

10. The reconstructed HTML is a clean, standalone file with:
    - No `<style>` blocks
    - No inline `style=""` or `class=""` attributes
    - No `&#160;` / `&nbsp;` artifacts
    - No `<hr>` tags or page anchor tags
    - Proper `<p>` paragraph structure matching the PDF layout
    - A UTF-8 `<meta charset>` tag

### View & Download

- **View** — Opens the converted HTML in the browser with a sticky navigation banner offering:
  - **Download HTML** — downloads the full HTML file named after the original PDF
  - **Copy HTML** — copies the inner body HTML (no `<html>`/`<head>`/`<body>` wrapper) to the clipboard
  - **Copy Raw Code** — copies plain text only (all HTML tags stripped) to the clipboard
- **Download** — Serves the HTML file directly as a download.

---

## File Reference

| File | Description |
|---|---|
| `config.php` | DB credentials, directory paths, constants, and `getUserToken()` |
| `index.php` | Main page: upload form and the current user's conversion history |
| `convert.php` | Handles upload, runs `pdftohtml -xml`, parses layout, builds HTML |
| `view.php` | Renders converted HTML in the browser with copy/download controls |
| `download.php` | Serves the HTML file as a download |
| `delete.php` | Deletes a single conversion record and its files (current user only) |
| `clear.php` | Deletes all of the current user's records and files |
| `uploads/` | Stores original uploaded PDF files |
| `output/` | Stores converted HTML files |
| `images/` | Stores all images extracted from converted PDFs |

---

## FTP Deployment Checklist

- [ ] `poppler-utils` installed on the production server (`pdftohtml` and `pdfinfo` both available)
- [ ] `.env` created from `.env.example` with production DB credentials
- [ ] `config.php` `PDFTOHTML_BIN` path verified for the production server
- [ ] `uploads/`, `output/`, and `images/` directories are writable by the web server
- [ ] PHP `upload_max_filesize` and `post_max_size` configured appropriately
- [ ] MySQL database and `conversions` table created with `user_token` column (see Step 4)
- [ ] HTTPS enabled on the server (recommended — ensures cookies are transmitted securely)
- [ ] `.env` is **not** publicly accessible (confirm your web server blocks dotfiles, or add to `.htaccess`)
