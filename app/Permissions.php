<?php
declare(strict_types=1);

/**
 * 权限清单：所有可分配的能力都在这里定义。
 */
class Permissions
{
    public const ALL = [
        'tx.view'          => '查看流水与账户余额',
        'tx.edit'          => '新增 / 修改 / 删除流水',
        'account.manage'   => '账户管理',
        'category.manage'  => '分类管理',
        'budget.manage'    => '年度计划管理',
        'debt.manage'      => '待收待支管理',
        'recurring.manage' => '定时记账',
        'report.view'      => '查看报表',
        'report.export'    => '导出 Excel',
        'ai.use'           => '使用 AI 财务助手',
        'message.send'     => '向成员发送站内 / 邮件消息',
        'settings.manage'  => '系统设置、备份、邮件',
        'user.manage'      => '用户与权限管理',
    ];

    public static function all(): array
    {
        return self::ALL;
    }

    public static function label(string $key): string
    {
        return self::ALL[$key] ?? $key;
    }
}
