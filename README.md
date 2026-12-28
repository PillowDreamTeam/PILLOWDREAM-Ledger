# 枕梦记账 PILLOWDREAM Ledger

一套自托管的黑白极简记账系统，PHP + MySQL，零 Composer 依赖，上传即用。
多账本、团队共享、账户、流水、多级分类、年度计划、待收待支、定时记账、报表与 Excel、邮件月报、SQL 备份、多用户权限、自定义外观，以及可调用 DeepSeek 的 AI 财务助手，都在同一个程序里。

![概览](docs/screenshots/dashboard.png)

## 功能

| 模块 | 已实现 |
| --- | --- |
| 记账管理 | 多账户（现金 / 银行卡 / 支付宝 / 微信 / 信用 / 投资）、收入 / 支出 / 转账（含手续费）、多级分类、明细流水、定时记账规则、每笔流水上传凭据 |
| 账本与团队 | 多账本隔离，每个账本独立账户与分类；团队账本邀请成员，按只读 / 可记账 / 可管理共享；所有者管理成员与权限 |
| 数据筛选 | 时间（本月 / 上月 / 本年 / 自定义）、账户、分类、备注关键词、金额区间、收支类型，可组合筛选 |
| 报表 | 月度账单、按条件生成报表、每日收支折线、分类占比、账户流动、打印、Excel 导出、每月自动生成上月 Excel 并邮件发送 |
| 消息推送 | SQL 备份（手动 / 自动 / 还原前快照）、Excel 邮件推送、站内通知中心（未读、全部已读、清理）、管理员群发 |
| 安全 | 登录认证、多用户、三角色 + 自定义权限、CSRF、登录失败限流、站点权限与账本权限双重校验、JSON / SQL 自主导出、凭据按账本隔离 |
| AI | 设置 DeepSeek API Key 后，对话查账、记账、转账、查预算 / 债务、生成并导出报表（Function Calling） |
| 主界面 | 卡片化概览：总资产、本月收入 / 支出 / 结余、收支趋势、支出构成、年度计划、待收待支、账户存余、最近流水、本月概览；显示 / 隐藏、宽度、顺序均可自定义 |
| 外观 | 管理员可上传 favicon（PNG / ICO / JPG）并填写全站自定义 CSS；登录页与站内同步生效 |
| 发消息 | 管理员向全部或指定成员发站内通知，或通过 SMTP 发送站外邮件；支持标题、正文、站内链接与通知级别 |
| 界面 | 黑白极简、深浅色主题、桌面侧栏、移动端底部导航 + 悬浮记账 + 底部弹层 |
| 自适应 | 1440 / 1024 / 768 / 390 宽度适配，表格与图表自适应 |
| 手机端 | 独立 `/phone` App 界面：底部 5 Tab、悬浮记账、全屏表单、禁止缩放、桌面访问自动回跳；原响应式页面保持不变；PWA manifest 可添加到主屏幕 |
| 凭据 | 每笔最多 5 份 PDF / PNG / JPG，单张 ≤10MB；先上传后记账并显示步骤进度；图片与 PDF 可在站内弹窗预览；编辑页删除 |
| 更新 | 后台「设置 → 系统更新」上传 zip 更新包；自动备份代码与数据库、校验路径与版本、执行增量 SQL、失败回滚代码、保留更新记录 |

更多截图：[移动端概览](docs/screenshots/mobile-dashboard.png) · [流水](docs/screenshots/transactions.png) · [报表](docs/screenshots/reports.png) · [账本与团队](docs/screenshots/ledgers.png) · [外观设置](docs/screenshots/settings-appearance.png) · [系统更新](docs/screenshots/settings-update.png) · [凭据查看](docs/screenshots/receipt.png) · [附件预览](docs/screenshots/attachment-preview.png) · [手机团队页](docs/screenshots/mobile-ledgers.png)

## 环境要求

- PHP **8.1+**（本轮实测于 PHP 8.1 / MariaDB 10.6）
- MySQL **5.7+** / MariaDB **10.3+**
- PHP 扩展：`pdo_mysql`、`mbstring`、`zip`、`curl`、`openssl`、`json`、`fileinfo`、`gd`（图标与导出不强制 gd，但建议开启）
- Web 服务器：Nginx 或 Apache（也支持 PHP 内置服务器做本地预览）
- 建议 HTTPS：PWA 的 Service Worker 仅在 HTTPS 或 localhost 下生效

## 安装

1. 解压源码到站点目录，例如 `/var/www/pillowdream-ledger`。
2. 给 `config/`、`storage/` 可写权限（Web 用户可写）：
   ```bash
   chown -R www-data:www-data config storage
   chmod -R 775 config storage
   ```
3. 浏览器访问 `https://你的域名/install.php`。
4. 填写数据库地址、库名、账号密码，创建管理员（用户名 3–30 位字母数字下划线，密码至少 8 位）。
5. 安装程序会建 **17 张表**、默认角色、43 个常用分类、4 个默认账户，并创建默认账本「我的账本」，创建 `storage/uploads`（凭据与 pending 暂存区）、`storage/brand`（站点图标）与 `storage/updates`（更新包临时区），并写入 `config/config.php` 与随机 `cron_token`。
6. **安装完成后删除 `install.php`**，并按下一节禁止访问 `config/`、`storage/`、`sql/`。

本地快速预览：

```bash
php -S 127.0.0.1:8099
# 打开 http://127.0.0.1:8099/install.php
```

### 上传大小

凭据单张上限 10MB，更新包上限 50MB。PHP 默认的 2MB 上传限制会先拦截，建议在 `php.ini` 或站点配置中设置：

```ini
upload_max_filesize = 12M
post_max_size = 52M
max_execution_time = 120
```

Nginx 还需 `client_max_body_size 60m;`（下面示例已写入）。

## Web 服务器配置

### Nginx

```nginx
server {
    listen 80;
    server_name ledger.example.com;
    root /var/www/pillowdream-ledger;
    index index.php;

    client_max_body_size 60m;

    gzip on;
    gzip_types text/css application/javascript application/json image/svg+xml;

    location = /sw.js {
        add_header Cache-Control "no-cache, no-store, must-revalidate";
    }

    location ~* \.(css|js|png|jpg|jpeg|svg|webp|woff2?|ico)$ {
        expires 365d;
        add_header Cache-Control "public, immutable";
        access_log off;
    }

    location ~ ^/(config|storage|sql)/ {
        deny all;
        return 403;
    }
    location ~ /\.(?!well-known) {
        deny all;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_read_timeout 120;
    }
}
```

### Apache

项目已带 `.htaccess`：根目录关闭目录列表、加安全头、拒绝隐藏文件；`config/`、`storage/`、`sql/`、`app/` 各自带 `Require all denied`。确保 `AllowOverride All` 已开启。

## 定时任务

`cron.php` 负责：执行到期的定时记账、按策略自动 SQL 备份、每月自动生成上月 Excel 并邮件发送。

```bash
# 每天凌晨 3 点执行一次
0 3 * * * php /var/www/pillowdream-ledger/cron.php --token=你的CRON密钥
```

- 密钥在安装时生成，保存在 `config/config.php` 的 `app.cron_token`；设置页「运行信息」会显示完整命令。
- 也支持 URL 触发：`https://你的域名/cron.php?token=...`（不推荐把密钥写进公开日志）。
- 手动执行：`php cron.php --token=...`，会输出每条规则与备份 / 月报结果。
- 自动月报在「设置 → 邮件与月报」开启，可设置每月第几天、几点发送；按账本分别生成上月 `.xlsx`，默认发送给账本所有者的邮箱。

## AI 助手（DeepSeek）

1. 到 [DeepSeek 开放平台](https://platform.deepseek.com/) 创建 API Key。
2. 登录枕梦记账 →「设置 → AI 助手」→ 填写 Key，接口地址默认 `https://api.deepseek.com`，模型默认 `deepseek-chat`。
3. 保存后打开「AI 助手」，可直接说：
   - 「这个月花了多少？支出最多的是什么？」
   - 「记一笔：午饭 28 元，微信」
   - 「把 11 月的报表导出来」
   - 「今年餐饮预算还剩多少？」

实现方式为标准 OpenAI 兼容 `chat/completions` + Function Calling，AI 只读写**当前账本**的数据，并受站点权限与账本角色双重限制；删除流水仍需在流水页手动操作。Key 以明文保存在你自己的 `settings` 表中，请限制数据库与 `config/` 的访问权限。

## 邮件与自动月报

在「设置 → 邮件与月报」填写 SMTP：

- 主机、端口（SSL 常用 465，STARTTLS 常用 587）
- 加密方式：`ssl` / `tls` / `none`
- 发件邮箱、发件人名称、SMTP 用户名与密码
- 「发送测试邮件」可先验证连通性

自动月报开启后，`cron.php` 会在设定的日期与小时生成上月账单 Excel，并作为附件发送。收件人默认是当前管理员的邮箱，可在「我的」中修改。

## 备份与还原

- 「设置 → 备份与数据」可手动创建 SQL 备份、下载、删除。
- 自动备份按设定间隔执行，保留最近 N 份。
- 上传 `.sql` 还原前会自动创建一份 `pre_restore` 快照；还原为管理员操作，执行后建议重新登录。
- 普通用户在「我的 → 导出我的全部数据」可下载自己的 JSON（不含密码哈希），便于迁移。

## 凭据上传

每笔收入、支出或转账都可以附加消费凭据：

- 支持 **PDF、PNG、JPG / JPEG**；单张 ≤10MB，每笔最多 5 份。
- 文件保存在 `storage/uploads/年/月/`，数据库 `attachments` 表只记录相对路径、原始文件名、MIME 与大小；不会把二进制塞进数据库。
- 上传时会同时校验扩展名、`finfo` MIME、PDF 文件头 `%PDF-`、图片 `getimagesize`，并把文件权限设为 `640`。
- 流水列表用回形针显示凭据份数，点开进入「记账凭据」页：图片与 PDF 都可弹窗预览，也可下载。
- 记账时若选择了附件，浏览器会先把文件上传到 `storage/uploads/pending/<token>/`，页面显示「第 1 步 / 共 2 步」与百分比；上传完成后再提交账目，避免长时间白等。
- 凭据按账本隔离；只有账本成员能打开 `index.php?r=attachment&id=...`。删除流水会一并删除凭据文件。
- 编辑流水时可继续新增凭据，也可在「已上传凭据」中逐份删除。

> 生产环境应把 `storage/` 配成禁止 Web 直接访问；程序自己的附件路由会校验登录与归属。Nginx 配置已包含该规则。

## 系统更新

「设置 → 系统更新」用于给已部署的站点打补丁或升级，不需要重新安装。

### 更新包格式

zip 根目录（或只有一层子目录）必须包含 `manifest.json`：

```json
{
  "product": "pillowdream-ledger",
  "version": "1.1.2",
  "notes": "本次更新说明"
}
```

- `product` 必须为 `pillowdream-ledger`；`version` 为 `x.y.z`，不能低于当前版本（同版本可重装）。
- 只允许写入：`app/`、`assets/`、`docs/`、`sql/`、`phone/`，以及根文件 `index.php`、`cron.php`、`install.php`、`README.md`、`manifest.webmanifest`、`sw.js`、`VERSION`。
- **禁止**包含 `config/`、`storage/`、隐藏文件、绝对路径或 `../`；文件数 ≤3000，包体 ≤50MB。
- `sql/migrations/*.sql` 会在更新后按文件名顺序执行一次，执行记录保存在 `settings.applied_migrations`。

制作示例（从源码根目录执行，不要带 `config/`、`storage/` 和点文件）：

```bash
zip -r pillowdream-ledger-1.1.2.zip \
  manifest.json VERSION index.php cron.php install.php README.md \
  manifest.webmanifest sw.js app assets docs sql
```

### 更新过程

1. 上传 zip 后先完整校验路径、manifest、版本号与文件白名单，不合格的包不会被应用。
2. 自动把当前 `app/ assets/ docs/ sql/` 与根文件打包到 `storage/updates/code-backup-*.zip`，并创建一份 `pre_update` 的 SQL 备份。
3. 覆盖允许的文件，写入 `VERSION`，执行 `Schema::ensure(true)` 与待执行迁移。
4. 成功后写入 `updates` 表并在页面下方显示记录；失败时尝试用代码备份回滚，同时记录失败原因。

> 从 **1.1.1** 升级到 **1.1.2** 时，更新包请不要包含根目录 `phone/`：1.1.1 的更新器还不认识这个目录，会把整包判为非法。1.1.2 首次访问 `/phone` 时会根据 `app/phone/entry.php` 自动补齐入口存根；如果站点根目录不可写，请手动创建 `phone/index.php` 存根（内容为 `<?php define('APP_ENTRY', true); require dirname(__DIR__) . '/app/phone/entry.php';`），或让 Web 服务器把 `/phone` 交给根 `index.php` 处理。完整安装包已包含 `phone/index.php`。

> 更新包只改程序文件，不会覆盖数据库中的账目。涉及表结构变更时请把增量 SQL 放进 `sql/migrations/`；数据库迁移失败无法自动回滚，更新前请保留 `pre_update` 备份。
>
> 更新刚完成后的第一次页面请求可能仍由旧版 PHP 缓存执行；如果界面还是旧版，刷新一次即可。结构迁移尚未完成时会出现「正在完成升级」等待页，并在 2 秒后自动刷新。

## 权限

| 站点角色 | 默认权限 |
| --- | --- |
| 管理员 | 全部（`*`），可发消息、改外观、管用户 |
| 记账员 | 查看 / 记账、账户、分类、报表查看与导出、AI、预算、债务 |
| 只读成员 | 查看流水、查看报表 |

权限键共 13 个：`tx.view`、`tx.edit`、`account.manage`、`category.manage`、`budget.manage`、`debt.manage`、`recurring.manage`、`report.view`、`report.export`、`ai.use`、`message.send`、`settings.manage`、`user.manage`。管理员可在「用户与权限」里修改角色权限或为单个用户分配角色。

账本角色独立于站点角色：

| 账本角色 | 能力 |
| --- | --- |
| 所有者 owner | 改名、归档、邀请 / 调整 / 移除成员，拥有全部账本数据权限 |
| 可管理 manager | 记账、账户、分类、预算、债务、定时记账，不能管理成员 |
| 可记账 editor | 新增 / 修改流水、查看报表 |
| 只读 viewer | 查看流水与报表 |

> 两套权限同时生效。例如站点「只读成员」即使被设为账本「可记账」，也不能新增流水。

## 手机端与嵌入 App

- 手机浏览器打开站点后，Android Chrome / iOS Safari 可「添加到主屏幕」，以独立窗口运行。
- 手机 App 专用入口为 **`/phone`**：独立 App 外壳，底部「首页 / 流水 / 记一笔 / 报表 / 我的」，不缩放，桌面浏览器访问会自动跳回正常后台。原有响应式页面继续可用，两者共用同一套账号、账本与数据。
- `manifest.webmanifest` 的 `start_url` 为 `./index.php?r=dashboard`，`display` 为 `standalone`；`sw.js` 只缓存 CSS / JS / 图标，不缓存账目页面。
- 嵌入自有 App 时，用 WebView 打开登录后的站点即可：
  - 开启 JavaScript、DOM Storage、数据库存储；
  - 允许文件选择（凭据上传、备份还原需要）；
  - 处理返回键：WebView 内可后退则后退，否则退出；
  - 状态栏颜色建议 `#111111`，沉浸式时注意 `env(safe-area-inset-bottom)` 已适配；
  - 若要完全离线壳，可用 Capacitor / TWA 指向同一 URL，登录态由 Cookie 保持。
- Service Worker 需要 HTTPS；纯内网 HTTP 可用，但没有离线缓存与安装提示。

## 目录结构

```
pillowdream-ledger/
├─ VERSION               # 当前版本，更新包会改写
├─ index.php              # 入口与路由
├─ phone/index.php        # 手机 App 专用入口（/phone）
├─ install.php            # 安装向导（安装后删除）
├─ cron.php               # 定时记账 / 备份 / 月报
├─ manifest.webmanifest   # PWA
├─ sw.js                  # Service Worker
├─ app/
│  ├─ bootstrap.php       # 会话、CSRF、时区、安全头
│  ├─ Database.php        # PDO 封装
│  ├─ Auth.php            # 登录与会话
│  ├─ Permissions.php     # 权限判断
│  ├─ functions.php       # 账户余额、流水、统计、分类树等
│  ├─ XlsxWriter.php      # 纯 PHP 生成 xlsx
│  ├─ Mailer.php          # 原生 SMTP
│  ├─ Backup.php          # SQL 导出 / 还原
│  ├─ Ai.php / AiTools.php# DeepSeek 与账本工具
│  ├─ Ledger.php         # 多账本、团队成员与账本权限
│  ├─ Branding.php       # favicon 与自定义 CSS
│  ├─ Attachments.php    # 凭据校验、暂存、绑定、读取、删除
│  ├─ Schema.php         # 结构版本与增量迁移
│  ├─ Updater.php        # 更新包校验、备份、应用与回滚
│  ├─ phone/entry.php     # 手机 App 控制器与屏幕路由
│  ├─ pages/              # 各页面控制器
│  └─ views/              # 布局、图标、错误页（views/phone 为 App 屏幕）
├─ assets/css|js|icons/   # 样式、交互、SVG 图表、PWA 图标
├─ config/config.sample.php
├─ sql/schema.sql         # 17 张表
├─ storage/               # backups / reports / logs / uploads / brand / updates
└─ docs/screenshots/
```

## 常见问题

**页面 500 / 白屏**：查看 `storage/logs/php-error.log`；确认 PHP 版本 ≥ 8.1、`pdo_mysql` 与 `zip` 已启用、`storage/` 可写。

**安装时数据库连接失败**：先确认库已创建、账号有建表权限；远程数据库需允许来源 IP；端口不是 3306 时填写实际端口。

**定时记账没有执行**：确认 crontab 使用的是 PHP CLI 而非 Web PHP；先手动 `php cron.php --token=...` 看输出；`next_run` 到期才会执行，执行后自动顺延。

**AI 返回 401 / 402**：Key 错误、余额不足或接口地址不匹配；保存后可在设置页点「测试连接」。

**邮件发送失败**：先用「发送测试邮件」；465 端口选 `ssl`，587 选 `tls`；部分邮箱需要「客户端授权码」而非登录密码；服务器需放行出站 SMTP。

**导入备份后数据不对**：还原会覆盖现有表数据，操作前已自动生成 `pre_restore` 快照，可在备份列表下载回滚。

**凭据上传失败**：确认 `upload_max_filesize` ≥ 12M、`post_max_size` ≥ 52M；只支持 PDF / PNG / JPG，单张 ≤10MB、每笔 ≤5 份；检查 `storage/uploads` 是否可写。

**更新包被拒绝**：看「更新记录」里的失败原因。常见原因：缺少 `manifest.json`、`product` 不是 `pillowdream-ledger`、版本低于当前版本、包含 `config/` / `storage/` / 隐藏文件 / `../`、文件数超过 3000 或包体超过 50MB。更新包不要直接复用安装包，按「系统更新」的示例命令单独打。

**想改站点名 / 货币符号 / 时区**：站点名与货币在「设置 → 常规」；时区在 `config/config.php` 的 `app.timezone`，修改后重启 PHP-FPM。

## 安全建议

1. 安装后立即删除 `install.php`。
2. 全站 HTTPS；`config/config.php` 权限设为 640，属主为 Web 用户。
3. Nginx / Apache 确认 `config/`、`storage/`、`sql/` 无法从外网访问。
4. 修改 `cron_token` 为长随机值，不要提交到代码仓库。
5. 管理员开启强密码；长期不用账号及时停用。
6. 定期下载 SQL 备份到另一台机器，验证可还原。
7. AI Key 与 SMTP 密码为明文存储，请限制数据库账号权限，不要把 `settings` 表导出给他人。
8. 只给管理员开放「系统更新」；更新前确认 `storage/updates` 与 `storage/backups` 有足够空间，并额外保留一份异地备份。
9. 凭据可能包含消费记录与个人信息，`storage/uploads` 不要挂到公开 CDN 或对象存储的公共读桶。

## 版本记录

### 1.1.2 · 2026-12-28

- 新增手机 App 专用入口 **`/phone`**：独立 App 外壳、底部 5 Tab、悬浮记账按钮、全屏表单、底部筛选弹层，动线与触控尺寸按手机 App 设计。
- 手机页禁止缩放（viewport + `touch-action` + 手势拦截），桌面浏览器访问 `/phone` 自动 302 回正常后台；原响应式手机页面完全不受影响。
- 新增手机端首页、流水、账目详情、记账/编辑、报表、账户、分类、年度计划、待收待支、定时记账、通知、AI、设置、账本团队等屏幕。
- 手机端记账沿用两阶段凭据上传：先上传并显示百分比与步骤，再写入账目；上传成功后禁用文件输入，避免表单二次携带大文件。
- 手机端支持图片 / PDF 凭据预览、Excel 导出、账本切换、成员权限管理、AI 对话（DeepSeek）与通知中心。
- 新增 `/phone` manifest 与独立 App 样式/交互资源；Service Worker 缓存升级到 v5。
- 修复新建账本后没有自动切换到新账本的问题；手机端创建后会立即进入新账本，并自带默认账户与分类。
- 更新包通过 `app/phone/entry.php` + 自动入口存根兼容旧版更新器；完整安装包仍包含 `phone/index.php`。
- 版本号提升到 **1.1.2**，数据库结构保持 v3。

### 1.1.1 · 2026-12-27

- 性能优化：设置项改为单次预载，首屏不再为每个设置 key 单独查询；用户与角色合并为一次查询。
- 性能优化：账本列表、账本详情、账户余额、分类树、未读计数增加请求级缓存，减少同一页面内的重复 SQL。
- 性能优化：流水列表的附件数量从逐行子查询改为一次聚合连接，流水页与概览最近记录明显更快。
- 性能优化：年度计划统计由 3 次聚合查询合并为 1 次。
- 性能优化：移除更新完成后固定 2.5 秒等待，更新流程只保留 150ms 缓冲。
- 移动端流畅度：去掉顶栏与底部 Tab 栏的实时背景模糊，改为纯色背景，缓解中低端手机滚动掉帧。
- 静态资源启用 gzip 与一年期缓存（带 `?v=` 版本号），Apache 自动生效，Nginx 配置示例已补充。
- 版本号提升到 **1.1.1**，Service Worker 缓存升级到 v4，数据库结构保持 v3。

### 1.1.0 · 2026-12-27

- 新增多账本：每个账本独立账户、分类、流水、预算、债务与定时记账；侧栏与手机顶部可直接切换。
- 新增团队账本：成员按「只读 / 可记账 / 可管理」共享，所有者可邀请、调整权限、移除成员；站点权限与账本权限同时生效。
- 数据库结构升级到 v3，新增 `ledgers`、`ledger_members` 两张表，并为 6 张业务表补充 `ledger_id`；共 17 张表，旧库自动迁移数据。
- 新增管理员外观设置：favicon（PNG / ICO / JPG）与全站自定义 CSS，登录页同步生效。
- 新增管理员发消息：向全部或指定成员发站内通知，或通过 SMTP 发邮件。
- 凭据改为「先上传、后记账」：AJAX 上传并显示步骤、百分比与提示，记账等待时间明显缩短；PDF 与图片均支持站内弹窗预览。
- 自动月报改为按账本生成，账号数据导出覆盖本人可访问的全部账本。
- 手机端适配账本切换条、团队卡片与成员表，修复窄屏表格溢出。

### 1.0.0 · 2026-12-27

- 品牌统一为 **PILLOWDREAM Ledger / 枕梦记账**，侧栏、登录页、安装向导、报表、导出、备份、邮件、PWA 全部换新。
- 新增每笔流水的 PDF / PNG / JPG 凭据上传、查看、下载与删除，凭据按用户隔离。
- 新增「设置 → 系统更新」：上传 zip 更新包，自动备份代码与数据库、校验白名单与版本、执行增量 SQL、失败回滚代码。
- 数据库结构升级到 v2，新增 `attachments`、`updates` 两张表，共 15 张表；`VERSION` 作为唯一版本来源。
- 修复手机端底栏被 `.only-mobile` 覆盖为 `inline-flex` 导致的图标挤压问题，改为五等分网格。
- 统一文件上传控件样式，补充移动端凭据页单列摘要与两列画廊。

---

版本 **1.1.2** · 黑白极简，账目自有。
