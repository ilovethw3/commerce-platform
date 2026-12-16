# Commerce Platform

> 通用 WordPress + WooCommerce B2C 电商 Block Theme 平台（Monorepo）  
> **架构基线**：v1.2（最终架构定稿）  
> **开发模式**：AI 主导开发 · 远程 Linux 独立测试服务器验证 · Git Commit 为代码唯一真相源

---

## 项目简介

Commerce Platform 的核心目标不是做一个一次性的独立站点，而是构建一套**可复用、可扩展的 WordPress 电商主题基础设施**：

- **一个通用基础父主题（`Commerce Base v1.1.0`）**：承载全局设计系统（含 3 套 `styles/*.json` 风格预设）、基础页面模板、WooCommerce 官方区块模板、8 个通用 Gutenberg Patterns、标准 PHP Hooks 与国际化契约（100% 纯展示层）。
- **多个行业子主题（`Commerce General v1.1.0` + `Commerce Fashion v1.1.0`）**：均直接继承 `Commerce Base`（严禁多层继承），遵循**最少代码实现最大视觉差异**，并各自提供行业专属 Patterns 与风格预设。
- **第一方独立多语言插件（`Cozy Multi-Language v3.4.0`）**：独立代码、独立版本号与独立安装包，按 12 个原生 PHP 单向依赖模块组织，提供 `/en/` `/es/` `/zh/` 语言路径前缀与 30 天 Cookie 双模式兼容、扁平分片多语言 Sitemap 与分页 Canonical/hreflang、完整可见性与受保护功能页防线、带并发互斥与修订号守卫的全量 JSON 词典管理、后台中文保持、商品/页面/文章三语字段、分类与全量 `pa_*` 属性可视化翻译字段、`block-independent` 独立多语言区块页面模式及 Gutenberg 区块词典实时翻译，**三语共享同一套商品 ID、SKU、库存、变体与订单**。
- **第一方跨主题业务插件（`Commerce Core v1.4.0`）**：独立承载模块化开关隔离的收藏夹（Wishlist，游客/登录彻底隔离 + 幂等 PUT/DELETE + 分页）、商品对比（Compare，单一状态入口 + URL 优先 + AbortController）、配送策略（Shipping Policy，可选 Prefer Free Shipping）与两阶段预检查 Demo 导入器（WP-Admin + WP-CLI `wp cp-demo import`），与主题彻底解耦。

---

## 发布交付物（平台总发布 `v2.1.0` · 独立组件版本）

所有 5 个独立模块严格从同一个已验收 Git Commit 通过 `scripts/build-zips.sh` / `scripts/build-zips.ps1` 构建（缺任意一包即失败报错），并随包产出 `SHA256SUMS.txt` 与 `VERSIONS.txt`：

```text
release/
├── commerce-base.zip        # 通用基础父主题 v1.1.0（含 3 套 styles/*.json 风格预设）
├── commerce-general.zip     # 通用 B2C 参考子主题 v1.1.0（含 2 套 styles/*.json 风格预设）
├── commerce-fashion.zip     # 服饰行业子主题 v1.1.0（直接继承 Commerce Base，含 1 套风格预设）
├── cozy-multi-language.zip  # 第一方独立多语言插件 v3.4.0（URL 前缀 / 分片 SEO / 术语翻译 / 独立区块页 / JSON 词典）
└── commerce-core.zip        # 第一方跨主题业务插件 v1.4.0（Wishlist / Compare / Shipping Policy / Demo 导入器）
```

---

## 仓库目录规划（Monorepo）

遵循 v1.2 规范，**不创建没有实际用途的空目录**，各目录随对应里程碑落地：

```text
commerce-platform/
├── AGENTS.md                 # AI 开发总纲与协作铁律（P1-00）
├── README.md                 # 项目总览（P1-00）
├── docs/                     # 全套架构与契约文档
│   ├── ARCHITECTURE.md       # 总体四层架构、模板与 Pattern 体系
│   ├── PHASE2-PLAN.md        # 第二阶段演进架构与里程碑计划（P2-01~P2-08）
│   ├── THEME-CONTRACT.md     # 父子主题扩展契约与 theme.json v3 语义令牌
│   ├── DATA-OWNERSHIP.md     # 业务/翻译/展示数据归属规范
│   ├── MULTILINGUAL.md       # Cozy Multi-Language 集成规范与源码审查
│   ├── DEVELOPMENT.md        # Git 流程、远程隔离测试站与脚本规范
│   └── COMPATIBILITY.md      # 版本基线、降级矩阵与质量验收标准
├── scripts/                  # 部署、备份、安全重置、质检与五包构建脚本
├── themes/
│   ├── commerce-base/        # 通用基础父主题（含 styles/*.json）
│   ├── commerce-general/     # 通用 B2C 子主题（含 styles/*.json）
│   └── commerce-fashion/     # 服饰行业子主题（直接继承 commerce-base，含 styles/*.json）
└── plugins/
    ├── cozy-multi-language/  # 独立多语言插件源码 v3.4.0
    └── commerce-core/        # 独立跨主题业务插件源码 v1.4.0
```

---

## 版本基线速览

| 组件 | 最低基线 | 推荐环境 | 当前服务器核查（2026-12-11） |
|---|---|---|---|
| WordPress | 6.9+ | 当前稳定版 | WordPress 7.1.5（`/var/www/wordpress`） |
| WooCommerce | 10.8+ | 当前稳定版 | WooCommerce 11.3.2（已装 ES/ZH 语言包） |
| PHP | 8.3+ | 8.4+ | PHP 8.3.6（满足最低基线） |
| MariaDB / MySQL | MariaDB 10.6+ / MySQL 8.0+ | MariaDB 10.11+ / MySQL 8.4+ | MariaDB 10.11.14（满足推荐） |
| WP-CLI | 2.10+ | 当前稳定版 | WP-CLI 2.12.0 |
| Git | 2.30+ | 当前稳定版 | Git 2.43.0 |
| WordPress Memory | 256 MB | 256 MB+ | PHP-FPM 256 MB |

详细核查与升级策略见 [docs/COMPATIBILITY.md](./docs/COMPATIBILITY.md) 与 [docs/DEVELOPMENT.md](./docs/DEVELOPMENT.md)。

---

## 核心文档索引

1. [AGENTS.md](./AGENTS.md) — AI 每次开工必读规范、禁止清单与交付模板
2. [docs/ARCHITECTURE.md](./docs/ARCHITECTURE.md) — 四层系统架构、模板体系、8 个通用 Patterns 与同步规则
3. [docs/THEME-CONTRACT.md](./docs/THEME-CONTRACT.md) — `theme.json v3` 9 大语义颜色槽位、数组整项覆盖规则、CSS/PHP 命名与继承契约
4. [docs/DATA-OWNERSHIP.md](./docs/DATA-OWNERSHIP.md) — 业务数据、翻译数据、展示结构三者分离边界
5. [docs/MULTILINGUAL.md](./docs/MULTILINGUAL.md) — `cindynow-multilang` v2.1.0 源码审查、数据结构/Hook 清单、Gutenberg 词典翻译方案与缓存隔离
6. [docs/DEVELOPMENT.md](./docs/DEVELOPMENT.md) — Git 单一真相源工作流、远程独立测试站规范、静态首页配置 SOP 与安全重置脚本规则
7. [docs/COMPATIBILITY.md](./docs/COMPATIBILITY.md) — 版本基线、插件缺失降级矩阵、动态请求与移动端验收清单

---

## 开发路线图

- **第一阶段（已完成 · `v1.0.0`）**：`P1-00` 文档与审查 → `P1-01` 独立测试站与脚本 → `P1-02` Commerce Base → `P1-03` 8 个通用 Patterns → `P1-04` WooCommerce 模板 → `P1-05` Commerce General → `P1-06` Cozy Multi-Language 集成 → `P1-07` 移动端与兼容性 → `P1-08` 质检与三包发布。
- **第二阶段（已完成 · `v2.0.0`）**：`P2-01` 语言路径前缀（`/en/` `/es/` `/zh/`）→ `P2-02` 多语言 SEO（hreflang / Canonical / JSON-LD / XML Sitemap）→ `P2-03` 分类与全量 `pa_*` 属性可视化翻译 → `P2-04` 独立多语言 Gutenberg 页面（`block-independent`）→ `P2-05` `Commerce Core` 跨主题插件（Wishlist / Compare）→ `P2-06` `Commerce Fashion` 行业子主题 → `P2-07` 6 套 `styles/*.json` 设计风格预设 → `P2-08` 一键 Demo 导入器与五包全量验收发布。
- **架构彻底加固（`v2.1.0`）**：去老店数据与 SKU 词典回退、父主题 100% 纯展示层与 Commerce Core 模块隔离/页 ID 绑定、Cozy 12 模块单向 DAG + 可见性/功能页硬防护 + 全量 JSON 修订号并发互斥词典 + 扁平分片 Sitemap 与分页 SEO、Wishlist 游客/登录彻底隔离与幂等分页、Compare 单一状态入口与 AbortController、Demo 两阶段预检查与首页安全护栏、5 模块部署一致性与自动回滚、DOM 断言 + Node/PHP 单测集成套件与严格 5 包发版验收。
