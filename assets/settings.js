(() => {
  const nativeStructure = document.getElementById('permalink_structure');
  const selection = document.querySelectorAll('input[name="selection"]');
  const inputs = document.querySelectorAll('[data-ptid-preview]');
  const categoryBase = document.querySelector('input[name="category_base"]');
  const tagBase = document.querySelector('input[name="tag_base"]');

  const nativeField = nativeStructure?.closest('p');
  const nativePreview = nativeField ? document.createElement('p') : null;
  if (nativePreview) {
    nativePreview.id = 'ptid-native-url-preview';
    nativePreview.className = 'description ptid-url-preview';
    nativePreview.append(ptidPreview.label + ' ', document.createElement('span'));
    nativeField.after(nativePreview);
    const description = nativeStructure.getAttribute('aria-describedby');
    nativeStructure.setAttribute('aria-describedby', [description, nativePreview.id].filter(Boolean).join(' '));
  }

  function getNativeStructure() {
    const selected = document.querySelector('input[name="selection"]:checked');
    return (selected && selected.value !== 'custom' ? selected.value : nativeStructure?.value ?? '').trim();
  }

  function expand(value, tags) {
    return value.replace(/%[^%]+%/g, tag => tags[tag] ?? tag);
  }

  function updateNative() {
    if (!nativePreview) return;
    const structure = getNativeStructure();
    const tags = {
      '%year%': '2026', '%monthnum%': '01', '%day%': '02',
      '%hour%': '12', '%minute%': '30', '%second%': '00',
      '%post_id%': '123', '%postname%': 'sample-post', '%category%': 'news',
      '%author%': 'author', '%post_type%': 'post', '%custom_field%': 'ABC-123'
    };
    const path = expand(structure, tags).replace(/\/+/g, '/').replace(/^\/+/, '');
    // Reuse the displayed core base, avoiding a duplicate index.php segment.
    let base = document.getElementById('permalink-custom')?.textContent.trim().replace(/\/+$/, '') || ptidPreview.home.replace(/\/+$/, '');
    if (path === 'index.php' || path.startsWith('index.php/')) {
      base = base.replace(/\/index\.php$/, '');
    }
    nativePreview.querySelector('span').textContent = structure
      ? base + '/' + path
      : ptidPreview.home + '?p=123';
  }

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
      const structure = getNativeStructure();
      const path = expand(value, tags).replace(/\/+/g, '/').replace(/^\/+|\/+$/g, '');
      preview.querySelector('span').textContent = ptidPreview.home + path + (path && structure.endsWith('/') ? '/' : '');
    }
    preview.hidden = false;
  }

  document.querySelectorAll('[data-ptid-target]').forEach(group => {
    const input = document.getElementById(group.dataset.ptidTarget);
    if (!input) return;
    const buttons = group.querySelectorAll('[data-ptid-tag]');
    const sync = () => buttons.forEach(button => {
      const used = input.value.includes(button.dataset.ptidTag);
      button.classList.toggle('active', used);
      button.setAttribute('aria-pressed', String(used));
    });
    let focused = false;
    input.addEventListener('focus', () => { focused = true; }, { once: true });
    input.addEventListener('input', sync);
    buttons.forEach(button => button.addEventListener('click', () => {
      const tag = button.dataset.ptidTag;
      const value = input.value;
      if (value.includes(tag)) {
        const start = value.indexOf(tag);
        const end = start + tag.length;
        let before = value.slice(0, start);
        let after = value.slice(end);
        // Remove one adjacent separator, including a hyphen when it joins tags.
        if (/^[/-]/.test(after)) {
          after = after.slice(1);
        } else if (/[/-]$/.test(before) && before.length > 1) {
          before = before.slice(0, -1);
        }
        let next = before + after;
        if (next === '/') next = '';
        input.value = next;
      } else {
        const start = focused ? input.selectionStart ?? value.length : value.length;
        const end = focused ? input.selectionEnd ?? start : start;
        const before = value.slice(0, start);
        const after = value.slice(end);
        const insertion = (before.endsWith('/') ? '' : '/') + tag + (after.startsWith('/') ? '' : '/');
        input.setRangeText(insertion, start, end, 'end');
      }
      if (tag === '%custom_field%' && input.value.includes(tag)) {
        const details = group.nextElementSibling;
        if (details?.matches('details.ptid-field-settings')) details.open = true;
      }
      input.dispatchEvent(new Event('input', { bubbles: true }));
    }));
    sync();
  });

  const updateAll = () => {
    updateNative();
    inputs.forEach(update);
  };
  inputs.forEach(input => input.addEventListener('input', () => update(input)));
  nativeStructure?.addEventListener('input', updateAll);
  nativeStructure?.addEventListener('change', updateAll);
  // Core tag buttons change the input programmatically without an input event.
  nativeStructure?.closest('.permalink-structure')?.addEventListener('click', event => {
    if (event.target.closest('.available-structure-tags button')) updateAll();
  });
  categoryBase?.addEventListener('input', updateAll);
  tagBase?.addEventListener('input', updateAll);
  selection.forEach(input => input.addEventListener('change', updateAll));
  updateAll();
})();
