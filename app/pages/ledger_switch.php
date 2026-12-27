<?php
/** 账本快速切换 */
$uid = (int)Auth::id();
if (!is_post()) {
    redirect(url('dashboard'));
}
verify_csrf();
$id = (int)input('ledger_id');
$return = (string)input('_return', url('dashboard'));
if (strpos($return, 'index.php') === false || strpos($return, ':') !== false || strpos($return, '//') !== false) {
    $return = url('dashboard');
}
if ($id > 0 && Ledger::switchTo($id, $uid)) {
    flash('已切换到「' . ledger_name($id) . '」');
} else {
    flash('无法访问该账本', 'err');
}
redirect($return);
