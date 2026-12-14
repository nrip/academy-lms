/**
 * Catalogue page builder: reorder sections, add custom blocks, faculty/FAQ rows.
 * Presentation only — the server validates and saves the layout.
 */
(function (global) {
  'use strict';

  const labels = {
    hero: 'Title, image and fee',
    overview: 'Overview',
    objectives: 'What you will learn',
    audience: 'Who should attend',
    syllabus: 'Syllabus summary',
    faculty: 'Faculty',
    eligibility: 'Eligibility',
    documents: 'Required documents',
    faq: 'Frequently asked questions',
    batches: 'Batches and apply',
    html: 'Custom section',
  };

  function randomId() {
    const bytes = new Uint8Array(4);
    global.crypto.getRandomValues(bytes);
    return 'b' + Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
  }

  function usedLiveTypes(list) {
    const used = {};
    list.querySelectorAll('[data-acad-block]').forEach((item) => {
      const type = item.getAttribute('data-block-type');
      if (type && type !== 'html') {
        used[type] = true;
      }
    });
    return used;
  }

  function reindex(list) {
    list.querySelectorAll('[data-acad-block]').forEach((item, index) => {
      item.querySelectorAll('input, textarea, select').forEach((field) => {
        const name = field.getAttribute('name');
        if (name === null) {
          return;
        }
        field.setAttribute('name', name.replace(/blocks\[\d+]/, 'blocks[' + String(index) + ']'));
      });
    });
  }

  function refreshAddOptions(root) {
    const list = root.querySelector('[data-acad-block-list]');
    const select = root.querySelector('[data-acad-block-type]');
    if (list === null || !(select instanceof HTMLSelectElement)) {
      return;
    }
    const used = usedLiveTypes(list);
    Array.from(select.options).forEach((option) => {
      if (option.value === 'html') {
        option.hidden = false;
        option.disabled = false;
        return;
      }
      const taken = used[option.value] === true;
      option.hidden = taken;
      option.disabled = taken;
    });
    if (select.selectedOptions.length === 0 || select.selectedOptions[0].disabled) {
      const next = Array.from(select.options).find((option) => !option.disabled);
      if (next) {
        select.value = next.value;
      }
    }
  }

  function syncRich(scope) {
    if (global.Academy && global.Academy.Author && typeof global.Academy.Author.syncRichText === 'function') {
      global.Academy.Author.syncRichText(scope);
    }
  }

  function bootBlocks(root) {
    const list = root.querySelector('[data-acad-block-list]');
    if (list === null) {
      return;
    }

    root.addEventListener('click', (event) => {
      const target = event.target;
      if (!(target instanceof Element)) {
        return;
      }
      const item = target.closest('[data-acad-block]');
      if (target.closest('[data-acad-block-up]') && item !== null && item.previousElementSibling) {
        list.insertBefore(item, item.previousElementSibling);
        reindex(list);
      }
      if (target.closest('[data-acad-block-down]') && item !== null && item.nextElementSibling) {
        list.insertBefore(item.nextElementSibling, item);
        reindex(list);
      }
      if (target.closest('[data-acad-block-remove]') && item !== null) {
        item.remove();
        reindex(list);
        refreshAddOptions(root);
      }
      if (target.closest('[data-acad-block-add]')) {
        const select = root.querySelector('[data-acad-block-type]');
        const type = select instanceof HTMLSelectElement ? select.value : 'html';
        const templateId = type === 'html' ? 'acad-block-html-template' : 'acad-block-live-template';
        const template = document.getElementById(templateId);
        if (!(template instanceof HTMLTemplateElement)) {
          return;
        }
        const node = template.content.firstElementChild.cloneNode(true);
        if (!(node instanceof HTMLElement)) {
          return;
        }
        node.setAttribute('data-block-type', type);
        const typeField = node.querySelector('[data-acad-block-type-field]');
        if (typeField instanceof HTMLInputElement) {
          typeField.value = type;
        }
        const label = node.querySelector('[data-acad-block-label]');
        if (label !== null) {
          label.textContent = labels[type] || type;
        }
        const idField = node.querySelector('[data-acad-block-id]');
        if (idField instanceof HTMLInputElement) {
          idField.value = randomId();
        }
        list.appendChild(node);
        reindex(list);
        refreshAddOptions(root);
        syncRich(node);
      }
    });

    refreshAddOptions(root);
  }

  function bootRepeaters(root) {
    root.addEventListener('click', (event) => {
      const target = event.target;
      if (!(target instanceof Element)) {
        return;
      }
      const add = target.closest('[data-acad-repeater-add]');
      if (add !== null) {
        const kind = add.getAttribute('data-acad-repeater-add');
        const template = document.getElementById('acad-' + kind + '-template');
        const host = add.closest('[data-acad-repeater]');
        if (!(template instanceof HTMLTemplateElement) || host === null) {
          return;
        }
        const node = template.content.firstElementChild.cloneNode(true);
        if (!(node instanceof HTMLElement)) {
          return;
        }
        host.insertBefore(node, add);
        syncRich(node);
      }
      const remove = target.closest('[data-acad-repeater-remove]');
      if (remove !== null) {
        const row = remove.closest('[data-acad-repeater-row]');
        if (row !== null) {
          row.remove();
        }
      }
    });
  }

  function boot() {
    const root = document.querySelector('[data-acad-catalogue-builder]');
    if (!(root instanceof HTMLElement)) {
      return;
    }
    bootBlocks(root);
    bootRepeaters(root);
    syncRich(root);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})(window);
