# DEVELOPMENT.md — Monorepo 工程化与远程开发规范

> **核心铁律**：**Git Commit 是代码唯一真相源**。远程独立测试服务器部署版本与最终 Release ZIP 打包版本必须严格对应同一个已提交 Commit。

---

## 1. 标准研发与发包工作流

```text
本地 / 工作区代码修改
        │
        ▼
  静态自检 & Git Commit
        │
        ▼
    Git Push（推送远端后）
        │
        ▼
远程独立 Linux 测试站拉取指定 Commit
        │
        ▼
  WP-CLI 部署与功能/三语/购物链路验收
        │
        ▼
  浏览器 & 移动端人工验收通过
        │
        ▼
从同一 Git Commit 构建三个独立 Release ZIP
```

**严禁出现以下情况**：
- 本地改完代码尚未 `git commit` 就手动拷贝文件到测试站。
- 远程测试站跑着旧 Commit 却宣称新代码验收通过。
- 测试通过后又顺手修改代码未重测就直接构建安装包。
- 三个独立发布包中混入 `.git`、`node_modules`、`docs`、备份文件或未跟踪临时文件。

---

## 2. 当前远程服务器核查快照（P1-00 实测，2026-12-11）

以下为当前服务器只读核查结果（**未触碰任何既有站点**）：

| 核查项 | 实测结果 | 评估与建议 |
|---|---|---|
| 操作系统 | Ubuntu 24.04.4 LTS (`x86_64`) | 稳定 LTS，适配良好 |
| CPU / 内存 | 2 vCPU / 2.9 GiB RAM（可用 **1.4 GiB**）+ 2.0 GiB Swap（可用 1.8 GiB） | 足以运行轻量独立测试站；建议复用现有 Nginx + MariaDB + PHP-FPM 架构，避免额外启动高内存 Docker MySQL 栈 |
| 磁盘空间 | `/` 总计 20 GB，已用 10 GB，可用 **8.6 GB**（54%） | 足以支撑独立 WP+WC 测试站（约 200–400 MB）；数据库快照脚本必须配置保留上限（建议仅保留最近 5 份压缩快照） |
| PHP | **PHP 8.3.6**（CLI + `php8.3-fpm` 运行中，FPM `memory_limit = 256M`，`upload_max_filesize = 64M`） | 满足 v1.2 **最低基线（PHP 8.3+）**，所需扩展（`bcmath/curl/dom/gd/intl/mbstring/mysqli/openssl/sodium/xml/zip/opcache`）齐全；如需对齐推荐基线 **PHP 8.4+**，可在 P1-01 评估独立并行安装 `php8.4-fpm`（绝不改动既有站点使用的 `php8.3-fpm`） |
| MariaDB | **MariaDB 10.11.14**（`mariadb.service` 运行中） | 完全满足 v1.2 **推荐基线（MariaDB 10.11+）** |
| WP-CLI | **WP-CLI 2.12.0**（`/usr/local/bin/wp`） | 完全就绪 |
| Git | **Git 2.43.0**（已配置用户名/邮箱） | 完全就绪 |
| Web 服务 | **Nginx 1.24.0**（`nginx.service` 运行中） | 可新建独立 `sites-available/commerce-test` 虚拟主机，与既有配置物理隔离 |
| 辅助工具 | `python3`、`rsync`、`mysqldump`、`unzip`、`node v24.15.0`、`docker 29.3.0` | `scripts/build-zips.sh` 与 `scripts/build-zips.ps1` 均基于 `git archive --format=zip` 打包，无需额外安装 `zip` 工具 |
| **指定测试站** | `/var/www/wordpress`（`https://qivandra.com`，WP 7.1.5 / WC 11.3.2 / HTTPS 已就绪） | **经项目负责人确认作为本项目全新测试环境使用**（已清理旧自定义主题与旧插件目录，保留官方默认主题兜底，并配置 `.commerce-platform-test-env` 与 `WP_ENVIRONMENT_TYPE=development`） |
| 其他无关目录（严禁触碰） | `/var/www/buygearpump-prototype` | **禁止读取修改其配置、文件或数据库** |

---

## 3. 远程测试环境配置与安全规范（P1-01 已落地）

1. **指定测试站与白名单锁死**：
   - Web 根目录：`/var/www/wordpress`（仅此路径在脚本白名单中）。
   - 站点 URL：`https://qivandra.com`（已配置 Let's Encrypt HTTPS 证书，WordPress 7.1.5 + WooCommerce 11.3.2 + WP/WC `es_ES` & `zh_CN` 官方语言包已就绪）。
   - 备份目录：`/var/backups/commerce-platform-test/`（`baseline/clean-baseline.sql.gz` 永久保留干净基线，`snapshots/` 滚动保留最近 5 份压缩快照）。
2. **禁止真实副作用**：
   - 仅使用 WooCommerce 测试支付方式，严禁接入真实生产收款密钥。
   - 不向真实客户发送生产邮件，不使用真实正式站订单数据进行写入测试。
3. **环境显式标记**：
   - `/var/www/wordpress/wp-config.php` 已定义 `define( 'WP_ENVIRONMENT_TYPE', 'development' );`。
   - 测试站根目录已写入 `.commerce-platform-test-env` 显式标记文件，供 `deploy-test.sh` 与 `reset-test-templates.sh` 强制校验。

---

## 4. 静态首页标准配置 SOP

由于 v1.2 明确**不提供固定内容的 `front-page.html`**，每次初始化干净测试站或演示站时，必须按以下标准步骤配置静态首页：

1. 通过 WP-CLI 或后台创建页面 `Home`（slug：`home`），页面模板设为 `page-no-title`。
2. 设置 WordPress 阅读选项：
   - `show_on_front` = `page`
   - `page_on_front` = `<Home 页面 ID>`
3. 在 Gutenberg 编辑器中插入 `Commerce General` 提供的 `homepage-general` 组合 Pattern（单套原生区块结构）。
4. 确认该页面的 Cozy 多语言模式为 `block-dictionary`（单套区块 + 词典实时翻译），不填入整页静态 HTML 覆盖字段。
5. 验证运营人员可在 Gutenberg 可视化界面直接修改标题、正文、图片、按钮链接与模块顺序，无需编辑 PHP 或原始 HTML。

---

## 5. 工程脚本规范（P1-01 已落地于 `scripts/`）

| 脚本路径 | 用途 | 常用命令 |
|---|---|---|
| `scripts/backup-test-db.sh` | 导出压缩数据库快照（滚动保留 5 份）或保存干净基线；支持 `--wp-path <path>` / `--wp-path=<path>` 与 `--label <name>` / `--label=<name>` 及缺参报错保护 | `./scripts/backup-test-db.sh --baseline` |
| `scripts/deploy-test.sh` | 从已提交 Git Commit（`git archive`）同步主题/插件到测试站并记录 `.commerce-platform-deployed-commit` | `./scripts/deploy-test.sh` 或 `--commit <hash>` |
| `scripts/reset-test-templates.sh` | 满足 v1.2 全部 8 条安全守卫的快照恢复 / 主题作用域模板重置脚本；兼容 `--wp-path <path>` / `--wp-path=<path>` 并在重置前调用真实备份链 | `./scripts/reset-test-templates.sh --dry-run` / `--restore-baseline` / `--templates-only` |
| `scripts/build-zips.ps1` | Windows PowerShell 版严格五包发布脚本（缺任意一包即失败，校验组件版本一致性并输出 `SHA256SUMS.txt`、`VERSIONS.txt`） | `pwsh scripts/build-zips.ps1` |
| `scripts/build-zips.sh` | Linux/macOS 版严格五包发布脚本（缺任意一包即失败，校验组件版本一致性并输出 `release/*.zip`、`SHA256SUMS.txt`、`VERSIONS.txt`） | `./scripts/build-zips.sh` |
| `scripts/qa-fixtures.php` | 独立白名单测试夹具管理器（官方 WC API，专用测试 SKU `CP-TEST-SIMPLE-001` + `_cp_qa_fixture` 双重标识，幂等、冲突即中止、仅清理夹具数据） | `wp eval-file scripts/qa-fixtures.php setup\|teardown\|status` |
| `scripts/test-unit-js.js` | Node.js 前端控制器单元测试套件（Wishlist 隔离/幂等/分页与 Compare 状态同步/URL 优先/AbortController） | `node scripts/test-unit-js.js` |
| `scripts/test-integration-wp.php` | WP-CLI 后端集成测试套件（Wishlist 分页边界 0~49/防缓存泄露、Demo 预检查与 `force_home` 保护、第一批核心回归；`finally` 自动清理临时数据） | `wp eval-file scripts/test-integration-wp.php --path=/var/www/wordpress --allow-root` |
| `scripts/qa-check.sh` | 分节质量门禁（`Static` / `Unit & Integration` / `Live HTTP & DOM` / `Honest Coverage Matrix`）：逐跳校验重定向域名不越出白名单、断言落点路径与真实核心区块 DOM 标记，并诚实标注未跑的浏览器端交互为 `NOT TESTED` | `./scripts/qa-check.sh --live` |

### 5.1 部署脚本：`scripts/deploy-test.sh`

- **受控 5 模块清单**：严格限定仅管理 `commerce-base`、`commerce-general`、`commerce-fashion`（主题）与 `cozy-multi-language`、`commerce-core`（插件）共 5 个受控模块；**严禁自动删除任何第三方或清单外目录**（若检测到如 `wp-content/plugins/cindynow-multilang` 等清单外冲突目录，立即报错中止由运维人工处理）。
- **白名单与 Git 单一真相源**：强制校验测试站路径（`/var/www/wordpress`）、`.commerce-platform-test-env` 标记、站点 URL 白名单与 Git 干净工作区（或 `--commit <ref>`），通过 `git archive` 导出纯净提交快照；兼容 `--commit <ref>` / `--commit=<ref>` 与 `--wp-path <path>` / `--wp-path=<path>` 及缺参报错保护。
- **并发锁与自动回滚**：使用 `flock`（默认 `/tmp/cp-deploy-test.lock`）防止并发部署；变更前备份当前 5 个受控模块目录、激活主题、受控插件启停状态与部署标记，任一步骤或一致性核验失败时通过 `trap` 自动回滚所有文件与启用状态并报错退出，绝不写入失真的 `.commerce-platform-deployed-commit`。
- **目标 Commit 缺失模块处理（支持受控回滚）**：目标 Commit 不存在的受控插件先 `wp plugin deactivate`（保留数据库业务数据）再移出目录；目标 Commit 不存在的受控主题若当前正激活，先切换至目标 Commit 内有效主题再移出目录。
- **5 模块一致性核验**：部署后对全部 5 个受控模块执行目录 `diff -qr`、入口文件 `Version:` 头比对与 WP 运行时启动校验，全部通过后再写入 `.commerce-platform-deployed-commit` 并刷新对象缓存、`WP_Theme::delete_pattern_cache()` 与伪静态规则。

### 5.2 安全模板重置脚本：`scripts/reset-test-templates.sh`

**必须同时满足全部 8 条硬性安全守卫**，任一校验失败立即中止退出（非 0 退出码）：

1. **校验 WordPress 安装路径**：仅允许白名单路径 `/var/www/wordpress`。
2. **校验站点 URL 白名单**：通过 `wp option get siteurl` 核对 URL 属于 `https://qivandra.com`。
3. **校验显式测试环境标记**：同时检测 `wp_get_environment_type()` 为 `development|local|staging` 与 `.commerce-platform-test-env` 文件。
4. **先执行数据库备份**：任何写入前自动调用 `scripts/backup-test-db.sh` 导出并验证非空压缩快照。
5. **限定可丢弃测试环境**：显式拒绝 `--force` / `-f` 绕过参数。
6. **优先快照恢复**：支持 `--restore-baseline` 从 `/var/backups/commerce-platform-test/baseline/clean-baseline.sql.gz` 完整恢复干净基线。
7. **禁止无条件清空全表模板**：`--templates-only` 仅通过 WordPress API 按 `wp_theme` 分类法删除归属 `commerce-base` / `commerce-general` 的模板与全局样式覆写。
8. **严禁用于正式站**：任何非测试环境立即阻断退出。

### 5.3 严格五包发布打包脚本：`scripts/build-zips.ps1` 与 `scripts/build-zips.sh`

- 从指定已提交 Git Commit 使用 `git archive --format=zip` 导出纯净源码，确保打包产物 100% 对应已验证 Commit。
- **严格五包模式**：发布模式下必须恰好产出全部 5 个独立标准 WordPress 安装包，缺任意一个立即失败报错（严禁 `SKIP` 后假报成功），并自动核验每个组件的 `Version:` 头、PHP 常量与 `readme.txt` `Stable tag:` 完全一致：
  - `release/commerce-base.zip`（`v1.1.0`，解压根目录为 `commerce-base/`）
  - `release/commerce-general.zip`（`v1.1.0`，解压根目录为 `commerce-general/`）
  - `release/commerce-fashion.zip`（`v1.1.0`，解压根目录为 `commerce-fashion/`）
  - `release/cozy-multi-language.zip`（`v3.4.0`，解压根目录为 `cozy-multi-language/`）
  - `release/commerce-core.zip`（`v1.4.0`，解压根目录为 `commerce-core/`）
- 自动验证 ZIP 完整性并输出 `release/SHA256SUMS.txt`、`release/VERSIONS.txt` 与 `release/.build-commit`。

### 5.4 一键 Demo 导入器：`Commerce Core` (`wp cp-demo import`)

- **后台入口**：WordPress 后台 `工具 -> Commerce Demo Importer`（需 `manage_options` 权限与 Nonce 校验）。
- **WP-CLI 入口**：`wp cp-demo import --preset=<key> [--force-home] [--seed-products] [--dry-run]`。
- **预设数据解耦与扩展**：内置行业预设数据位于 `plugins/commerce-core/includes/demo-data/`（`general.php`、`fashion.php`），统一通过公开 Filter `cp_core_demo_presets` 注册；未来新增行业预设无需改动通用导入执行器 `demo-importer.php`。
- **模块开关感知与统一功能页复用**：导入器通过 `cp_core_is_module_enabled()` 检查 `wishlist` / `compare` 状态，关闭的模块自动跳过页面创建；启用模块统一复用 `cp_core_ensure_module_page()` 按页面 ID 绑定或安全新建（绝不覆盖已有用户页面）。
- **两阶段预检查与首页安全护栏**：`cp_core_demo_build_plan()` 为 `--dry-run` 与正式导入共用同一操作计划与预检查（校验预设存在性、WooCommerce 激活态、目标 Pattern 注册与展开完整性、非 Demo 商品 SKU 冲突、`page_for_posts` 防误绑及 `force_home` 备份可用性），任意可预见错误均在写入任何数据前中止返回 `ok: false, status: 'failed'`。
- **首页身份保护与准确状态回报**：默认模式绝不覆盖已有首页内容或改写已生效的 `show_on_front` / `page_on_front`；`force_home` 仅更新 `post_content`（并校验 WP Revision 或独立备份落盘），绝不修改原页面标题、Slug、发布状态、作者、`_cindy_ml_*` 与 SEO Meta。返回结构化 `ok / status (success|partial_failure|failed) / actions / warnings / errors / created_ids`，任何失败均使 WP-Admin 呈 `notice-error`、WP-CLI 以非零码退出。

---

## 6. 第一阶段里程碑执行计划

| 阶段 | 核心交付 | 验收门禁 |
|---|---|---|
| **P1-00** | Monorepo 初始化、服务器核查、8 份定海神针文档、Cozy 源码审查 | 文档齐备、Git 首次提交、获确认后进入 P1-01 |
| **P1-01** | 独立远程测试站（WP + WC + Cozy + WP-CLI）、备份与安全重置脚本、部署与打包脚本 | 能从指定 Git Commit 自动化部署并安全回滚 |
| **P1-02** | `Commerce Base` 父主题（`theme.json v3`、9 语义色、本地字体、基础模板、模块化 PHP、降级保护） | 独立激活无报错、Site Editor 正常、无 WC 不报错 |
| **P1-03** | 8 个通用 Gutenberg Patterns（原生区块 + Product Collection + 分类 + 词典可识别） | 唯一命名空间、父子继承正常、无 WC 自动隐藏 |
| **P1-04** | WooCommerce 官方 Block 模板（目录/单品/搜索/Cart/Checkout/订单确认/Mini Cart/Checkout Header） | 简单/可变商品、加购、结账、订单确认全链路正常 |
| **P1-05** | `Commerce General` 子主题（完整语义令牌覆盖、现代 B2C 视觉、`homepage-general` 组合 Pattern） | 最少代码最大视觉差异，不复制父主题基础能力 |
| **P1-06** | `Cozy Multi-Language` 完整集成（三语切换、Cookie/302、后台中文、字段/词典、动态请求、缓存隔离） | 三语共用一套商品/库存/订单/首页结构，购物链路零破坏 |
| **P1-07** | 桌面端 / 平板端 / 手机端全面响应式与多语言切换交互验证 | 关键路径与导航/抽屉/表单三端无错位溢出 |
| **P1-08** | 轻量自动化质检、全量验收清单打勾签核、同 Commit 构建三个独立 ZIP | 全部 13.1–13.5 验收项通过，三包可独立安装验证 |
