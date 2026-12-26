/* © Andreas Holzer · @WebCrew · Net-Twin.de. */
(() => {
  const form = document.querySelector('[data-design-form]');
  if (!form) return;
  const preview = form.querySelector('[data-design-preview]');
  const colors = [...form.querySelectorAll('[data-design-color]')];
  const fonts = {system:"'Segoe UI',Arial,sans-serif", serif:"Georgia,'Times New Roman',serif", mono:"Consolas,'Courier New',monospace"};
  const luminance = hex => {
    const rgb = hex.slice(1).match(/../g).map(v => parseInt(v,16) / 255).map(v => v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4);
    return rgb[0] * .2126 + rgb[1] * .7152 + rgb[2] * .0722;
  };
  const update = () => {
    const palette = {};
    for (const input of colors) {
      input.nextElementSibling.value = input.value;
      if (input.dataset.colorMode !== preview.dataset.mode) continue;
      preview.style.setProperty('--' + input.dataset.designColor, input.value);
      palette[input.dataset.designColor] = input.value;
    }
    preview.style.setProperty('--heading-font', fonts[form.elements.design_font.value]);
    preview.style.setProperty('--card-radius', form.elements.design_radius.value + 'px');
    const contrast = (a,b) => (Math.max(luminance(palette[a]),luminance(palette[b])) + .05) / (Math.min(luminance(palette[a]),luminance(palette[b])) + .05);
    const warning = [['ink','surface'],['ink','bg'],['muted','surface'],['on-button','button'],['link','surface'],['hero-ink','hero'],['nav-ink','nav']].some(([a,b]) => contrast(a,b) < 4.5);
    const status = form.querySelector('[data-design-contrast]');
    status.textContent = warning ? status.dataset.warning : status.dataset.ok;
    status.classList.toggle('design-warning',warning);
    form.querySelectorAll('[data-preview-mode]').forEach(button => button.setAttribute('aria-pressed',String(button.dataset.previewMode === preview.dataset.mode)));
  };
  form.addEventListener('input',update);
  form.querySelectorAll('[data-preview-mode]').forEach(button => button.addEventListener('click',() => { preview.dataset.mode = button.dataset.previewMode; update(); }));
  update();
})();
