/**
 * Gravity Forms: stop mobile Go/Return (Enter) in a text input from submitting the
 * whole form early. If required fields on the current page are empty, focus the first
 * one and announce how many are left. If the page is complete, click its Next button
 * (multi-page) or let the normal submit happen (last/only page).
 *
 * Also sets enterkeyhint on text inputs so the mobile keyboard key says next/send.
 *
 * wp-proudcity#3041. Per-form off switch: data-proud-enter-guard="off" on the form,
 * set by the proud_gform_enter_guard filter in proud-gravityforms.php.
 */
(function () {
  'use strict';

  var TEXT_TYPES = ['text', 'email', 'tel', 'url', 'number', 'search', 'password', 'date', 'datetime-local', 'month', 'week', 'time', ''];
  var OPTIONAL_SUB_INPUTS = '.address_line_2, .name_prefix, .name_middle, .name_suffix';
  var ENHANCED_UI = '.chosen-container, .select2-container';
  var strings = window.proudGformEnter || {};

  function hasEnhancedSibling(select) {
    var parent = select.parentNode;
    return !!(parent && parent.querySelector(ENHANCED_UI));
  }

  function isVisible(el) {
    return el.getClientRects().length > 0;
  }

  function isTextInput(el) {
    if (!el || el.tagName !== 'INPUT') {
      return false;
    }
    if (TEXT_TYPES.indexOf((el.getAttribute('type') || '').toLowerCase()) === -1) {
      return false;
    }
    // Comboboxes and Enhanced UI search boxes use Enter to pick an option.
    return !(el.closest(ENHANCED_UI) || el.getAttribute('role') === 'combobox' ||
      el.hasAttribute('aria-autocomplete') || el.hasAttribute('list'));
  }

  // Returns the guarded form containing el, or null.
  function guardedForm(el) {
    var form = el.closest ? el.closest('.gform_wrapper form') : null;
    if (!form || form.getAttribute('data-proud-enter-guard') === 'off') {
      return null;
    }
    return form;
  }

  function pageScope(el, form) {
    return el.closest('.gform_page') || form;
  }

  // First control in a required field that has no value, or null when the field is filled.
  function firstEmptyControl(field) {
    var controls = field.querySelectorAll('input, select, textarea');
    var group = [];
    var i, c, type;

    for (i = 0; i < controls.length; i++) {
      c = controls[i];
      type = (c.getAttribute('type') || '').toLowerCase();

      if (c.disabled || ['hidden', 'button', 'submit', 'image', 'reset', 'file'].indexOf(type) !== -1) {
        continue;
      }
      // Enhanced UI (Chosen/Select2) widgets: the search box is not a value control.
      if (c.closest(ENHANCED_UI)) {
        continue;
      }
      if (c.closest(OPTIONAL_SUB_INPUTS)) {
        continue;
      }
      if (!isVisible(c)) {
        // Styled checkbox/radio inputs can be visually hidden; they still join the group below.
        // An Enhanced UI select is hidden next to its container but still holds the value.
        if (type !== 'checkbox' && type !== 'radio' && !(c.tagName === 'SELECT' && hasEnhancedSibling(c))) {
          continue;
        }
      }

      if (type === 'checkbox' || type === 'radio') {
        group.push(c);
      } else if (!c.value) {
        return c;
      }
    }

    if (group.length) {
      for (i = 0; i < group.length; i++) {
        if (group[i].checked) {
          return null;
        }
      }
      for (i = 0; i < group.length; i++) {
        if (isVisible(group[i])) {
          return group[i];
        }
      }
      return group[0];
    }

    return null;
  }

  // Empty visible required fields in scope, each as its first empty control.
  function emptyControls(scope) {
    var fields = scope.querySelectorAll('.gfield_contains_required');
    var empty = [];
    var i, control;

    for (i = 0; i < fields.length; i++) {
      if (!isVisible(fields[i])) {
        continue;
      }
      control = firstEmptyControl(fields[i]);
      if (control) {
        empty.push(control);
      }
    }

    return empty;
  }

  // A hidden Enhanced UI select can't take focus; focus the widget's own focusable control.
  function focusControl(control) {
    var widget, target;

    if (control.tagName === 'SELECT' && hasEnhancedSibling(control)) {
      widget = control.parentNode.querySelector(ENHANCED_UI);
      target = widget.querySelector('.chosen-search-input, .select2-selection, input, [tabindex]');
      if (target) {
        target.focus();
        return;
      }
    }

    control.focus();
  }

  // A middle page stays a middle page even when conditional logic hides its Next button.
  // A page showing a submit button is the last one (later pages can be hidden by logic).
  function isLastPage(scope, form) {
    var pages, submits, i;

    if (scope === form) {
      return true;
    }
    submits = scope.querySelectorAll('input[type="submit"], button[type="submit"], .gform_button');
    for (i = 0; i < submits.length; i++) {
      if (isVisible(submits[i])) {
        return true;
      }
    }
    pages = form.querySelectorAll('.gform_page');
    return scope === pages[pages.length - 1];
  }

  // Enter in a closed Chosen search box reaches us (Chosen only uses Enter while its list is open).
  function isGuardedTarget(el) {
    // Older Chosen builds give the search input no class, so match any input in the container.
    return isTextInput(el) || !!(el && el.tagName === 'INPUT' && el.closest('.chosen-container'));
  }

  function nextButton(scope) {
    var buttons = scope.querySelectorAll('.gform_next_button');
    var i;

    for (i = 0; i < buttons.length; i++) {
      if (isVisible(buttons[i])) {
        return buttons[i];
      }
    }

    return null;
  }

  // One polite live region per form, created ahead of use so it is in the accessibility tree.
  function getRegion(form) {
    var region = form.querySelector('.proud-gform-enter-status');

    if (!region) {
      region = document.createElement('div');
      region.className = 'proud-gform-enter-status';
      region.setAttribute('role', 'status');
      region.setAttribute('aria-live', 'polite');
      region.style.cssText = 'position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip:rect(0,0,0,0);clip-path:inset(50%);white-space:nowrap;border:0;';
      form.appendChild(region);
    }

    return region;
  }

  function clearRegion(region) {
    window.clearTimeout(region.proudSetTimer);
    window.clearTimeout(region.proudClearTimer);
    region.textContent = '';
  }

  function announce(form, count) {
    var region = getRegion(form);
    var template = count === 1 ? strings.one : strings.other;

    if (!template) {
      return;
    }

    clearRegion(region);

    // Wait for focus() to settle so the message is not cut off by the focus announcement.
    region.proudSetTimer = window.setTimeout(function () {
      // Alternate a trailing no-break space so an identical repeat still counts as a change.
      region.proudPad = !region.proudPad;
      region.textContent = template.replace('%d', count) + (region.proudPad ? ' ' : '');
      region.proudClearTimer = window.setTimeout(function () {
        region.textContent = '';
      }, 6000);
    }, 300);
  }

  function updateHints(form) {
    var inputs = form.querySelectorAll('input');
    var cache = [];
    var scopes = [];
    var i, j, scope, hint, idx;

    for (i = 0; i < inputs.length; i++) {
      if (!isTextInput(inputs[i])) {
        continue;
      }

      scope = pageScope(inputs[i], form);
      idx = scopes.indexOf(scope);
      if (idx === -1) {
        scopes.push(scope);
        idx = scopes.length - 1;
        cache[idx] = (emptyControls(scope).length > 0 || !isLastPage(scope, form)) ? 'next' : 'send';
      }
      hint = cache[idx];

      if (inputs[i].getAttribute('enterkeyhint') !== hint) {
        inputs[i].setAttribute('enterkeyhint', hint);
      }
    }
  }

  // Chosen 1.8.7's search input has no accessible name (WCAG 4.1.2); point it at the field label.
  // Runs on every GF form, including ones that opt out of the Enter guard.
  function labelChosen(root) {
    var containers = (root || document).querySelectorAll('.gform_wrapper .chosen-container');
    var i, j, select, label, inputs, selected, ids;

    for (i = 0; i < containers.length; i++) {
      // Chosen inserts its container directly after the select it replaces.
      select = containers[i].previousElementSibling;
      if (!select || select.tagName !== 'SELECT' || !select.id) {
        continue;
      }
      label = select.labels && select.labels[0];
      if (!label) {
        continue;
      }
      if (!label.id) {
        label.id = select.id + '_label';
      }
      ids = label.id;

      // Single select: also read the current choice, which Chosen keeps in this span.
      selected = containers[i].querySelector('.chosen-single > span');
      if (selected) {
        if (!selected.id) {
          selected.id = select.id + '_chosen_value';
        }
        ids += ' ' + selected.id;
      }

      inputs = containers[i].querySelectorAll('input');
      for (j = 0; j < inputs.length; j++) {
        if (!inputs[j].hasAttribute('aria-labelledby') && !inputs[j].hasAttribute('aria-label')) {
          inputs[j].setAttribute('aria-labelledby', ids);
        }
      }
    }
  }

  function updateAllHints() {
    var forms = document.querySelectorAll('.gform_wrapper form');
    var i;

    labelChosen(document);

    for (i = 0; i < forms.length; i++) {
      if (forms[i].getAttribute('data-proud-enter-guard') !== 'off') {
        getRegion(forms[i]);
        updateHints(forms[i]);
      }
    }
  }

  document.addEventListener('keydown', function (e) {
    var target = e.target;
    var form, scope, empty, next;

    if (e.defaultPrevented || e.key !== 'Enter' || e.isComposing || e.keyCode === 229) {
      return;
    }
    if (e.shiftKey || e.ctrlKey || e.altKey || e.metaKey) {
      return;
    }
    if (!isGuardedTarget(target)) {
      return;
    }

    form = guardedForm(target);
    if (!form) {
      return;
    }

    scope = pageScope(target, form);
    empty = emptyControls(scope);

    if (empty.length) {
      e.preventDefault();
      focusControl(empty[0]);
      announce(form, empty.length);
      return;
    }

    if (isLastPage(scope, form)) {
      return;
    }

    // Never submit from a middle page; advance only when GF shows a Next button.
    e.preventDefault();
    next = nextButton(scope);
    if (next) {
      next.click();
    }
  });

  function onChange(e) {
    var form = e.target && e.target.closest ? guardedForm(e.target) : null;
    var region;

    if (form) {
      if (e.type === 'input') {
        region = form.querySelector('.proud-gform-enter-status');
        if (region && region.textContent) {
          clearRegion(region);
        }
      }
      updateHints(form);
    }
  }

  document.addEventListener('input', onChange);
  document.addEventListener('change', onChange);
  // GF 3.2 can reveal fields after our load-time pass, so recompute when a field gets focus,
  // before the on-screen keyboard reads enterkeyhint.
  document.addEventListener('focusin', function (e) {
    var form = e.target && e.target.closest ? guardedForm(e.target) : null;

    if (form && isTextInput(e.target)) {
      updateHints(form);
    }
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', updateAllHints);
  } else {
    updateAllHints();
  }

  // GF re-renders the form on AJAX submit and page changes.
  if (window.jQuery) {
    window.jQuery(document).on('gform_post_render gform_page_loaded', updateAllHints);
    // GF can build Chosen after our render handlers run; label each widget when it is ready.
    window.jQuery(document).on('chosen:ready', function (e) {
      if (e.target && e.target.parentNode) {
        labelChosen(e.target.parentNode.parentNode || e.target.parentNode);
      }
    });
    // Chosen/Select2 fire change through jQuery, which native listeners never see.
    window.jQuery(document).on('change', 'select', function (e) {
      onChange(e);
    });
  }
})();
