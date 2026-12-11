# THEME-CONTRACT.md — 父子主题扩展契约与设计系统规范

> **适用范围**：`Commerce Base`（父主题）、`Commerce General`（通用子主题）及所有未来行业子主题。  
> **核心准则**：能通过设计令牌实现的，不复制模板；能通过 Pattern 组合实现的，不复制整个页面。

---

## 1. 父子主题结构契约

### 1.1 `style.css` 头部声明

- 父主题目录：`themes/commerce-base/`，Text Domain：`commerce-base`。
- 子主题目录：`themes/commerce-general/`，必须声明：
  - `Template: commerce-base`
  - `Text Domain: commerce-general`
- 未来所有行业子主题均直接声明 `Template: commerce-base`，**禁止二级子主题继承**。

### 1.2 允许与禁止的覆盖范围

| 操作 | 子主题是否允许 | 约束条件 |
|---|---|---|
| 修改 `theme.json` 颜色、字体、圆角、间距 | ✅ 强烈推荐 | 必须遵守第 2 节语义令牌与完整数组覆盖规则 |
| 新增行业专属 Patterns | ✅ 允许 | 使用子主题独立命名空间（如 `commerce-general/`） |
| 通过 `wp:pattern` 引用父主题基础 Patterns 组合页面 | ✅ 推荐 | 不复制父主题 8 个基础 Pattern 的原始代码 |
| 覆盖同名 Pattern / Template Part / Template | ⚠️ 按需谨慎 | 仅在结构差异无法通过 CSS / `theme.json` 实现时覆盖 |
| 增加子主题专属轻量 CSS | ✅ 允许 | 统一使用全局 CSS 变量，不写死色值 |
| 复制父主题全部模板或完整 PHP 函数 | ❌ 严禁 | 父子主题 `functions.php` 同时加载，严禁重复定义函数 |

---

## 2. `theme.json v3` 设计系统与语义令牌契约

采用 WordPress `theme.json` Schema v3（`"version": 3`，要求 WordPress 6.6+，本项目基线 WordPress 6.9+）。

### 2.1 9 个强制语义颜色槽位

`Commerce Base` 必须在 `settings.color.palette` 中定义以下 9 个语义 Slug，所有子主题**可替换具体色值，但必须完整保留全部 9 个 Slug**：

| Slug | 职责语义 | 生成的 WordPress CSS 变量 |
|---|---|---|
| `base` | 页面主背景色 | `var(--wp--preset--color--base)` |
| `surface` | 卡片 / 面板 / 弹层背景色 | `var(--wp--preset--color--surface)` |
| `surface-alt` | 区块交替背景 / 浅底强调区 | `var(--wp--preset--color--surface-alt)` |
| `contrast` | 主标题与正文主文字色 | `var(--wp--preset--color--contrast)` |
| `muted` | 辅助说明文字 / 次要元信息色 | `var(--wp--preset--color--muted)` |
| `accent` | 品牌主强调色 / 主按钮背景 | `var(--wp--preset--color--accent)` |
| `accent-hover` | 主按钮与链接悬停强调色 | `var(--wp--preset--color--accent-hover)` |
| `border` | 边框、分割线与输入框描边 | `var(--wp--preset--color--border)` |
| `badge-sale` | 促销折扣标签 / 关键提示色 | `var(--wp--preset--color--badge-sale)` |

> 子主题若确需额外品牌扩展色，可在保留上述 9 个基础槽位的前提下追加带子主题语义的扩展槽位，但核心模板与通用 Patterns 仅依赖这 9 个标准槽位，确保任意子主题切换后视觉不崩坏。

### 2.2 预设数组整体覆盖规范（极易踩坑）

WordPress 合并父子主题 `theme.json` 时，以下数组字段采取**整体替换（replace）而非逐项合并（merge）**：

- `settings.color.palette`
- `settings.color.gradients`
- `settings.color.duotone`
- `settings.typography.fontSizes`
- `settings.typography.fontFamilies`
- `settings.spacing.units`

**强制规则**：
1. 子主题无需修改上述某数组时，**不得在子主题 `theme.json` 中声明该字段**（让 WordPress 完整继承父主题定义）。
2. 子主题需要修改上述任意数组时，**必须提供完整的约定数组**；严禁在 `color.palette` 中只写 1–2 个新颜色导致父主题其余 7 个语义槽位消失。
3. 在 P1-08 质量检查脚本中必须加入**自动化令牌完整性校验**：解析父子主题 `theme.json`，验证子主题覆盖 `color.palette` 时 9 个核心 Slug 100% 齐全且 JSON 符合 v3 Schema。

---

## 3. 字体与授权规范

- 所有自定义网页字体必须使用**本地 WOFF2** 文件，存放于各自主题的 `assets/fonts/` 目录，并通过 `theme.json` 的 `settings.typography.fontFamilies[].fontFace` 注册。
- **不强制外链 Google Fonts**（减少第三方外部请求与隐私暴露；同时注意：本地字体只是隐私合规的一项基础实践，不能单独等同于完整满足 GDPR 全部要求）。
- 选用的每套字体必须具备合法可商用分发授权（如 SIL OFL 1.1 / Apache 2.0），并在对应主题 `assets/fonts/` 或 `readme.txt` 中保留完整许可证说明文件。
- 中文与西文回退栈必须在 `fontFamily` 中声明合理系统字体兜底，确保 EN / ES / ZH 三语排版清晰稳定。

---

## 4. CSS 编写规范

- 所有自定义 CSS 类名统一使用 `cp-` 前缀（如 `.cp-product-card`、`.cp-checkout-header`）。
- 优先使用 `theme.json` 区块样式与 WordPress 生成的全局 CSS 变量（`--wp--preset--color--*`、`--wp--preset--spacing--*`、`--wp--preset--font-size--*`），**禁止在样式表中写死硬编码十六进制色值**（除非作为独立插件兜底 fallback）。
- 禁止依赖 WooCommerce 区块深层内部 DOM 结构（如超过 3 层的私有类名嵌套）或滥用 `!important`。
- 移动端优先或清晰断点控制，保持桌面端 / 平板端 / 手机端一致的触控可点击区域（≥ 44px）。

---

## 5. PHP 命名、Hooks 与资源路径规范

### 5.1 函数与 Hook 命名空间

| 主题 | 函数前缀 | Hook / Filter 前缀 | Text Domain |
|---|---|---|---|
| Commerce Base | `cp_base_` | `cp_base_` | `commerce-base` |
| Commerce General | `cp_general_` | `cp_general_` | `commerce-general` |
| 未来行业子主题（如 Fashion） | `cp_fashion_` | `cp_fashion_` | `commerce-fashion` |

- WordPress 加载子主题时会**先执行子主题 `functions.php`，再执行父主题 `functions.php`**，两者均会运行。
- 父主题应将初始化逻辑拆分为模块化文件（`inc/setup.php`、`inc/enqueue.php`、`inc/woocommerce.php`、`inc/helpers.php`），并在关键扩展点提供标准 `do_action` / `apply_filters`（例如 `cp_base_register_pattern_categories`、`cp_base_wc_enabled`、`cp_base_phrase_dictionary` 等）。
- 严禁子主题通过复制粘贴父主题完整函数来实现微调。

### 5.2 资源路径严格区分

- **父主题自身资源**：始终使用 `get_template_directory()` 与 `get_template_directory_uri()`。
- **子主题自身资源**（或允许子主题覆盖的当前激活主题路径）：始终使用 `get_stylesheet_directory()` 与 `get_stylesheet_directory_uri()`。
- 严禁在父主题中误用 `get_stylesheet_directory()` 加载父主题私有 `inc/*.php` 文件（否则激活子主题后会直接触发致命错误）。

---

## 6. Pattern 继承与验证清单

在父主题（P1-03）与子主题（P1-05）开发时，必须逐项实测以下场景：

1. 激活 `Commerce Base` 时，8 个父主题通用 Patterns 在插入器中全部可见且可正常插入。
2. 激活 `Commerce General` 时，父主题 8 个 Patterns 自动继承可见，且子主题 `homepage-general` 组合 Pattern 可正确展开所有被引用的父主题 Patterns。
3. 所有 Pattern Slug 全局唯一（`commerce-base/*` 与 `commerce-general/*` 无冲突）。
4. 子主题若需覆盖某个父主题同名 Pattern，可按预期生效且不产生重复条目。
5. 停用 WooCommerce 时，依赖 WooCommerce 区块的 Patterns 自动隐藏，不出现“不支持的区块”损坏卡片。

---

## 7. Site Editor 数据库模板覆盖规则

WordPress Block Theme 在 Site Editor 中保存的修改会持久化到数据库（`wp_template`、`wp_template_part`、`wp_global_styles` 自定义文章类型），且**数据库用户修改优先级高于主题文件**。

因此必须严格遵守：
1. **主题更新绝不擅自覆盖用户数据库模板**。
2. **测试必须区分文件模板与数据库模板**：修改主题 `templates/*.html`、`parts/*.html` 或 `theme.json` 后，若测试站曾在 Site Editor 中手动保存过，前端可能仍展示旧的数据库副本。
3. 验证主题文件改动时，应在干净测试环境（优先通过数据库快照恢复，或在隔离测试站通过带保护的 `reset-test-templates.sh`）中确认主题文件本身渲染正确。
