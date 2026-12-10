/*
 * This file is part of the Austral Admin Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { DomEventManager } from "@austral/design";

/**
 * Themes of the interface, as the classes of the body set by templates/layout.html.twig.
 *
 * @type {string[]}
 */
export const THEMES = ["auto", "light", "dark"];

/**
 * applyInterfaceTheme
 * Sets the theme on the body: its class (auto, light or dark), and the class dark for the dark theme, or for the
 * theme auto when the system is in dark mode (as Page.checkSystemTheme() of design-bundle).
 *
 * @param {string} theme
 *
 * @return {void}
 */
export function applyInterfaceTheme(theme) {
  const body = document.body;
  body.classList.remove(...THEMES);
  body.classList.add(theme);
  body.classList.toggle("dark", "dark" === theme || ("auto" === theme && window.matchMedia("(prefers-color-scheme: dark)").matches));
}

/**
 * currentInterfaceTheme
 *
 * @return {string} the theme of the body (the class dark alone is also set by the theme auto)
 */
function currentInterfaceTheme() {
  const classList = document.body.classList;
  if (classList.contains("auto")) {
    return "auto";
  }

  return classList.contains("light") ? "light" : (classList.contains("dark") ? "dark" : "auto");
}

/**
 * saveInterfaceTheme
 * Applies the theme of the input at once, then saves it (POST of its form, with the CSRF token of the admin). When
 * the save fails, the previous theme and its choice come back.
 *
 * @param {HTMLFormElement}  form
 * @param {HTMLInputElement} input
 *
 * @return {Promise<void>}
 */
async function saveInterfaceTheme(form, input) {
  if (!input.checked || !THEMES.includes(input.value) || form.hasAttribute("data-interface-theme-reverting")) {
    return;
  }
  const previous = currentInterfaceTheme();
  if (previous === input.value) {
    return;
  }
  applyInterfaceTheme(input.value);
  try {
    const response = await fetch(form.action, {
      method: "POST",
      body: new FormData(form),
      credentials: "same-origin",
      headers: { "X-Requested-With": "XMLHttpRequest" },
    });
    if (!response.ok) {
      throw new Error(`HTTP ${response.status}`);
    }
  } catch (error) {
    applyInterfaceTheme(previous);
    const previousInput = form.querySelector(`input[type="radio"][value="${previous}"]`);
    if (previousInput instanceof HTMLInputElement) {
      // The switcher of design-bundle follows field::change: not saved again while reverting
      form.setAttribute("data-interface-theme-reverting", "");
      previousInput.checked = true;
      DomEventManager.dispatch("field::change", {}, previousInput);
      form.removeAttribute("data-interface-theme-reverting");
    }
    console.warn("Austral admin - The theme of the interface is not saved", error);
  }
}

/**
 * bindInterfaceThemeForms
 * Listens to the choices of the switchers of the theme not bound yet (form[data-interface-theme] of
 * templates/layout/header.html.twig). The switcher of design-bundle checks a choice and dispatches field::change on
 * its input (no native change event, and field::change does not bubble): the listeners are on the inputs.
 *
 * @return {void}
 */
function bindInterfaceThemeForms() {
  document.querySelectorAll("form[data-interface-theme]:not([data-interface-theme-bound])").forEach((form) => {
    form.setAttribute("data-interface-theme-bound", "");
    form.querySelectorAll('input[type="radio"]').forEach((input) => {
      DomEventManager.addListener("field::change", () => saveInterfaceTheme(form, input), input);
    });
  });
}

/**
 * initInterfaceTheme
 * Switcher of the theme in the account menu: bound now, and again after each initialization of the components (a
 * header reloaded by ReloadTrigger).
 *
 * @return {void}
 */
export default function initInterfaceTheme() {
  bindInterfaceThemeForms();
  DomEventManager.addListener("component::initialize.finish", bindInterfaceThemeForms);
}
