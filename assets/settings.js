(() => {
  const nativeStructure = document.getElementById('permalink_structure');
  const selection = document.querySelectorAll('input[name="selection"]');
  const inputs = document.querySelectorAll('[data-ptid-preview]');
  const categoryBase = document.querySelector('input[name="category_base"]');
  const tagBase = document.querySelector('input[name="tag_base"]');

  function update(input) {
    const preview = document.getElementById(input.getAttribute('aria-describedby'));
    const value = input.value.trim();
    if (!value) {
      preview.querySelector('span').textContent = ptidPreview.default;
    } else {
      const term = input.dataset.ptidType === 'term';
      let base = input.dataset.ptidPreview;
      if (input.id === 'ptid-taxonomies-category' && categoryBase) {
        base = categoryBase.value.trim().replace(/^\/+|\/+$/g, '') || 'category';
      } else if (input.id === 'ptid-taxonomies-post_tag' && tagBase) {
        base = tagBase.value.trim().replace(/^\/+|\/+$/g, '') || 'tag';
      }
      const tags = term
        ? { '%taxonomy%': base, '%term_id%': '123', '%term_slug%': 'news', '%custom_field%': 'ABC-123' }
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
  categoryBase?.addEventListener('input', updateAll);
  tagBase?.addEventListener('input', updateAll);
  selection.forEach(input => input.addEventListener('change', updateAll));
  updateAll();
})();
