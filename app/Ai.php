<?php
declare(strict_types=1);

/**
 * DeepSeek 对话封装（支持 function calling）
 */
class Ai
{
    public static function apiKey(int $userId): string
    {
        return trim((string)setting('deepseek_api_key', '', $userId));
    }

    public static function configured(int $userId): bool
    {
        return self::apiKey($userId) !== '';
    }

    public static function model(int $userId): string
    {
        $m = trim((string)setting('deepseek_model', 'deepseek-chat', $userId));
        return $m !== '' ? $m : 'deepseek-chat';
    }

    public static function baseUrl(int $userId): string
    {
        $b = trim((string)setting('deepseek_base', 'https://api.deepseek.com', $userId));
        return rtrim($b !== '' ? $b : 'https://api.deepseek.com', '/');
    }

    /** 组装系统提示词（注入当前账务上下文，减少无谓的工具调用） */
    public static function systemPrompt(int $userId): string
    {
        $me = Auth::user();
        $name = $me['display_name'] ?: $me['username'];
        $monthStart = date('Y-m-01 00:00:00');
        $monthEnd = date('Y-m-t 23:59:59');
        $totals = period_totals($userId, $monthStart, $monthEnd);
        $accounts = account_balances($userId);
        $assets = 0.0;
        $accLines = [];
        foreach ($accounts as $a) {
            $assets += (float)$a['balance'];
            $accLines[] = $a['name'] . '：' . money($a['balance']);
        }
        $plan = budget_progress($userId, (int)date('Y'));
        $debts = debt_summary($userId);
        $topCats = array_slice(category_breakdown($userId, 'expense', $monthStart, $monthEnd), 0, 3);
        $topText = [];
        foreach ($topCats as $c) {
            $topText[] = $c['name'] . ' ' . money($c['total']);
        }
        $persona = trim((string)setting('ai_persona', '', $userId));

        $ctx = "当前账本：" . ledger_name() . "\n当前用户：{$name}\n今天：" . date('Y-m-d') . "（" . date('Y') . "年" . date('n') . "月）\n"
            . "账户余额：" . ($accLines ? implode('；', $accLines) : '暂无账户') . "；总资产 " . money($assets) . "\n"
            . "本月（" . date('Y-m') . "）：收入 " . money($totals['income']) . "，支出 " . money($totals['expense']) . "，结余 " . money($totals['net']) . "\n"
            . "本月支出前三：" . ($topText ? implode('、', $topText) : '暂无') . "\n"
            . "本年度计划：收入计划 " . money($plan['plan_income']) . "（已完成 " . $plan['income_percent'] . "%），支出计划 " . money($plan['plan_expense']) . "（已用 " . $plan['expense_percent'] . "%）\n"
            . "待收 " . money($debts['receivable']) . "，待支 " . money($debts['payable']) . "，待处理 " . count($debts['items']) . " 条";

        return "你是「枕梦记账」内置的财务助手，帮用户看懂账本、快速记账。\n"
            . "规则：\n"
            . "1. 只基于工具返回的真实数据回答，绝不编造金额、分类或账户。\n"
            . "2. 回答简洁直接，金额统一保留两位小数并带 ¥；多项对比时用 Markdown 表格。\n"
            . "3. 用户要记账时，先确认金额、账户、分类；信息不足就用一句话追问，不要擅自猜测大额支出。\n"
            . "4. 记账、导出等写操作执行后用一句话说明结果；涉及删除或修改历史记录时，提示用户到「流水」页面操作。\n"
            . "5. 用户问建议时结合账本数据给出可执行的一两条建议，不说教。\n"
            . ($persona !== '' ? "6. 语气要求：" . $persona . "\n" : '')
            . "\n【账本上下文】\n" . $ctx;
    }

    /** 发送对话请求，返回助手文本 */
    public static function chat(int $userId, string $message): array
    {
        $key = self::apiKey($userId);
        if ($key === '') {
            throw new RuntimeException('还没有配置 DeepSeek API Key，请到「设置 → AI 助手」填写。');
        }

        $history = all('SELECT role, content FROM ai_messages WHERE user_id = ? ORDER BY id DESC LIMIT 12', [$userId]);
        $history = array_reverse($history);

        $messages = [['role' => 'system', 'content' => self::systemPrompt($userId)]];
        foreach ($history as $h) {
            if ($h['content'] !== null && $h['content'] !== '') {
                $messages[] = ['role' => $h['role'], 'content' => $h['content']];
            }
        }
        $messages[] = ['role' => 'user', 'content' => $message];

        q('INSERT INTO ai_messages (user_id, role, content, created_at) VALUES (?,?,?,?)',
            [$userId, 'user', $message, now()]);

        $tools = AiTools::definitions();
        $changed = false;
        $reply = '';

        for ($round = 0; $round < 5; $round++) {
            $payload = [
                'model' => self::model($userId),
                'messages' => $messages,
                'temperature' => 0.3,
                'stream' => false,
            ];
            if ($tools) {
                $payload['tools'] = $tools;
                $payload['tool_choice'] = 'auto';
            }

            $resp = self::request($userId, $payload);
            $choice = $resp['choices'][0]['message'] ?? null;
            if (!$choice) {
                throw new RuntimeException('AI 返回内容为空');
            }

            $toolCalls = $choice['tool_calls'] ?? [];
            if (!$toolCalls) {
                $reply = (string)($choice['content'] ?? '');
                break;
            }

            $assistantMsg = [
                'role' => 'assistant',
                'content' => $choice['content'] ?? null,
                'tool_calls' => $toolCalls,
            ];
            $messages[] = $assistantMsg;

            foreach ($toolCalls as $call) {
                $fn = $call['function']['name'] ?? '';
                $args = json_decode((string)($call['function']['arguments'] ?? '{}'), true);
                if (!is_array($args)) {
                    $args = [];
                }
                try {
                    $result = AiTools::execute($fn, $args, $userId);
                    if (!empty($result['_changed'])) {
                        $changed = true;
                        unset($result['_changed']);
                    }
                } catch (Throwable $ex) {
                    $result = ['error' => $ex->getMessage()];
                }
                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $call['id'] ?? '',
                    'content' => json_encode($result, JSON_UNESCAPED_UNICODE),
                ];
            }

            if ($round === 4) {
                $reply = '这次要查的内容比较多，先把已知结果整理给你：' . "\n" . self::summarize($messages);
            }
        }

        if ($reply === '') {
            $reply = '我没能完成这次请求，可以换个说法再试一次。';
        }

        q('INSERT INTO ai_messages (user_id, role, content, created_at) VALUES (?,?,?,?)',
            [$userId, 'assistant', $reply, now()]);

        return ['reply' => $reply, 'changed' => $changed];
    }

    private static function summarize(array $messages): string
    {
        $out = [];
        foreach (array_reverse($messages) as $m) {
            if (($m['role'] ?? '') === 'tool') {
                $out[] = mb_substr((string)$m['content'], 0, 400);
                if (count($out) >= 2) {
                    break;
                }
            }
        }
        return implode("\n", array_reverse($out));
    }

    /** cURL 调用 */
    private static function request(int $userId, array $payload): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('服务器未启用 PHP cURL 扩展，无法调用 DeepSeek。');
        }
        $url = self::baseUrl($userId) . '/chat/completions';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . self::apiKey($userId),
            ],
            CURLOPT_TIMEOUT => 90,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('连接 DeepSeek 失败：' . $err);
        }
        $data = json_decode((string)$raw, true);
        if (!is_array($data)) {
            throw new RuntimeException('DeepSeek 返回格式异常');
        }
        if ($code >= 400) {
            $msg = $data['error']['message'] ?? ('HTTP ' . $code);
            throw new RuntimeException('DeepSeek 接口报错：' . $msg);
        }
        return $data;
    }

    /** 测试连接 */
    public static function test(int $userId): array
    {
        $resp = self::request($userId, [
            'model' => self::model($userId),
            'messages' => [['role' => 'user', 'content' => '回复「ok」两个字']],
            'max_tokens' => 8,
            'temperature' => 0,
        ]);
        $text = (string)($resp['choices'][0]['message']['content'] ?? '');
        return ['ok' => true, 'reply' => $text];
    }
}
