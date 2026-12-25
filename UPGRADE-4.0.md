# Upgrade from 3.1 to 4.0

## Requirements

- PHP 8.4 minimum
- Symfony 7.4
- Doctrine ORM 3

## Update the dependencies

```diff
- "austral/admin-bundle": "^3.1"
+ "austral/admin-bundle": "^4.0"
```

All `austral/*` packages must be upgraded to `^4.0` at the same time. admin-bundle depends on http-bundle, tools-bundle,
design-bundle and entity-file-bundle, no longer on notify-bundle: require it if the application uses it. Enable
`Austral\HttpBundle\AustralHttpBundle`, `Austral\EntityFileBundle\AustralEntityFileBundle`, `Symfony\UX\TwigComponent\TwigComponentBundle` and
`Austral\DesignBundle\AustralDesignBundle` before `AustralAdminBundle` in `config/bundles.php` (Flex does it),
and install the assets (`bin/console assets:install`). For the XLSX export, require `phpoffice/phpspreadsheet`; for the security mails, `symfony/mailer`.

## Breaking changes

### Sources, routes and configuration

The PHP sources are in `src/` (namespace unchanged) and the resources follow the structure recommended by Symfony,
at the root of the package: `config/`, `templates/`, `translations/` and `assets/` instead of `Resources/`. The Twig
namespace `@AustralAdmin` does not change. The routes are imported with the loader of the bundle, the file
`Resources/config/routes/admin.yaml` is removed:

```diff
  # config/routes/austral_admin.yaml
  austral_admin:
-     resource: '@AustralAdminBundle/Resources/config/routes/admin.yaml'
-     prefix: /%austral.admin.path%
+     resource: .
+     type: austral_admin
```

The parameters `austral.admin.*` become the configuration `austral_admin`:

| 3.1 | 4.0 |
|---|---|
| `austral.admin.path: austral-admin` | `austral_admin.path: /austral-admin` (parameter `%austral_admin.path%`, with its `/`) |
| `austral.admin.project.name` | `austral_admin.name` |
| `austral.admin.project.forgot_enabled` | `austral_admin.security.password_reset` |
| `austral.admin.language.user` | `austral_admin.languages.interface` |
| `austral.admin.language.list` / `enabled_multi` | `austral_admin.languages.content` |
| `austral.admin.download.*` | `austral_admin.export.csv_delimiter` (the theme of the XLSX is removed) |
| `austral.admin.modules.actions.entities`, `data_reload_js`, `compression_gzip`, `default.class`, `data_hydrate.class` | removed |
| `austral_admin.modules.<bundle>` (parameter) | `austral_admin.modules` (configuration) |

### security.yaml

The firewall keeps its route names (`austral_admin_security_login`, `austral_admin_security_logout`,
`austral_admin_index`). Change its pattern and the access control, the path now starts with `/`:

```diff
  firewalls:
      austral_admin:
-         pattern: ^/%austral.admin.path%
+         pattern: ^%austral_admin.path%
  access_control:
-     - { path: ^/%austral.admin.path%/(login|logout|password), roles: PUBLIC_ACCESS }
-     - { path: ^/%austral.admin.path%, roles: ROLE_ADMIN_ACCESS }
+     - { path: '^%austral_admin.path%/(login|logout|password)', roles: PUBLIC_ACCESS }
+     - { path: '^%austral_admin.path%', roles: ROLE_ADMIN_ACCESS }
```

The route `/translation-{lang}.js` is removed (remove its access control rule). The README gives the whole
firewall, with the login link (`austral_admin_security_login_link_check`, `check_post_only: true`), enabled by
`austral_admin.security.login_link: true` as the password reset by `security.password_reset: true`.

### Modules

The modules move from the parameter `austral_admin.modules.<bundle>` to the configuration:

```diff
- parameters:
-     austral_admin.modules.app:
-         pages:
-             entity_manager: "austral.entity_manager.page"
+ austral_admin:
+     modules:
+         pages:
+             entity_manager: app.entity_manager.page
              name: Pages
              route: pages
              class: App\Admin\PageAdmin
```

- The other keys are kept: `enabled`, `name`, `picto`, `pictoTile`, `route`, `class`, `entity_manager`,
  `navigation`, `translate`, `sortable`, `truncate`, `actions`, `extendActions`, `disabledActions`,
  `downloadFormats`, `security_key`, `children`.
- `data_hydrate_class` and `enable_multi_domain` are removed (an unknown key fails); the modules by domain or by
  category become variants (see below).
- There is no naming convention of the entity manager any more: an entity module gives its `entity_manager`, and
  an entity module needs a `class`.
- `actions.index` of an entity module is ignored; in a container module (`listChildrenModules`) it is not needed.
- The lists are replaced, not merged: `downloadFormats: [csv]` in the application replaces the formats of a
  bundle. Without `downloadFormats` a module has no export.
- A bundle adds its modules with `AdminModulesPrepender::prepend()` in the `prepend()` of its extension, from
  `Bridge/Admin/austral_admin.yaml`.
- `extendActions` keeps its short form `name: method`, and accepts a long form with the options of its buttons in
  the list and in the headband of the form (see the README, "Extra actions"):

```diff
  extendActions:
-     preview: preview
+     preview: { method: preview, picto: austral-picto/eye, target: _blank }
+     archive: { method: archive, post: true, confirm: confirm.archive }
```

  `post: true` with a `target`, and `confirm` without `post: true`, fail at the compilation of the container. The route
  of an action with `post: true` only answers to a POST with the CSRF token of the admin (405 on a GET): use it for every
  action that changes data, and replace the links to it by a form.
- An action (`actions`, `extendActions`) cannot be named `change`, `download` or `sortable`, the names of the 3.1 of
  `toggle`, `export` and `sort`: rename it, with its role (`ROLE_<MODULE>_<ACTION>`) and its translations.
- A module at the root cannot have the route `login`, `logout`, `me`, `password` or `two-factor`, used by the pages of
  the admin: give it another `route`, and keep its roles with `security_key`.
- A list is always sorted by the identifier of the entity in the end: give an order in `configureQuery()` or `sortable`
  when the order of the insertion was expected.

The paths and the roles do not change: the groups of the database keep their rights.

### Admin classes

An Admin is now a service with its dependencies in its constructor; the container, the translator, the module
and the entity are no longer set on it. The events carry the module (`getModule()`), the request (`getRequest()`)
and the mappers.

| 3.1 | 4.0 |
|---|---|
| `extends Admin implements AdminModuleInterface` | `extends Admin` |
| `configureListMapper(ListAdminEvent)`: `getListMapper()->getSection('default')->addColumn(new Column\Value('name'))` | `getMapper()->add(new ValueColumn('name'))` (list-bundle 4) |
| `buildDataHydrate(...)->addQueryBuilderClosure(...)` | `configureQuery(QueryAdminEvent)` (also applied to every entity of an action) |
| `addQueryBuilderPaginatorClosure` (order) | `configureQuery()` with `$event->is(QueryAdminEvent::CONTEXT_LIST)` |
| `setMaxResult(100)` | `$event->setPerPage(100)` |
| `getSection('homepage')` | `$event->addSection('homepage', $label, $query)` |
| `Column\SwitchValue('isActive', ..., generateUrl('change'), isGranted('edit'))` | `new SwitchColumn('isActive', $event->toggle('isActive'))` |
| `configureFilterMapper(FilterEventInterface)`, `FilterType\StringType` | `configureFilterMapper(FilterAdminEvent)`, filters of filter-bundle 4 |
| `configureFormMapper(FormAdminEvent)`: `getFormMapper()` | the same, form-bundle 4 (`getMapper()` is an alias) |
| `configurationDownload(DownloadAdminEvent)` | `AdminEvents::EXPORT_CONFIGURE` (`ExportAdminEvent`), the list columns by default |
| `$this->container->get(...)` | constructor injection |
| `$formAdminEvent->getAdminHandler()->getUser()` | inject `TokenStorageInterface` or `Security` |

`getEvents()` keeps its writing (`event => method`, `[method, priority]`, a list), with the new event names:

| 3.1 | 4.0 |
|---|---|
| `ADMIN_EVENT_LIST_START`, `LIST_HYDRATE`, `LIST_END` | `AdminEvents::LIST_CONFIGURE`, `QUERY` |
| `ADMIN_EVENT_FORM_START` | `AdminEvents::FORM_CONFIGURE` |
| `ADMIN_EVENT_FORM_UPDATE_BEFORE`, `FORM_HANDLE_REQUEST_*`, `FORM_AUSTRAL_FORM_VALIDATE` | `AdminEvents::FORM_SAVE_BEFORE` (form-bundle events for the rest) |
| `ADMIN_EVENT_FORM_UPDATE_AFTER`, `FORM_FLUSH_AFTER`, `FORM_END` | `AdminEvents::FORM_SAVE_AFTER` |
| `ADMIN_EVENT_DELETE_START`, `DELETE_END` | `AdminEvents::DELETE_BEFORE`, `DELETE_AFTER` |
| `ADMIN_EVENT_DUPLICATE_START`, `DUPLICATE_END` | `AdminEvents::DUPLICATE` |
| `ADMIN_EVENT_CHANGE_VALUE_START`, `CHANGE_VALUE_END` | `AdminEvents::TOGGLE` |
| `ADMIN_EVENT_SORTABLE_START`, `SORTABLE_END` | `AdminEvents::SORT` |
| `ADMIN_EVENT_TRUNCATE_START`, `TRUNCATE_END` | `AdminEvents::DELETE_BEFORE` / `DELETE_AFTER` for each entity |
| `ADMIN_EVENT_DOWNLOAD_START`, `DOWNLOAD_END` | `AdminEvents::EXPORT_CONFIGURE` |
| `ADMIN_EVENT_ACTION_START`, `ACTION_END` | the method of the action receives a `PageAdminEvent` |
| `ADMIN_EVENT_HTTP_CACHE_*`, `LIST_DASHBOARD` | removed |

An extra action (`extendActions`) or an action of a page module is a method receiving a `PageAdminEvent`: it sets
a response, or a template and its variables. A POST of an extra action needs the CSRF token of the admin; the action of a
page module checks its token itself (`CsrfGuard::check()`, or a Symfony form).

### Actions of the list and of the form

The actions are `Austral\Contracts\Action\Action` (austral/contracts), also for an Admin class written on an earlier
4.x-dev, where they were `Austral\ListBundle\Action\Action`: see the UPGRADE-4.0 of list-bundle for the `sed` command.

```diff
- use Austral\ListBundle\Action\Action;
+ use Austral\Contracts\Action\Action;
```

> **Warning:** contracts, list-bundle, form-bundle, design-bundle, admin-bundle, email-bundle and log-bundle change
> together, published in this order: contracts; list-bundle, form-bundle and design-bundle; admin-bundle; email-bundle
> and log-bundle. An admin-bundle of before this change with the new list-bundle stops with
> `Class "Austral\ListBundle\Action\Action" not found`; update all the `austral/*` packages together.

> **Warning (silent change):** the actions of the headband of the form and of the lists of the admin only render the
> attributes of an allow list: `class`, `id`, `title`, `aria-*` and `data-*` (except `data-confirm*`, `data-method`,
> `data-url`, `data-reload-trigger*`, set by the admin from the options of the action). An `attr` with `style`, `on*`,
> `href`, `target`, `rel` or `form*` is dropped without error: use the options of the action (`url`, `target`, `class`)
> or a class and a script. A POST action whose URL is not of the site (`austral_admin_is_local_url()`) is not rendered,
> in the form and in the list: give the URLs of the admin router (relative or of the host of the request) and set
> `framework.trusted_hosts` / `trusted_proxies` behind a proxy.

The actions of the headband of the form of an existing entity (the extra actions, create, duplicate, delete) are now
`FormAction` (`Austral\AdminBundle\Page\FormAction`) of the `FormMapper`, added before `AdminEvents::FORM_CONFIGURE`,
each one only when granted. `configureFormMapper()` can remove, replace or add them; the PHP wins:

```php
use Austral\AdminBundle\Page\FormAction;

// $this->urls: the AdminUrlGenerator given to the constructor of the Admin; "archive" is an extra action of the module
public function configureFormMapper(FormAdminEvent $event): void
{
    // ... fields
    if (!$event->isCreate()) {
        $module = $event->getModule();
        $event->getMapper()
            ->removeAction('duplicate')
            ->addAction(new FormAction('archive', [
                'url' => $this->urls->object($module, 'archive', $event->getObject()),
                'method' => FormAction::METHOD_POST,
                'attr' => ['data-confirm' => 'confirm.archive'],
                'granted' => $module->isGranted('archive'),
            ]));
    }
}
```

An action added in PHP is filtered only by its option `granted`: without it, the action is shown to every user who
opens the form. An action sent in POST (`method: post`, or the attribute `data-method: post`) to a URL that is not of
the site is not rendered.

The variable `actions` of `@AustralAdmin/module/form.html.twig` holds the views of these actions (`name`, `label`,
`label_parameters`, `translation_domain`, `url`, `tag`, `picto`, `class`, `theme`, `color`, `is_internal`, `target`,
`attr`, and `method` for a `FormAction`) instead of `{name, url, method, picto}`. An override of the template
(`templates/bundles/AustralAdminBundle/module/form.html.twig`) changes:

```diff
- {%- set label = ('actions.' ~ action.name)|trans({}, 'austral') -%}
+ {%- set label = action.label|trans(action.label_parameters ?? {}, action.translation_domain ?? 'austral') -%}
- {%- if action.method == 'post' -%}
+ {%- if (action.method ?? 'get') == 'post' or (action.attr['data-method'] ?? null) == 'post' -%}
```

> **Warning:** an override that reads `action.method` without a default fails with `strict_variables` for an `Action`
> of austral/contracts added by an Admin (it has no `method`); an override that ignores `picto`, `target`,
> `is_internal`, `attr` or `label` renders the actions without them, without error. Write it again from the new
> template.

### Global events

| 3.1 | 4.0 |
|---|---|
| `austral.event.admin.dashboard` (`DashboardEvent`) | `austral.admin.dashboard` (`DashboardEvent::addTile()`, `addStatus()`, `addAction()`; `addBlock()` for another content) |
| `austral.event.admin.configuration_checker` | `austral.admin.configuration_check` (`ConfigurationCheckEvent::add(ConfigurationCheck)`) |
| `AdminHttpEvent` on `austral.event.http.*` | unchanged: every route of the admin has `_austral_http_event: AdminHttpEvent`; check `$httpEvent instanceof AdminHttpEvent` in a subscriber, the events are shared with website-bundle |
| | `austral.admin.page.render` (`PageRenderEvent`): template and variables of a page |
| `austral.event.module.admin.add` / `remove` (`ModuleEvent`) | variants (`ModuleVariantProviderInterface`) |

### HTTP pipeline: handler, subscriber and template parameters

As in 3.1, the admin goes through http-bundle. Their roles change:

| 3.1 | 4.0 |
|---|---|
| `HttpAdminEventSubscriber::onRequestInitialise()`: language of the interface from the session | `onRequestInitialise()`: compression (`compression_gzip.admin`, else `default`); the language is set in `onRequest()`, after the firewall, from the user (`UserInterface::getLanguage()`), else the browser |
| `HttpAdminEventSubscriber::onRequest()`: `Modules`, rights, handler, template parameters (`user`, `variables`, `graphicItems`, `language`, `mercure`, `nameByKeysLinks`) | `onRequest()`: `ModuleResolver` (404 / 403 before the controller), `AdminHandler`, template parameters `user`, `language` (`interface`, `current`, `default`, `list`) and `module` |
| `AdminHandler` (`index()`, `form()`, `action()`…, `getRedirectUrl()`) | `AdminHandler`: one method per page, delegated to `Page\*`; `view(AdminView)` fills the template parameters, `getResponse()` is the redirection, the JSON or the export |
| `AdminController` (`index`, `form`, `delete`…) | `AdminController` (`index`, `account`, `list`, `variants`, `container`, `create`, `edit`, `duplicate`, `delete`, `truncate`, `toggle`, `sort`, `export`, `action`, `page`) and `SecurityController`; both extend `AbstractAdminController` |
| `Template\TemplateParameters` (`austral.admin.template`) | `Template\TemplateParameters` (`austral.admin.template`) with the status code of the response |

`variables`, `graphicItems` and `nameByKeysLinks` are no longer read from the container: the bundle that has them
adds them from its bridge, after `HttpAdminEventSubscriber::PRIORITY`:

```php
public static function getSubscribedEvents(): array
{
    return [HttpEventInterface::EVENT_AUSTRAL_HTTP_REQUEST => ['onRequest', HttpAdminEventSubscriber::PRIORITY - 1]];
}

public function onRequest(HttpEventInterface $httpEvent): void
{
    if ($httpEvent instanceof AdminHttpEvent)
    {
        $httpEvent->getHandler()?->getTemplateParameters()?->addParameters('graphicItems', $this->pictos->all());
    }
}
```

The handler and the template parameters are shared services reset between two requests (`kernel.reset`): never
keep them in a property of another service for the next request. A redirection of the admin is a 302 response,
not `HttpHandler::setRedirectUrl()` (301 by default, cached by the browsers).

### Language of the content without languages of the content

With `austral_admin.languages.content` empty (a site in one language), the content of the translated entities is
in the default language of the site, `austral_http.default_language`: a new entity gets its translation in this
language, the language of its URLs (seo-bundle), whatever the language of the interface of the user. The template
parameters `language.current` and `language.default` give it too. With languages of the content, nothing changes.

> **Warning:** an entity created with a 4.0 version before this change, by a user whose language was not the one of
> the site, has its only translation in the language of the user: it has no URL. Create it again, or change the
> `language` column of its translation.

### Modules generated by a listener → variants

The listeners that cloned a module by category or by domain become a variant provider:

```php
final class CategoryVariantProvider implements ModuleVariantProviderInterface
{
    public static function supports(ModuleDefinition $definition): bool
    {
        return Product::class === $definition->getEntityClass();
    }

    public function variants(Module $module, array $parents): iterable
    {
        // one ModuleVariant by category: key (URL), name, query restriction, preparation of a new entity
    }
}
```

The providers of several levels are ordered by the priority of their tag. The URLs become
`/products/{category}/...`; the rights stay those of the module.

### URLs and actions

| 3.1 | 4.0 |
|---|---|
| `/{modulePath}` | `/pages` (route `austral_admin.module.pages.list`) |
| `/{modulePath}/{id}/form` | `/pages/{id}/edit` |
| `/{modulePath}/create/form` | `/pages/new` |
| `/{modulePath}/{id}/delete` (GET) | `/pages/{id}/delete` (POST + CSRF) |
| `/{modulePath}/{id}/duplicate` (GET), `/duplicate/domain-{domainId}` | `/pages/{id}/duplicate` (POST + CSRF), the domains are variants |
| `/{modulePath}/truncate` (GET) | `/pages/delete-all` (POST + CSRF) |
| `/{modulePath}/{id}/change-value/{fieldname}/{value}` (GET) | `/pages/{id}/toggle/{field}?value=` (POST + CSRF), declared columns only |
| `/{modulePath}/sortable` | `/pages/sort` (POST + CSRF, `ids[]`) |
| `/{modulePath}/download/{format}` | `/pages/export.{format}` |
| `/{modulePath}/{id}/action/{actionKey}` | `/pages/{id}/{action}` |
| `/{modulePath}/filter-delete/...` | the links of the active filters (filter-bundle) |
| `/dashboard/{language}` | `/` (the language of the user) |
| `.../{language}` | `.../{language}`, only with `languages.content` |
| `/{modulePath}/{id}/form/{language}` without translation in the language (GET created it) | the page says so; the button "Create the translation" sends `/pages/{id}/translate/{language}` (POST + CSRF, right of the edition) |
| `/me`, `/me/change-value/{fieldname}/{value}` | `/me` (`austral_admin_my_account`), the form of the module `account` (bridge of security-bundle) with the current password |
| `/translation-{_locale}.js`, `/popin-*`, `/deployment/push`, `/ping`, `/_guideline` | removed |

The route names of the modules are generated (`austral_admin.module.<path>.<action>`): use
`AdminUrlGenerator` instead of `Module::generateUrl()`.

A translated entity opened in a language where it has no translation is no longer translated by the GET (the 3.1
duplicated the reference translation when the form was opened): the page shows a message and the button "Create the
translation" (action `translate`, POST + CSRF, role `_EDIT` of the module). `translate` is a name of the admin: an
extra action (`extendActions`) cannot be named so. A form of a translated entity sent in a language without
translation is refused (nothing is saved), and `FormPage::save()` throws a `\LogicException` in this case (a caller
of `save()` creates the translation first).

### Security

- The login page and the account page come from security-bundle 3.1 and are now in this bundle. The account page is
  the form of the module `account` of the bridge of security-bundle (`AccountAdmin`), named `form`: change its
  fields in an Admin class of your own (`austral_admin.modules.account.class`) or a listener of
  `AdminEvents::FORM_CONFIGURE`, not in a template.
- The modules of the users, administrators, groups and roles are in the bridge of security-bundle 4
  (`Austral\SecurityBundle\Bridge\Admin`), added when both bundles are enabled; see its UPGRADE-4.0.
- `Listener\Security\AuthenticationListener` is removed: the login is handled by the firewall.
- The command `austral:admin:roles` creates the missing roles of the modules; the form of the groups creates a
  role when it is given. A role of the project that is not the one of an action is declared in the option `roles` of a
  module (see the README, "Rights").
- The users have the columns `two_factor_*`: run `doctrine:migrations:diff` and `doctrine:migrations:migrate`, **even
  without the two-factor authentication** (see the UPGRADE-4.0 of security-bundle).
- The email, the username and the password of the user of the session are changed in "my account" only:

  | Before | After |
  |---|---|
  | "My account": the current password is required to change the password | also required to change the email |
  | Own page in the modules of the users and administrators: email, username and password | these fields are removed |

- The two-factor authentication is disabled by default (`austral_admin.security.two_factor: false`), and the login does not
  change. To enable it, follow the README, "Two-factor authentication": the rule of `/login/2fa` comes first.

  ```diff
    access_control:
  +     - { path: '^%austral_admin.path%/login/2fa', roles: IS_AUTHENTICATED_2FA_IN_PROGRESS }
        - { path: '^%austral_admin.path%/(login|logout|password)', roles: PUBLIC_ACCESS }
        - { path: '^%austral_admin.path%', roles: ROLE_ADMIN_ACCESS }
  ```

  A website firewall that shares the `context` of the admin and logs users in needs `two_factor` too, or another
  `context`: the container does not compile otherwise. With `remember_me` in the firewall of the admin, add
  `trustedTokenVersion` to its `signature_properties`: the container does not compile without it.

### Batch actions, rights by object and deletion

This section is for an application already on `4.x-dev`. Both options are disabled by default: without them, the lists and
the rights do not change. Build the styles and scripts of the administration again (`npm run build`).

**Constructors.** The services of the bundle are updated. Only a class of the application that builds one of these services
itself, or replaces its definition, changes:

| Class | Before | After |
|---|---|---|
| `Page\EntityQuery` | `$dispatcher` | `$dispatcher`, `$objectAccess` |
| `Page\ListConfigurator` | `$listMapperFactory`, `$filterMapperFactory`, `$dispatcher`, `$urls`, `$perPage` | `$batchActions` (`BatchActionFactory`) added before `$perPage` |
| `Page\EntityActions` | `$listUrls` after `$urls` | `$deleter` (`ObjectDeleter`), `$columnValue` (`ColumnValue`), `$responder` (`ActionResponder`) in its place |
| `Handler\AdminHandler` | | `$batchActions` (`BatchActions`) added after `$entityActions` |

**Names of actions.** `batch` and `all-objects` are now names of the admin. An extra action (`extendActions`) or an action of
a page module with one of these names stops the compilation of the container: rename it. Its role and its URL change with it.

```diff
  extendActions:
-     batch: batch
+     bulk: batch
```

**`ListConfigurator::configureList()`.** The third argument is renamed. It now means "the page of the list" and adds the
handles of the sort and the checkboxes of the batch actions:

```diff
- $configurator->configureList($module, $request, sortable: true);
+ $configurator->configureList($module, $request, page: true);
```

**Deletion.** A listener can now refuse a deletion (`AdminEvents::DELETE`). A script that calls the action delete in JSON must
accept the HTTP code 409 and the status `refused`. With trash-bundle, the status of a deletion is `trashed` instead of
`deleted`. A listener of `AdminEvents::DELETE_AFTER` that needs a real deletion checks it:

```php
if (Deletion::DELETED === $event->getDeletion()) { // Austral\AdminBundle\Deletion\Deletion
    // the entity is removed from the database
}
```

**Overridden templates.** The texts of the deletion come from `DeleteMessagesEvent`. An override of `module/form.html.twig`
or of the list theme that keeps `confirm.delete` still says that the entity is deleted for good, even when it goes to a
trash: take the new version of the modal (variable `delete_messages`). An override of `module/list.html.twig` shows the bar
of the batch actions with the variable `batch`.

### Changed

| 3.1 | 4.0 |
|---|---|
| `Dashboard\Values\Tile`, `OnOff`, `Action` (`getDashboardBlock()->getChild('austral_tiles_values')->addValue()`) | `Dashboard\Tile`, `Status`, `Action` (`DashboardEvent::addTile()`, `addStatus()`, `addAction()`): readonly values, their constructor in place of the setters (`setEntitled()`, `setIsEnabled()`…), the entitled a translation key of the domain `austral` |

### Removed

| 3.1 | 4.0 |
|---|---|
| `Module\Modules`, `Module\Module`, `Admin\AdminModuleInterface`, `Admin\DefaultAdmin` | `ModuleRegistry`, `ModuleFactory`, `Module`, `Page\*` |
| `Admin\ConfigurationStatusAdmin`, `Configuration\ConfigurationChecker*` | `Admin\ConfigurationAdmin`, `ConfigurationCheckEvent` |
| `Template\Elements\Navigation`, `Template\Elements\Breadcrumb` | `View\Navigation`, `View\Breadcrumb` |
| `Services\Download` | `Export\Exporter` |
| `Services\Deployment`, `ConflictDetect`, `Guideline`, Mercure, HTTP cache clear | removed |
| `Command\AdminModulesCommand`, `AdminConflictDetectCommand` | removed |
| `Listener\FormListener` (select of the language) | the language of the content is in the URL |
| `EventSubscriber\ModuleEventSubscriber`, `DashboardSubscriber`, `ConfigurationCheckerSubscriber` | variants, `DashboardEvent`, `ConfigurationCheckEvent` (`HttpAdminEventSubscriber` is kept, see above) |
| `Skeleton`, `austral-service` | removed |

### Templates and translations

- The configuration page receives `categories` (category → group → checks, `ConfigurationCheckEvent::getGroupsByCategory()`)
  instead of `checks`. `ConfigurationCheck` has a `group` (one card by group), its `status` can be null and its `value` a
  list.
- The tiles of the dashboard and of the pages of tiles are the component `Austral:Tiles` of design-bundle
  (`.tiles-area`, `.tile`); the templates `tiles` of the admin are removed. The picto of a tile is `pictoTile`, then `picto`.
- The `<form>` of the edit pages has `data-reload-trigger` (sent in ajax), set `'data-reload-trigger' => false` with
  `FormMapper::setAttr()` for a classic submit; `reload_trigger.enabled: false` disables the module.
- The choices of a `ChoicesColumn` in the list are the menu of `Austral:SelectStatus` of design-bundle, each choice a
  form in POST with the CSRF token of the admin; the list `ul.austral-list-choices` is no longer rendered and the key
  `style` of a choice is ignored (strict CSP): give the color with the key `status` of the choice (`success`,
  `warning`, `error`, `info`, `neutral`), and `confirm: true` for a confirmation (see the UPGRADE-4.0 of design-bundle).

The templates are rewritten on design-bundle 4 (its build and its form theme, no inline style nor script): an
override of a 3.1 template must be written again. The translations stay in the domain `austral`; the keys of the pages (`pages.names.*`) are
kept, the keys of the screens are new (see `translations/`).

### Styles and scripts: the project builds the administration

The admin no longer uses the build of design-bundle (entry `austral` of 3.1): the project builds the
administration with `configureAustralAdmin()` (`encore.mjs` of the bundle), with the `package.json` and the
`webpack.config.mjs` installed by the recipe (see the README, "Build of the styles and scripts"):

```bash
npm install
npm run build
```

```diff
  # config/packages/webpack_encore.yaml
  webpack_encore:
    builds:
-     austral-design: '%kernel.project_dir%/public/bundles/australdesign/build'
```

The layout of the bundle includes it with `austral_admin_styles()` and `austral_admin_scripts()`; an overridden
layout does the same:

```diff
- {{ encore_entry_link_tags('austral', null, 'austral-design') }}
+ {{ austral_admin_styles() }}
- {{ encore_entry_script_tags('austral', null, 'austral-design') }}
+ {{ austral_admin_scripts() }}
```

The build is read from `austral_admin.build` (`%kernel.project_dir%/public/build/entrypoints.json` by default).
