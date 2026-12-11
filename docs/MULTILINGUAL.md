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

返回 5 个顶层分组：
1. `products`：按商品 `_sku` 索引 → `['es'|'zh']['name'|'short'|'desc']`（当前含 Cozy Home 示范 SKU）。
2. `categories`：按 `product_cat` 的 `slug` 索引 → `['es'|'zh']['name'|'desc']`。
3. `attributes`：按属性名/属性值英文原串索引 → `['es'|'zh']`（另含 `Art Design (\d+)` 正则回退）。
4. `pages`：按页面 `post_name`（slug）索引 → `['es'|'zh']['title'|'content'|'replacements']`。
5. `strings`：按 `'es'|'zh'` 索引 → `array( $source_en => $translated )`。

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
| **商品名称** | `woocommerce_product_get_name` | Filter | `20` | 商品与变体名称翻译（手动 Meta > SKU 词典 > 原文） |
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

### 1.4 源码审查发现的集成风险与 P1-06 加固清单

以下为审查真实源码后识别出的 7 项具体风险，**第一阶段（P1-06）在不破坏已有数据结构的前提下逐项加固**：

1. **`strtr()` 裸 HTML 替换风险**：`cindynow_ml_translate_html()` 当前直接对整段区块 HTML 做 `strtr()`，可能误伤 HTML 属性值（如 `alt`、URL、CSS 类名、Interactivity API `data-wp-context` JSON），且在父子嵌套区块（如 `core/template-part` 包裹 `core/navigation` 再包裹 `core/navigation-link`、`core/buttons` 包裹 `core/button`）中会被多次重复执行。**加固方案**：引入 HTML 文本节点安全遍历（仅翻译可见文本节点与白名单文本属性，跳过 `<script>`/`<style>`/属性/URL/SKU/价格），并去重避免嵌套重复翻译。
2. **缺少子主题词典扩展 Filter**：`cindynow_ml_get_string_map()` 目前仅读取 `includes/translations.php` 和 `cindynow_ml_custom_phrases`。**加固方案**：增加标准过滤钩子（如 `apply_filters('cindynow_ml_registered_phrases', $phrases, $lang)`），允许 `Commerce Base`、`Commerce General` 及未来行业子主题在不修改插件源码的情况下注册默认词典短语（优先级：后台自定义短语 > 子主题扩展短语 > 插件内置词典）。
3. **页面翻译模式缺乏显式区分**：目前 `the_content` 与 `render_block` 对同一页面可能同时介入。**加固方案**：支持最小可选页面模式标记（`_cindy_ml_translation_mode`，取值 `field-translation` | `block-dictionary`，默认智能向后兼容：有手动 `_cindy_ml_{lang}_content` 时按 `field-translation`，首页与营销落地页明确设为 `block-dictionary`）。
4. **分类与属性硬编码范围过窄**：`get_term` 当前仅放行 `pa_size` 与 `pa_design`，对未来行业（如颜色 `pa_color`、材质 `pa_material`）不生效。**加固方案**：扩展为任意以 `pa_` 开头的 WooCommerce 属性分类法均走词典匹配（命中才替换，未命中保持原值）。
5. **切换器样式耦合旧主题变量**：`assets/switcher.css` 使用 `--cozy-ivory`、`--cozy-sand`、`--cozy-espresso`、`--cozy-terracotta`、`--cozy-oat`。**加固方案**：改为优先读取 `var(--wp--preset--color--surface, var(--cozy-ivory, #FFFDF9))` 等主题语义令牌并保留旧变量回退，既适配 Commerce Platform 全系子主题，又兼容 Cozy Home 旧站。
6. **短代码未标记已注入状态**：`[cindynow_lang_switcher]` 回调未设置 `$GLOBALS['cindynow_ml_switcher_injected'] = true`，若页面用短代码放置切换器且没有 Mini Cart，仍会多出一个右下角悬浮按钮。**加固方案**：在短代码输出时置位该标记；并核查 `page-checkout.html`（无 Mini Cart）上语言切换器的位置策略。
7. **内置词典包含旧演示站商品数据**：`includes/translations.php` 中含 Cozy Home 演示 SKU 与页面文案及 `Why Shop With ...` 硬编码正则。**加固方案**：保留兼容结构或将通用电商短语与站点示例数据分层，避免污染通用商业站点，同时不破坏原有演示站兼容。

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
- 任何页面缓存（Nginx FastCGI Cache / 插件全页缓存 / CDN）**必须将 `cindynow_lang` Cookie 纳入缓存键（Cache Key / Vary）**，或按语言 Cookie 隔离缓存。
- 严禁把中文缓存页面错误返回给英文/西班牙语访客。
- Cart / Checkout / My Account / 动态 REST 请求严格遵守 WooCommerce 禁缓存规则。
- 第一阶段必须在缓存开启状态下执行 EN / ES / ZH 交叉并发访问验证。

---

## 5. 插件与主题接口边界及源码管理策略

### 5.1 主题与插件边界

- **主题职责**：所有静态界面文案走标准 WP i18n（`commerce-base` / `commerce-general`）；不写 Cookie、不写语言切换逻辑、不直接访问 `_cindy_ml_*` 或 `cindynow_ml_custom_phrases`。
- **插件职责**：统一承接语言状态、Locale、翻译字段、词典、渲染翻译、动态请求上下文与切换器 UI。
- **子主题短语扩展**：未来 `commerce-fashion`、`commerce-beauty` 等子主题通过插件提供的稳定词典过滤接口声明自身短语，严禁各子主题自建多语言机制。

### 5.2 源码单一真相源约定（防止双份维护）

- 现有插件位于 `ilovethw3/cozy-home-wordpress-theme` 仓库的 `plugins/cindynow-multilang/` 目录。
- 遵循 v1.2 第 6 章规范：**不允许直接复制一份代码并长期同时维护两个漂移版本**。
- 进入 P1-01 / P1-06 前需与项目负责人确认以下两种管理方式之一：
  1. **推荐方案 A（独立仓库 + Git Submodule）**：将 `cindynow-multilang` 抽离为独立插件 Git 仓库，`commerce-platform/plugins/cozy-multi-language/` 通过 Git Submodule 引入。
  2. **备选方案 B（以本 Monorepo 为唯一新上游）**：将 v2.1.0 导入 `commerce-platform/plugins/cozy-multi-language/` 作为 v2.2+ 唯一维护主干，旧仓库中插件目录标记归档不再独立修改。

---

## 6. 第一阶段 SEO 限制与第二阶段演进

- **第一阶段（Cookie 模式）已知限制**：三语共用同一 URL，不保证搜索引擎按语言分别收录，暂不建设 `hreflang` 与三套语言 Sitemap。
- **第二阶段升级目标**：启用 `/en/`、`/es/`、`/zh/` 路径前缀、`hreflang`、`Canonical`、多语言 Sitemap、多语言 Meta Title/Description、商品结构化数据、多语言 Slug，并与既有 Cookie 体验平滑兼容；底层仍坚持**一份商品 ID、SKU、库存与订单**。
