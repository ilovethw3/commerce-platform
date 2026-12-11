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
| 辅助工具 | `python3`、`rsync`、`mysqldump`、`unzip`、`node v24.15.0`、`docker 29.3.0` | 注意 `zip` 命令行工具未安装，P1-01 可用 `apt install zip` 或 Python `zipfile` 打包 |
| 既有站点（严禁触碰） | `/var/www/wordpress`（Nginx `sites-enabled/wordpress`）、`/var/www/buygearpump-prototype` | **禁止读取修改其配置、文件或数据库** |

---

## 3. 远程独立测试环境安全规范（P1-01 落地）

1. **完全隔离**：
   - 独立 Web 根目录（例如 `/var/www/commerce-platform-test`）。
   - 独立 MariaDB 数据库与独立受限数据库用户（仅授予该测试库权限，绝不赋予正式站数据库权限）。
   - 独立 Nginx Server Block（独立测试子域名或独立端口 + HTTPS）。
2. **禁止真实副作用**：
   - 仅使用 WooCommerce 测试支付方式（如 COD / 线下支票 / 沙箱测试网关），严禁接入真实生产收款密钥。
   - 屏蔽真实对外客户邮件发送（禁用或拦截测试站外发邮件）。
   - 禁止导入或写入真实正式站客户订单数据。
3. **环境显式标记**：
   - 测试站 `wp-config.php` 中定义 `define('WP_ENVIRONMENT_TYPE', 'development');` 与明确测试站标记文件（如 `.commerce-platform-test-env`），供部署和重置脚本强制校验。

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

## 5. 工程脚本规范（P1-01 创建于 `scripts/`）

### 5.1 部署脚本：`scripts/deploy-test.sh`

- 强制检查当前 Git 工作区干净（无未提交改动）或显式指定已提交的 Commit Hash。
- 将指定 Commit 的 `themes/commerce-base`、`themes/commerce-general`、`plugins/cozy-multi-language` 同步至独立测试站对应 `wp-content/` 目录（`rsync --delete` 仅作用于目标主题/插件目录）。
- 在测试站记录已部署的 Commit Hash（如写入 `.deployed-commit`），便于验收核对。
- 自动清理 WordPress 缓存并检查主题/插件状态（`wp theme list` / `wp plugin list`）。

### 5.2 安全模板重置脚本：`scripts/reset-test-templates.sh`

**必须同时满足全部 8 条硬性安全守卫**，任一校验失败立即中止退出（非 0 退出码）：

1. **校验 WordPress 安装路径**：仅允许在配置文件明确白名单的测试站路径执行。
2. **校验站点 URL 白名单**：通过 `wp option get siteurl` 核对当前 URL 必须在测试站白名单中，严禁匹配正式站域名。
3. **校验显式测试环境标记**：必须同时检测到 `WP_ENVIRONMENT_TYPE=development|local|staging` 与测试站标记文件。
4. **先执行数据库备份**：操作前强制导出压缩 SQL 快照至独立备份目录并验证备份文件非空。
5. **限定可丢弃测试环境**：严禁提供任何“跳过安全检查”的强制参数供生产环境使用。
6. **优先快照恢复**：提供基于干净基线数据库快照的恢复路径（`wp db import`），将环境还原到已知干净基线。
7. **禁止无条件清空全表模板**：不得盲目 `DELETE` 全部 `wp_template` / `wp_template_part`，仅按需重置指定主题（`commerce-base` / `commerce-general`）的测试覆盖记录或通过快照回滚。
8. **严禁用于正式站**：脚本头部与执行确认中明确阻断生产环境。

### 5.3 发布打包脚本：`scripts/build-zips.ps1`（及 Linux 兼容打包命令）

- 从指定已提交 Git Commit（如 `git archive`）导出纯净源码，确保打包产物 100% 对应已验证 Commit。
- 在 `release/` 下生成三个完全独立的标准 WordPress 安装包：
  - `release/commerce-base.zip`（解压根目录为 `commerce-base/`）
  - `release/commerce-general.zip`（解压根目录为 `commerce-general/`）
  - `release/cozy-multi-language.zip`（解压根目录为 `cozy-multi-language/`，或在确认兼容策略后按约定目录名打包）
- 自动输出每个 ZIP 的 SHA-256 校验值与对应 Git Commit Hash。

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
