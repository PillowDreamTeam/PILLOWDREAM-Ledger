<?php
/** 凭据文件输出（仅本人可访问，文件不在 Web 根下直接暴露） */
$uid = (int)Auth::id();
$id = (int)input('id');
$row = Attachments::one($id, $uid);
if (!$row) {
    http_response_code(404);
    exit('凭据不存在');
}
$path = Attachments::path($row);
if (!$path) {
    http_response_code(404);
    exit('凭据文件已丢失');
}

$mime = (string)$row['mime'];
$allowed = ['application/pdf', 'image/png', 'image/jpeg'];
if (!in_array($mime, $allowed, true)) {
    $mime = 'application/octet-stream';
}
$inline = input('inline') === '1' && in_array($mime, $allowed, true);
$name = (string)$row['original_name'];
$ascii = preg_replace('/[^\x20-\x7E]/', '_', $name) ?: 'receipt';
$ascii = str_replace(['"', '\\'], '_', $ascii);

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($path));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
header('Cache-Control: private, max-age=600');
header('Content-Security-Policy: sandbox');
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
