# MULTILINGUAL.md — Cozy Multi-Language 集成规范与源码审查报告

> **插件定位**：第一方独立多语言插件（独立代码、独立版本号、独立 Release ZIP）。  
> **源码审查来源**：`https://github.com/ilovethw3/cozy-home-wordpress-theme` → `plugins/cindynow-multilang/`（当前版本 **v2.1.0**，审查日期：2026-12-11）。  
> **核心底线**：**第一阶段不重构已有翻译数据结构，严格向后兼容已有翻译字段、词典 Option 与 Cookie 命名。**

---

## 1. 现有源码审查报告（`cindynow-multilang` v2.1.0）

### 1.1 文件清单与基本信息

| 项目 | 审查结果 |
|---|---|
| 插件名称 | `Cozy Multi-Language (EN / ES / 中文)` |
| 当前版本 | `2.1.0` |
| 主文件 | `plugins/cindynow-multilang/cindynow-multilang.php`（33,339 字节，897 行） |
| 内置词典 | `plugins/cindynow-multilang/includes/translations.php`（75,707 字节，715 行） |
| 切换器样式 | `plugins/cindynow-multilang/assets/switcher.css`（2,613 字节，123 行） |
| 说明文档 | `plugins/cindynow-multilang/readme.txt`（2,432 字节，44 行） |
| Text Domain | `cindynow-multilang` |
| 常量定义 | `CINDYNOW_ML_VERSION` (`2.1.0`)、`CINDYNOW_ML_COOKIE` (`cindynow_lang`)、`CINDYNOW_ML_CUSTOM_OPTION` (`cindynow_ml_custom_phrases`)、`CINDYNOW_ML_DIR`、`CINDYNOW_ML_URL` |

> **目录与 Slug 兼容提示**：v1.2 Monorepo 规划目录名为 `plugins/cozy-multi-language/`，而既有线上插件目录与主文件名为 `cindynow-multilang/cindynow-multilang.php`。在正式接入 P1-01 / P1-06 时，**必须保留现有全部数据库键名（Option / Post Meta / Cookie / Shortcode）不变**；若打包名调整为 `cozy-multi-language.zip`，需明确是全新安装还是兼容老站点无缝升级，禁止静默丢失已保存数据。

### 1.2 现有数据结构（严禁破坏）

#### A. 语言定义（`cindynow_ml_languages()`）

| 语言码 | 短标签 | 显示名 | WordPress Locale |
|---|---|---|---|
| `en`（默认） | `EN` | `English` | `en_US` |
| `es` | `ES` | `Español` | `es_ES` |
| `zh` | `中文` | `简体中文` | `zh_CN` |

#### B. Cookie 结构

- **键名**：`cindynow_lang`（常量 `CINDYNOW_ML_COOKIE`）
- **有效期**：30 天（`time() + 30 * DAY_IN_SECONDS`）
- **路径 / 域名 / 安全**：`COOKIEPATH ? COOKIEPATH : '/'`、`COOKIE_DOMAIN`、`secure = is_ssl()`、`httponly = false`
- **优先级**：`$_GET['lang']` > `$_COOKIE['cindynow_lang']` > 默认 `'en'`

#### C. WordPress Option（后台自定义短语词典）

- **Option Key**：`cindynow_ml_custom_phrases`（常量 `CINDYNOW_ML_CUSTOM_OPTION`）
- **管理入口**：`设置 → 多语言翻译`（Slug：`cindynow-multilang-settings`，权限：`manage_options`）
- **数据结构**：索引数组，每行为三语键值对（由 `sanitize_text_field()` 清理）：
  ```php
  array(
      array(
          'en' => 'Free Shipping Worldwide',
          'es' => 'Envío gratis a todo el mundo',
          'zh' => '全球免费配送',
      ),
  )
  ```
- **合并优先级**：后台自定义短语覆盖内置词典，最终按英文原文长度降序（`strlen($b) - strlen($a)`）排序匹配。

#### D. Post Meta 字段（商品 / 页面 / 文章手动翻译）

全部由编辑页 Metabox（ID：`cindynow_ml_metabox`）录入，保存时经 `wp_kses_post()` 清理，值为空时执行 `delete_post_meta()`：

| 内容类型 | 西班牙语（`es`）Meta Key | 简体中文（`zh`）Meta Key | 语义 |
|---|---|---|---|
| **商品（`product`）** | `_cindy_ml_es_name` | `_cindy_ml_zh_name` | 商品标题 |
| **商品（`product`）** | `_cindy_ml_es_short` | `_cindy_ml_zh_short` | 商品简短介绍 |
| **商品（`product`）** | `_cindy_ml_es_desc` | `_cindy_ml_zh_desc` | 商品详细描述（支持 HTML） |
| **页面 / 文章（`page` / `post`）** | `_cindy_ml_es_title` | `_cindy_ml_zh_title` | 页面或文章标题 |
| **页面 / 文章（`page` / `post`）** | `_cindy_ml_es_content` | `_cindy_ml_zh_content` | 页面或文章正文（支持 HTML） |

> 变体商品（`product_variation`）自动通过 `get_parent_id()` / `wp_get_post_parent_id()` 复用父商品名称翻译，不单独冗余存储。

#### E. 内置静态词典结构（`includes/translations.php` → `cindynow_ml_get_translations()`）

> **v2.1.0 清理规范**：已彻底移除所有老店 SKU 商品词典、老店分类词典、老店固定商业承诺文案（如美国运费 \$5.99、满 \$49 包邮、30 天退换正文、定制照片隐私政策正文）及 `Art Design (\d+)` 专项硬编码属性规则。默认运行路径仅保留跨行业通用 WordPress / WooCommerce UI 短语、基础页面标题与通用属性标签。

返回 5 个顶层分组（保留键名结构向后兼容）：
1. `products`：默认空数组；**已移除默认运行路径中的 SKU 词典回退查询**，商品翻译统一为 `_cindy_ml_*` Post Meta → 缺失时回退 WooCommerce 原文。
2. `categories`：默认空数组；分类翻译统一由 `term_meta`（`_cindy_ml_{lang}_{name|desc}`）→ 通用短语词典 → 原文解析。
3. `attributes`：仅保留跨行业通用属性名（`Size` / `Color` / `Material` / `Style` / `Design`），不再包含专项业务正则硬编码。
4. `pages`：仅保留标准页面标题（`about` / `contact` / `refund_returns` / `privacy-policy` / `shop` / `cart` / `checkout` / `my-account`），不包含任何写死的正文 HTML 或商业政策承诺。
5. `strings`：按 `'es'|'zh'` 索引 → 跨行业通用 WP/WC 界面与导航短语。主题、子主题及独立插件专属短语统一通过 `cozy_ml_registered_phrases` Filter 注册，并严格使用中性可编辑示例文案。

#### F. 短代码与全局标记

- 短代码：`[cindynow_lang_switcher]`
- 全局注入标记：`$GLOBALS['cindynow_ml_switcher_injected']`

---

### 1.3 现有全部 WordPress / WooCommerce Hooks 清单

| 阶段 / 模块 | Hook 名称 | 类型 | 优先级 | 作用与行为 |
|---|---|---|---|---|
| **语言切换与运费清理** | `wp_loaded` | Action | `20` | 识别前端 `?lang=xx`，写入 30 天 Cookie，清空 `WC()->session` 中全部 `shipping_for_package_*` 缓存，GET 请求 302 重定向到去除 `?lang` 的干净 URL |
| **前台 Locale 切换** | `determine_locale` | Filter | `99` | 前台（含前端 AJAX、`/wc/store/`、`/wc/blocks/`）切换为 `en_US` / `es_ES` / `zh_CN`；`wp-admin` 与普通 REST 请求保持原后台语言（中文） |
| **切换器资源** | `wp_enqueue_scripts` | Action | `30` | 加载 `assets/switcher.css` 与内联下拉开关脚本 `cindynow-multilang-js` |
| **切换器自动注入** | `render_block_woocommerce/mini-cart` | Filter | `20` | 前台在 `woocommerce/mini-cart` 区块前自动注入语言切换器并标记已注入 |
| **切换器兜底悬浮** | `wp_footer` | Action | `50` | 若页面未渲染 Mini Cart 区块，在右下角输出 `.cindy-lang-floating` 悬浮切换器 |
| **商品名称** | `woocommerce_product_get_name` | Filter | `20` | 商品与变体名称翻译（手动 `_cindy_ml_*` Post Meta > WooCommerce 原文） |
| **变体名称** | `woocommerce_product_variation_get_name` | Filter | `20` | 按父商品 ID 获取翻译名称 |
| **商品标题** | `woocommerce_product_title` | Filter | `20` | 覆盖商品展示标题 |
| **购物车商品名** | `woocommerce_cart_item_name` | Filter | `20` | 翻译购物车/Mini Cart 中的商品名称（保留 `<a>` 链接包装） |
| **商品摘要** | `get_the_excerpt` | Filter | `20` | 针对 `product` 类型返回 `short` 翻译 |
| **商品简短描述** | `woocommerce_product_get_short_description` / `woocommerce_short_description` | Filter | `20` | 返回 `short` 翻译（后者附带 `wpautop`） |
| **商品详情描述** | `woocommerce_product_get_description` | Filter | `20` | 返回 `desc` 翻译 |
| **加购按钮文案** | `woocommerce_product_single_add_to_cart_text` | Filter | `50` | 针对 `es`/`zh` 返回本地化加购按钮文字 |
| **页面/文章/商品标题** | `the_title` | Filter | `20` | 分流处理 `product`、`product_variation`、`page`、`post` |
| **页面/文章/商品正文** | `the_content` | Filter | `25` | 优先级：手动 Meta → 内置 `pages[slug]` 全文/局部替换 → `cindynow_ml_translate_html()` |
| **Gutenberg 区块渲染** | `render_block` | Filter | `25` | 对 17 类区块执行 `cindynow_ml_translate_html()`（见下表） |
| **单品附加区缓冲** | `woocommerce_after_add_to_cart_form` | Action | `20` & `30` | 通过 `ob_start` / `ob_get_clean` 对主题挂载的卖点区进行词典翻译 |
| **分类与属性术语** | `get_term` | Filter | `20` | 克隆 `WP_Term` 翻译 `product_cat` 与 `pa_size`、`pa_design` |
| **属性名与变体选项** | `woocommerce_attribute_label` / `woocommerce_variation_option_name` | Filter | `20` | 调用 `cindynow_ml_translate_attribute_value()` |
| **运费方式名称** | `woocommerce_package_rates` | Filter | `20` | 调用 `set_label(cindynow_ml_translate_html(...))` |
| **支付网关与 COD** | `woocommerce_gateway_title` / `woocommerce_gateway_description` / `option_woocommerce_cod_settings` | Filter | `20` | 翻译支付方式标题、说明及货到付款设置文案 |
| **后台编辑与设置** | `add_meta_boxes` / `save_post` / `admin_menu` | Action | `10` | 渲染并安全保存三语 Metabox，注册“设置 → 多语言翻译”词典页 |

> 当前 `render_block` 白名单（17 个区块）：`core/template-part`、`core/navigation`、`core/navigation-link`、`core/html`、`core/paragraph`、`core/heading`、`core/list`、`core/button`、`core/buttons`、`core/search`、`core/shortcode`、`core/query-title`、`core/post-excerpt`、`core/post-terms`、`woocommerce/product-collection`、`woocommerce/add-to-cart-form`、`woocommerce/product-meta`。

### 1.4 P1-06 源码加固落地清单（全部 7 项已实现，v2.2.0）

在不破坏任何已有数据库键名（`_cindy_ml_*`、`cindynow_ml_custom_phrases`、`cindynow_lang`、`[cindynow_lang_switcher]`）的前提下，P1-06 已完成以下 7 项核心加固：

1. **HTML 文本节点安全翻译与防嵌套重复扫描**：升级 `cindynow_ml_translate_html()` 为 HTML Token 解析器，跳过 `<script>` / `<style>` / `href` / `src` / `class` / `id` / `data-*` JSON 及纯数字/价格/SKU，仅翻译可见文本节点与 `placeholder` / `aria-label` 安全属性，并规范化旧词典 `>Text<` 键名；同时将 `render_block` 目标收敛至叶子区块，消除父子嵌套区块多次重复扫描。
2. **公开主题短语扩展接口（`cozy_ml_registered_phrases` Filter）**：在 `cindynow_ml_get_string_map()` 中新增 `apply_filters('cozy_ml_registered_phrases', array(), $lang)`，优先级严格为 **后台自定义短语 > 主题/子主题注册短语 > 插件内置词典**。`Commerce Base` 与 `Commerce General` 仅通过 WordPress 核心 `add_filter()` 注册自身短语，零 Cozy 函数硬依赖。
3. **显式页面翻译模式（`_cindy_ml_translation_mode`）**：新增可选后向兼容字段（`field-translation` | `block-dictionary` | 空为自动：静态首页自动走 `block-dictionary`，普通页面走 `field-translation`），在页面编辑页 Metabox 可视化选择，彻底避免同页双机制冲突。
4. **全量 `pa_*` 商品属性与自定义分类词典回退**：将 `get_term` 属性过滤由硬编码 `pa_size` / `pa_design` 扩展为任意 `pa_*` 分类法，且 `product_cat` 与属性翻译均支持回退至 `cindynow_ml_get_string_map()` 统一词典。
5. **切换器语义令牌适配与移动端结账避让**：`assets/switcher.css` 优先消费 `--wp--preset--color--*` 语义令牌并保留 `--cozy-*` 回退；移动端悬浮切换器定位于左下角，避免遮挡结账表单下拉框。
6. **短代码去重与缓存隔离响应头**：`[cindynow_lang_switcher]` 置位 `$GLOBALS['cindynow_ml_switcher_injected'] = true` 防止重复生成悬浮球；前端响应自动发送 `Vary: Cookie` 与 `X-Cozy-Lang: <en|es|zh>`，`?lang=` 切换重定向强制 `Cache-Control: private, no-store`。
7. **版本基线对齐**：升级至 `v2.2.0`（Requires WP 6.9+, PHP 8.3+），与 Commerce Platform 第一阶段基线完全对齐。

---

## 2. 三类翻译来源职责划分

| 内容类型 | 翻译方式 | 管理位置 |
|---|---|---|
| WordPress 系统文字 | 官方语言包（`.mo` / `.l10n.php`） | WordPress i18n |
| WooCommerce 系统文字 | 官方语言包 | WooCommerce |
| 主题 UI 文字 | 标准 Text Domain（`commerce-base` / `commerce-general`） | 主题 `languages/` |
| Cozy 后台界面文字 | 插件自身机制（后台始终保持中文） | Cozy Multi-Language |
| 商品名称 / 简介 / 详情 | 独立三语字段（`_cindy_ml_*`） | WooCommerce 商品编辑页 |
| 普通页面内容 | 独立三语字段（`field-translation` 模式） | WordPress 页面编辑页 |
| 文章内容 | 独立三语字段（`field-translation` 模式） | WordPress 文章编辑页 |
| 首页营销文案 | 词典前台实时翻译（`block-dictionary` 模式） | Cozy Phrase Dictionary |
| Gutenberg Pattern 文案 | 词典前台实时翻译 | Cozy Phrase Dictionary |
| 商品分类及属性 | 现有词典过滤（第一阶段）→ 可视化字段（第二阶段） | Cozy Multi-Language |
| 未来行业专属短语 | 通过稳定 Filter 接口注册至统一词典 | 行业子主题 → Cozy |

---

## 3. 第一阶段 Gutenberg 多语言方案

第一阶段采用：**单套 Gutenberg 原生区块布局 + Cozy 短语词典 + 前台渲染过滤实时翻译**。

### 3.1 页面翻译模式约定

| 模式标识 | 适用页面 | 运行规则 |
|---|---|---|
| `block-dictionary` | 静态首页（Home）、营销落地页 | 只维护一份原生 Gutenberg 区块结构；前台按 `render_block` 词典实时翻译可见文案，绝不修改数据库原始区块内容 |
| `field-translation` | 普通文本页（关于我们、退换货、隐私政策等）、博客文章 | 优先读取 `_cindy_ml_{lang}_title` 与 `_cindy_ml_{lang}_content` 手动三语字段；未填写时回退原始语言 |

### 3.2 前台渲染安全约束

1. 仅在前台渲染阶段翻译，**严禁改写数据库**中的 Gutenberg 原始区块标记。
2. 仅处理允许翻译的可见文本及明确白名单属性（如按钮/搜索占位符 `placeholder`、`aria-label` 等）。
3. **严禁翻译** URL、CSS Class、HTML 标签名、Block ID、SKU、价格数字与库存数量。
4. 避免嵌套区块重复替换；对存在歧义的短语避免注册为全局短词替换，优先使用完整短语精确匹配。
5. 保留原始 HTML 结构与安全转义；译文缺失时自动回退原文。

---

## 4. 语言切换、动态请求与缓存隔离规范

### 4.1 语言切换标准流程（第一阶段 Cookie 模式）

```text
用户点击语言选项 → 访问 ?lang=en|es|zh → 验证白名单 → 写入 30 天 cindynow_lang Cookie
→ 清理 WC()->session 中 shipping_for_package_* 运费缓存 → HTTP 302 重定向到不含 ?lang 的干净 URL
→ 下次请求服务端读取 Cookie → determine_locale 切换前台语言包 → 渲染对应语言内容
```

- 后台管理界面（`wp-admin`）始终保持中文不变。
- 商品 ID、SKU、库存、购物车与订单底层数据不受任何影响。

### 4.2 WooCommerce 动态请求兼容范围（P1-06 必测）

- 普通页面、商品详情页、商品分类/归档页
- WooCommerce AJAX（加入购物车、更新数量等）
- Mini Cart 与 Cart Fragments
- Store API（`/wc/store/*`）与 Blocks REST API（`/wc/blocks/*`）
- Cart 页面、Checkout 页面与结账动态刷新
- 运费计算与切换语言后的运费缓存自动清理

**验收底线**：切换语言绝不可导致购物车清空、商品数量错乱、价格或库存异常、结账界面回退中文、或 AJAX/REST 返回语言与当前页面不一致。

### 4.3 缓存隔离硬性要求

因为第一阶段三种语言共用同一个干净 URL，内容由 `cindynow_lang` Cookie 决定：
- 插件在前台自动下发 `Vary: Cookie` 与 `X-Cozy-Lang: <en|es|zh>`，并对 `?lang=xx` 切换请求强制下发 `Cache-Control: private, no-store`。
- 任何页面缓存（Nginx FastCGI Cache / 插件全页缓存 / CDN）**必须将 `$cookie_cindynow_lang` 纳入缓存键**，例如 Nginx FastCGI Cache 推荐配置：
  ```nginx
  fastcgi_cache_key "$scheme$request_method$host$request_uri$cookie_cindynow_lang";
  ```
- 严禁把中文缓存页面错误返回给英文/西班牙语访客。
- Cart / Checkout / My Account / 动态 REST 请求严格遵守 WooCommerce 禁缓存规则。
- 第一阶段必须在缓存/交叉访问状态下执行 EN / ES / ZH 连续交叉验证。

---

## 5. 插件与主题接口边界及源码管理策略

### 5.1 主题与插件边界

- **主题职责**：所有静态界面文案走标准 WP i18n（`commerce-base` / `commerce-general`）；不写 Cookie、不写语言切换逻辑、不直接访问 `_cindy_ml_*` 或 `cindynow_ml_custom_phrases`。
- **插件职责**：统一承接语言状态、Locale、翻译字段、词典、渲染翻译、动态请求上下文与切换器 UI。
- **子主题短语扩展**：未来 `commerce-fashion`、`commerce-beauty` 等子主题通过插件提供的稳定词典过滤接口声明自身短语，严禁各子主题自建多语言机制。

### 5.2 源码单一真相源约定（P1-01 已确认落地）

- 经项目负责人确认：已从 `ilovethw3/cozy-home-wordpress-theme`（`plugins/cindynow-multilang/` v2.1.0）一次性迁入至本仓库 `plugins/cozy-multi-language/`（主文件 `cozy-multi-language.php`），**本 Monorepo 即为后续唯一维护主干，旧仓库中插件代码不再继续维护**，杜绝双份漂移。
- 迁入时完整保留全部既有常量、函数、Post Meta（`_cindy_ml_*`）、Option（`cindynow_ml_custom_phrases`）、Cookie（`cindynow_lang`）与短代码（`[cindynow_lang_switcher]`），确保数据零破坏。

---

## 6. 第二阶段多语言 URL 与 SEO 升级（P2-01 & P2-02 已落地，v3.0.0）

`Cozy Multi-Language v3.0.0` 已在保持旧数据结构与 Cookie 100% 兼容的前提下，通过模块化 `includes/routing.php` 与 `includes/seo.php` 落地完整多语言 URL 与 SEO 能力：

- **语言路径前缀路由（`includes/routing.php`）**：
  - 支持 `/en/`、`/es/`、`/zh/` 独立可索引 URL（后台 `设置 → 多语言翻译` 可在 `prefix` 路径前缀模式与 `cookie` 兼容模式间自由切换）。
  - 请求进入时提前识别并透明剥离语言前缀，让 WordPress 与 WooCommerce 所有原生端点（商品、分类、购物车、结账、`order-received`、分页、搜索）零脆弱重写规则直接原生解析，同时自动同步 30 天 `cindynow_lang` Cookie 与清理 `shipping_for_package_*` 运费缓存，确保 `/wp-json/wc/store/` 与 AJAX 动态请求语言一致。
  - 访问无前缀旧链接（如 `/` 或 `/shop/`）或 `?lang=xx` 时自动 302 跳转至对应 `/en/` `/es/` `/zh/` 路径，绝不拦截 `wp-admin`、`wp-json`、`wc-ajax`、`?add-to-cart=` 或静态资源。
- **多语言 SEO 体系（`includes/seo.php`）**：
  - 自动输出 `hreflang="en"`、`es`、`zh-Hans`、`x-default`（自动跳过 404 / 搜索 / 购物车 / 结账 / 账户页）。
  - 按语言自引用 `<link rel="canonical">`（兼容 WP Core 与 Yoast SEO `wpseo_canonical` / `wpseo_opengraph_url` / `wpseo_locale`）。
  - 多语言 Meta Description 与多语言商品 JSON-LD 结构化数据（`woocommerce_structured_data_product` + `wpseo_schema_graph`，保持三语共用同一 SKU、价格与库存）。
- **独立多语言 XML Sitemap 索引**（`/cozy-sitemap.xml` 及 `/cozy-sitemap-en.xml` / `-es.xml` / `-zh.xml`，内置 `xhtml:link` 多语互指），并自动写入虚拟 `robots.txt`。
- **商品分类与全量 `pa_*` 属性可视化翻译（P2-03 已落地，v3.1.0，`includes/taxonomy-meta.php`）**：
  - 在 `product_cat`、`product_tag` 及所有 WooCommerce 全局属性 `pa_*` 的后台新建/编辑页直接渲染 ES / ZH 名称与描述输入框（存 `term_meta`：`_cindy_ml_{es|zh}_name`、`_cindy_ml_{es|zh}_desc`），并在列表页增加 `多语言（ES / 中文）` 状态列。
  - 在 `设置 → 多语言翻译` 中提供全局属性名可视化对照表（`cindynow_ml_attribute_labels`），优先级严格为 **后台可视化填写 > 内置词典 > 自定义/主题短语 > 默认英文**。
- **独立多语言 Gutenberg 区块页面模式（P2-04 已落地，v3.2.0，`includes/block-pages.php`）**：
  - 在 `field-translation` 与 `block-dictionary` 基础上新增第三种模式 `block-independent`，支持为单页绑定独立 ES / ZH 原生 Gutenberg 页面（`_cindy_ml_linked_page_es` / `_cindy_ml_linked_page_zh`），后台提供“一键克隆为西语/中文独立区块页”与可视化编辑跳转入口；前台在 `do_blocks` 之前无缝替换原生区块流并自动防重复词典改写，同时从 XML Sitemap 中排除克隆副本避免重复收录。

---

## 7. v2.1.0（Cozy Multi-Language `v3.4.0`）原生 PHP 模块化结构与单向依赖契约

主入口 `plugins/cozy-multi-language/cozy-multi-language.php` 保持轻薄引导（仅定义版本/Cookie/Option/路径常量并按拓扑顺序加载模块），全部能力按严格单向依赖（DAG Layer 0 → Layer 4）划分为 12 个原生 PHP 模块（`translations.php`、`context.php`、`visibility.php`、`dictionary.php`、`routing.php`、`taxonomy-meta.php`、`block-pages.php`、`woocommerce.php`、`content.php`、`seo.php`、`switcher.php`、`admin-ui.php`）。详见 [ARCHITECTURE.md](./ARCHITECTURE.md) 第 3.4 节模块依赖表；`scripts/qa-check.sh` 静态门禁自动校验 0 循环依赖、0 下层反向调用上层。

---

## 8. v2.1.0 内容可见性、功能页全链路防护与独立译页生命周期

### 8.1 三大独立守门接口（`includes/visibility.php`）

正文、标题、摘要、面包屑、SEO Meta、OpenGraph、JSON-LD 与 XML Sitemap 全部统一调用以下三个职责独立的守门接口：

1. **`cindynow_ml_can_render_translation($post, $lang)`**：准确区分未登录访客、已输入正确密码访客、管理员/授权编辑预览；源页未通过 `post_password_required()` 或处于非公开状态时禁止泄露译文（完整保留 WordPress 密码输入表单）；`block-independent` 关联译页仅在译页为 `publish`、无密码且非被动受限时才对普通访客生效。
2. **`cindynow_ml_is_indexable_content($post)`**：严格判断公开 SEO 索引资格（与当前登录管理员身份无关）；草稿、私密、受密码保护、内部关联译页、被动受限译页及交易功能页（Cart / Checkout / My Account）即使由管理员登录访问也绝不输出到公开 Sitemap、SEO 摘要或 JSON-LD。**Shop 商店页仍允许正常公开索引。**
3. **`cindynow_ml_is_protected_functional_page($post_id)`**：按顺序无英文 Slug 依赖识别受保护功能页：① WooCommerce 官方配置页面 ID（`cart` / `checkout` / `myaccount` / `shop`）；② 原生功能区块与原始 `post_content` 短代码文本匹配（不依赖插件激活状态）；③ 递归检查同步 Pattern（`core/block`，含循环检测、深度上限与异常保守保护）；④ 扩展 Filter `cozy_ml_is_protected_functional_page`。受保护功能页在后台隐藏正文替换与独立译页绑定控件、`save_post`/克隆/绑定/前台 `the_content` 全链路硬拦截（保留已有历史翻译字段不删，但运行期绝不覆盖正文）。

### 8.2 独立区块译页约束、生命周期与权限继承（`includes/block-pages.php`）

- **唯一性约束**：强制“单源页、单语言、单译页”，拒绝自身引用、循环关联、多层关联、多源共用同一译页、同页跨语种复用及绑定功能页，保存前严格校验源页与目标页编辑权限及页面类型。
- **克隆与双向维护**：一键克隆默认创建为 `draft` 并防重复提交；解绑/替换/切换模式时保留译页原有发布状态并在后台明确通知管理员，且不误删已被其他有效关联复用的反向 Meta；移入回收站自动解除有效关联，从回收站恢复时默认恢复为普通 `draft` 且不覆盖源页新绑定。
- **权限继承与被动受限**：内部关联译页公开访问权限不得高于源页面；源页面变为草稿、私密、密码保护、移入回收站或永久删除时，自动触发保守被动受限（`_cindy_ml_variant_restricted = '1'`），未经管理员显式确认不得自动恢复独立公开访问与索引，全覆盖直接访问（404）、站内搜索、公开 REST（集合与单条）、WordPress 原生 Sitemap、Cozy Sitemap 与 Yoast Sitemap。
- **直接访问 302 禁缓存跳转**：普通访客直接访问有效已发布内部译页固定链接时，经权限校验后以 **HTTP 302 + `Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0`** 跳转至源页规范语言 URL（覆盖 Prefix 与 Cookie 双模式并防循环）；管理员编辑与合法预览保留原行为。
- **只读异常检测**：`cindynow_ml_detect_block_page_anomalies()` 仅做只读诊断并在后台展示，未经确认不批量修改历史数据。

---

## 9. v2.1.0 全量 JSON 词典管理、并发互斥与写入一致性

- **向后兼容存储与独立保存边界**：
  - 严格保留 `cindynow_ml_custom_phrases` Option 名称与原有数组格式（写入时设置 `autoload = false` 控制大词典内存开销）。
  - 新增独立元信息 Option `cindynow_ml_custom_phrases_meta`（`revision`、SHA-256 `checksum`、`tx_state`、`pending_rev`、`pending_sum`）与最近一次有效快照 Option `cindynow_ml_custom_phrases_snapshot`（`autoload = false`）。
  - 后台 `设置 → 多语言翻译` 将 **URL 路由模式**、**商品属性名称翻译**、**自定义短语词典** 拆分为三个完全独立的保存表单与 Nonce 边界，互不覆盖。
- **全量 JSON 提交与校验**：前端无论处于搜索过滤或分页状态，均序列化提交完整词典集合与 `schema_version`、`revision`、`expected_count`、`confirm_empty`；后端严格校验权限、Nonce、UTF-8、JSON 结构、条数一致、英文键去重、空词典覆盖二次确认及 `post_max_size` 截断空提交检测。
- **真实并发原子保护与中途异常恢复**：
  - 通过 WordPress 官方 `add_option('cindynow_ml_custom_phrases_lock', ..., '', false)` 利用 `option_name` 唯一索引实现真实并发互斥，支持过期锁自动恢复与 `finally` 安全释放。
  - 采用“写前快照 → Write-Ahead Intent（`tx_state = 'preparing'`）→ 写词典与 SHA-256 读回校验 → 提交新 `revision`”协议；若写入中途异常中断，下次持锁对账自动推进 `revision`，防止词典已变而旧 `revision` 仍有效。
  - **导入与快照恢复均严格基于当前数据库 `revision` 执行并发校验并生成递增新版本**，绝不回退版本号；后台提供搜索、分页、单条增删改、JSON 导出备份、导入前预览（带大小限制与合并/覆盖选项）及一键快照恢复。

---

## 10. v2.1.0 扁平分片多语言 Sitemap 与分页 Canonical / hreflang

- **Google 协议扁平分片 Sitemap（`includes/seo.php`）**：
  - 默认分片容量严格为 **500 条/分片**（`CINDYNOW_ML_SITEMAP_SHARD_SIZE`，稳定 `ID ASC` / `term_id ASC` 数据库级分页查询，严禁一次载入全库内容进内存）。
  - **严禁嵌套 Sitemap Index**：`/cozy-sitemap.xml` 与 Yoast `/sitemap_index.xml` 均直接列出具体叶子 `<urlset>` 分片文件（Prefix 模式为 `/cozy-sitemap-{en|es|zh}-{core|product|page|post|product_cat|product_tag}-{shard}.xml`；Cookie 模式仅列出共享规范地址 `/cozy-sitemap-default-{type}-{shard}.xml`，绝不生成虚假三语索引）。原有 `/cozy-sitemap-{en|es|zh}.xml` 作为独立兼容入口保留（仅 Prefix 模式有效，不嵌套进任何索引）。
  - **真实 `lastmod` 与 O(1) 缓存失效**：综合源文 `post_modified_gmt`、翻译元数据修改时间 `_cindy_ml_modified_gmt` 及 `block-independent` 有效已发布译页修改时间，无法可靠确定时省略 `<lastmod>`（不再用 `gmdate('c')` 伪造）。通过递增 `cindynow_ml_sitemap_cache_version` 在内容/术语增删改、模式切换、关联变更及词典变更时即时失效全部缓存，并同步清理 Yoast 缓存。
- **分页 Canonical / hreflang 与双模式双态闭环**：
  - 商店（`/shop/page/N/`）、商品分类、商品标签、文章/博客归档分页均保留完整 `/page/N/` 路径。
  - **Prefix 模式**：三语独立 URL、严格唯一 `<link rel="canonical">`（Yoast 启用与停用双态均保证零重复）及分页三语 `hreflang` 互指。
  - **Cookie 模式**：共用无前缀规范 URL（保留 `/page/N/`）、零虚假 `hreflang`、零虚假多语言 Sitemap 分片。
