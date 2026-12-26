/*
 * This file is part of the Austral Admin Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

// Entry of the administration (built by the project, see encore.mjs): the design system, then the admin styles.
import "@austral/design/styles/app.scss";
import "@austral/admin/styles/admin.scss";
import { Loader, DomEventManager, Config } from "@austral/design";
import initBatchActions from "./modules/batch-actions.js";
import initInterfaceTheme from "./modules/interface-theme.js";
import initQuickEdit from "./modules/quick-edit.js";

if(window.STORYBOOK === undefined)
{
  Config.disableModule("Storybook");
}

DomEventManager.addListener("DOMContentLoaded", async () => {
  await Loader.initialize();
  initInterfaceTheme();
  initBatchActions();
  initQuickEdit();
});
