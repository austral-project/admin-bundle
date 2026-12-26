/*
 * This file is part of the Austral Admin Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

/**
 * Quick edit of the page displayed, on the website (component Austral:QuickEdit): opens the modal and loads the form of
 * the admin in its frame, closes it, and loads the page again once the form is saved. The messages of the frame come
 * from assets/modules/quick-edit.js.
 *
 * The listeners are on the document, not on the button: a website that replaces its content without loading the page again
 * puts the component in the part replaced, and the button displayed is always the one of the page displayed.
 *
 * Served as it is (assets:install), without build: no import, no dependency.
 */
const MESSAGE = "austral-quick-edit";

/**
 * find
 *
 * @param {Element} element
 *
 * @return {{dialog: HTMLDialogElement, frame: HTMLIFrameElement}|null}
 */
const find = (element) => {
  const container = element.closest("[data-austral-quick-edit]");

  return container === null ? null : {
    dialog: container.querySelector("[data-austral-quick-edit-dialog]"),
    frame: container.querySelector("[data-austral-quick-edit-frame]")
  };
};

/**
 * urlOf
 *
 * @param {HTMLIFrameElement} frame
 *
 * @return {URL} URL of the form of the page displayed
 */
const urlOf = (frame) => new URL(frame.dataset.australQuickEditFrame, window.location.href);

document.addEventListener("click", (event) => {
  const button = event.target instanceof Element ? event.target.closest("[data-austral-quick-edit-open], [data-austral-quick-edit-close]") : null;
  const quickEdit = button === null ? null : find(button);
  if(quickEdit === null)
  {
    return;
  }
  if(button.hasAttribute("data-austral-quick-edit-close"))
  {
    quickEdit.dialog.close();

    return;
  }
  // Loaded once: a modal closed by mistake keeps the values typed
  if(!quickEdit.frame.hasAttribute("src"))
  {
    quickEdit.frame.src = urlOf(quickEdit.frame).href;
  }
  quickEdit.dialog.showModal();
});

window.addEventListener("message", (event) => {
  const frame = [...document.querySelectorAll("[data-austral-quick-edit-frame]")].find((element) => element.contentWindow === event.source);
  if(event.source === null || frame === undefined || event.origin !== urlOf(frame).origin || event.data?.name !== MESSAGE)
  {
    return;
  }
  if(event.data.action === "saved")
  {
    window.location.reload();
  }
  else if(event.data.action === "close")
  {
    find(frame)?.dialog.close();
  }
});
