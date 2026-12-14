/**
 * Course authoring helpers: confirm dialogs, release-rule fields, expand/collapse, slug suggestion, fee preview.
 * Presentation only — every change is still validated and saved by the server.
 */
(function (global) {
  'use strict';

  const Academy = global.Academy || {};

  /** Bootstrap modal used for every destructive confirmation (inline confirm() is blocked by CSP). */
  const Confirm = {
    modal: null,
    element: null,

    ensure() {
      if (this.element !== null) {
        return;
      }
      const wrapper = document.createElement('div');
      wrapper.className = 'modal fade';
      wrapper.tabIndex = -1;
      wrapper.setAttribute('aria-hidden', 'true');
      wrapper.setAttribute('aria-labelledby', 'acad-confirm-title');

      const dialog = document.createElement('div');
      dialog.className = 'modal-dialog modal-dialog-centered';
      const content = document.createElement('div');
      content.className = 'modal-content';

      const header = document.createElement('div');
      header.className = 'modal-header';
      const title = document.createElement('h2');
      title.className = 'modal-title h5';
      title.id = 'acad-confirm-title';
      title.textContent = 'Please confirm';
      header.appendChild(title);

      const body = document.createElement('div');
      body.className = 'modal-body';
      body.setAttribute('data-acad-confirm-message', '');

      const footer = document.createElement('div');
      footer.className = 'modal-footer';
      const cancel = document.createElement('button');
      cancel.type = 'button';
      cancel.className = 'btn btn-outline-secondary';
      cancel.setAttribute('data-bs-dismiss', 'modal');
      cancel.textContent = 'Keep it';
      const accept = document.createElement('button');
      accept.type = 'button';
      accept.className = 'btn btn-danger';
      accept.setAttribute('data-acad-confirm-accept', '');
      accept.textContent = 'Delete';
      footer.appendChild(cancel);
      footer.appendChild(accept);

      content.appendChild(header);
      content.appendChild(body);
      content.appendChild(footer);
      dialog.appendChild(content);
      wrapper.appendChild(dialog);
      document.body.appendChild(wrapper);

      this.element = wrapper;
      this.modal = global.bootstrap.Modal.getOrCreateInstance(wrapper);
    },

    ask(message, acceptLabel) {
      this.ensure();
      const element = this.element;
      element.querySelector('[data-acad-confirm-message]').textContent = message;
      const accept = element.querySelector('[data-acad-confirm-accept]');
      accept.textContent = acceptLabel || 'Delete';

      return new Promise((resolve) => {
        const onAccept = () => {
          cleanup();
          this.modal.hide();
          resolve(true);
        };
        const onHidden = () => {
          cleanup();
          resolve(false);
        };
        const cleanup = () => {
          accept.removeEventListener('click', onAccept);
          element.removeEventListener('hidden.bs.modal', onHidden);
        };
        accept.addEventListener('click', onAccept);
        element.addEventListener('hidden.bs.modal', onHidden);
        this.modal.show();
      });
    },
  };

  const slugify = (text) =>
    text
      .toLowerCase()
      .normalize('NFKD')
      .replace(/[\u0300-\u036f]/g, '')
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '')
      .slice(0, 100);

  Academy.Author = {
    boot() {
      this.bootConfirm();
      this.bootReleaseRule();
      this.bootCollapseAll();
      this.bootSlugSuggestion();
      this.bootFeePreview();
      this.bootBackToTop();
      this.revealAlert();
      this.bootRichText();
    },

    bootRichText() {
      document.querySelectorAll('[data-acad-lesson-form], [data-acad-catalogue-builder]').forEach((form) => this.syncRichText(form));
      document.querySelectorAll('.collapse').forEach((panel) => {
        panel.addEventListener('shown.bs.collapse', () => {
          this.syncRichText(panel);
        });
      });
      document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || typeof global.jQuery === 'undefined') {
          return;
        }
        const $ = global.jQuery;
        form.querySelectorAll('[data-acad-rich]').forEach((textarea) => {
          const $field = $(textarea);
          if (!$field.data('trumbowyg')) {
            return;
          }
          const html = String($field.trumbowyg('html') || '');
          const text = html.replace(/<[^>]+>/g, ' ').replace(/&nbsp;/gi, ' ').trim();
          $field.val(text === '' ? '' : html);
        });
      }, true);
    },

    syncRichText(scope) {
      if (typeof global.jQuery === 'undefined' || typeof global.jQuery.fn.trumbowyg !== 'function') {
        return;
      }
      const $ = global.jQuery;
      const root = scope instanceof Element ? scope : document;
      root.querySelectorAll('[data-acad-rich]').forEach((textarea) => {
        if (!(textarea instanceof HTMLTextAreaElement)) {
          return;
        }
        const panel = textarea.closest('[data-acad-lesson-panel]');
        const visible = panel === null
          ? !textarea.hidden && textarea.getClientRects().length > 0
          : !panel.hidden && textarea.getClientRects().length > 0;
        const $field = $(textarea);
        if (visible) {
          textarea.disabled = false;
          if ($field.data('trumbowyg')) {
            return;
          }
          $field.trumbowyg({
            svgPath: '/assets/vendor/trumbowyg/ui/icons.svg',
            autogrow: true,
            semantic: true,
            resetCss: true,
            btns: [
              ['strong', 'em'],
              ['h2'],
              ['unorderedList', 'orderedList'],
              ['link'],
              ['removeformat'],
            ],
            tagsToRemove: ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input'],
          });
          return;
        }
        if ($field.data('trumbowyg')) {
          $field.trumbowyg('destroy');
        }
      });
    },

    bootConfirm() {
      document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) {
          return;
        }
        const message = form.getAttribute('data-acad-confirm');
        if (message === null || form.getAttribute('data-acad-confirmed') === '1') {
          return;
        }
        event.preventDefault();
        Confirm.ask(message, form.getAttribute('data-acad-confirm-label') || 'Delete').then((accepted) => {
          if (accepted) {
            form.setAttribute('data-acad-confirmed', '1');
            form.submit();
          }
        });
      });
    },

    /** The "course day" box only matters for the "set day" release rule. */
    bootReleaseRule() {
      const apply = (select) => {
        const scope = select.closest('form');
        if (scope === null) {
          return;
        }
        const day = scope.querySelector('[data-acad-release-day]');
        if (day === null) {
          return;
        }
        const show = select.value === 'days_after_start';
        day.hidden = !show;
        const input = day.querySelector('input');
        if (input !== null) {
          input.disabled = !show;
          input.required = show;
        }
      };
      document.querySelectorAll('select[data-acad-release-rule]').forEach((select) => {
        select.addEventListener('change', () => apply(select));
        apply(select);
      });
    },

    bootCollapseAll() {
      document.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof Element)) {
          return;
        }
        const button = target.closest('[data-acad-collapse-all]');
        if (button === null) {
          return;
        }
        const open = button.getAttribute('data-acad-collapse-all') === 'open';
        document.querySelectorAll('[data-acad-chapter-body]').forEach((panel) => {
          const instance = global.bootstrap.Collapse.getOrCreateInstance(panel, { toggle: false });
          if (open) {
            instance.show();
          } else {
            instance.hide();
          }
        });
      });
    },

    /** Suggest the web address and course code from the title until the author edits them by hand. */
    bootSlugSuggestion() {
      const title = document.querySelector('[data-acad-suggest-from]');
      if (!(title instanceof HTMLInputElement)) {
        return;
      }
      const slug = document.querySelector('[data-acad-suggest-slug]');
      const code = document.querySelector('[data-acad-suggest-code]');
      const touched = new Set();
      [slug, code].forEach((input) => {
        if (input instanceof HTMLInputElement) {
          if (input.value.trim() !== '') {
            touched.add(input);
          }
          input.addEventListener('input', () => touched.add(input));
        }
      });
      title.addEventListener('input', () => {
        const base = slugify(title.value);
        if (slug instanceof HTMLInputElement && !touched.has(slug)) {
          slug.value = base;
        }
        if (code instanceof HTMLInputElement && !touched.has(code)) {
          const initials = base
            .split('-')
            .filter((word) => word.length > 0)
            .map((word) => word.charAt(0))
            .join('')
            .toUpperCase()
            .slice(0, 6);
          code.value = initials === '' ? '' : initials + '-' + String(new Date().getFullYear());
        }
      });
    },

    /** Live "fee + GST = total" line under the fee fields. */
    bootFeePreview() {
      const fee = document.querySelector('[data-acad-fee]');
      const gst = document.querySelector('[data-acad-gst]');
      const out = document.querySelector('[data-acad-fee-total]');
      if (!(fee instanceof HTMLInputElement) || !(gst instanceof HTMLInputElement) || out === null) {
        return;
      }
      const currency = document.querySelector('[data-acad-currency]');
      const render = () => {
        const amount = parseFloat(fee.value);
        const rate = parseFloat(gst.value);
        if (Number.isNaN(amount) || Number.isNaN(rate)) {
          out.textContent = 'Enter the fee and GST rate to see what the learner pays.';
          return;
        }
        const tax = Math.round(amount * rate) / 100;
        const total = amount + tax;
        const code = currency instanceof HTMLInputElement && currency.value !== '' ? currency.value.toUpperCase() : '';
        out.textContent =
          'Estimated total for the learner: ' + code + ' ' + total.toFixed(2) + ' (fee ' + amount.toFixed(2) + ' + GST ' + tax.toFixed(2) + ').';
      };
      [fee, gst, currency].forEach((input) => {
        if (input instanceof HTMLInputElement) {
          input.addEventListener('input', render);
        }
      });
      render();
    },

    bootBackToTop() {
      document.addEventListener('click', (event) => {
        const target = event.target;
        if (target instanceof Element && target.closest('[data-acad-scroll-top]') !== null) {
          event.preventDefault();
          global.scrollTo({ top: 0, behavior: 'smooth' });
        }
      });
    },

    /** After a failed save the page reloads; bring the message into view. */
    revealAlert() {
      const alert = document.querySelector('.alert-danger');
      if (alert !== null) {
        alert.scrollIntoView({ block: 'center' });
      }
    },
  };

  global.Academy = Academy;
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => Academy.Author.boot());
  } else {
    Academy.Author.boot();
  }
})(window);
