/*
 * This file is part of the Austral Admin Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { DomEventManager } from "@austral/design";
import Confirm from "@austral/design/components/confirm/confirm.js";

/**
 * Selection of the rows of the lists of a page and the actions on them (templates/module/_batch.html.twig):
 *  - [data-batch-item]: the checkbox of a row, value: the id of the entity. An entity shown in several sections of the page
 *    is selected in all of them, and counted once;
 *  - [data-batch-all]: selects the rows of its list (.austral-list); the children closed in a tree are left out: what is
 *    not seen is not selected;
 *  - [data-batch]: the bar of the actions, hidden while nothing is selected, value: the selector of the form;
 *  - [data-batch-action], [data-batch-value], [data-batch-confirm…]: a button of the bar.
 *
 * The listeners are on the document, once: they still work after a page loaded by the ReloadTrigger module, whose
 * checkboxes are all unchecked (the selection starts again).
 */
const ITEM = "input[data-batch-item]";
const ALL = "input[data-batch-all]";

/**
 * isShown
 * The row of the checkbox is not in the closed children of a tree (component toggle).
 *
 * @param {HTMLInputElement} item
 *
 * @return {boolean}
 */
function isShown(item) {
  return null === item.closest("[data-toggle]:not(.open)");
}

/**
 * listItems
 *
 * @param {HTMLInputElement} all Checkbox "select all" of a list
 *
 * @return {HTMLInputElement[]} the checkboxes of the rows of its list
 */
function listItems(all) {
  return [...(all.closest(".austral-list")?.querySelectorAll(ITEM) ?? [])];
}

/**
 * selectedIds
 *
 * @return {Set<string>} the ids of the entities selected in the page
 */
function selectedIds() {
  return new Set([...document.querySelectorAll(`${ITEM}:checked`)].map((item) => item.value));
}

/**
 * setState
 * Checks or unchecks a checkbox; field::change updates the style of the checkbox of design-bundle (component choice).
 *
 * @param {HTMLInputElement} input
 * @param {boolean}          checked
 * @param {boolean}          [indeterminate=false]
 *
 * @return {void}
 */
function setState(input, checked, indeterminate = false) {
  input.checked = checked;
  input.indeterminate = indeterminate;
  DomEventManager.dispatch("field::change", {}, input);
  if (indeterminate) {
    // The box is filled, with the picto minus
    input.closest(".field-checkbox")?.classList.add("is-checked");
  }
}

/**
 * setText
 * Written only when it changes: a region with the role status announces it.
 *
 * @param {HTMLElement|null} element
 * @param {string}           text
 *
 * @return {void}
 */
function setText(element, text) {
  if (element && element.textContent !== text) {
    element.textContent = text;
  }
}

/**
 * refresh
 * The checkboxes "select all", the number selected and the bar, from the checkboxes of the rows.
 *
 * @return {void}
 */
function refresh() {
  const bar = document.querySelector("[data-batch]");
  if (!bar) {
    return;
  }
  document.querySelectorAll(ALL).forEach((all) => {
    const items = listItems(all).filter((item) => item.checked || isShown(item));
    const checked = items.filter((item) => item.checked).length;
    setState(all, checked > 0 && checked === items.length, checked > 0 && checked < items.length);
  });

  const count = selectedIds().size;
  const max = Number.parseInt(bar.dataset.batchMax ?? "", 10);
  const tooMany = max > 0 && count > max;
  let text = "";
  if (count > 0) {
    text = (bar.dataset.batchLabel ?? "").replace("%count%", String(count));
    text += tooMany ? ` - ${bar.dataset.batchMaxLabel ?? ""}` : "";
  }
  const element = bar.querySelector("[data-batch-count]");
  setText(element?.querySelector("p") ?? element, text);
  setText(document.querySelector("[data-batch-status]"), text);
  bar.querySelectorAll("[data-batch-action]").forEach((button) => {
    button.disabled = tooMany;
  });
  bar.hidden = 0 === count;
}

/**
 * select
 * Selects or unselects entities, in every list of the page.
 *
 * @param {Set<string>} ids
 * @param {boolean}     checked
 *
 * @return {void}
 */
function select(ids, checked) {
  document.querySelectorAll(ITEM).forEach((item) => {
    if (ids.has(item.value) && item.checked !== checked) {
      setState(item, checked);
    }
  });
  refresh();
}

/**
 * onChange
 * A checkbox changed by the user: a row, or all the rows of a list.
 *
 * @param {Event} event
 *
 * @return {void}
 */
function onChange(event) {
  const input = event.target;
  if (!(input instanceof HTMLInputElement)) {
    return;
  }
  if (input.matches(ALL)) {
    const items = listItems(input).filter((item) => !input.checked || isShown(item));
    select(new Set(items.map((item) => item.value)), input.checked);
  } else if (input.matches(ITEM)) {
    select(new Set([input.value]), input.checked);
  }
}

/**
 * send
 * Writes the action in the form and sends it, by the ReloadTrigger module when the page uses it. The checkboxes selected
 * belong to the form (attribute form); an entity selected in several sections is sent once.
 *
 * @param {HTMLFormElement} form
 * @param {HTMLElement}     button
 *
 * @return {void}
 */
function send(form, button) {
  const ids = new Set();
  document.querySelectorAll(`${ITEM}:checked`).forEach((item) => {
    if (ids.has(item.value)) {
      item.removeAttribute("form");
    }
    ids.add(item.value);
  });
  form.querySelector('[data-batch-field="action"]').value = button.dataset.batchAction;
  form.querySelector('[data-batch-field="value"]').value = button.dataset.batchValue ?? "";
  form.requestSubmit();
}

/**
 * onClick
 * A button of the bar: the action, after its confirmation when it has one, or the end of the selection.
 *
 * @param {MouseEvent} event
 *
 * @return {void}
 */
function onClick(event) {
  const button = event.target instanceof Element ? event.target.closest("[data-batch-action], [data-batch-clear]") : null;
  const bar = button?.closest("[data-batch]");
  if (!bar) {
    return;
  }
  if (button.hasAttribute("data-batch-clear")) {
    select(selectedIds(), false);
    // The bar is hidden, with the button that had the focus
    document.querySelector(`${ALL}, ${ITEM}`)?.focus();

    return;
  }
  const form = document.querySelector(bar.dataset.batch);
  if (!(form instanceof HTMLFormElement) || 0 === selectedIds().size) {
    return;
  }
  const menu = button.closest("[data-toast]");
  if (menu) {
    DomEventManager.dispatch("component::action.close", {}, menu);
  }
  if (!button.dataset.batchConfirm) {
    send(form, button);

    return;
  }
  Confirm.ask({
    title: button.dataset.batchConfirm,
    text: button.dataset.batchConfirmText,
    yes: bar.dataset.batchYes,
    no: bar.dataset.batchNo,
    color: button.dataset.batchConfirmColor,
  }, () => send(form, button));
}

/**
 * initBatchActions
 * Called once by admin.js; the bar is updated again after each initialization of the components (a list loaded by the
 * ReloadTrigger module).
 *
 * @return {void}
 */
export default function initBatchActions() {
  DomEventManager.addListener("change", onChange);
  DomEventManager.addListener("click", onClick);
  DomEventManager.addListener("component::initialize.finish", refresh);
  refresh();
}
