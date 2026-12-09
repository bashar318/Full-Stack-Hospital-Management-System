// Shares form reset, list rendering, and loading patterns across CRUD pages.
import { clearFieldErrors, setBanner, setLoading } from './ui.js';

export function resetCrudForm({
  form,
  formSection,
  idField,
  formHeading,
  heading,
  cancelBtn,
  fieldsToEnable = []
}) {
  form.reset();
  if (idField) idField.value = '';
  fieldsToEnable.forEach((field) => {
    field.disabled = false;
  });
  clearFieldErrors(form);
  if (formHeading) formHeading.textContent = heading;
  if (cancelBtn) {
    cancelBtn.textContent = 'Cancel';
    cancelBtn.classList.remove('hidden');
  }
  formSection.classList.add('hidden');
  delete formSection.dataset.dialogOpen;
}

export function bindCrudFormReset(formSection, resetForm, cancelBtn) {
  formSection.addEventListener('dialog:opening', resetForm);
  formSection.addEventListener('dialog:closed', resetForm);
  if (cancelBtn) {
    cancelBtn.dataset.closeDialog = '';
    cancelBtn.addEventListener('click', () => {
      if (!formSection.dataset.dialogOpen) resetForm();
    });
  }
}

export function bindSearchSelect({
  input,
  idField,
  list,
  status,
  fetchOptions,
  getId,
  getLabel,
  onSelect
}) {
  let timer = null;
  let requestId = 0;
  const optionsByLabel = new Map();

  const setStatus = (message, isError = false) => {
    status.textContent = message;
    status.classList.toggle('search-select-error', isError);
  };

  const search = async (thisRequest) => {
    const query = input.value.trim();
    idField.value = '';
    optionsByLabel.clear();
    list.replaceChildren();

    if (!query) {
      setStatus('Type a name or ID to search.');
      return;
    }

    setStatus('Searching…');
    try {
      const options = await fetchOptions(query);
      if (thisRequest !== requestId) return;
      options.forEach((item) => {
        const label = getLabel(item);
        const option = document.createElement('option');
        option.value = label;
        list.appendChild(option);
        optionsByLabel.set(label, item);
      });
      setStatus(options.length ? `${options.length} matching results. Select one from the suggestions.` : 'No matching results.');
    } catch (error) {
      if (thisRequest !== requestId) return;
      setStatus(`Search failed: ${error.message || 'Please try again.'}`, true);
    }
  };

  input.addEventListener('input', () => {
    idField.value = '';
    onSelect?.(null);
    requestId += 1;
    const thisRequest = requestId;
    clearTimeout(timer);
    timer = setTimeout(() => search(thisRequest), 250);
  });

  input.addEventListener('change', () => {
    clearTimeout(timer);
    requestId += 1;
    const selected = optionsByLabel.get(input.value);
    if (!selected) {
      idField.value = '';
      onSelect?.(null);
      return;
    }
    idField.value = String(getId(selected));
    onSelect?.(selected);
    setStatus(`Selected ${input.value}.`);
  });

  return {
    setSelected(item) {
      const label = getLabel(item);
      optionsByLabel.set(label, item);
      const option = document.createElement('option');
      option.value = label;
      list.replaceChildren(option);
      input.value = label;
      idField.value = String(getId(item));
      onSelect?.(item);
      setStatus(`Selected ${label}.`);
    },
    clear() {
      input.value = '';
      idField.value = '';
      list.replaceChildren();
      optionsByLabel.clear();
      onSelect?.(null);
      setStatus('Type a name or ID to search.');
    }
  };
}

export function renderCrudRows(rows, { tbody, countEl, emptyEl, renderRow }) {
  tbody.innerHTML = '';
  if (!Array.isArray(rows) || rows.length === 0) {
    countEl.textContent = '0 results';
    emptyEl.classList.remove('hidden');
    return;
  }

  countEl.textContent = `${rows.length} ${rows.length === 1 ? 'result' : 'results'}`;
  emptyEl.classList.add('hidden');
  rows.forEach(renderRow);
}

export function createTableControls({
  table,
  pageSize = 25,
  sortOptions,
  initialSort,
  initialDirection = 'asc',
  onChange
}) {
  let page = 1;
  let sort = initialSort;
  let direction = initialDirection;
  let pages = 0;

  Object.entries(sortOptions).forEach(([index, option]) => {
    const heading = table.tHead.rows[0].cells[Number(index)];
    if (!heading) return;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'table-sort-button';
    button.textContent = heading.textContent.trim();
    button.setAttribute('aria-label', `Sort by ${heading.textContent.trim()}`);
    button.addEventListener('click', () => {
      if (sort === option.key) {
        direction = direction === 'asc' ? 'desc' : 'asc';
      } else {
        sort = option.key;
        direction = 'asc';
        sortSelect.value = sort;
        updateDirectionButton();
      }
      page = 1;
      updateSortHeadings();
      onChange();
    });
    heading.replaceChildren(button);
  });

  const nav = document.createElement('nav');
  nav.className = 'table-pagination';
  nav.setAttribute('aria-label', 'Table pages');
  const sortLabel = document.createElement('label');
  sortLabel.className = 'mobile-table-sort';
  const sortText = document.createElement('span');
  sortText.textContent = 'Sort by';
  const sortSelect = document.createElement('select');
  sortSelect.setAttribute('aria-label', 'Sort rows by');
  Object.entries(sortOptions).forEach(([index, option]) => {
    const heading = table.tHead.rows[0].cells[Number(index)];
    if (!heading) return;
    const item = document.createElement('option');
    item.value = option.key;
    item.textContent = heading.textContent.trim();
    sortSelect.appendChild(item);
  });
  sortSelect.value = sort;
  sortSelect.addEventListener('change', () => {
    sort = sortSelect.value;
    direction = 'asc';
    page = 1;
    updateSortHeadings();
    updateDirectionButton();
    onChange();
  });
  sortLabel.append(sortText, sortSelect);

  const directionButton = document.createElement('button');
  directionButton.type = 'button';
  directionButton.className = 'btn btn-secondary mobile-sort-direction';
  directionButton.addEventListener('click', () => {
    direction = direction === 'asc' ? 'desc' : 'asc';
    page = 1;
    updateSortHeadings();
    updateDirectionButton();
    onChange();
  });

  const previous = document.createElement('button');
  previous.type = 'button';
  previous.className = 'btn btn-secondary';
  previous.textContent = 'Previous';
  const status = document.createElement('span');
  status.className = 'pagination-status';
  status.setAttribute('aria-live', 'polite');
  const next = document.createElement('button');
  next.type = 'button';
  next.className = 'btn btn-secondary';
  next.textContent = 'Next';
  nav.append(sortLabel, directionButton, previous, status, next);
  table.closest('.table-wrap').after(nav);

  previous.addEventListener('click', () => {
    if (page <= 1) return;
    page -= 1;
    onChange();
  });
  next.addEventListener('click', () => {
    if (page >= pages) return;
    page += 1;
    onChange();
  });

  function updateSortHeadings() {
    Object.entries(sortOptions).forEach(([index, option]) => {
      const heading = table.tHead.rows[0].cells[Number(index)];
      const button = heading?.querySelector('button');
      if (!heading || !button) return;
      const active = sort === option.key;
      heading.setAttribute('aria-sort', active ? (direction === 'asc' ? 'ascending' : 'descending') : 'none');
      button.textContent = `${button.getAttribute('aria-label').replace('Sort by ', '')}${active ? (direction === 'asc' ? ' ↑' : ' ↓') : ''}`;
    });
  }

  function updateDirectionButton() {
    directionButton.textContent = direction === 'asc' ? 'Ascending' : 'Descending';
    directionButton.setAttribute('aria-label', `Sort ${direction === 'asc' ? 'ascending' : 'descending'}`);
  }

  updateSortHeadings();
  updateDirectionButton();
  return {
    params() {
      return { page, pageSize, sort, direction };
    },
    update(meta) {
      pages = Number(meta?.pages) || 0;
      const total = Number(meta?.total) || 0;
      status.textContent = `Page ${page} of ${Math.max(pages, 1)} (${total} ${total === 1 ? 'result' : 'results'})`;
      previous.disabled = page <= 1;
      next.disabled = page >= pages;
    },
    resetPage() {
      page = 1;
    }
  };
}

export async function loadCrudRows({
  loadingEl,
  banner,
  loadingMessage,
  errorMessage,
  fetchRows,
  renderRows
}) {
  setLoading(loadingEl, true, loadingMessage);
  try {
    renderRows(await fetchRows());
  } catch (err) {
    setBanner(banner, err.message || errorMessage, 'error');
  } finally {
    setLoading(loadingEl, false);
  }
}
