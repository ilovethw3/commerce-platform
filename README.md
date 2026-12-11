# Commerce Platform

> 通用 WordPress + WooCommerce B2C 电商 Block Theme 平台（Monorepo）  
> **架构基线**：v1.2（最终架构定稿）  
> **开发模式**：AI 主导开发 · 远程 Linux 独立测试服务器验证 · Git Commit 为代码唯一真相源

---

## 项目简介

Commerce Platform 的核心目标不是做一个一次性的独立站点，而是构建一套**可复用、可扩展的 WordPress 电商主题基础设施**：

- **一个通用基础父主题（`Commerce Base`）**：承载全局设计系统、基础页面模板、WooCommerce 官方区块模板、8 个通用 Gutenberg Patterns、标准 PHP Hooks 与国际化契约。
- **多个行业子主题（第一阶段先交付 `Commerce General`）**：直接继承 `Commerce Base`，遵循**最少代码实现最大视觉差异**，后续可扩展 Fashion / Beauty / Home / Electronics 等行业子主题。
- **第一方独立多语言插件（`Cozy Multi-Language`）**：独立代码、独立版本号与独立安装包，提供 EN / ES / ZH 三语切换（30 天 Cookie + `?lang=xx` 302 跳转）、后台中文保持、商品/页面/文章三语字段、自定义短语词典及 Gutenberg 区块前台实时翻译，**三语共享同一套商品 ID、SKU、库存、变体与订单**。

---

## 第一阶段交付物（Phase 1）

最终构建三个可独立安装、独立升级的发布包：

```text
release/
├── commerce-base.zip        # 通用基础父主题
├── commerce-general.zip     # 通用 B2C 参考子主题
└── cozy-multi-language.zip  # 第一方独立多语言插件
```

---

## 仓库目录规划（Monorepo）

遵循 v1.2 规范，**不创建没有实际用途的空目录**，各目录随对应里程碑落地：

```text
commerce-platform/
├── AGENTS.md                 # AI 开发总纲与协作铁律（P1-00）
├── README.md                 # 项目总览（P1-00）
├── docs/                     # 全套架构与契约文档（P1-00）
│   ├── ARCHITECTURE.md       # 总体四层架构、模板与 Pattern 体系
│   ├── THEME-CONTRACT.md     # 父子主题扩展契约与 theme.json v3 语义令牌
│   ├── DATA-OWNERSHIP.md     # 业务/翻译/展示数据归属规范
│   ├── MULTILINGUAL.md       # Cozy Multi-Language 集成规范与源码审查
│   ├── DEVELOPMENT.md        # Git 流程、远程隔离测试站与脚本规范
│   └── COMPATIBILITY.md      # 版本基线、降级矩阵与质量验收标准
├── scripts/                  # 部署、备份、安全重置、质检与打包脚本（P1-01 / P1-08 已落地）
├── themes/
│   ├── commerce-base/        # 通用基础父主题（P1-02–P1-04 已落地）
│   └── commerce-general/     # 通用 B2C 子主题（P1-05 已落地）
└── plugins/
    └── cozy-multi-language/  # 独立多语言插件源码（P1-01 已迁入作为唯一主干）
```

> 第一阶段不创建空的 `Commerce Core Plugin` 目录。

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

- **第一阶段（当前）**：`P1-00` 文档与审查 → `P1-01` 独立测试站与脚本 → `P1-02` Commerce Base → `P1-03` 8 个通用 Patterns → `P1-04` WooCommerce 模板 → `P1-05` Commerce General → `P1-06` Cozy Multi-Language 集成 → `P1-07` 移动端与兼容性 → `P1-08` 质检与三包发布。
- **第二阶段（规划中）**：语言路径前缀（`/en/` `/es/` `/zh/`）与多语言 SEO（hreflang / Canonical / Sitemap）、独立多语言 Gutenberg 页面、Cozy 分类/属性可视化翻译输入框、行业 Demo 一键导入、Fashion 等行业子主题、Commerce Core Plugin（收藏/对比等跨主题功能）。
