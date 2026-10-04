(() => {
  const scenes = Array.from(document.querySelectorAll('[data-scene]'));

  function normalise(index) {
    const value = Number.parseInt(index, 10);
    if (Number.isNaN(value)) return 0;
    return Math.max(0, Math.min(scenes.length - 1, value));
  }

  function showScene(index) {
    const selected = normalise(index);
    scenes.forEach((scene, sceneIndex) => {
      const active = sceneIndex === selected;
      scene.classList.toggle('is-active', active);
      scene.hidden = !active;
      scene.setAttribute('aria-hidden', active ? 'false' : 'true');
    });
    document.documentElement.dataset.scene = String(selected);
  }

  function reset() {
    showScene(0);
  }

  window.preview = {
    sceneCount: 7,
    showScene,
    reset,
  };

  const query = new URLSearchParams(window.location.search);
  showScene(query.get('scene') ?? 0);
})();
