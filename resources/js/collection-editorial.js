// Collection only: accessible filters and locally saved favorites (no accounts or external API).
const filterForm = document.getElementById('ec-filter-form');
if (filterForm) {
  const sorting = document.getElementById('ec-sort');
  const sortingValue = document.getElementById('ec-sort-hidden');
  sorting?.addEventListener('change', () => {
    if (sortingValue) sortingValue.value = sorting.value;
    filterForm.requestSubmit();
  });
  filterForm.querySelectorAll('input[type="checkbox"], input[type="radio"]').forEach((input) => {
    input.addEventListener('change', () => filterForm.requestSubmit());
  });

  const search = document.getElementById('ec-search');
  search?.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
      event.preventDefault();
      filterForm.requestSubmit();
    }
  });

  const hearts = [...document.querySelectorAll('[data-save-slug]')];
  const cards = [...document.querySelectorAll('[data-dress-slug]')];
  const showSaved = document.getElementById('ec-favorites-only');
  const emptySaved = document.getElementById('ec-no-saved');
  const storageKey = 'tbs-saved-dresses-v1';
  let saved = [];
  try {
    const data = JSON.parse(localStorage.getItem(storageKey) || '[]');
    if (Array.isArray(data)) saved = data.filter((s) => typeof s === 'string');
  } catch (_) { /* Storage may be unavailable; favorites still work for this page. */ }
  let onlySaved = false;
  function render() {
    hearts.forEach((button) => {
      const active = saved.includes(button.dataset.saveSlug);
      button.setAttribute('aria-pressed', String(active));
      // Keep the SVG mounted; visual active state is controlled by aria-pressed/CSS.
      button.setAttribute('aria-label', `${active ? 'Remove' : 'Save'} ${button.dataset.saveSlug.replaceAll('-', ' ')} ${active ? 'from' : 'to'} favorites`);
    });
    let displayed = 0;
    cards.forEach((card) => {
      const visible = !onlySaved || saved.includes(card.dataset.dressSlug);
      card.hidden = !visible;
      if (visible) displayed++;
    });
    if (showSaved) showSaved.setAttribute('aria-pressed', String(onlySaved));
    if (emptySaved) emptySaved.hidden = !onlySaved || displayed > 0;
  }
  hearts.forEach((button) => button.addEventListener('click', () => {
    const slug = button.dataset.saveSlug;
    saved = saved.includes(slug) ? saved.filter((item) => item !== slug) : [...saved, slug];
    try { localStorage.setItem(storageKey, JSON.stringify(saved)); } catch (_) {}
    render();
  }));
  showSaved?.addEventListener('click', () => { onlySaved = !onlySaved; render(); });
  render();
}
