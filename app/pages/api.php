<?php
/** 内部 API：主题、仪表盘排序、AI 对话 */
$uid = (int)Auth::id();
$action = (string)input('action');

$raw = file_get_contents('php://input');
$body = [];
if ($raw !== '' && str_contains((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $body = $decoded;
    }
}

$token = $body['_csrf'] ?? ($_POST['_csrf'] ?? '');
if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
    json_out(['ok' => false, 'error' => '会话已过期，请刷新页面。'], 419);
}

switch ($action) {
    case 'theme':
        $theme = ($body['theme'] ?? input('theme')) === 'dark' ? 'dark' : 'light';
        set_setting('theme', $theme);
        json_out(['ok' => true, 'theme' => $theme]);

    case 'dashboard_order':
        $order = $body['order'] ?? [];
        if (!is_array($order)) {
            json_out(['ok' => false, 'error' => '参数错误'], 400);
        }
        $defaults = dashboard_cards_default();
        $saved = setting_json('dashboard_cards', []);
        $savedMap = [];
        foreach ($saved as $s) {
            if (isset($s['key'])) {
                $savedMap[$s['key']] = $s;
            }
        }
        $layout = [];
        foreach ($order as $key) {
            if (!is_string($key) || !isset($defaults[$key])) {
                continue;
            }
            $prev = $savedMap[$key] ?? [];
            $layout[] = [
                'key' => $key,
                'show' => isset($prev['show']) ? (bool)$prev['show'] : true,
                'width' => in_array((int)($prev['width'] ?? 0), [3, 4, 5, 6, 7, 8, 12], true) ? (int)$prev['width'] : $defaults[$key]['width'],
            ];
        }
        foreach ($defaults as $key => $d) {
            $found = false;
            foreach ($layout as $item) {
                if ($item['key'] === $key) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $prev = $savedMap[$key] ?? [];
                $layout[] = [
                    'key' => $key,
                    'show' => isset($prev['show']) ? (bool)$prev['show'] : true,
                    'width' => in_array((int)($prev['width'] ?? 0), [3, 4, 5, 6, 7, 8, 12], true) ? (int)$prev['width'] : $d['width'],
                ];
            }
        }
        set_setting('dashboard_cards', $layout);
        json_out(['ok' => true]);

    case 'dashboard_config':
        $cards = $body['cards'] ?? [];
        if (!is_array($cards)) {
            json_out(['ok' => false, 'error' => '参数错误'], 400);
        }
        $defaults = dashboard_cards_default();
        $layout = [];
        foreach ($cards as $item) {
            $key = $item['key'] ?? '';
            if (!is_string($key) || !isset($defaults[$key])) {
                continue;
            }
            $width = (int)($item['width'] ?? 0);
            $layout[] = [
                'key' => $key,
                'show' => !empty($item['show']),
                'width' => in_array($width, [3, 4, 5, 6, 7, 8, 12], true) ? $width : $defaults[$key]['width'],
            ];
        }
        foreach ($defaults as $key => $d) {
            $found = false;
            foreach ($layout as $item) {
                if ($item['key'] === $key) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $layout[] = ['key' => $key, 'show' => true, 'width' => $d['width']];
            }
        }
        set_setting('dashboard_cards', $layout);
        json_out(['ok' => true]);

    case 'ai':
        if (!Auth::can('ai.use')) {
            json_out(['ok' => false, 'error' => '当前账号没有使用 AI 的权限。'], 403);
        }
        $message = trim((string)($body['message'] ?? ''));
        if ($message === '') {
            json_out(['ok' => false, 'error' => '请输入内容'], 400);
        }
        if (mb_strlen($message) > 2000) {
            json_out(['ok' => false, 'error' => '消息太长了，请分几次提问。'], 400);
        }
        if (!Ai::configured($uid)) {
            json_out(['ok' => false, 'error' => '还没有配置 DeepSeek API Key，请到「设置 → AI 助手」填写并保存。'], 400);
        }
        try {
            $res = Ai::chat($uid, $message);
            json_out(['ok' => true, 'reply' => $res['reply'], 'reload' => $res['changed']]);
        } catch (Throwable $ex) {
            json_out(['ok' => false, 'error' => $ex->getMessage()]);
        }

    case 'mark_read':
        q('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [now(), $uid]);
        json_out(['ok' => true]);

    default:
        json_out(['ok' => false, 'error' => '未知操作'], 404);
}
