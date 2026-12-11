# PHASE2-PLAN.md — 第二阶段演进架构与里程碑计划

> **前置基线**：第一阶段已于 `v1.0.0`（Commit `83e9c3e`）全量交付并验收通过（`Commerce Base 1.0.0` + `Commerce General 1.0.0` + `Cozy Multi-Language 2.2.1`）。  
> **架构延续**：严格继承 v1.2 十大长期架构原则（数据与展示分离、通用与行业分离、功能与主题分离、一份商品数据、零硬依赖降级、Git Commit 唯一真相源）。

---

## 第二阶段里程碑总览（P2-01 ~ P2-08）

| 里程碑 | 模块 | 核心交付 | 独立交付物 / 兼容性要求 |
|---|---|---|---|
| **P2-01** | **多语言 URL 路径前缀** | `Cozy Multi-Language v3.0.0` 新增 `/en/`、`/es/`、`/zh/` 路径前缀路由，支持后台 `URL 模式`（前缀模式 / 兼容 Cookie 模式）切换，与既有 30 天 Cookie 及 `?lang=xx` 平滑兼容 | 共用同一商品 ID/SKU/库存/订单；不破坏 `wp-admin`、`/wp-json/wc/store/`、AJAX、Cart/Checkout |
| **P2-02** | **多语言 SEO 体系** | 全站自动输出 `hreflang`（`en`/`es`/`zh-Hans`/`x-default`）、按语言自引用 `Canonical`、多语言 Meta Description、多语言商品 JSON-LD 结构化数据、以及 `/cozy-sitemap.xml` 多语言 XML Sitemap | 与 Yoast SEO 共存兼容，404/搜索/购物车/结账页不误输出索引 `hreflang` |
| **P2-03** | **Cozy 分类与属性可视化翻译** | 在 WordPress 后台商品分类（`product_cat`）与全量 `pa_*` 商品属性术语的新增/编辑页提供可视化 ES / ZH 名称与描述输入框（存 `term_meta`） | 优先级：手动 `term_meta` > 自定义短语 > 内置词典，零破坏旧数据 |
| **P2-04** | **独立多语言 Gutenberg 区块页面** | 在现有 `field-translation` 与 `block-dictionary` 之上，新增第三种页面模式 `block-independent`（独立三语原生 Gutenberg 区块内容）并保持编辑器可视化体验 | 向后兼容第一阶段所有页面，首页仍可自由选择单套或三语独立区块 |
| **P2-05** | **Commerce Core Plugin** | 新建第一方跨主题业务插件 `plugins/commerce-core/`：收藏夹（Wishlist）、商品对比（Product Comparison）与轻量跨主题通用组件 | 独立目录、独立版本号、独立 `release/commerce-core.zip`；主题零硬依赖 |
| **P2-06** | **行业子主题：`Commerce Fashion`** | 第二套行业子主题 `themes/commerce-fashion/`，直接继承 `Commerce Base`（`Template: commerce-base`），提供服饰行业视觉系统、尺码指南 Pattern 与 Lookbook 展示 | 严禁多层继承，不复制父主题基础模板与 Cozy 逻辑，独立 `release/commerce-fashion.zip` |
| **P2-07** | **设计系统风格预设（Style Variations）** | 为 `Commerce Base` 与子主题提供多套 `styles/*.json` 预设风格（完整保留 9 个语义色槽位） | Site Editor 一键切换风格，通过 `qa-check.sh` 9 令牌与 WCAG AA 校验 |
| **P2-08** | **一键 Demo 导入与二期收官验收** | 面向行业子主题的轻量一键演示内容/首页/示例商品导入器，全量二期回归测试与所有独立 Release ZIP 打包签核 | 仅通过 WordPress/WooCommerce 官方 API 导入，不直接操作底层表 |

> **第二阶段状态**：`P2-01` ~ `P2-08` 已全部开发完成并在 `/var/www/wordpress`（`https://qivandra.com`）实测验收通过，发布里程碑为 Tag `v2.0.0`（共 5 个独立 Release ZIP）。

---

## 第二阶段核心架构红线（继续严格执行）

1. **一份商品数据不变**：即使升级至 `/en/` `/es/` `/zh/` 独立 URL，三语依然指向同一个 WooCommerce 商品 ID、SKU、库存、变体与订单体系。
2. **禁止多层子主题继承**：`Commerce Fashion` 及未来所有行业子主题均直接声明 `Template: commerce-base`。
3. **跨主题业务功能归插件**：收藏夹、商品对比等跨主题功能统一放入独立 `plugins/commerce-core/`，绝不塞进父主题或子主题。
4. **Cozy 旧数据零破坏**：所有 `_cindy_ml_*` post meta、`cindynow_ml_custom_phrases` option、`cindynow_lang` cookie 永久向后兼容。
5. **Git 单一真相源与测试站安全**：每次修改先提交 Commit，再通过 `scripts/deploy-test.sh` 部署到 `/var/www/wordpress` 实测验证，同 Commit 构建独立 Release ZIP。
