# 贡献者 · Contributors

感谢每一位为「雾港·纸月（Mistport & Paper Moon） / glagame.city」做出贡献的朋友。
以下名单根据 Git 提交历史整理，按贡献量排序。

## 主要贡献者

| 贡献者 | 角色 | 联系方式 |
|--------|------|----------|
| 苏丁圣（Harry / 风铃(Hurry)的ThinkPad） | 项目发起人 · 主要维护者 | dison0331@users.noreply.github.com |
| class-bin-data（LTSXx） | 核心贡献者 | moss@aoeb101la.top |

> 说明：以上为按提交邮箱归并后的身份。`Harry` 与 `风铃(Hurry)的ThinkPad` 同属 `dison0331`；`LTSXx` 与 `class-bin-data` 同属 `class-bin-data`。

## 贡献说明

- **苏丁圣（dison0331）**：站点架构与主站 V1 前端框架搭建，页面结构、主题系统、用户中心（/uc）、管理后台（/console）、登录注册等。
- **凌铜x（LTSXx）**：部署站页面逻辑规划（docs/developpage.md）、策划规划 、合并远程 main 的并行提交。

## 如何参与贡献

我们欢迎任何形式的贡献，包括但不限于：

1. 提交 Bug 反馈或功能建议（Issue）：提交时请选择对应的 Issue 模板（Bug 报告 / 功能建议 / 游戏数据纠错 / 安全漏洞 / 文档问题 / 使用咨询）。
2. 修正文档、补充游戏数据（`data/hot.json`、`data/all.json`）。
3. 改进前端页面、样式与交互逻辑。
4. 提交 Pull Request。

### 提交规范

- 提交信息建议采用 `type[scope]: 描述` 形式，例如 `feat[console]: 新增管理后台页面及样式`。
- 类型参考：`feat`（新功能）、`fix`（修复）、`refactor`（重构）、`docs`（文档）、`style`（样式）、`chore`（杂项）。
- 提交前请先在本地通过 `python demo/serve.py` 预览验证。

### 开发约定

- 纯静态站点，HTML 与 CSS 分离，数据通过 JSON 提供。
- 版本号统一三段式 `MAJOR.MINOR.PATCH`，发布时同步更新 `VERSION`、`CHANGELOG.md`。
- 交接材料见 `jjwd/rh.md`（人话版）与 `jjwd/jq.md`（机器版）。
- 多 Agent 协作规则见根目录 `agent_join_speak_rules.md`；已知安全漏洞清单见 `danger_bug.md`。

---

如果你曾参与贡献但未出现在名单中，欢迎提交 PR 补充，或通过 Issue 告知我们。
