const captions = {
  building: '从整栋 Science Block 开始查看',
  'floor-plan': 'Floor Plan 属于 Building，而不是单一 Room',
  room: '进入 R01 Chemical Preparation Room',
  category: '按 Chemical 与 Flammable Chemical 分类',
  asset: '查看 Acetone Stock 与 NODE-001',
  twin: 'Digital Twin 聚焦房间 polygon 与风险资产',
  mobile: 'Flutter 使用相同的 Building 与 Room 层级',
};

window.showScene = (scene) => {
  document.documentElement.dataset.scene = scene;
  document.querySelectorAll('[data-panel]').forEach((panel) => {
    panel.hidden = panel.dataset.panel !== scene;
  });
  document.querySelectorAll('[data-scene]').forEach((button) => {
    button.classList.toggle('is-active', button.dataset.scene === scene);
  });
  document.querySelector('[data-current-caption]').textContent = captions[scene] ?? '';
};

document.querySelectorAll('[data-scene]').forEach((button) => {
  button.addEventListener('click', () => window.showScene(button.dataset.scene));
});

window.showScene('building');
