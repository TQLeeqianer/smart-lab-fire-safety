# SmartLab Safety Drill Studio 设计模拟视频 Storyboard

**性质：** 实施前设计模拟，不是已完成功能的录屏。

**画面：** 1920 x 1080，七个固定场景，每个 10 秒，总长度约 70 秒。

**运动规则：** 场景之间硬切换；场景内部不摇晃、不旋转、不持续缩放、不使用快速闪烁。

## Scene 1 - 开场与真实性边界

- 主标题：SmartLab Safety Drill Studio
- 标签：DESIGN SIMULATION
- 说明：Feature not implemented yet
- 流程：Configure Twin / Run Drill / Respond / Score / Replay
- 目的：一开始就让评审知道这是实施前完整概念演示，不是假装系统已经完成。

## Scene 2 - Guided Twin Builder

- 显示 Main Laboratory 平面图。
- 五步骤：Floor Plan、Zones & Exit、Sensors、Assets、Readiness。
- Camera Scan 显示 `Future Enhancement / Not implemented`，按钮不可用。
- 目的：说明管理员如何从平面图建立可用于演练的 2.5D Digital Twin。

## Scene 3 - Readiness Check

- 显示四个明确问题：No exit zone、Unzoned sensor、Unpositioned asset、Monitored zone without sensor。
- Publish 按钮 disabled。
- 同时显示修正方向，不让错误只剩红色警告。
- 目的：证明系统会阻止不完整或不安全的配置进入演练。

## Scene 4 - Stable Staged Reveal

- 平面图、zone、sensor、asset 分层显示完成后的静态结果。
- 明确标示 one-shot reveal、900ms max、reduced-motion supported。
- 不把视觉 reveal 称为 camera scan。
- 目的：展示未来感，但不牺牲真实性与稳定性。

## Scene 5 - High Smoke Drill Director

- 顶部显示 DRILL、SIMULATION、DRL-0001、ALT-0001。
- Twin 高亮 Chemical Storage，Mission Board 显示五项安全任务。
- 显示 elapsed time、responder、notification delivery 和 unresolved task count。
- 目的：让同一个 Alert ID 串起 Digital Twin 与人员响应。

## Scene 6 - Flutter Responder

- 手机画面显示同一 DRL-0001 与 ALT-0001。
- 值班人员可把 assigned task 改成 In Progress 或 Completed。
- `Skipped` / `Unable to Complete` 必须填写 note。
- 明确说明手机端没有 Builder，也不在本地计算分数。

## Scene 7 - Evidence Scorecard 与 Replay

- Demo Rating 使用固定 25 / 20 / 35 / 10 / 10 rubric。
- 显示 `Training metric — not a safety certification`。
- Replay timeline 显示 alert、task、notification、resolution 与 score evidence。
- 同时再次显示 DESIGN SIMULATION 与 Feature not implemented yet。
- 目的：以 evidence 闭环结束，而不是只停在漂亮的告警画面。
