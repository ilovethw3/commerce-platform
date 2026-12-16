# ARCHITECTURE.md — 总体系统架构规范

> **架构版本**：v1.2（最终架构定稿）  
> **生效日期**：2026-12-11  
> **变更原则**：本规范确定为第一阶段开发的唯一架构依据；除非真实测试发现无法绕过的技术冲突，否则不更改核心技术路线。

---

## 1. v1.2 架构关键决策与修订记录

| 编号 | 评审问题 | v1.2 最终架构决策 |
|---|---|---|
| 1 | PHP 7.4 版本过低 | 最低基线提升至 PHP 8.3+，推荐 PHP 8.4+，放弃 PHP 7.4 支持 |
| 2 | 首页模板与静态首页关系模糊 | 不提供硬编码内容的 `front-page.html`，使用静态页面 + `page-no-title.html` + `homepage-general` Pattern |
| 3 | 结账模板依赖固定 URL | 全面采用 WooCommerce 官方 `page-cart.html`、`page-checkout.html` 模板机制，废弃依赖 `/checkout/` 路径的 `page-checkout-minimal.html` |
| 4 | Pattern 更新与继承语义不清 | 严格区分普通 Pattern、Synced Pattern、Template Part 与 Template 的职责边界 |
| 5 | 设计令牌维护成本高 | 建立 9 个语义颜色槽位契约、预设数组整项覆盖规则与自动化完整性校验 |
| 6 | 多语言模块缺失 | 将 `Cozy Multi-Language` 纳入第一方独立插件，作为第一阶段正式集成交付物 |
| 7 | Gutenberg 多语言落地方式不清 | 第一阶段采用“单套原生区块布局 + Cozy 短语词典前台实时翻译” |
| 8 | 多语言 URL 与 SEO 规划不清 | 第一阶段保留 Cookie + 302 模式；第二阶段升级为 `/en/` `/es/` `/zh/` 路径前缀与完整多语言 SEO |
| 9 | WooCommerce 动态请求语言兼容 | 纳入 AJAX、Mini Cart、Cart Fragments、`/wc/store/`、`/wc/blocks/`、结账及运费缓存回归测试 |
| 10 | 数据库模板重置风险 | 严格限制为独立测试环境使用，增加路径/域名/标记/备份四重校验，优先快照恢复 |
| 11 | 多语言翻译职责边界模糊 | 明确系统语言包、独立业务字段、词典实时翻译三类翻译来源 |
| 12 | 远程开发与发包版本可能不一致 | 以 Git Commit 为唯一代码真相源，远程测试部署与 Release ZIP 打包严格绑定同一 Commit |

---

## 2. 四层总体系统架构

```text
Commerce Platform
│
├── 1. WordPress Core（内容与编辑底座）
│   ├── Database & Media Library
│   ├── Users & Permissions
│   ├── Pages / Posts / Menus / Site Logo
│   └── Gutenberg / Site Editor / theme.json v3
│
├── 2. WooCommerce（唯一电商业务引擎）
│   ├── Products, Categories, Attributes & Variations
│   ├── Pricing, Inventory, Coupons & Taxes
│   ├── Cart, Checkout, Shipping & Orders
│   └── Official WooCommerce Blocks & Store/Blocks REST API
│
├── 3. Independent Plugins（第一方独立能力插件）
│   ├── Cozy Multi-Language（第一阶段正式集成）
│   │   ├── Language Switching (Cookie + 302)
│   │   ├── Product / Page / Post Translation Fields
│   │   ├── Custom & Built-in Phrase Dictionary
│   │   └── WooCommerce AJAX / Store API / Shipping Cache Context
│   └── Commerce Core Plugin（第二阶段规划，第一阶段不创建空目录）
│       └── Wishlist / Comparison / Cross-theme Features
│
└── 4. Theme System（纯展示层，Block Theme 体系）
    └── Commerce Base（唯一父主题）
        ├── Commerce General（第一阶段通用 B2C 子主题）
        ├── Commerce Fashion（未来）
        ├── Commerce Beauty（未来）
        ├── Commerce Home（未来）
        └── Commerce Electronics（未来）
```

### 2.1 技术栈锁定

| 维度 | 选型 | 约束说明 |
|---|---|---|
| CMS / 电商 | WordPress + WooCommerce | 原生区块优先，不重复造轮子 |
| 主题类型 | Block Theme（Site Editor） | 不依赖 Elementor / Divi / ACF |
| 设计系统 | `theme.json v3` + 轻量 CSS | 语义令牌驱动，CSS 统一 `cp-` 前缀 |
| 后端 / 前端 | PHP 8.3+ / 原生 JavaScript | 仅在确有必要时才用 React / Block API 开发自定义区块 |
| 多语言 | Cozy Multi-Language | 独立插件，主题不写语言业务逻辑 |
| 工程化 | Git + Monorepo + WP-CLI | 远程 Linux 独立测试服务器验证 |

### 2.2 主题继承与插件独立性

1. **单层继承**：`Commerce Base` 是唯一父主题，所有行业子主题直接继承 `Commerce Base`，**禁止多层子主题继承**。
2. **零硬依赖降级**：
   - `Commerce Base` 未安装 WooCommerce 时：作为完整 WordPress CMS Block Theme 正常运行，自动隐藏依赖 WooCommerce 的 Patterns/样式/Hook，零 PHP 报错。
   - 未安装 Cozy Multi-Language 时：以站点默认语言正常渲染，无任何未定义函数报错。
   - 停用 Cozy Multi-Language 时：原始商品、库存、订单、页面与已保存翻译数据均保持完整不丢失。

---

## 3. 四大模块职责边界

### 3.1 Commerce Base（通用基础父主题）

- **100% 纯展示层**：v2.1.0 起已彻底迁出配送策略（原 `cp_base_prioritize_free_shipping_rates` / `cp_base_prefer_free_shipping_method`），父主题不包含任何电商业务规则，且**绝不自动安装或强制启用任何插件**。
- 全局设计系统（`theme.json v3`、9 个语义颜色、本地 WOFF2 字体、基础排版与间距比例）。
- 通用基础页面模板与 WooCommerce 官方 Block 模板。
- 公共 Template Parts（Header、极简 Header、Footer、Mini Cart、Checkout Header）。
- 8 个跨行业通用 Gutenberg Patterns。
- WooCommerce 原生区块全局视觉样式覆盖（不侵入深层内部 DOM）。
- 标准 PHP Hooks / Filters 扩展点与 `commerce-base` Text Domain 国际化接口。

### 3.5 Commerce Core（独立跨主题业务插件，`v1.4.0` 模块化架构）

`Commerce Core` 采用严格单向依赖与模块隔离设计：

```text
commerce-core.php (轻薄引导与条件加载)
  ├── includes/settings.php   # 持久化配置 Schema (cp_core_settings / cp_core_installed_version / cp_core_settings_version)、幂等迁移、cp_core_is_module_enabled()、后台设置页
  ├── includes/shared.php     # 跨模块公共工具 (cp_core_format_product_summaries)、页面 ID 绑定与安全创建 API (cp_core_get_module_page_id/url/bind/ensure)、共享容器槽位、禁用子模块短代码空降级
  ├── includes/wishlist.php   # 仅 wishlist 开启时加载；游客 cp_core_wishlist_guest_v2 与登录态彻底隔离、HTML 零私密缓存泄露、幂等 PUT/DELETE /wishlist/{id}、GET /wishlist 分页（默认 24/上限 50）、独立 JS/CSS 与 [cp_wishlist]
  ├── includes/compare.php    # 仅 compare 开启时加载；单一状态同步入口 setCompareIds()、URL ?ids= 优先与 popstate 同步、AbortController 防过期响应、单列移除与页级清空、独立 REST/JS/CSS 与 [cp_compare]
  ├── includes/shipping.php   # 仅 shipping 开启时加载；优先排序/默认选中符合条件的 Free Shipping（不伪造免邮资格，尊重用户主动选择的有效付费配送）
  ├── includes/demo-importer.php   # 通用 Demo 导入执行器（通过 cp_core_demo_presets Filter 发现预设、通过 cp_core_is_module_enabled() 感知模块开关并复用 cp_core_ensure_module_page()）
  └── includes/demo-data/          # 独立行业预设数据（general.php / fashion.php；未来新行业可经由 cp_core_demo_presets 扩展注册，无需改动执行器）
```

- **升级与配送迁移说明**：原父主题的“满额优先免运费”行为现归属 `Commerce Core -> shipping` 模块（全新安装默认关闭，老站覆盖升级默认关闭并在后台弹出显式确认提示，需管理员手动启用新版 `Commerce Core` 并确认开启）。
- **模块关闭兼容边界**：当 `Commerce Core` 启用而某子模块关闭时，不加载该模块 PHP/Hook/REST/JS/CSS、隐藏所有入口并保留用户历史数据；由 `shared.php` 注册极轻量空输出短代码处理器防止旧页面裸露 `[cp_wishlist]` / `[cp_compare]`。若**整个 `Commerce Core` 插件被停用**，属于另一已知边界（短代码由 WordPress 按未注册短代码默认行为处理，用户历史数据仍完整保留）。
- **功能页独立管理**：Wishlist 与 Compare 完全脱离 Demo 导入器独立配置，统一通过页面 ID（`cp_core_settings['pages']`）解析链接，支持绑定已有页或安全新建页（不覆盖已有用户页面）；未绑定、页面被删除/移入回收站时自动隐藏对应前台入口，修改页面 slug 后全站链接自动跟随生效。

### 3.2 Commerce General（通用 B2C 子主题）

- 第一套参考实现，遵循**最少代码实现最大视觉差异**原则。
- 定义现代通用 B2C 品牌色彩、字体搭配、商品卡片视觉细节。
- 复用父主题 8 个基础 Patterns，提供首页一键拼装组合 Pattern（`homepage-general`）及 1–2 个专属品牌展示 Pattern。
- 仅在视觉结构确实不同时做局部模板/部件覆盖，不整套复制父主题模板与基础 Patterns。

### 3.3 WooCommerce

- 独占全部电商业务与数据：商品、分类、属性、变体、价格、库存、购物车、结账、订单、优惠券、税费、客户记录。
- 主题禁止接管或复制上述任何业务状态。

### 3.4 Cozy Multi-Language（第一方独立多语言插件，12 模块单向依赖架构）

- 独占全部多语言能力：三语切换、`/en/` `/es/` `/zh/` 路径前缀与 30 天 Cookie 双模式、前台 Locale 切换、后台中文保持、商品/页面/文章三语字段、分类与全量 `pa_*` 属性可视化翻译、独立区块译页、自定义短语词典、多语言 SEO & Sitemap、WooCommerce 动态请求语言上下文与运费缓存清理。
- v2.1.0 起主文件 `cozy-multi-language.php` 保持轻薄引导（仅定义常量与按层 `require_once`），严格按单向依赖（DAG Layer 0 → Layer 4）拆分为 12 个原生 PHP 模块（下层模块严禁反向调用上层模块）：

| 层级 | 模块文件 | 核心职责 | 允许依赖 |
|---|---|---|---|
| **Layer 0** | `includes/translations.php` | 跨行业通用静态词典数据 | 无 |
| **Layer 0** | `includes/context.php` | 单次请求语言上下文解析、`cozy_ml_frontend_rest_prefixes`、缓存隔离头、`determine_locale` | WP Core |
| **Layer 0** | `includes/visibility.php` | 译文可见性、公开索引资格与受保护功能页守门接口 | WP/WC Core + Layer 0 |
| **Layer 1** | `includes/dictionary.php` | 词典聚合、短语规范化、HTML 文本节点安全翻译、伴生插件 `gettext_*` 桥接 | Layer 0 |
| **Layer 1** | `includes/routing.php` | `/en/` `/es/` `/zh/` 路径前缀路由、302 跳转、30 天 Cookie、URL 本地化过滤 | Layer 0 |
| **Layer 1** | `includes/taxonomy-meta.php` | 分类/标签/`pa_*` 术语翻译字段与全局属性名对照表 | Layer 0 |
| **Layer 1** | `includes/block-pages.php` | `block-independent` 独立多语言区块页面元信息、生命周期与克隆处理器 | Layer 0 |
| **Layer 2** | `includes/woocommerce.php` | 商品/变体/购物车/分类/属性/运费/支付网关翻译过滤 | Layer 0–1 |
| **Layer 2** | `includes/content.php` | 页面/文章标题、正文、摘要、文档 `<title>` 与 `render_block` 统一调度 | Layer 0–2（单向依赖 `woocommerce.php`） |
| **Layer 2** | `includes/seo.php` | `hreflang`、`Canonical`、Meta Description、JSON-LD、分片 XML Sitemap、`robots.txt` | Layer 0–2 |
| **Layer 3** | `includes/switcher.php` | 前台语言切换器样式/脚本、`[cindynow_lang_switcher]`、Mini-Cart/Checkout 注入与浮动兜底 | Layer 0–2 |
| **Layer 4** | `includes/admin-ui.php` | 后台三语 Metabox、`save_post` 保存、`设置 → 多语言翻译` 页面 | Layer 0–3 |

- 详见 [MULTILINGUAL.md](./MULTILINGUAL.md)。

---

## 4. 模板体系规范

### 4.1 基础页面模板（Commerce Base）

| 模板文件 | 用途 | 关键规范 |
|---|---|---|
| `templates/index.html` | 默认兜底模板 | 兜底文章列表与归档 |
| `templates/home.html` | 博客首页 | 文章流展示 |
| `templates/page.html` | 普通标准页面 | 显示页面标题 + `core/post-content` |
| `templates/page-no-title.html` | 无标题全宽页面 | 专用于首页与营销落地页，隐藏页面标题 |
| `templates/single.html` | 文章详情 | 标题、元信息、正文、评论/导航 |
| `templates/archive.html` | 常规归档 | 分类/标签/作者/日期归档 |
| `templates/search.html` | 全站搜索结果 | 搜索框 + 结果流 + 空态提示 |
| `templates/404.html` | 404 错误页 | 友好提示、搜索入口与返回首页链接 |

> **关键规定**：**不提供固定内容的 `front-page.html`**，避免写死首页结构导致运营人员无法在普通页面编辑器管理首页。

#### 静态首页标准配置流程（必须在运维与开发文档一致遵守）

1. 在 WordPress 后台创建页面，标题设为 `Home`（或中文“首页”）。
2. 在页面属性中选择模板 `page-no-title`（无标题全宽页面）。
3. 在 Gutenberg 页面编辑器中插入子主题组合 Pattern `homepage-general`（或自由组合父主题 8 个通用 Patterns）。
4. 进入「设置 → 阅读」，将“您的主页显示”设为“一个静态页面”，并指定该 `Home` 页面为主页。
5. 后续文案、图片、链接和模块顺序均由运营人员在 Gutenberg 编辑器内可视化修改，无需触碰 PHP 或原始 HTML。

### 4.2 WooCommerce 官方 Block 模板（Commerce Base）

优先使用 WooCommerce 官方 Block Theme 模板命名与包装器：

| 模板文件 | 用途 | 规范要点 |
|---|---|---|
| `templates/archive-product.html` | 商品总目录 | 兼容分类/标签/属性回退，不重复建多余分类模板 |
| `templates/single-product.html` | 商品详情页 | 完整支持简单商品、可变商品属性、加购、详情标签页与相关商品 |
| `templates/product-search-results.html` | 商品搜索结果 | 商品检索列表与空态 |
| `templates/page-cart.html` | 购物车页 | 必须使用官方 `woocommerce/page-content-wrapper` + `core/post-content` |
| `templates/page-checkout.html` | 结账页 | 必须使用官方 `woocommerce/page-content-wrapper` + `core/post-content` + `checkout-header` |
| `templates/order-confirmation.html` | 订单确认页 | 展示订单摘要、收货/账单信息与明细 |

#### 购物车与结账强制规则

- 必须包裹在 `woocommerce/page-content-wrapper` 中，并通过 `core/post-content` 渲染后台绑定的 Cart / Checkout 页面内容。
- 必须保留 WooCommerce Store Notices（`woocommerce/store-notices`）。
- 禁止将 `woocommerce/cart` 或 `woocommerce/checkout` 区块直接硬编码进模板替代 `core/post-content`。
- 结账页通过独立 `parts/checkout-header.html` 实现极简转化视觉（仅保留 Logo 与返回商店入口，移除干扰性营销与主导航），**不依赖 `/checkout/` 英文 Slug**。

### 4.3 Template Parts（公共结构部件）

| 部件文件 | 用途 | 说明 |
|---|---|---|
| `parts/header.html` | 主站导航头部 | Logo、主导航、搜索、Mini Cart（Cozy 自动在旁注入语言切换器） |
| `parts/header-minimal.html` | 精简通用头部 | 适用于营销落地页或聚焦流程 |
| `parts/footer.html` | 全站页脚 | 品牌简介、导航列、服务/政策链接、版权信息 |
| `parts/mini-cart.html` | 迷你购物车抽屉 | 遵循 WooCommerce 官方 `mini-cart` 模板部件结构 |
| `parts/checkout-header.html` | 结账专用极简头部 | 仅 Logo + 返回商店入口，专注结账转化 |

---

## 5. Patterns 体系与同步机制

### 5.1 8 个跨行业通用积木（Commerce Base）

| Pattern Slug（前缀 `commerce-base/`） | 用途 | 数据来源 |
|---|---|---|
| `commerce-base/hero-banner` | 首页主视觉 Banner | Gutenberg 原生区块 + Cozy 词典 |
| `commerce-base/category-grid` | 商品分类网格 | WooCommerce 商品分类区块 |
| `commerce-base/featured-products` | 推荐商品展示 | WooCommerce `Product Collection` |
| `commerce-base/new-arrivals` | 新品上架展示 | WooCommerce `Product Collection` |
| `commerce-base/product-benefits` | 商品卖点 / 服务保障 | Gutenberg 原生区块 + Cozy 词典 |
| `commerce-base/image-text` | 左图右文 / 品牌故事 | WordPress 媒体库 + 原生区块 |
| `commerce-base/promotional-banner` | 促销活动横幅 | Gutenberg 原生区块 + Cozy 词典 |
| `commerce-base/call-to-action` | 行动号召 CTA | Gutenberg 原生区块 + Cozy 词典 |

**强制要求**：
- 全部使用 WordPress / WooCommerce 原生可视化区块搭建，**严禁**整块封装成 `wp:html`。
- 依赖 WooCommerce 的 Patterns（如 `category-grid`、`featured-products`、`new-arrivals`）在 WooCommerce 未激活时必须自动隐藏/跳过注册。
- 所有展示文案保持简洁、无歧义，便于 Cozy 词典精确匹配实时翻译。

### 5.2 子主题 Pattern 组合（Commerce General）

- `commerce-general` 直接复用父主题的 8 个 Patterns，**不复制父主题基础 Pattern 源码**。
- 提供组合 Pattern `commerce-general/homepage-general`，优先使用 WordPress 原生 `<!-- wp:pattern {"slug":"commerce-base/..."} /-->` 引用机制拼装完整 B2C 首页。
- 允许新增 1–2 个通用品牌展示 Pattern（均使用 `commerce-general/` 唯一命名空间）。

### 5.3 四类复用机制的语义边界（严禁混用）

| 机制 | 存储位置与修改传播 | 适用场景 |
|---|---|---|
| **普通 Pattern**（Unsynced） | 插入页面后生成独立区块副本；后续升级主题 Pattern **不会**自动改动已插入页面 | 首页各营销积木、运营需按页自由改动的区块 |
| **Synced Pattern** | 存为 `wp_block`；修改一处，全站所有引用处同步更新 | 需要全站统一维护的公告条、售后说明块 |
| **Template Part** | 全站共享结构区域（支持 Site Editor 数据库覆写） | Header、Footer、Mini Cart、Checkout Header |
| **Template** | 控制页面整体布局骨架 | `page.html`、`single-product.html` 等 |

> 不得把普通 Pattern 当成“修改主题文件就能同步改旧页面”的动态组件系统。

---

## 6. 第一阶段边界与第二阶段规划

### 第一阶段明确不做（Out of Scope）

- 商业授权系统、在线自动更新服务器、付费订阅系统。
- 多行业 Demo 一键导入平台。
- Fashion / Beauty / Home / Electronics 等其他行业子主题。
- 语言路径前缀（`/en/` `/es/` `/zh/`）、hreflang / 多语言 Sitemap 等完整多语言 SEO 系统。
- 独立三语 Gutenberg 区块页面存储系统。
- 自定义商品管理系统或空的 `Commerce Core Plugin`。

### 第二阶段演进路线

| 领域 | 第二阶段目标 |
|---|---|
| 多语言 URL & SEO | `/en/`、`/es/`、`/zh/` 路径前缀、hreflang、Canonical、多语言 Sitemap、多语言 Meta & Schema、多语言 Slug |
| Gutenberg 多语言 | 完整独立多语言区块页面能力（保持同一商品 ID/SKU/库存/订单） |
| Cozy 插件增强 | 后台分类与属性可视化翻译输入框 |
| 平台扩展 | Commerce Fashion 等行业子主题、一键 Demo 导入、Commerce Core Plugin（收藏/对比等）、更多样式预设 |
