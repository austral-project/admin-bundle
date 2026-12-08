/*
 * This file is part of the Austral Admin Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import fs from "node:fs";
import { createRequire } from "node:module";
import path from "node:path";
import { fileURLToPath } from "node:url";
// design-bundle is installed next to admin-bundle (vendor/austral/design-bundle): a relative import, resolved from
// the real path of this file, also works when the bundles are symlinked (Composer "path" repository).
import configureAustralDesign from "../design-bundle/encore.mjs";

const __dirname = path.dirname(fileURLToPath(import.meta.url));

const ASSETS = path.resolve(__dirname, "assets");

/**
 * Folder of the Austral bundles installed in the project: vendor/austral of the working directory (Encore runs at the
 * root of the project). Not the folder of this file: with symlinked bundles, its real path is outside the project and
 * its neighbours are not the bundles of the project.
 */
const AUSTRAL_VENDOR = path.resolve(process.cwd(), "vendor/austral");

/**
 * Bundles that are not detected: admin-bundle itself and design-bundle, built by configureAustralAdmin().
 */
const EXCLUDED_BUNDLES = ["admin-bundle", "design-bundle"];

/**
 * Loads an ES module synchronously (require of an ES module, Node.js 22.12 and higher), so that configureAustralAdmin()
 * stays synchronous.
 */
const require = createRequire(import.meta.url);

/**
 * The encore.mjs of the other Austral bundles installed (vendor/austral/<bundle>/encore.mjs), by name of folder, in
 * alphabetical order. Only their paths are read here: a file is loaded by configureAustralAdmin(), after the filter of
 * the option "bundles".
 *
 * Contract of the encore.mjs of a bundle: its default export is a function (Encore, context) called by
 * configureAustralAdmin(), after the design system and before the entry of the administration is added:
 *   - Encore:  the Encore instance (it can add aliases, plugins...);
 *   - context: {options}, the options given to configureAustralAdmin();
 *   - return:  {admin?: string[]}, absolute paths of files (scripts, styles) added to the entry of the administration,
 *              after admin.js of admin-bundle; nothing to add nothing.
 * The function must not add an entry of its own, nor change the output of the build. The file has no top-level
 * await (it is loaded with require()).
 *
 * @type {Object<string, string>}
 */
const bundles = {};
if (fs.existsSync(AUSTRAL_VENDOR))
{
  for (const name of fs.readdirSync(AUSTRAL_VENDOR).sort())
  {
    const file = path.join(AUSTRAL_VENDOR, name, "encore.mjs");
    if (!EXCLUDED_BUNDLES.includes(name) && fs.existsSync(file))
    {
      bundles[name] = file;
    }
  }
}

/**
 * Configures an Encore instance of the project to build the administration: the design system of design-bundle,
 * the styles and the scripts of the admin, then those of the other Austral bundles installed (their encore.mjs, see
 * above), in one entry.
 *
 * The project calls it from its own webpack.config.mjs, before its own settings (output path, other entries...):
 *
 *   import Encore from "@symfony/webpack-encore";
 *   import configureAustralAdmin from "./vendor/austral/admin-bundle/encore.mjs";
 *
 *   configureAustralAdmin(Encore)
 *     .setOutputPath("public/build/")
 *     .setPublicPath("/build");
 *
 * @param {object} Encore  The Encore instance (import Encore from "@symfony/webpack-encore").
 * @param {object} options Options of configureAustralDesign() (debug, debugContext, themePath), and:
 * @param {string}  [options.entry]   Name of the entry of the administration (default: "austral-admin").
 * @param {boolean|string[]} [options.bundles] Austral bundles whose encore.mjs is called, by name of folder in
 *                                    vendor/austral (default: true, all of them; false: none).
 * @return {object} The Encore instance.
 */
export default function configureAustralAdmin(Encore, options = {})
{
  configureAustralDesign(Encore, options)
    .addAliases({
      "@austral/admin": ASSETS
    });

  const files = [path.join(ASSETS, "admin.js")];
  const enabled = options.bundles ?? true;
  for (const [name, file] of Object.entries(bundles))
  {
    if (enabled === false || (Array.isArray(enabled) && !enabled.includes(name)))
    {
      continue;
    }
    const configure = require(file).default;
    if (typeof configure !== "function")
    {
      continue;
    }
    const result = configure(Encore, { options });
    files.push(...(result?.admin ?? []));
  }

  return Encore.addEntry(options.entry ?? "austral-admin", files);
}

export { ASSETS as assetsPath, bundles as australBundles };
