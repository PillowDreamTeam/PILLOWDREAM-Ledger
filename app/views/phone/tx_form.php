<?php
declare(strict_types=1);
$isEdit = $p === 'edit';
$formAction = $isEdit ? ph_url('edit', ['id' => (int)$tx['id']]) : ph_url('add');
$typeLabel = $formType === 'income' ? '收入' : ($formType === 'transfer' ? '转账' : '支出');
?>
<div class="ph-form-intro">
    <p class="ph-kicker"><?= $isEdit ? '修改这一笔' : '新的记录' ?></p>
    <h1><?= $isEdit ? '编辑账目' : '记一笔' ?></h1>
</div>

<form class="ph-form ph-tx-form" method="post" action="<?= e($formAction) ?>" enctype="multipart/form-data" data-phone-tx-form data-edit="<?= $isEdit ? '1' : '0' ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="tx_save">
    <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int)$tx['id'] ?>"><?php endif; ?>
    <input type="hidden" name="upload_token" id="ph-upload-token" value="">
    <input type="hidden" name="return" value="<?= e($formReturn) ?>">

    <div class="ph-type-switch" data-type-switch>
        <label class="<?= $formType === 'expense' ? 'is-active' : '' ?>">
            <input type="radio" name="type" value="expense" <?= $formType === 'expense' ? 'checked' : '' ?>>
            <span>支出</span>
        </label>
        <label class="<?= $formType === 'income' ? 'is-active' : '' ?>">
            <input type="radio" name="type" value="income" <?= $formType === 'income' ? 'checked' : '' ?>>
            <span>收入</span>
        </label>
        <label class="<?= $formType === 'transfer' ? 'is-active' : '' ?>">
            <input type="radio" name="type" value="transfer" <?= $formType === 'transfer' ? 'checked' : '' ?>>
            <span>转账</span>
        </label>
    </div>

    <label class="ph-amount-box">
        <span class="ph-amount-symbol"><?= e($sym) ?></span>
        <input type="number" name="amount" value="<?= e($formAmount) ?>" placeholder="0.00" inputmode="decimal" step="0.01" min="0.01" max="999999999" required autocomplete="off">
    </label>
    <p class="ph-amount-hint" id="ph-amount-hint"><?= e($typeLabel) ?>金额，最多两位小数</p>

    <div class="ph-field-stack">
        <label class="ph-field">
            <span class="ph-field-label" id="ph-account-label"><?= $formType === 'transfer' ? '转出账户' : '账户' ?></span>
            <select name="account_id" id="ph-account-select" required>
                <?php if (!$accounts): ?><option value="">请先创建账户</option><?php endif; ?>
                <?php foreach ($accounts as $account): ?>
                    <option value="<?= (int)$account['id'] ?>" <?= $formAccount === (int)$account['id'] ? 'selected' : '' ?>>
                        <?= e($account['name']) ?> · <?= e($sym) ?><?= e(money($account['balance'])) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="ph-field" data-type-panel="normal">
            <span class="ph-field-label">分类</span>
            <select name="category_id" id="ph-category-select">
                <option value="0">未分类</option>
                <?php foreach ($expenseCategories as $cat): ?>
                    <option value="<?= (int)$cat['id'] ?>" data-cat-type="expense" <?= $formCategory === (int)$cat['id'] ? 'selected' : '' ?>>
                        <?= e(($cat['depth'] > 0 ? str_repeat('　', (int)$cat['depth']) . '└ ' : '') . $cat['name']) ?>
                    </option>
                <?php endforeach; ?>
                <?php foreach ($incomeCategories as $cat): ?>
                    <option value="<?= (int)$cat['id'] ?>" data-cat-type="income" <?= $formCategory === (int)$cat['id'] ? 'selected' : '' ?>>
                        <?= e(($cat['depth'] > 0 ? str_repeat('　', (int)$cat['depth']) . '└ ' : '') . $cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="ph-field" data-type-panel="transfer" hidden>
            <span class="ph-field-label">转入账户</span>
            <select name="to_account_id" id="ph-to-account-select">
                <option value="0">请选择转入账户</option>
                <?php foreach ($accounts as $account): ?>
                    <option value="<?= (int)$account['id'] ?>" <?= $formToAccount === (int)$account['id'] ? 'selected' : '' ?>>
                        <?= e($account['name']) ?> · <?= e($sym) ?><?= e(money($account['balance'])) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="ph-field">
            <span class="ph-field-label">时间</span>
            <input type="datetime-local" name="occurred_at" value="<?= e($formDate) ?>" required>
        </label>

        <label class="ph-field" data-type-panel="transfer" hidden>
            <span class="ph-field-label">手续费</span>
            <input type="number" name="fee" value="<?= e($formFee) ?>" placeholder="0.00" inputmode="decimal" step="0.01" min="0">
        </label>

        <label class="ph-field">
            <span class="ph-field-label">备注</span>
            <textarea name="note" rows="3" maxlength="200" placeholder="写点什么，方便以后想起来"><?= e($formNote) ?></textarea>
        </label>
    </div>

    <section class="ph-upload-section">
        <div class="ph-section-head">
            <div><h2>凭据</h2><p>PDF / PNG / JPG · 最多 5 份，每份 10MB</p></div>
        </div>
        <?php if ($attachments): ?>
            <div class="ph-existing-files">
                <?php foreach ($attachments as $att): ?>
                    <?php
                    $ext = strtolower((string)pathinfo((string)$att['original_name'], PATHINFO_EXTENSION));
                    $isImage = in_array($ext, ['png', 'jpg', 'jpeg'], true);
                    $inlineUrl = ph_root() . 'index.php?' . http_build_query(['r' => 'attachment', 'id' => (int)$att['id'], 'inline' => 1]);
                    $downloadUrl = ph_root() . 'index.php?' . http_build_query(['r' => 'attachment', 'id' => (int)$att['id'], 'download' => 1]);
                    ?>
                    <button type="button" class="ph-file-chip" data-preview data-src="<?= e($inlineUrl) ?>" data-kind="<?= $isImage ? 'image' : 'pdf' ?>" data-name="<?= e((string)$att['original_name']) ?>" data-download="<?= e($downloadUrl) ?>">
                        <?= icon($isImage ? 'file' : 'receipt', 14) ?>
                        <span><?= e((string)$att['original_name']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <label class="ph-upload-box" for="ph-tx-files">
            <span class="ph-upload-icon"><?= icon('upload', 20) ?></span>
            <span><strong id="ph-file-label">选择文件</strong><small>可一次选多份；保存时会先上传凭据</small></span>
        </label>
        <input id="ph-tx-files" type="file" name="attachments[]" accept="application/pdf,image/png,image/jpeg" multiple hidden>
        <div class="ph-picked-files" id="ph-picked-files"></div>
        <p class="ph-upload-tip"><?= icon('clock', 12) ?> 点击保存后会显示上传与写入进度，不会让你干等。</p>
    </section>

    <div class="ph-bottom-bar">
        <?php if ($isEdit): ?>
            <a class="ph-btn ph-btn-ghost" href="<?= e(ph_url('tx', ['id' => (int)$tx['id']])) ?>">取消</a>
        <?php else: ?>
            <a class="ph-btn ph-btn-ghost" href="<?= e(ph_url('home')) ?>">取消</a>
        <?php endif; ?>
        <button class="ph-btn ph-btn-primary ph-save-btn" type="submit" <?= !$accounts ? 'disabled' : '' ?>><?= $isEdit ? '保存修改' : '保存这一笔' ?></button>
    </div>
</form>
