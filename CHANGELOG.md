# Changelog

All notable changes to this bundle are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html). All Austral bundles share the same major and minor version.

## [Unreleased]

The bundle is rewritten for 4.0 on form-bundle, list-bundle, filter-bundle and security-bundle 4: the same way
of writing an Admin class, without the service container and the routes that change data with a GET. As in 3.1,
every page goes through http-bundle (`AdminHttpEvent`, `HttpAdminEventSubscriber`, `AdminHandler`,
`AdminController`). The styles, scripts and form theme come from design-bundle 4. See UPGRADE-4.0.

### Added

- Quick edit from the website: the component `<twig:Austral:QuickEdit/>` shows, to a user who can edit the entity of the page displayed, a button that opens a short form of the admin in a modal. It works on a website that replaces its content without loading the page again. See the README, "Quick edit from the website"
  - `Admin::configureQuickFormMapper()` and the event `AdminEvents::FORM_QUICK_CONFIGURE` (`austral.admin.form.quick_configure`): its fields
  - Route `/{id}/quick-edit` (`ModuleAction::QUICK_EDIT`, right of the edition), `Page\QuickEditPage`, `@AustralAdmin/module/quick-edit.html.twig`
  - `QuickEdit\QuickEditObjectProviderInterface` (tag `austral.admin.quick_edit_object`, autoconfigured) and `QuickEdit\QuickEditObject`: the entity of the page displayed
  - `public/quick-edit/`: the style and the script of the button, without build (`assets:install`)
- Batch actions (`austral_admin.batch_actions`, false by default; `batchActions` by module, in YAML and in `#[AsAdminModule]`): checkboxes in the list and a bar with the actions on the selection. See the README, "Batch actions"
  - Actions added by the admin: `delete`, and `change.<column>` for each `SwitchColumn` / `ChoicesColumn` with `ListAdminEvent::toggle()`
  - `ListAdminEvent::addBatchAction()`, `removeBatchAction()` and `getBatchActions()`; `Page\BatchAction` (options `granted` and `handler` required), `Event\BatchAdminEvent` (`refuse()`)
  - Route `POST /batch` (`ModuleAction::BATCH`, no role of its own, CSRF token), 500 entities at most, saved by 100; `QueryAdminEvent::CONTEXT_BATCH`
  - Event `AdminEvents::BATCH` (`austral.admin.object.batch`), once the action is saved
  - Option `batchConfirm` of a module (YAML and `#[AsAdminModule]`): the batch actions, or their values, that ask for a confirmation; `BatchAction::withConfirm()`
  - `assets/modules/batch-actions.js`, `assets/styles/section/batch.scss`; variable `batch` of `module/list.html.twig`
- Option `objectRightsSharing` of a module (YAML and `#[AsAdminModule]`, false by default): the owner of an object shares it with his groups. `ModuleDefinition::isObjectRightsSharingEnabled()`, read by security-bundle; the container does not compile without `objectRights`
- Rights by object (`austral_admin.object_rights`, false by default; `objectRights` by module, in YAML and in `#[AsAdminModule]`). See the README, "Rights by object"
  - `Security\ObjectRightRuleInterface` (tag `austral.admin.object_right`, autoconfigured): `restrict()` for the queries, `isGranted()` for an object; every rule must accept
  - Role `_ALL_OBJECTS` (`ModuleAction::ALL_OBJECTS`): the rules are not asked. It is in the form of the groups and in `austral:admin:roles` for the modules with the option
  - `Security\ObjectAccess`, applied by `EntityQuery`: list, export, form and every action
  - `Module::isGranted()`: optional second argument, the entity
  - The compilation of the container fails when a module has the option without any rule
- Deletion of an entity (`Deletion\ObjectDeleter`, `austral.admin.object_deleter`), used by the actions delete, truncate and batch
  - Event `AdminEvents::DELETE` (`austral.admin.object.delete`, `DeleteAdminEvent`): `refuse()` keeps the entity and shows the reason, `replace()` when the listener does the deletion its own way
  - Event `AdminEvents::DELETE_MESSAGES` (`austral.admin.object.delete_messages`, `DeleteMessagesEvent`): the texts of the confirmations and of the messages
  - `ObjectAdminEvent::getDeletion()`: `deleted`, or the status given to `replace()`
- List theme: `data-confirm-parameters` in the `attr` of a POST action, the parameters of the translations of `data-confirm` and `data-confirm-text`
- Dashboard as in 3.1: `DashboardEvent::addTile()`, `addStatus()` and `addAction()` with the values `Dashboard\Tile` (a number, its link or a tile of information), `Dashboard\Status` (a setting, "Yes" / "No") and `Dashboard\Action` (a shortcut); the bundles fill the three blocks of the admin (tiles and statuses side by side, the tiles the size of the tiles of the modules, the actions under them), by position, the same keyname replaces a value; the admin adds the status `https`. Texts `dashboard.tiles.title`, `dashboard.statuses.*`, `dashboard.actions.title` (en/fr).
- Dashboard: the tiles of the modules follow the option `tile` of a module (`tile: { enabled: false }` hides its tile, the module stays in the navigation; `tile.position` orders the tiles), `Navigation::tiles()`.
- Two-factor authentication (`security.two_factor`, false by default), with security-bundle and scheb/2fa-bundle: an authenticator application or a code by email, one method by user. See the README, "Two-factor authentication"
  - Page of the code after the login (`/login/2fa`, `TwoFactorLoginPage`): code or recovery code, trusted device, new code by email
  - Fieldset "Two-factor authentication" of my account (`/me`, `TwoFactorPage`, `@AustralAdmin/account/two-factor.html.twig`): enable, change or disable a method and create new recovery codes, with the current password; the recovery codes are shown once, in a modal
  - Route `austral_admin_two_factor_reset` (`POST /two-factor/{id}/reset`): a root user removes the method of another user
  - `TwoFactorSetupListener`: a user whose role is in `austral_security.two_factor.required_roles` and who has no method is redirected to this page from every URL of the firewall `austral_admin`, except the logout and the theme
  - Password reset page: box "Forget my trusted devices" (not checked by default), for a user with a two-factor method
  - `TwoFactorPass` stops the compilation when `SchebTwoFactorBundle` or `two_factor` of the firewall `austral_admin` is missing, or when another firewall with the same `context` logs users in without `two_factor`, or when `remember_me` of the admin has no `trustedTokenVersion` in `signature_properties`; it gives the "remember me" cookies of the admin a secret of their own
  - Mails of `SecurityMailListener`: the code, and a notice when the method is enabled, changed or removed
  - The routes always exist and answer 404 without `security.two_factor`
- Option `roles` of a module (YAML, argument `roles` of `#[AsAdminModule]`, `ModuleDefinition::getRoles()`): roles that are not those of an action (role => name, `false` to remove one), created by `austral:admin:roles` (listed by `--dry-run`) and shown in the form of the groups with the label `roles.<name>`. `ModuleRoles::isDeclarable()` tells whether a role can be declared
- `AdminUrlGenerator::back()`: the page the request comes from when it is a page of the site, else the dashboard
- Dependencies: bacon/bacon-qr-code, psr/log and scheb/2fa-bundle
- `ListUrlStore::BACK_PARAMETER` (`_back`): an action of a module sent from the list of another module goes back to the path given in this query parameter (a path of this site only), instead of the list of its own module (`EntityActions`, `ListUrlStore::back()`); `AdminUrlGenerator::toggle()` takes other query parameters
- `NavigationVariantProviderInterface`: a variant provider whose variants are shown in the menu of the admin. A module in the navigation whose first level of variants is given by such a provider gets one item by variant in its sub menu (before its children), when there are at least two; the item of the variant of the page is current (`Navigation`, which receives `ModuleFactory`; `ModuleFactory::navigationVariants()`, which builds no Admin nor entity manager)
- `AustralAdminExtension::prepend()` gives http-bundle the directive `style-src-attr 'unsafe-inline'` of the Content Security Policy of the admin (`CONTENT_SECURITY_POLICY_DIRECTIVES`): SunEditor, the wysiwyg, sets style attributes, which a nonce cannot allow; the `<style>` and `<script>` elements keep their nonce. A directive `style-src-attr` in `austral_http.content_security_policy.admin` replaces it
- `HttpAdminEventSubscriber` sets the security context `admin` of http-bundle (`HttpRequest::setSecurityContext()`) on `austral.event.http.request.initialise`: the requests of the admin get the Content Security Policy and the security headers of `austral_http.content_security_policy.admin` and `austral_http.security_headers.admin`, merged with `default`
- Create or edit the entity of an `EntityField` (form-bundle) in a modal: `EntityFieldModalListener` (event `austral.form.field.build`, admin requests only) gives the field `create_url` and `edit_url` (with the token `__id__`, `EntityFieldModalListener::ID_TOKEN`), the URLs of the form of the module of its entity with `view=modal`, in the language of the page, each one only when the action is granted. The module is the one of `admin_module`, else the only entity module of the class of the field (none with several modules); a module with variants gets no URL; an `admin_module` unknown or not managing the class of the field throws a `\LogicException`
- `view=modal` on the actions `create` and `edit` of an entity module (`FormPage::VIEW_PARAMETER`, `FormPage::VIEW_MODAL`, `FormPage::isModalRequest()`, `AdminHandler::isModal()`; any other value: the page): the JSON of the modals of design-bundle, `{status: "success", templateHtml}` with the form alone (template `@AustralAdmin/module/form-modal.html.twig`, `FormPage::TEMPLATE_MODAL`; HTTP 422 with errors), and after the save `{status: "success", modalClose: true, events: [{name: "entity-field::saved", values: {id, label, create}}]}` (`FormPage::EVENT_SAVED`, label of `ListConfigurator::label()`), without flash message. The form of a modal is named `form_modal_<key of the module>_<8 hex>` (suffix in the query parameter `modal`, `FormPage::MODAL_PARAMETER`, checked by `FormPage::MODAL_SUFFIX_PATTERN`, else a new one), its CSRF token id is `form_modal_<key of the module>`. An entity opened in a language without translation shows the message only (translation `translation.missing.modal`; HTTP 409 for a POST)
- `FormPage::createForm()`: optional argument `$name`, the name of the form (`FormPage::FORM_NAME` by default)
- `PageAdminEvent::setStatus()` / `getStatus()`: the status code of the template rendered by an action of a page module or by an extra action (200 by default), e.g. `Response::HTTP_UNPROCESSABLE_ENTITY` for a form with errors, as the form of an entity
- Template of the form (`@AustralAdmin/module/form.html.twig`, `FormPage::TEMPLATE`): variable `save` (true by default); `false` hides the buttons "save" and "save and go back" (a page module showing a form read only to a user without the right to change it)
- Headband: the picto of the module (`picto` of its configuration) on its list, tiles, page and configuration; on the page of an element (form, missing translation, my account) a back button in its place, to the same page as "cancel" (`backUrl` of `Austral:Headband`, design-bundle)
- Flash messages of the admin shown as notifications of design-bundle (stack fixed on the screen, `@AustralDesign/components/notification/notifications.html.twig`, block `flashes` of `layout.html.twig`) instead of unstyled `div.austral-admin-flash`; the pages of the firewall keep their alerts in the login card
- Theme of the interface in the account menu of the header: a switcher (auto, light, dark, design-bundle `Austral:Form:Fields:Switcher`) applies the theme at once and saves it for the user of the session (`assets/modules/interface-theme.js`; route `austral_admin_my_account_theme`, `POST /me/theme` with the CSRF token of the admin, `AccountPage::saveInterfaceTheme()`: 204 for the script, else a redirect to the page of the site it comes from; 400 for an unknown theme)
- `host` (null by default: no change): the admin on its own host (`admin.example.com`). Every route of `AdminRouteLoader` (pages, modules, login, logout, login link, password reset, my account) gets this host, so the admin answers 404 on another host and its URLs are generated on it (absolute from another host, links of the mails included); `path` can then be `/` (the parameter `%austral_admin.path%` is then empty). Validated: a host name, no scheme, port, path, wildcard or placeholder (`{domain}`). Parameter `%austral_admin.host%` (empty without host), for `host:` of the firewall and of the access rules in security.yaml; README section "Admin on a subdomain" (sharing the session with the website: `cookie_domain`, firewall `context`, warnings)
- Action `translate` of the entity modules (`ModuleAction::TRANSLATE`, right of the edition, role `_EDIT`; route `POST /{id}/translate/{language}` with the CSRF token of the admin, only with `languages.content`): creates the translation of a translated entity (`TranslateMasterInterface`) in a language of the content, a copy of its reference translation by the entity manager of the module (its event of duplication), then opens the form in this language (`flash.translated`); a translation that exists is not created again. The page of an entity opened in a language without translation shows a message and the button "Create the translation" (template `@AustralAdmin/module/translation.html.twig`, translations `translation.missing.*`, `actions.translate`) instead of the form
- `FormPage::assertTranslation()` and `FormPage::defaultLanguage()`; without language in the URL, the form of a translated entity is in the language of the interface (of the user) when the entity has a translation in it, else in the language of its reference translation
- `Security\ActionSanitizer` (service, used by the Twig function `austral_admin_is_local_url(url)` and the filter `austral_admin_action_attr`): URL of the site and allow list of the attributes of an action
- Headband of the form: two actions with the same name (a child of an `ActionGroup` named as another action) throw a `\LogicException`

- `FormPage::createForm()` and `FormPage::save()`: the form of an entity of a module as the page builds it (language of the module, mapper configured by `AdminEvents::FORM_CONFIGURE`, Austral form type with extra options such as `method`) and its save (`FORM_SAVE_BEFORE`, entity manager of the module, `FORM_SAVE_AFTER`), for the forms handled outside the page (mcp-bundle); `handle()` uses them, without change
- `extendActions`: long form `{ method, picto, target, is_internal, post, confirm }` beside the short form `name: method` (YAML and `#[AsAdminModule]`), the options of the buttons of the action in the rows of the list and in the headband of the form: `picto`; `target` (`null`, `_self`, `_blank`, `_parent`, `_top`; `_blank` makes the action external, `is_internal` false); `is_internal` (`true`); `post` (`false`; `true`: a button sending a form in POST with the CSRF token of the admin); `confirm` (translation key of the question of the confirmation modal). Refused at the compilation of the container: `post: true` with a `target`, `confirm` without `post: true`, an unknown key or a wrong type
- `ModuleDefinition::getExtendActionOptions()`: the options of the buttons of the extra actions by action (`picto`, `target`, `is_internal`, `post`, `confirm`); `getExtendActions()` still gives the methods (name => method)
- `Page\FormAction` (extends `Austral\Contracts\Action\Action`): an action of the page of the form, option `method` (`get` by default, or `post`: `FormAction::METHOD_GET`, `FormAction::METHOD_POST`), given to its view
- The actions of the headband of the form of an existing entity are `FormAction` of the `FormMapper` (form-bundle), added before `AdminEvents::FORM_CONFIGURE`, each one only when granted: the extra actions with the options of their configuration, create, duplicate (POST, confirmed with the text `confirm.duplicate_text`, as in the list) and delete (POST, its modal). `configureFormMapper()` of the Admin and the listeners remove, replace or add actions (`FormMapper::addAction()`, `removeAction()`); an action added in PHP is filtered only by its option `granted`. The actions of an `ActionGroup` are rendered one after the other (no menu in the headband)
- Headband of the form: the picto, `is_internal`, `target`, `attr`, `class`, `theme`, `color` and label (`label`, `label_parameters`, `translation_domain`, else `austral`) of each action; a button with its picto only has its label as `aria-label`; an action opening a new tab has "label (new window)" as `aria-label` and `title` (`actions.new_window` of design-bundle)
- Dependency `symfony/options-resolver` (`^7.4`), used by `FormAction`
- Sortable module (`sortable`): the list page has a first column with the handle of each row (`list.sort.*`), sortable rows (`body_attr` of list-bundle, component `sortable` of design-bundle) and the form `#austral-admin-sort` (POST + CSRF to the action `sort`), sent by the ReloadTrigger module after a move; not in the export nor for a table with children; needs the right to edit. A list with children in the layout `list` of list-bundle (`ListMapper::LAYOUT_LIST`) is sortable level by level (each list of children sends the ids of the siblings to the action `sort`). A column `sort` (`ListConfigurator::SORT_COLUMN`) given by the Admin (its own handles) is kept as is, no column is added; the attributes of `body_attr` given by the Admin (e.g. `data-sortable-group`, `data-sortable-form-values`, `data-sortable-confirm`) are kept, those of the admin (`data-sortable`, `data-sortable-handle`, `data-sortable-form`) are added when missing
- List: the label of a section is a title (`Austral:Title`, `h2`) with the number of elements below it (`div.austral-admin-section-heading`, on the left of the filters of the section), for every list; a section without label shows the number only
- The confirmation of a deletion, of a duplication and of the truncate has a text after the question (`confirm.delete_text`, `confirm.duplicate_text`, `confirm.truncate_text`), in the confirmation modal of the list (`data-confirm-text`, translated by the list theme) and in the modal of deletion of the form; the question of the truncate no longer holds this text
- The confirm button of a deletion (row of the list, page of the form) and of the truncate is in the danger color (`tertiary`, `data-confirm-color` of the confirmation modal of design-bundle); an extra action can give its own with `'attr' => ['data-confirm-color' => …]`
- Configuration page drawn as in 3.1: a section by category (its title, its description `configuration.descriptions.<category>`), a card by group (`Austral:Details` of design-bundle, on two columns when there are several), the statuses as badges (`Austral:Status`), the values in boxes; styles `assets/styles/section/configuration.scss`. `ConfigurationCheck`: `group` and `translateGroup` (the card of the line), `status` null for a line with a value only, `value` a string or a list of strings; `ConfigurationCheckEvent::getGroupsByCategory()`, the variable `categories` of the template (instead of `checks`).
- Tiles (children of a container module, variants of a level, modules of the dashboard) drawn by `Austral:Tiles` of design-bundle, as in 3.1 (the color of the position, the illustration of the `pictoTile`); the tiles of the variants take the `pictoTile` of the module before its `picto`.
- `security.login_link` (false by default), as `security.password_reset`: the page "login link" and its link on the login page; `LoginLinkPass` stops the compilation when the firewall `austral_admin` (`AustralAdminBundle::FIREWALL`) has no `login_link`. The configuration page shows a warning when the link is enabled without mail sender.
- Login pages: `security.background` (image of the right column, null for none), `security.website_url` (link "Back to the website", null to hide it) and `security.credits` (`label`, `link_entitled`, `link_url`) as in 3.1, given to Twig in the global `austral_admin.security`; translations `authentication.*` of the pages.
- `reload_trigger.enabled` (true by default): the forms of the edit pages and the rows of the lists are sent by the ReloadTrigger module of design-bundle; `FormMapper::setAttr()` changes the attributes of the `<form>` (`'data-reload-trigger' => false`).
- Configuration `austral_admin` (path, name, languages, list, export, mail, security, modules) checked by a
  configuration tree; `AdminModulesPrepender` for the modules of the other bundles
- `ModuleRegistryPass`: the modules are read and checked once, at the compilation of the container (Admin
  services, entity managers, actions, formats); the cache of the routes follows them
- Route loader `austral_admin`: one route by module and available action, POST + CSRF for the actions that change
  data, optional `/{language}` with `languages.content`
- Attribute `AsAdminModule`: a module of the application declared on its Admin class, the YAML wins; its last argument `tile` is the option `tile` of the YAML
- Variants of the modules (`ModuleVariantProviderInterface`, tag `austral.admin.module_variants`), on several
  levels, replacing the modules cloned by listener and the multi-domain modules; a level with one variant only
  redirects to it (a site with one domain does not show a tile to click)
- `Admin::configureQuery()` (`QueryAdminEvent`): restrictions applied to the list and to every entity read by an
  action (edit, delete, toggle, sort, export, truncate)
- Sections of a list with their own query, pagination and filter group; the last URL of the list is kept
- Toggle of a `SwitchColumn` / `ChoicesColumn` declared in the list (`ListAdminEvent::toggle()`), to one of its
  values only
- Sort (`sortable`), truncate in batches through the entity manager, export CSV / JSON / XLSX with the
  formulas neutralized
- Login link with a confirmation page, password forgotten and reset, mails with symfony/mailer, my account
  with the current password to change the password
- `RoleTree`: the roles of the modules in navigation order, for the groups of security-bundle (its bridge
  `Bridge/Admin` brings the modules of the administrators, users, groups and roles)
- Events `AdminEvents::*` for the bridges, `PageRenderEvent`, `DashboardEvent`, `ConfigurationCheckEvent`
- Pipeline of http-bundle on every route of the admin, the pages of the firewall included (attribute
  `_austral_http_event: AdminHttpEvent`): `HttpAdminEventSubscriber` sets the compression
  (`austral_http.compression_gzip.admin`, else `default`) and, after the firewall, the language of the interface,
  the template parameters shared by all the pages (`user`, `language`) and the module of the route (resolved and
  granted before the controller); `AdminHandler` (one method per page) fills the template parameters or sets the
  response; `AdminController` (dashboard, my account, modules) and `SecurityController` render them
- `Template\TemplateParameters` (template, variables and status code of the page) and `View\AdminView` (page
  returned by `ListPage`, `FormPage`, `DashboardPage` and `AccountPage`); the services `austral.admin.handler` and
  `austral.admin.template`, reset between two requests (`kernel.reset`)
- Interface in the language of the user
- Templates on design-bundle 4 (form theme `@AustralDesign/form/austral-layout.html.twig`), without inline style
  nor script; an admin list theme on the list theme of design-bundle (POST forms with the CSRF token, class
  `austral-list-form`), the filters with the filter theme of design-bundle; the title of the list and of the form in an
  `Austral:Headband` (sticky), with the actions of the entity as pictos (duplicate, delete, which opens the form of
  the deletion in an `Austral:Modal`, create); as in 3.1, the fieldsets of position `right` and the buttons of the
  form (save, save and go back to the list, cancel) in a column on the right of the page, the height of the screen
  (`.austral-admin-aside`); confirmation of the other forms that change data (`data-confirm`, component `confirm` of
  design-bundle)
- Build of the administration by the project: `encore.mjs` (`configureAustralAdmin()`, which calls
  `configureAustralDesign()` of design-bundle and adds the entry `austral-admin`), npm package `@austral/admin`
  (`package.json`: the libraries of the components in `dependencies`, Encore, webpack, `sass` and `sass-loader` in
  `peerDependencies`); no compiled file in the bundle
- Detection of the `encore.mjs` of the Austral bundles installed (`vendor/austral/*/encore.mjs` of the working
  directory, admin-bundle and design-bundle excluded, in alphabetical order): `configureAustralAdmin()` calls each of
  them after the design system and adds the files they return to the entry `austral-admin`, after `admin.js`.
  Contract: `export default (Encore, {options}) => ({admin?: string[]})` (absolute paths; no entry of its own, no
  top-level `await`, loaded with `require()`, Node.js 22.12 and higher). Option `bundles` of `configureAustralAdmin()`:
  `true` (default, all), `false` (none) or a list of names of folders (`['graphic-items-bundle']`); named export
  `australBundles` (the paths of the detected files by name of folder)
- Twig functions `austral_admin_styles()` and `austral_admin_scripts()` (each file once per page, `kernel.reset`)
  and option `austral_admin.build` (`entrypoints.json` of the build, `%kernel.project_dir%/public/build/entrypoints.json`
  by default)
- Color of the user (`User::$avatarColor`) in a `<style>` signed with the nonce of the Content Security Policy
  (`austral_csp_nonce()` of http-bundle)
- Generic classes for the show pages of the bundles (`assets/styles/components/details.scss`): `.austral-admin-card` (block of the main column, optional header `.austral-admin-card-header` with `.austral-admin-card-title` and `.austral-admin-card-meta`, `<details>` inside), `.austral-admin-details` (`<dl>` of labels and values), `.austral-admin-code` (inline `<code>` or `<pre>` block) and `.austral-admin-code-list` (`<ol>` of lines of code, e.g. a trace); variables of the theme `$admin-card-default-*`, `$admin-details-default-*`, `$admin-code-default-*`
- Unit and functional tests (test application on SQLite)

### Changed

- **BREAKING** Constructors: `EntityQuery` (`$objectAccess`), `ListConfigurator` (`$batchActions`, before `$perPage`), `AdminHandler` (`$batchActions`, after `$entityActions`) and `EntityActions` (`$deleter`, `$columnValue` and `$responder` instead of `$listUrls`). See UPGRADE-4.0
- **BREAKING** `batch` and `all-objects` are names of the admin: an extra action or an action of a page module cannot have one of them
- **BREAKING** `ListConfigurator::configureList()`: the third argument `$sortable` is `$page` (the page of the list: handles and checkboxes)
- Actions delete and truncate: a listener can refuse the deletion of an entity. In JSON, a refused deletion is `{status: "refused", id, message}` (HTTP 409); the truncate gives `refused` and `reasons` when entities are refused
- **BREAKING** An extra action with `post: true` (`extendActions`) only answers to a POST, with the CSRF token of the admin; a GET gives a 405. Before, its URL also ran the method of the Admin on a GET, without token (`AdminRouteLoader`)
- **BREAKING** An action of the project (`actions`, `extendActions`) named `change`, `download` or `sortable`, the names of the 3.1 of `toggle`, `export` and `sort`, stops the compilation of the container. Before, it had no route, or its button led to the action of the admin (`ModuleRegistryPass`)
- **BREAKING** A module at the root whose route is the first segment of a page of the admin (`login`, `logout`, `me`, `password`, `two-factor`: `AdminRouteLoader::reservedSegments()`) stops the compilation of the container: give it another `route`. Before, the page of the admin was shown instead of the module
- **BREAKING** Lists and exports: the identifier of the entity is added as last order of the query (`ListPage::defaultOrder()`), also when the query has no order: an entity was on two pages, or on none, when several had the same rank. A query with `DISTINCT` or `GROUP BY`, sorted by its identifier already, or an entity with a composite identifier is kept as it is
- Dependency `austral/entity-file-bundle` (`^4.0`) in `require`: the layout calls its Twig functions for the avatar of the user
- Dashboard: the tiles of the modules (block `modules`) are under the values of the bundles (position 1000, 0 before); `addBlock()` is for a content that is no tile, status or action (e.g. an alert), shown under them.
- Container module (`AdminHandler::container()`): with one tile only (one child shown to the user, after the rights and `tile`), the page redirects to the URL of this child, as a level with one variant only; the menu, the tiles of the dashboard and the breadcrumb are unchanged
- **BREAKING** With security-bundle, the users have the columns `two_factor_*`: a migration is needed, even without the two-factor authentication (see its UPGRADE-4.0)
- **BREAKING** My account: the current password is required to change the email, as for the password (`AccountAdmin` of security-bundle). On his own page in the modules of the users and administrators, a user no longer has the email, the username and the password
- `SecurityController`, `AdminHandler`, `AccountPage` and `SecurityMailListener` take more optional arguments in their constructor (`$twoFactorLoginPage` and `$twoFactor`, `$twoFactorPage`, `$twoFactorEnabled`, `$logger`)
- Filters of a list in a column on the right, as the column of a form (`Austral:Aside` docked `#austral-admin-filters`, width `--austral-admin-aside-width`): from 1440px a column of the page, always visible; below, a panel opened by the button "Filters" of a section (`.austral-admin-filters-open`, with the number of active values). The default group first, then the group of each section, then the others; with several groups, a collapsible `Austral:Card` by group (the label of its section), open when it has values (the default group always). Each form is rendered once (no more `Austral:Modal` of the filters on the list); the active values stay in the bar of their section. The page is wrapped in `.austral-admin-list` (`.austral-admin-list-main` and the column)
- **BREAKING** List theme (`@AustralAdmin/list/austral-admin-list.html.twig`), block `austral_list_cell_choices`: the choices of a `ChoicesColumn` are rendered by `Austral:SelectStatus` of design-bundle (block of the design theme with `select_status_method` `post` and `select_status_token` the CSRF token of the admin): a menu of the choices, each one a form sent in POST by ReloadTrigger, its color the `status` of the choice and `confirm: true` after the confirmation modal; the list `ul.austral-list-choices` of forms is no longer rendered and the key `style` of a choice is no longer rendered (strict CSP). Requires design-bundle with `Austral:SelectStatus`
- **BREAKING** Without languages of the content (`austral_admin.languages.content` empty), the content of the translated entities is in the default language of the site (`austral_http.default_language`), no longer in the language of the interface of the user: a new entity gets its translation in this language, the one of its URLs (seo-bundle). `FormPage::defaultLanguage()` takes this language as third argument.
- **BREAKING** Page of a form (`module/form.html.twig`): the form no longer wraps the page. The main content holds the notifications, then the form `#austral-admin-form`: its main column `.austral-admin-form-main` (the headband, then the fields) and the column on the right (sticky); the class `austral-page-form` is on the body (block `bodyClass` of the layout); the template no longer overrides the block `body`. New blocks: `form_main` (the fields of the main column, in the form) and `form_after` (after the form, outside of it: forms of the POST actions, modal of the deletion). A template extending it that appended to `content` or `body` uses `form_main` or `form_after`.
- Page of a form (`module/form.html.twig`): new block `form_fieldsets`, the fieldsets of the page after those of the form, in the container of its fields (`#form`)
- **BREAKING** `RoleTree::name()` is no longer static (`$roleTree->name($definition, $action)`): the name of the role of a child module starts with the names of its ancestors (`Email / Templates - list`, `Email - list` for a root module); the roles already in the database keep their name
- `path: /` without `host` is refused at the compilation of the container (its routes started with `//`); the routes of the admin are refreshed when `host` changes (`ModuleRegistryPass` hash)
- **BREAKING** Actions of the headband of the form and of the lists of the admin: only the attributes of an allow list are rendered (`class`, `id`, `title`, `aria-*`, `data-*` except `data-confirm*`, `data-method`, `data-url`, `data-reload-trigger*`); `style`, `on*`, `href`, `target`, `rel`, `form*`… given in `attr` are dropped (filter `austral_admin_action_attr`)
- **BREAKING** Lists of the admin: a POST row action (form with the CSRF token, or `data-confirm-url`) whose URL is not of the site is no longer rendered

- **BREAKING** Every PHP file is in strict mode (`declare(strict_types=1)`): a scalar of the wrong type given to a method of the bundle (an `int` for a `string`, a numeric string for an `int`…) throws a `TypeError` instead of being converted
- **BREAKING** `Navigation`: an item has `current` (the module of the page, or its nearest module in the navigation) and `open` (a child is current or open, or the item is current and has children) instead of `active`; the parents of the current module are open, not current (`Austral:Navigation` of design-bundle)
- **BREAKING** My account (`/me`) is the form of the module `account` of security-bundle (`AccountAdmin` of its bridge), drawn by `FormPage` and `module/form.html.twig` as any form of a module: the form is named `form` (no longer `account`), the template `security/account.html.twig` is removed. Every user of the admin opens it without a role of the module, every query of the module is restricted to his account; its fields are changed as for any module (the Admin class of the module, `AdminEvents::FORM_CONFIGURE`). `AccountPage` takes `FormPage` and `ModuleFactory` (no longer the form services nor `$languages`). `FormPage::handle()` takes `$options`: `url` (the page where the save redirects, no button "save and go back") and `cancel_url`; `module/form.html.twig` takes `heading` (translation key of the title), `cancel_url`, `save_back` and `languages`
- **BREAKING** The variable `actions` of `@AustralAdmin/module/form.html.twig` holds the views of the actions of the `FormMapper` (`name`, `label`, `label_parameters`, `translation_domain`, `url`, `tag`, `picto`, `class`, `theme`, `color`, `is_internal`, `target`, `attr`, and `method` for a `FormAction`) instead of `{name, url, method, picto}`; an override of the template reads `action.label` and `action.method ?? 'get'`
- Headband of the form: an action is sent in POST when its `method` is `post` or its attribute `data-method` is `post` (as in the list); its form (outside of the form of the entity) receives `data-confirm`, `data-confirm-text` and `data-confirm-color` of the action, which are no longer rendered on its button. A POST action whose URL is not of the site (`austral_admin_is_local_url()`: a relative URL starting with a single `/`, or the scheme, host and port of the main request; any control character or space refused) is left out, button and form: the CSRF token of the admin is never sent to another site
- The extra actions of the module have their picto, target and `is_internal` in the rows of the list (`ListConfigurator`) and in the headband of the form, where they were links without picto
- `ListConfigurator` imports `Austral\Contracts\Action\Action` (list-bundle: `Austral\ListBundle\Action\Action` moved to austral/contracts)
- List theme: a POST action with a confirmation (delete, duplicate, truncate) is a button `[data-confirm-url]` of the confirmation modal, no longer a form in each row; the form of the modal carries the CSRF token of the admin and is sent by ReloadTrigger (layout: `token`, `reloadTrigger` given to the modal). The POST actions without confirmation, the switches and the choices stay forms
- **BREAKING** Structure recommended by Symfony: PHP sources in `src/`, resources at the root of the package
  (`assets/`, `config/`, `templates/`, `translations/`); `AustralAdminBundle::getPath()` returns the root of the
  package. The Twig namespace `@AustralAdmin` does not change
- PHP 8.4, Symfony 7.4, explicit services
- npm package `@austral/admin`: `suneditor` `^3.4.3` (was `^2.47.0`), the version of the peerDependencies of
  `@austral/design` (SunEditor 3 of the wysiwyg)
- An Admin is a service tagged `austral.admin` with its dependencies in its constructor; the events carry the
  module and the request
- The modules are configured in `austral_admin.modules` (YAML), no longer in parameters
- The rights are evaluated when they are asked, not for every module on every request; the role names are the
  ones of 3.1
- Download → export (`/export.{format}`), change value → toggle (POST + CSRF), sortable → sort

### Fixed

- Security: the color of the user was written in the `<style>` of the layout without check, any CSS could be added to the
  pages of the administration (`red;} body{...}`). Only a hexadecimal color (`#rgb` or `#rrggbb`,
  `UserInterface::AVATAR_COLOR_PATTERN` of security-bundle) is written, the color by default otherwise
- `#[AsAdminModule]`: a module with a `parent` disappeared from the admin when its class was read before the class of the parent; the order of the classes no longer changes anything
- Dashboard: error 500 with `languages.content` and the strict variables of Twig, the languages of the content were read on a page without module (`@AustralAdmin/module/_languages.html.twig`)
- List: the buttons of the export keep the filters of the list (group `default`, the one read by `Exporter`); they exported every entity
- `SecurityMailListener`: a password reset link or a login link that cannot be sent is logged; the page answers as for an unknown account, the error 500 revealed that the account exists
- Configuration page: the text of the login link named an option that does not exist (`austral_security.login_link.firewall`)
- Action "delete all" of a module: only the entities that exist when the action starts are deleted. An entity created by the deletion itself (an error recorded by log-bundle while the errors are deleted) was deleted in turn, without end (`EntityActions::truncate()`).
- List: the filters of the group "default" are rendered once, on the section "default" when a later section has this name ("Field already rendered" error before).
- `austral:admin:roles` checks the names of the roles before writing (unique column): two roles to create with the same name, or a role to create with the name of a role of the database, stop the command with an error listing them (also with `--dry-run`), nothing is written
- Translated entity opened in a language without translation: the form wrote into a copy of the reference translation made in memory by entity-translate-bundle (never added to the entity nor saved) and said "The changes are saved." while nothing was saved. The page now offers to create the translation; a form sent in this language is refused (HTTP 409, `flash.translation_missing`); `FormPage::save()` throws a `\LogicException` when the current translation of the entity is not one of its translations (nothing saved, no event)
- Sort: the positions given again were those of the entities sorted only, so equal positions (the default one, never sorted) could not change and could stay equal; every entity of the module (its query of sort) is now renumbered 1, 2, 3... in the order by position, the entities sent taking their places in the new order (`SortAdminEvent` receives the entities whose position changed)
- Form of a module: the attributes of the form (`novalidate`, `FormMapper::setAttr()`, `data-reload-trigger` of the theme) were replaced by the `attr` given to `form_start()` (id and class); they are kept.
- Translations `filter.period.*` (`PeriodFilter` of filter-bundle), missing.
- `ConfigurationCheck::$translateLabel` (`true` by default): a label shown as it is (the entity and the field of an upload of entity-file-bundle were given to the translator).
- The change of a value from the list accepted any field and value (`/change-value/typeUser/root`): only a
  column declared as a switch or choices, with its values, and the rights of the entity
- Delete, duplicate, truncate and change were GET requests without CSRF token
- The configurations of the modules were merged with `array_merge_recursive` (lists doubled)

### Removed

- `sweetalert2` from the dependencies of `@austral/admin` (removed from design-bundle 4.0)
- Classes `austral-admin-flash`, `austral-admin-flash--<type>`: the flash messages are notifications (`notification`, `notification-<status>`)
- Mercure notifications (notify-bundle), deployment push, conflict detection, guideline, HTTP cache clear, ping,
  popins of links and graphic items (their bundles bring them back through the events)
- Commands `austral:admin:modules` and `austral:admin:conflict-detect`
- `AdminModuleInterface`, `Modules`, `Module` of 3.1, `DataHydrate`, `austral-service`, the parameters
  `austral.admin.*` and `austral_admin.modules.<bundle>` (`AdminHandler` and `Template\TemplateParameters` are
  rewritten on http-bundle 4)
- Module keys `data_hydrate_class` and `enable_multi_domain`
- The dependency on notify-bundle (http-bundle, tools-bundle, design-bundle and entity-file-bundle stay)

## [3.1.0] - 2022-09-17

- Moved all the Entities interfaces in bundle  : entity-bundle
- Added manage with multi domain
- Rewrited the Module generator
- Generated admin module auto by domain if entity has filter by domain
- Added new link selection for components and wysiwygs
- Added new icons
- Fix bug in the twig template

## [3.0.0] - 2021-02-10

- Created new repository and new branch in to Github
- Changed the project License to the MIT
- Writing and publish documentation
- Add to Packagist Service for installation with composer

## 2.x and 1.x

These versions were not open source and have no public documentation.

[Unreleased]: https://github.com/austral-project/admin-bundle/compare/v3.1.3...4.x
[3.1.0]: https://github.com/austral-project/admin-bundle/compare/v3.0.0...v3.1.0
[3.0.0]: https://github.com/austral-project/admin-bundle/releases/tag/v3.0.0
