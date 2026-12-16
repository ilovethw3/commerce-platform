# COMPATIBILITY.md — 版本基线、兼容性测试与质量验收规范

> **适用阶段**：第一阶段全周期开发与 P1-08 最终质量门禁。  
> **测试原则**：不引入过度重型的测试基础设施，但保持**可重复执行的检查步骤**与**可追溯的实测记录**。

---

## 1. 运行环境版本基线（v1.2 定稿）

| 组件 | 最低项目基线 | 推荐运行环境 | 说明 |
|---|---|---|---|
| **WordPress** | **6.9+** | 当前最新稳定版 | WooCommerce 10.8 最低要求 WP 6.9；`theme.json v3` 要求 WP 6.6+ |
| **WooCommerce** | **10.8+** | 当前最新稳定版 | 使用官方 Block 模板与 `Product Collection` 区块 |
| **PHP** | **8.3+** | **8.4+** | 已放弃 PHP 7.4 支持；测试站优先向 PHP 8.4+ 对齐 |
| **MySQL** | **8.0+** | **8.4+** | 与 MariaDB 二选一 |
| **MariaDB** | **10.6+** | **10.11+** | 当前服务器实测 MariaDB 10.11.14（满足推荐） |
| **HTTPS** | **必须** | **必须** | Cookie `Secure` 属性与支付/结账安全要求 |
| **WordPress Memory** | **256 MB** | **256 MB+** | 当前 PHP-FPM 实测 `256M`（满足基线） |

> 每次升级 WordPress、WooCommerce 或 PHP 主/次版本时，必须重新执行本文档第 3–5 节的回归验证。

### 1.1 当前测试站运行环境核对（P1-01 实测）

- **指定测试站**：`/var/www/wordpress`（`https://qivandra.com`，HTTPS 已启用）
- **实测版本**：WordPress **7.1.5**（≥ 6.9 ✅） / WooCommerce **11.3.2**（≥ 10.8 ✅） / PHP **8.3.6**（≥ 8.3 最低基线 ✅，后续如需对齐推荐 8.4+ 可评估升级） / MariaDB **10.11.14**（≥ 10.11 推荐基线 ✅） / WP-CLI **2.12.0** / PHP-FPM `memory_limit = 256M` ✅
- **语言包**：WordPress Core 与 WooCommerce 均已安装 `es_ES` 与 `zh_CN` 官方语言包 ✅
- **磁盘（8.6 GB 可用）与内存（1.4 GB 可用）**：已在 `scripts/backup-test-db.sh` 配置滚动保留最近 5 份压缩快照，防止备份撑爆磁盘。

---

## 2. 模块组合与优雅降级矩阵

系统必须在以下 4 种插件组合状态下全部保持**零 PHP Fatal Error、零 Warning 泄露到前端、布局不崩坏**：

| 测试组合 | 预期行为 | 必检页面 |
|---|---|---|
| **仅 `Commerce Base`（无 WC、无 Cozy）** | 完整普通 WordPress CMS 站点，Site Editor 正常，依赖 WC 的 Patterns 自动隐藏 | 首页、普通页、文章页、归档、搜索、404 |
| **`Commerce Base` + `Commerce General`（无 WC、无 Cozy）** | 子主题视觉与设计令牌完整生效，不报缺失父主题函数或 WC 类错误 | 首页、普通页、文章页、Site Editor |
| **主题 + `WooCommerce`（无 Cozy）** | 完整电商能力，以站点默认语言正常展示与下单 | 商品列表、单品/变体、Mini Cart、Cart、Checkout、订单确认 |
| **主题 + `WooCommerce` + `Cozy Multi-Language`** | 三语完整体验，共用商品/库存/订单，动态请求与缓存隔离正常 | 全站三语切换 + 完整购物链路 + 后台中文检查 |
| **主题 + `WooCommerce` + `Commerce Core`（3 开关 8 种组合）** | `wishlist` / `compare` / `shipping` 任意组合（2×2×2）互不耦合；关闭模块不加载对应 PHP/Hook/REST/JS/CSS、隐藏入口且不裸露原始短代码；整个 `Commerce Core` 插件停用时保留全部历史数据（已知独立边界） | 单品页、页头/页脚/账户入口、`/wp-json/commerce-core/v1/*`、配送选择与功能页降级 |

---

## 3. WooCommerce 动态请求与多语言缓存隔离测试矩阵

P1-06 与 P1-08 必须按以下矩阵逐项实测（覆盖 EN / ES / ZH 三语）：

| 测试场景 | 验证要点 |
|---|---|
| 语言切换与重定向 | 访问 `?lang=es` / `?lang=zh` / `?lang=en` 返回 `302` 至干净 URL，正确写入 30 天 `cindynow_lang` Cookie |
| 后台中文隔离 | 前台切换为 EN 或 ES 后打开 `wp-admin`，后台菜单、商品编辑页与设置页始终保持中文 |
| 普通页面与商品详情 | 商品标题/简介/详情读取 `_cindy_ml_*`；普通页走 `field-translation`；首页走 `block-dictionary` |
| 简单商品与可变商品 | 价格、库存、分类、属性标签与变体下拉项在三语下一致且准确，库存扣减同步 |
| WooCommerce AJAX & Cart Fragments | 列表页/单品页 AJAX 加购后，Mini Cart 徽标数量、商品名称与提示文字与当前语言一致 |
| Store API (`/wc/store/*`) & Blocks REST (`/wc/blocks/*`) | 区块版 Cart / Checkout 加载、修改数量、删除商品、应用优惠券后响应语言不回退为默认语言 |
| 运费计算与运费缓存清理 | 购物车有商品时切换语言，`shipping_for_package_*` 缓存被清空，运费选项名称立即切换为目标语言 |
| 结账与测试订单 | 极简 Checkout Header 正常，测试支付可提交订单，订单确认页正确展示，购物车无丢失 |
| 缓存开启交叉访问 | 开启页面缓存后，按 EN → ZH → ES → EN 顺序交叉访问首页、分类页与商品页，**绝不出现语言串页** |

---

## 4. 响应式与跨设备测试矩阵（P1-07）

覆盖 **桌面端（≥1280px）**、**平板端（768px–1024px）**、**手机端（375px–430px）**：

| 检查项 | 验收标准 |
|---|---|
| Header 与移动端导航 | Logo、主导航/汉堡菜单、搜索、语言切换器、Mini Cart 不换行重叠、不横向溢出 |
| 首页 8 个 Patterns 组合 | 网格在手机端合理折行，Hero 与促销横幅图文对比度清晰、按钮触控区 ≥ 44px |
| 商品列表与筛选 | 商品卡片对齐整齐、图片比例统一、价格与促销标签不遮挡 |
| 商品详情页 | 相册、标题、价格、变体选择器、加购按钮在首屏/次屏清晰易点 |
| Mini Cart / Cart / Checkout | 抽屉可顺滑打开关闭；结账表单输入框在手机端易填写，无横向滚动条 |
| 语言切换器 | 桌面端与手机端下拉菜单均不被遮挡、不被视口裁切，三语字符长度变化不撑破头部布局 |

---

## 5. P1-08 轻量质量门禁清单

每次发布前必须完成以下 10 项可重复检查并留存记录：

1. **PHP 语法检查**：对所有 `.php` 文件执行 `php -l`，零语法错误。
2. **`theme.json` Schema 与令牌校验**：验证 JSON 合法、版本为 `3`，且父主题与覆盖 `color.palette` 的子主题完整包含全部 9 个语义颜色槽位（`base`、`surface`、`surface-alt`、`contrast`、`muted`、`accent`、`accent-hover`、`border`、`badge-sale`）。
3. **WordPress 主题结构检查**：验证 `style.css` 头部（含子主题 `Template: commerce-base`）、`theme.json`、`functions.php`、`screenshot.png`、`readme.txt` 及必需模板文件齐全。
4. **父子主题继承与命名检查**：核对 `cp_base_` / `cp_general_` 前缀、`get_template_directory*` vs `get_stylesheet_directory*` 用法、Pattern Slug 唯一性及子主题无冗余复制。
5. **Cozy 数据完整性检查**：验证 `_cindy_ml_*`、`cindynow_ml_custom_phrases`、`cindynow_lang` 零破坏，停用插件后原数据完整保留。
6. **WooCommerce 购物链路检查**：从浏览到测试订单生成的全流程验证。
7. **多语言动态请求与缓存检查**：通过第 3 节全部矩阵项。
8. **移动端与跨设备检查**：通过第 4 节全部矩阵项。
9. **基础无障碍（a11y）检查**：语义化标题层级（每页清晰 `<h1>`）、图片 `alt`、键盘焦点可见、按钮与语言切换器 `aria-expanded` / `aria-label`、文本对比度达标。
10. **SEO 基础语义与三包独立安装验证**：HTML5 地标标签（`<header>`/`<main>`/`<footer>`）完整；三个 Release ZIP（`commerce-base.zip`、`commerce-general.zip`、`cozy-multi-language.zip`）在干净环境中独立上传安装并激活通过。

---

## 6. 测试结果记录模板与第一阶段验收留档

每次关键阶段验证后，在任务汇报或记录中按如下格式留档：

```markdown
### 验证记录 - <里程碑编号>（<YYYY-MM-DD>）
- **Git Commit**：`<commit-hash>`
- **测试环境**：WP <x.x> / WC <x.x> / PHP <x.x> / MariaDB <x.x>
- **通过项**：...
- **失败/待修项**：...
- **结论**：通过 / 需修复后复测
```

### 第一阶段最终验收签核记录（P1-08，2026-12-11）

- **测试环境**：`/var/www/wordpress`（`https://qivandra.com`）· WordPress 7.1.5 / WooCommerce 11.3.2 / PHP 8.3.6 / MariaDB 10.11.14 / Nginx 1.24.0 / WP-CLI 2.12.0
- **自动化质量门禁**：`scripts/qa-check.sh --live` 覆盖全部 10 项轻量检查（22 份 PHP 语法、5 份 Shell 语法、父子 `theme.json v3` 9 语义色完整性、WCAG AA ≥ 4.5:1 对比度计算、本地 WOFF2 字体校验、14 模板 + 5 部件 + 14 唯一 Slug Pattern 与零 `wp:html` 校验、路径/命名/零硬编码色值/零 Cozy 耦合契约、Cozy 数据结构兼容性、三语 15 路由实时渲染与 Store API 持久化、HTML5 地标/单 `<h1>`/图片 `alt`/切换器 ARIA）
- **v1.2 第 13 章验收清单核验状态**：
  - **13.1 基础架构**：`Commerce Base` 独立激活 ✅ / 无 WooCommerce 正常降级 ✅ / `Commerce General` 正常继承 ✅ / 父子主题独立更新 ✅ / 父主题 8 个 Patterns 正常继承 ✅ / `homepage-general` 组合 Pattern 正常 ✅ / Site Editor 正常 ✅
  - **13.2 首页编辑**：静态首页 `Home`（`page-no-title`）单套原生 Gutenberg 区块结构 ✅ / 不依赖 PHP 硬编码 ✅ / 标题、正文、图片、按钮链接、模块顺序均可视化可编辑且无需编辑原始 HTML ✅
  - **13.3 多语言**：EN / ES / ZH 正常 ✅ / 30 天 Cookie 正常 ✅ / `?lang=` 302 跳转正常 ✅ / 后台始终中文 ✅ / 商品三语字段正常 ✅ / 页面与文章 `field-translation` 正常 ✅ / 首页 `block-dictionary` 词典实时翻译正常 ✅ / 官方语言包正常 ✅ / 分类与全量 `pa_*` 属性翻译正常 ✅ / 切语言不丢购物车、不改库存 ✅ / `Vary: Cookie` + `X-Cozy-Lang` + `no-store` 缓存隔离交叉访问无串页 ✅
  - **13.4 电商**：简单商品与可变商品正常 ✅ / 价格与库存动态一致 ✅ / 加购、Mini Cart、Cart、极简 Checkout Header、测试订单生成与订单确认页全链路实测通过 ✅
  - **13.5 工程维护**：Git Commit 可追溯 ✅ / 远程部署 `.commerce-platform-deployed-commit` 与打包 `.build-commit` 严格一致 ✅ / `reset-test-templates.sh` 8 重安全保护通过正反测试 ✅ / 三个独立 ZIP（`commerce-base.zip`、`commerce-general.zip`、`cozy-multi-language.zip`）通过独立安装激活验证 ✅ / 全套文档同步更新 ✅
- **备注**：无头服务器环境未执行真机图形界面像素截图，建议项目负责人在真机浏览器抽查 `https://qivandra.com` 移动端视觉观感。

---

### 第二阶段最终验收签核记录（P2-08 / Tag `v2.0.0`，2026-12-11）

- **测试环境**：`/var/www/wordpress`（`https://qivandra.com`）· WordPress 7.1.5 / WooCommerce 11.3.2 / PHP 8.3.6 / MariaDB 10.11.14 / Nginx 1.24.0 / WP-CLI 2.12.0
- **自动化质量门禁**：`scripts/qa-check.sh --live` 全项通过：
  - **静态检查**：全部 PHP 文件 `php -l` 零错误、全部 Shell 脚本 `bash -n` 零错误、`Commerce Base` / `Commerce General` / `Commerce Fashion` 三套主题 `theme.json v3` + 6 套 `styles/*.json` 风格预设全部通过 9 语义色完整性与 WCAG AA（≥ 4.5:1）对比度校验、本地 WOFF2 字体魔数校验、14 模板 + 5 部件 + 17 唯一 Slug Patterns 零 `wp:html` 校验、父子主题继承/路径/零硬编码色值/零 Cozy 耦合契约、Cozy Phase 1 + Phase 2 数据结构完整性校验。
  - **线上动态验证**：`/en/` `/es/` `/zh/` 路径前缀路由 + `?lang=` 302 与 30 天 Cookie 同步 + Store API 跨语言购物车与翻译一致 + `hreflang`/`Canonical`/Product JSON-LD/`/cozy-sitemap.xml` 多语言 Sitemap + 分类与 `pa_*` 属性可视化翻译优先级 + `block-independent` 独立多语言区块页面 + `Commerce Core` Wishlist/Compare REST API 与前台页面（`/wishlist/` `/compare/`）+ `Commerce Fashion` 独立激活与无 WooCommerce 降级 + 6 套 Style Variations 识别 + `wp cp-demo import` 幂等导入 + 5 个独立 Release ZIP 独立安装激活验证全部通过。
- **交付包清单**：`commerce-base.zip`、`commerce-general.zip`、`commerce-fashion.zip`、`cozy-multi-language.zip`、`commerce-core.zip`（均出自同一验收 Git Commit，附 `SHA256SUMS.txt`）。
- **v2.1.0 SEO、DOM 与单测集成门禁**：`scripts/qa-check.sh` 按 `Static` / `Unit & Integration` / `Live HTTP & DOM` / `Honest Coverage Matrix` 四节输出：
  - 集成 Node.js 前端控制器单元测试（`scripts/test-unit-js.js`）与 WP-CLI PHP 后端集成测试（`scripts/test-integration-wp.php`，覆盖 Wishlist 0/1/23/24/25/30/48/49 分页边界、幂等接口、防缓存泄露、Demo 预检查与 `force_home` 字段保护及第一批核心回归，并在 `finally` 自动清理临时数据）；
  - `--live` 对 Home、Shop、Single Product、Cart、Checkout、Wishlist、Compare 逐跳核验跳转域名（严禁跟出白名单域）、断言最终落点路径未异常跳转，并断言页面真实包含对应核心区块/表单标记；
  - 严格 XML 结构解析扁平分片 `<sitemapindex>` → 叶子 `<urlset>`、零嵌套索引、分片去重完整性、Yoast 双态检测、Prefix/Cookie 双模式唯一 `<link rel="canonical">` 与 `hreflang` 规则，以及 Shop 商店页“正文受保护 + 公开可索引”独立契约；
  - 服务器端不安装 Playwright/Chromium，未执行的浏览器端视觉/点击/响应式/跨标签页交互均诚实标为 `NOT TESTED (待独立浏览器 QA 验收)`。
