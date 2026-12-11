# AGENTS.md — Commerce Platform AI 开发总纲

> **适用对象**：所有参与 `commerce-platform` 开发、审查、测试与维护的 AI 会话与工程师。  
> **架构依据**：《Commerce Platform 项目架构规范与第一阶段开发计划》v1.2（最终架构定稿）。  
> **核心定位**：通用 WordPress + WooCommerce B2C 电商 Block Theme 平台，第一阶段交付 `Commerce Base`（父主题）+ `Commerce General`（通用子主题）+ `Cozy Multi-Language`（第一方独立多语言插件集成）。

---

## 1. 每次开工必读清单

每次启动新任务前，**必须按需阅读对应定海神针文档**，严禁凭记忆猜测架构约束：

| 任务涉及领域 | 必读文档 |
|---|---|
| 任何任务（开工必读） | [AGENTS.md](./AGENTS.md)、[README.md](./README.md) |
| 总体架构、模板体系、Patterns、模块边界 | [docs/ARCHITECTURE.md](./docs/ARCHITECTURE.md) |
| 第二阶段演进架构与里程碑计划（P2-01~P2-08） | [docs/PHASE2-PLAN.md](./docs/PHASE2-PLAN.md) |
| 父子主题继承、theme.json v3、语义令牌、CSS/PHP 命名 | [docs/THEME-CONTRACT.md](./docs/THEME-CONTRACT.md) |
| 数据归属、商品/翻译/页面边界、停用安全 | [docs/DATA-OWNERSHIP.md](./docs/DATA-OWNERSHIP.md) |
| Cozy Multi-Language 集成、数据结构、Hook、动态请求 | [docs/MULTILINGUAL.md](./docs/MULTILINGUAL.md) |
| Git 流程、远程测试站部署、安全重置脚本、ZIP 打包 | [docs/DEVELOPMENT.md](./docs/DEVELOPMENT.md) |
| 版本基线、降级矩阵、兼容性与 P1-08 验收清单 | [docs/COMPATIBILITY.md](./docs/COMPATIBILITY.md) |

---

## 2. 十大长期架构原则

1. **数据与展示分离**：商品、订单、库存归 WooCommerce；翻译归 Cozy；展示布局归主题。
2. **通用与行业分离**：`Commerce Base` 承载跨行业通用能力，行业子主题只实现视觉与行业差异。
3. **功能与主题分离**：跨主题业务功能放独立插件，不塞进主题。
4. **原生能力优先**：优先使用 WordPress 与 WooCommerce 原生区块（含 `Product Collection`、官方 Cart/Checkout 包装器）。
5. **多语言独立**：主题不实现语言 Cookie、切换逻辑或翻译字段存储，统一由 Cozy Multi-Language 管理。
6. **一份商品数据**：EN / ES / ZH 共用同一商品 ID、SKU、库存、变体和订单体系。
7. **单套页面结构优先**：第一阶段首页使用单套 Gutenberg 区块布局 + Cozy 词典前台实时翻译，不维护三份独立首页。
8. **可扩展优先**：所有父主题能力必须面向未来 Fashion / Beauty / Home / Electronics 等子主题复用。
9. **AI 可维护优先**：目录、接口、命名、文档与验证记录必须清晰可接力。
10. **可验证优先**：禁止只生成代码不验证；重要功能必须在远程独立测试站实测通过。

---

## 3. 铁律与严禁事项（Hard Prohibitions）

开发过程中违反以下任意一条即视为严重缺陷，必须立即回滚修正：

- **严禁触碰正式站点**：所有开发、部署、测试、数据库重置**只能在项目白名单指定的测试站**（当前由项目负责人明确指定为 `/var/www/wordpress`，域名 `https://qivandra.com`，视作全新可重置测试环境）中进行，严禁触碰任何不在白名单内的生产站点或正式业务数据库。
- **严禁破坏 Cozy 已有数据结构**：不得随意重命名或删除已有 `_cindy_ml_*` post meta、`cindynow_ml_custom_phrases` option 或 `cindynow_lang` cookie。
- **严禁引入重型第三方页面构建器或 ACF**：不依赖 Elementor、Divi、ACF 等插件。
- **严禁多层子主题继承**：所有行业子主题必须直接继承 `Commerce Base`（`Template: commerce-base`）。
- **严禁让运营修改 PHP 或原始 HTML**：普通首页与页面模块必须由原生可视化 Gutenberg 区块组成，严禁将整个模块封装为 `wp:html`。
- **严禁写死业务数据到主题**：不在主题 PHP/模板中硬编码商品信息、店铺名、固定菜单 ID 或运营文案。
- **严禁直接操作业务数据库底层表**：必须通过 WordPress / WooCommerce 官方 API 操作数据。
- **严禁无保护清理用户模板**：`reset-test-templates.sh` 严禁在未校验路径、域名、测试标记及未备份的情况下删除 `wp_template` / `wp_template_part`。
- **严禁在主题中直接硬依赖 Cozy 或 WooCommerce**：缺少任意一方时，`Commerce Base` 必须能独立激活且零 Fatal Error。
- **严禁在主题 `theme.json` 中残缺覆盖预设数组**：子主题若覆盖 `color.palette` 等整数组替换项，必须完整保留全部 9 个语义颜色槽位。
- **严禁破坏 Git 唯一真相源**：远程测试部署与最终 Release ZIP 必须来自同一个已提交的 Git Commit，严禁未提交就部署或测试后再改代码直接打包。
- **严禁擅自扩 scope**：严格按当前激活阶段计划（第一阶段已归档于 `v1.0.0`，当前处于第二阶段 `docs/PHASE2-PLAN.md`）按里程碑推进，不开发商业授权系统、在线自动更新服务器或未立项功能。

---

## 4. 标准开发与回归流程

1. **读文档与读源码**：动手前先确认当前文件、调用关系与既有 Hook。
2. **小步修改与自检**：
   - 修改 PHP 后检查语法（`php -l`）并确认函数前缀（`cp_base_` / `cp_general_`）及资源路径函数（`get_template_directory*` vs `get_stylesheet_directory*`）。
   - 修改 `theme.json` 后校验 Schema 及 9 个语义令牌完整性。
   - 修改公共组件/Template Part 后检查所有引用页面。
   - 修改 WooCommerce 模板后执行完整购物链路测试（列表 → 详情/变体 → 加购 → Mini Cart → Cart → Checkout → 订单确认）。
   - 修改多语言渲染逻辑后执行三语回归测试（EN / ES / ZH + 302 跳转 + Cookie + 后台中文 + AJAX / Store API / Blocks REST + 运费缓存 + 缓存隔离）。
3. **同步更新文档**：任何接口、模板、脚本或决策变更，必须在同一任务中更新对应 `docs/*.md`。
4. **提交 Git Commit**：提交信息遵循清晰约定（如 `feat(base): ...`、`docs(p1-00): ...`、`fix(multilang): ...`），确保可追溯。

---

## 5. 每次任务交付汇报模板

每完成一个开发阶段或独立任务，必须向项目负责人按以下 7 项如实汇报：

```markdown
- **修改目标**：本任务解决什么问题、对应哪个里程碑（如 P1-00）
- **修改文件**：新增/修改/删除的文件路径清单
- **影响模块**：受影响的主题、插件、脚本或文档范围
- **兼容性风险**：对 WP / WooCommerce / PHP / Cozy 已有数据或现有站点的潜在风险评估
- **测试方式**：实际执行的命令、环境与验证步骤
- **测试结果**：客观结果（通过项、发现的问题、未覆盖项）
- **Git Commit**：提交哈希与分支名称
```

---

## 6. 当前阶段进度跟踪

| 里程碑 | 内容 | 状态 |
|---|---|---|
| **P1-00** | 项目初始化、服务器环境核查、全套架构文档落地、Cozy Multi-Language 源码审查 | ✅ 已完成 |
| **P1-01** | 远程测试环境清理与配置、Cozy 插件迁入、部署/备份/安全重置/打包脚本与实测验收 | ✅ 已完成 |
| **P1-02** | `Commerce Base` 父主题骨架、design system、基础模板与降级能力 | ✅ 已完成 |
| **P1-03** | 8 个通用 Gutenberg Patterns 与继承验证 | ✅ 已完成 |
| **P1-04** | WooCommerce 官方 Block 模板、Mini Cart、极简 Checkout Header | ✅ 已完成 |
| **P1-05** | `Commerce General` 子主题视觉系统与 `homepage-general` 组合 Pattern | ✅ 已完成 |
| **P1-06** | `Cozy Multi-Language` 完整集成、词典实时翻译加固与动态请求回归 | ✅ 已完成 |
| **P1-07** | 桌面端 / 平板端 / 手机端响应式与跨设备兼容性验收 | ✅ 已完成 |
| **P1-08** | 轻量质量检查、验收清单签核与三个独立 Release ZIP 打包 | ✅ 已完成（Tag `v1.0.0`） |

### 第二阶段进度跟踪（详见 [docs/PHASE2-PLAN.md](./docs/PHASE2-PLAN.md)）

| 里程碑 | 内容 | 状态 |
|---|---|---|
| **P2-01** | `Cozy Multi-Language v3.0.0`：`/en/` `/es/` `/zh/` 多语言 URL 路径前缀与 Cookie 兼容 | ✅ 已完成 |
| **P2-02** | 多语言 SEO：`hreflang`、`Canonical`、Meta Description、商品 JSON-LD 与多语言 XML Sitemap | ✅ 已完成 |
| **P2-03** | Cozy 后台商品分类与 `pa_*` 属性可视化翻译字段 | ✅ 已完成 |
| **P2-04** | 独立多语言 Gutenberg 区块页面模式（`block-independent`） | ✅ 已完成 |
| **P2-05** | `Commerce Core Plugin`（收藏夹 Wishlist、商品对比 Compare） | ✅ 已完成 |
| **P2-06** | 行业子主题 `Commerce Fashion`（直接继承 `Commerce Base`） | ✅ 已完成 |
| **P2-07** | 设计系统多套风格预设（`styles/*.json`） | ✅ 已完成 |
| **P2-08** | 轻量一键 Demo 导入器与第二阶段全量验收发包 | ✅ 已完成（Tag `v2.0.0`） |
