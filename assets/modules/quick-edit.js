/*
 * This file is part of the Austral Admin Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

/**
 * Name of the messages sent to the page of the website, read by public/quick-edit/quick-edit.js.
 *
 * @type {string}
 */
const MESSAGE = "austral-quick-edit";

/**
 * send
 * A message to the page of the website. It holds no data and changes nothing in the admin: it is sent to any origin,
 * since the website can be on another host than the admin.
 *
 * @param {string} action saved or close
 *
 * @return {void}
 */
function send(action) {
  window.parent.postMessage({ name: MESSAGE, action: action }, "*");
}

/**
 * initQuickEdit
 * Page of the quick edit (templates/module/quick-edit.html.twig) in the frame of the modal of the website (component
 * Austral:QuickEdit): tells the website that the form is saved, or that the user closes it (button "cancel", key Escape).
 *
 * @return {void}
 */
export default function initQuickEdit() {
  if (document.querySelector("[data-quick-edit]") === null || window.parent === window) {
    return;
  }
  if (document.querySelector("[data-quick-edit-saved]") !== null) {
    send("saved");

    return;
  }
  document.querySelector("[data-quick-edit-close]")?.addEventListener("click", () => send("close"));
  document.addEventListener("keydown", (event) => {
    // Not the Escape that closes a modal opened by a field of the form
    if ("Escape" === event.key && !event.defaultPrevented) {
      send("close");
    }
  });
}
