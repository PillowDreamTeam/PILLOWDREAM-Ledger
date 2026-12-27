<?php
/** AJAX：先上传凭据，再提交记账 */
$uid = (int)Auth::id();
$token = $_POST['_csrf'] ?? '';
if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
    json_out(['ok' => false, 'error' => '会话已过期，请刷新页面后重试。'], 419);
}
if (!Auth::can('tx.edit')) {
    json_out(['ok' => false, 'error' => '当前账号没有记账权限。'], 403);
}
if (!Ledger::canActive($uid, Ledger::ROLE_EDIT)) {
    json_out(['ok' => false, 'error' => '当前账本没有记账权限。'], 403);
}
try {
    $files = Attachments::fromRequest();
    $res = Attachments::stage($uid, $files, (int)input('transaction_id', 0));
    json_out(['ok' => true, 'token' => $res['token'], 'count' => $res['count'], 'files' => $res['files']]);
} catch (InvalidArgumentException $ex) {
    json_out(['ok' => false, 'error' => $ex->getMessage()], 400);
} catch (Throwable $ex) {
    json_out(['ok' => false, 'error' => '上传失败：' . $ex->getMessage()], 500);
}
