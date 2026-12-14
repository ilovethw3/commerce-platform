# DATA-OWNERSHIP.md — 数据归属与隔离边界规范

> **核心原则**：**业务数据、翻译数据、展示结构三者严格分离。**  
> 每一类数据在系统中只能有唯一归属方，严禁越权读写或重复存储。

---

## 1. 权威数据归属矩阵

| 数据类别 | 具体数据内容 | 唯一归属方 | 存储机制 / 备注 |
|---|---|---|---|
| **电商核心业务** | 商品名称、SKU、价格、促销价、库存、状态 | **WooCommerce** | WP Posts (`product`) + WooCommerce HPOS/Lookup Tables |
| **商品规格变体** | 商品变体、变体 SKU、变体库存与价格 | **WooCommerce** | `product_variation` 与官方属性体系 |
| **商品分类与属性** | `product_cat`、`product_tag`、`pa_*` 属性术语 | **WooCommerce** | WordPress Taxonomies |
| **交易与履约** | 购物车、结账会话、订单、优惠券、税费、运费、客户数据 | **WooCommerce** | WooCommerce Session / Orders / HPOS |
| **媒体资源** | 商品主图、相册、横幅图片、品牌配图 | **WordPress 媒体库** | `attachment` + `wp-content/uploads/` |
| **商品三语翻译** | 商品名称、简短介绍、详细描述的 ES / ZH 译文 | **Cozy Multi-Language** | Post Meta `_cindy_ml_{es\|zh}_{name\|short\|desc}` → 缺失时回退 WooCommerce 原文（v2.1.0 起移除内置 SKU 词典回退） |
| **页面 / 文章三语翻译** | 页面与文章标题、正文的 ES / ZH 译文 | **Cozy Multi-Language** | Post Meta `_cindy_ml_{es\|zh}_{title\|content}`（或 `block-independent` 独立译页）+ 基础页面标题回退（严禁内置写死商业政策正文） |
| **营销文案与词典翻译** | 首页 Gutenberg 文案、导航/页脚/促销短语译文 | **Cozy Multi-Language** | WP Option `cindynow_ml_custom_phrases` + 内置短语词典 + 扩展 Filter |
| **语言选择状态** | 用户前台当前语言偏好 | **Cozy Multi-Language** | 浏览器 Cookie `cindynow_lang`（30 天） |
| **首页与普通页面内容** | 首页原始单套 Gutenberg 区块结构、普通页面/文章正文 | **WordPress 页面内容** | `wp_posts.post_content`（不保存三份独立首页区块） |
| **站点基础配置** | 网站标题、Logo、站点图标、导航菜单、静态首页绑定 | **WordPress Core** | `wp_options` / `wp_navigation` |
| **主题模板与默认样式** | `templates/*.html`、`parts/*.html`、`patterns/*`、`theme.json` | **Theme（Base / 子主题）** | 版本化主题文件（Git 管理） |
| **用户可视化定制覆盖** | 运营/管理员在 Site Editor 中保存的模板与全局样式改动 | **WordPress 数据库** | `wp_template`、`wp_template_part`、`wp_global_styles` |

---

## 2. 严格禁止事项

1. **禁止主题与插件硬编码业务、老店数据及具体商业承诺**：
   - 不允许在主题 PHP、HTML 模板、Pattern 或插件默认运行代码中写死真实店铺名称、固定商品 ID/SKU、固定分类 ID、固定导航菜单 ID、不可编辑的静态商品价格/库存，以及具体商业承诺（如固定运费金额、满额包邮门槛、固定发货时效或固定退换货天数）。
   - 站点名称统一使用 `core/site-title` / `get_bloginfo('name')`，Logo 使用 `core/site-logo`，导航使用 `core/navigation`；Pattern 与默认短语仅使用中性可编辑示例文案。
2. **禁止多语言复制商品或订单**：
   - 英语、西班牙语、简体中文永远指向**同一个 WooCommerce 商品 ID、同一 SKU、同一份实时库存与同一套订单体系**。
   - 禁止通过复制 `product` 文章的方式实现多语言。
3. **禁止直接操作数据库底层表**：
   - 主题与插件必须通过 WordPress / WooCommerce 官方函数（`wc_get_product()`、`get_post_meta()`、`update_option()` 等）访问数据，严禁编写绕过 API 的原始 SQL 直接修改 `wp_posts`、`wp_wc_*` 等业务表。
4. **禁止主题直接读写 Cozy 私有存储**：
   - `Commerce Base` 与任何子主题**不得**直接 `get_post_meta($id, '_cindy_ml_*')`、`get_option('cindynow_ml_custom_phrases')` 或读取 `$_COOKIE['cindynow_lang']`。
   - 主题只负责使用标准 WordPress i18n 接口（`__()` / `_e()` / `esc_html__()`）与清晰可翻译的区块文案。
5. **禁止改写原始 Gutenberg 区块内容**：
   - Cozy 在前台渲染阶段执行实时短语翻译，**严禁**将翻译后的文案反向写回 `wp_posts.post_content`。

---

## 3. 组件停用与切换安全保证

| 操作场景 | 数据完整性保证 |
|---|---|
| **停用 Cozy Multi-Language** | WordPress 原始内容、WooCommerce 商品/库存/订单、以及已保存的 `_cindy_ml_*` 与 `cindynow_ml_custom_phrases` 翻译数据全部保留不删除；前台自动回退为站点默认语言展示。 |
| **停用 WooCommerce** | WordPress 页面、文章、媒体库、基础模板保持完整；`Commerce Base` 与 `Commerce General` 正常展示普通 CMS 页面，不产生 PHP Fatal Error。 |
| **从 `Commerce General` 切换至未来新行业子主题（如 `Commerce Fashion`）** | 商品、分类、库存、订单、页面内容、媒体库、Cozy 翻译字段与词典全部无损保留，无需重新录入商品或翻译。 |
| **更新 `Commerce Base` 或 `Commerce General`** | 绝不删除或强行覆写用户在 Site Editor 数据库中已保存的 `wp_template` / `wp_template_part` / `wp_global_styles` 自定义修改。 |
