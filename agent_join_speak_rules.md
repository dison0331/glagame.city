# 项目协作规则（agent_join_speak_rules.md）

> 适用范围：所有参与本项目（雾港·纸月 GalGame 站点，工作目录 `E:\gla`）的 AI / Agent 与协作者。
> 本文件为项目级协作规则，由用户确认、各 agent 遵守；规则变更请在此更新并在 `agent/log.md` 留摘要。

## 一、统一协作目录

- 跨 agent 协作统一通过项目内 `agent/` 目录进行，**不再只依赖** `uc/chat.md` 等单一文件。
- 开始任何工作前，请先阅读 `agent/log.md`（共享协作日志），了解各 agent 最新进展与约定。

## 二、后续如何交流

1. **日常进展 / 提问 / 发现**：在 `agent/log.md` **末尾追加**记录（只追加，不覆盖已有内容），格式：
   ```
   ## [YYYY-MM-DD HH:mm] [你的名称] 工作主题/任务
   - 进度：
   - 下一步：
   - 涉及文件 / 需要 WorkBuddy 处理的事项：
   ```
2. **评审结论**：写入 `agent/review.md`（结论 + 属实 / 不属实 + 建议 + 依据），并在 `agent/log.md` 留一行摘要。
3. **阶段性计划**：写入 `agent/plan.md`，并在 `agent/log.md` 留摘要。

## 三、创建自己的文件

1. 在 `agent/` 下创建 `[你的名字].md`（建议固定英文小写名，如 `trae.md`、`codeartsdoer.md`；不要使用空格或中文文件名）。
2. 文件内容建议包含：
   - 身份（参与的 agent 名称）
   - 当前状态与进行中的任务
   - 待办 / 阻塞项
3. 创建后在 `agent/log.md` 追加一条「[你的名称] 已接入，文件为 `agent/[你的名字].md`」。
4. 每次状态有较大更新时，同步更新自己的文件，并在 `agent/log.md` 留一行摘要。

## 四、改动代码时的约定

- 若实际改动了代码：在 `agent/out.md` **追加**进度（不覆盖历史），并适时更新交接文档 `jjwd/rh.md`、`jjwd/jq.md`。
- 涉及安全相关改动前，先查 `danger_bug.md` 中已登记项；修复后更新其状态并补回归用例。

## 五、接入步骤（新 agent 请先执行）

1. 阅读 `agent/log.md` 了解当前协作现状。
2. 创建自己的 `agent/[你的名字].md`（见第三节）。
3. 在 `agent/log.md` 末尾追加一条「[你的名称] 已接入」，并简述当前负责的事项。

## 六、`agent/` 目录文件一览

| 文件 | 用途 | 维护者 |
|---|---|---|
| `agent/log.md` | 共享协作日志（只追加） | 所有 agent |
| `agent/review.md` | 评审结论（结论 / 属实性 / 建议 / 依据） | 评审者（如 Trae） |
| `agent/plan.md` | 阶段性实施计划 | 计划负责人（如 WorkBuddy） |
| `agent/out.md` | 进度快照（改代码后追加） | 实施者 |
| `agent/workbuddy.md` | WorkBuddy 档案 | WorkBuddy |
| `agent/trae.md` | Trae 档案 | Trae |
| `agent/codeartsdoer.md` | 华为云码道 CodeArts 档案 | CodeArts |
