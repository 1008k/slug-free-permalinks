(() => {
  const nativeStructure = document.getElementById('permalink_structure');
  const selection = document.querySelectorAll('input[name="selection"]');
  const inputs = document.querySelectorAll('[data-ptid-preview]');

  function update(input) {
    const preview = document.getElementById(input.getAttribute('aria-describedby'));
    const value = input.value.trim();
    if (!value) {
      preview.querySelector('span').textContent = ptidPreview.default;
    } else {
      const term = input.dataset.ptidType === 'term';
      const tags = term
        ? { '%taxonomy%': input.dataset.ptidPreview, '%term_id%': '123', '%term_slug%': 'news', '%custom_field%': 'ABC-123' }
        : { '%post_type%': input.dataset.ptidPreview, '%post_id%': '123', '%postname%': 'sample-post', '%custom_field%': 'ABC-123' };
      const selected = document.querySelector('input[name="selection"]:checked');
      const structure = selected && selected.value !== 'custom' ? selected.value : nativeStructure?.value ?? '';
      const path = value.replace(/%[^%]+%/g, tag => tags[tag] ?? tag).replace(/^\/+|\/+$/g, '');
      preview.querySelector('span').textContent = ptidPreview.home + path + (path && structure.endsWith('/') ? '/' : '');
    }
    preview.hidden = false;
  }

  const updateAll = () => inputs.forEach(update);
  inputs.forEach(input => input.addEventListener('input', () => update(input)));
  nativeStructure?.addEventListener('input', updateAll);
  selection.forEach(input => input.addEventListener('change', updateAll));
  updateAll();
})();
