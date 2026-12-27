<?php
/** 全局「记一笔」弹窗 */
$uid = (int)Auth::id();
$qaAccounts = account_balances($uid);
$qaCats = category_tree($uid);
$qaReturn = $_SERVER['REQUEST_URI'] ?? url('dashboard');
?>
<dialog class="sheet" id="quickAdd">
    <form method="post" action="<?= e(url('transactions', ['action' => 'create'])) ?>" class="sheet-form" enctype="multipart/form-data" data-quick-form data-tx-form>
        <?= csrf_field() ?>
        <input type="hidden" name="_return" value="<?= e($qaReturn) ?>">
        <div class="sheet-head">
            <div>
                <h3>记一笔</h3>
                <p class="muted">随手记下，账目自然清楚</p>
            </div>
            <button type="button" class="icon-btn" data-close-sheet aria-label="关闭"><?= icon('close', 20) ?></button>
        </div>

        <div class="segment" data-type-toggle>
            <label><input type="radio" name="type" value="expense" checked><span>支出</span></label>
            <label><input type="radio" name="type" value="income"><span>收入</span></label>
            <?php if (count($qaAccounts) >= 2): ?>
                <label><input type="radio" name="type" value="transfer"><span>转账</span></label>
            <?php endif; ?>
        </div>

        <label class="field field-amount">
            <span class="field-label">金额</span>
            <div class="amount-input">
                <em>¥</em>
                <input type="number" name="amount" step="0.01" min="0.01" inputmode="decimal" placeholder="0.00" required autocomplete="off">
            </div>
        </label>

        <div class="field-row">
            <label class="field">
                <span class="field-label">账户</span>
                <select name="account_id" required>
                    <?php foreach ($qaAccounts as $a): ?>
                        <option value="<?= (int)$a['id'] ?>" data-balance="<?= e(amount_input($a['balance'])) ?>">
                            <?= e($a['name']) ?>（<?= e(money($a['balance'])) ?>）
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field" data-to-account hidden>
                <span class="field-label">转入账户</span>
                <select name="to_account_id">
                    <?php foreach ($qaAccounts as $a): ?>
                        <option value="<?= (int)$a['id'] ?>"><?= e($a['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field" data-category-field>
                <span class="field-label">分类</span>
                <select name="category_id">
                    <?php foreach ($qaCats as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" data-type="<?= e($c['type']) ?>">
                            <?= e(($c['depth'] > 0 ? str_repeat('　', $c['depth']) . '└ ' : '') . $c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>

        <div class="field-row">
            <label class="field">
                <span class="field-label">时间</span>
                <input type="datetime-local" name="occurred_at" value="<?= e(date('Y-m-d\TH:i')) ?>" required>
            </label>
            <label class="field" data-fee-field hidden>
                <span class="field-label">手续费</span>
                <input type="number" name="fee" step="0.01" min="0" placeholder="0.00" inputmode="decimal">
            </label>
        </div>

        <label class="field">
            <span class="field-label">备注</span>
            <input type="text" name="note" maxlength="255" placeholder="例如：午饭、地铁、房租…" autocomplete="off">
        </label>

        <div class="field">
            <span class="field-label">凭据 <span class="muted" style="font-weight:400">可选 · PDF / PNG / JPG · 单张 ≤10MB</span></span>
            <label class="file-field">
                <input type="file" name="attachments[]" accept=".pdf,.png,.jpg,.jpeg,application/pdf,image/png,image/jpeg" multiple>
                <span class="file-field-btn">选择文件</span>
                <span class="file-field-name" data-file-name>未选择文件</span>
            </label>
        </div>

        <div class="sheet-actions">
            <button type="button" class="btn btn-ghost" data-close-sheet>取消</button>
            <button type="submit" class="btn btn-dark">保存</button>
        </div>
    </form>
</dialog>
