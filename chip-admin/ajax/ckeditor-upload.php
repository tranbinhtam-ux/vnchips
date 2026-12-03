<?php
/**
 * Image upload endpoint for the CKEditor instances in the admin.
 *
 * CKEditor 4 reaches an upload endpoint by two different routes and expects a
 * different answer from each, so both are served here:
 *
 *   1. The Image dialog's "Upload" tab (filebrowserImageUploadUrl). CKEditor adds
 *      &CKEditorFuncNum=N and expects a page that calls back into the opener.
 *   2. Drag & drop and paste (uploadUrl, the uploadimage plugin), which expects
 *      JSON: {uploaded: 1, fileName, url}.
 *
 * Without this endpoint the uploadimage plugin is loaded but has nowhere to post,
 * so the Upload tab never appears and dropping an image does nothing.
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/upload.php';

/** Where editor images live; kept apart from the CMS media library */
const CKEDITOR_UPLOAD_SUBDIR = 'editor';

/** Largest file accepted, in bytes (also bounded by PHP's upload_max_filesize) */
const CKEDITOR_MAX_BYTES = 5 * 1024 * 1024;

$funcNum = isset($_GET['CKEditorFuncNum']) ? (int)$_GET['CKEditorFuncNum'] : null;

/**
 * Answer in whichever shape the caller expects, then stop.
 * $url empty means failure and $message explains why.
 */
function ckeditorRespond($funcNum, $url, $fileName, $message) {
    if ($funcNum !== null) {
        // Classic file-browser callback: a tiny page that talks to the opener
        header('Content-Type: text/html; charset=utf-8');
        printf(
            '<script type="text/javascript">window.parent.CKEDITOR.tools.callFunction(%d, %s, %s);</script>',
            $funcNum,
            json_encode((string)$url, JSON_UNESCAPED_SLASHES),
            json_encode((string)$message)
        );
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');
    if ($url === '') {
        echo json_encode(['uploaded' => 0, 'error' => ['message' => $message]]);
    } else {
        echo json_encode([
            'uploaded' => 1,
            'fileName' => $fileName,
            'url' => $url,
        ], JSON_UNESCAPED_SLASHES);
    }
    exit;
}

// Uploading into an article, a case study or a service block is covered by the
// permission for that module; an account with none of them has no editor to use.
$mayUpload = Admin::can('articles.manage')
    || Admin::can('partners.manage')
    || Admin::can('services.manage')
    || Admin::can('media.manage')
    || Admin::can('live_edit.use');

if (!$mayUpload) {
    ckeditorRespond($funcNum, '', '', 'Tài khoản của bạn không có quyền tải ảnh lên.');
}

// CKEditor posts the file as "upload" on both routes
$file = $_FILES['upload'] ?? null;

if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
    ckeditorRespond($funcNum, '', '', 'Không nhận được tệp nào. Vui lòng chọn ảnh rồi thử lại.');
}

if (($file['error'] ?? 0) === UPLOAD_ERR_INI_SIZE || ($file['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE) {
    ckeditorRespond($funcNum, '', '', 'Ảnh vượt quá dung lượng tối đa máy chủ cho phép.');
}

if ((int)($file['size'] ?? 0) > CKEDITOR_MAX_BYTES) {
    ckeditorRespond($funcNum, '', '', 'Ảnh quá lớn (tối đa ' . (CKEDITOR_MAX_BYTES / 1048576) . 'MB). Hãy nén bớt rồi tải lại.');
}

// Trust the bytes, not the file name: an extension says nothing about content
$info = @getimagesize($file['tmp_name']);
if ($info === false) {
    ckeditorRespond($funcNum, '', '', 'Tệp này không phải là ảnh hợp lệ.');
}

$result = adminStoreUpload($file, CKEDITOR_UPLOAD_SUBDIR, 'img');
if (isset($result['error'])) {
    ckeditorRespond($funcNum, '', '', $result['error']);
}

// A root-relative URL, so the same content renders on every domain this site is
// served from (vnchips.trantam.net and vnchip-inc.com both point at this code).
ckeditorRespond($funcNum, asset($result['path']), $result['name'], '');
