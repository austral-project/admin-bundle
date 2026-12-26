# Austral Admin

[![Version](https://img.shields.io/packagist/v/austral/admin-bundle?label=version)](https://packagist.org/packages/austral/admin-bundle)
[![CI](https://github.com/austral-project/admin-bundle/actions/workflows/ci.yml/badge.svg?branch=4.x)](https://github.com/austral-project/admin-bundle/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/austral/admin-bundle/php?version=4.x-dev)](https://packagist.org/packages/austral/admin-bundle)
[![Symfony](https://img.shields.io/badge/symfony-7.4-black)](https://symfony.com/releases/7.4)
[![License](https://img.shields.io/github/license/austral-project/admin-bundle)](LICENSE)

The Austral back office: modules described in YAML, an `Admin` class by module for its list, filters and form,
the actions on the entities, the rights by role, and the pages of the firewall (login, login link, password
reset, my account). The modules of the users, groups and roles come from the bridge of security-bundle.

> This bundle is part of [Austral](https://github.com/austral-project), a modular back office and CMS for Symfony.

The bundle gives the mechanics and the templates of the admin. Their styles and scripts are built by the project,
with the design system of design-bundle (entry `austral-admin`, `encore.mjs`); the forms use the theme of
design-bundle. No template has inline style or script without the nonce of the Content Security Policy.

## Requirements

- PHP 8.4 or higher
- Symfony 7.4
- Doctrine ORM 3
- austral/http-bundle, tools-bundle, design-bundle, entity-bundle, entity-file-bundle, form-bundle, list-bundle, filter-bundle and security-bundle 4

## Installation

```bash
composer require austral/admin-bundle
```

With the [Austral recipes](https://github.com/austral-project/recipes), Flex registers the bundle and copies
`config/packages/austral_admin.yaml` and `config/routes/austral_admin.yaml`, then displays the firewall to add in
`config/packages/security.yaml` (below).

If you do not use Symfony Flex, register the bundle in `config/bundles.php`, with the bundles it needs:

```php
return [
    // FrameworkBundle, TwigBundle, DoctrineBundle...
    Symfony\Bundle\SecurityBundle\SecurityBundle::class => ['all' => true],
    Symfony\UX\TwigComponent\TwigComponentBundle::class => ['all' => true],
    Austral\ToolsBundle\AustralToolsBundle::class => ['all' => true],
    Austral\EntityBundle\AustralEntityBundle::class => ['all' => true],
    Austral\HttpBundle\AustralHttpBundle::class => ['all' => true],
    Austral\EntityFileBundle\AustralEntityFileBundle::class => ['all' => true],
    Austral\FormBundle\AustralFormBundle::class => ['all' => true],
    Austral\ListBundle\AustralListBundle::class => ['all' => true],
    Austral\FilterBundle\AustralFilterBundle::class => ['all' => true],
    Austral\SecurityBundle\AustralSecurityBundle::class => ['all' => true],
    Austral\DesignBundle\AustralDesignBundle::class => ['all' => true],
    Austral\AdminBundle\AustralAdminBundle::class => ['all' => true],
];
```

Import the routes of the admin. Their prefix is `austral_admin.path` (`/austral-admin` by default):

```yaml
# config/routes/austral_admin.yaml
austral_admin:
    resource: .
    type: austral_admin
```

The firewall belongs to the application. The firewall of the admin, with the pages of the bundle:

```yaml
# config/packages/security.yaml
security:
    role_hierarchy:
        ROLE_ROOT:                [ ROLE_ADMIN_ACCESS, ROLE_USER_ACCESS ]

    password_hashers:
        App\Entity\Austral\SecurityBundle\User: 'auto'

    providers:
        austral_security_user:
            id:                   austral.security.user_provider

    firewalls:
        dev:
            pattern:              ^/(_(profiler|wdt)|css|images|js)/
            security:             false

        austral_admin:
            pattern:              ^%austral_admin.path%
            lazy:                 true
            provider:             austral_security_user
            user_checker:         austral.security.user_checker
            form_login:
                login_path:           austral_admin_security_login
                check_path:           austral_admin_security_login
                default_target_path:  austral_admin_index
                use_referer:          true
                enable_csrf:          true
            # optional: the login link (with austral_admin.security.login_link: true)
            login_link:
                check_route:          austral_admin_security_login_link_check
                signature_properties: [ id, email, password, isActive ]
                lifetime:             600
                max_uses:             1
                # the link opens a confirmation page, the login happens on its POST: mail scanners do not use it up
                # (false: logged in when the link is opened, but a scanner that opens it uses it up, raise max_uses)
                check_post_only:      true
                login_path:           austral_admin_security_login
                default_target_path:  austral_admin_index
            # needs symfony/rate-limiter
            login_throttling:
                max_attempts:         5
                interval:             '15 minutes'
            remember_me:
                secret:               '%kernel.secret%'
                lifetime:             604800
                signature_properties: [ password, isActive ]
            logout:
                path:                 austral_admin_security_logout
                target:               austral_admin_security_login

    # the first matching rule is used
    access_control:
        - { path: '^%austral_admin.path%/(login|logout|password)', roles: PUBLIC_ACCESS }
        - { path: '^%austral_admin.path%', roles: ROLE_ADMIN_ACCESS }
```

The parameter `austral_admin.path` is set by the bundle before `security.yaml` is read.

### Build of the styles and scripts

No compiled file is shipped in the bundle: the project builds the administration (design-bundle included) with
Webpack Encore. The recipe of the bundle copies a `package.json` and a `webpack.config.mjs` into the project; without
Flex, write them yourself:

```json
// package.json of the project
{
    "private": true,
    "devDependencies": {
        "@austral/admin": "file:vendor/austral/admin-bundle",
        "@babel/core": "^8.0.0",
        "@babel/preset-env": "^8.0.0",
        "@symfony/webpack-encore": "^7.2.0",
        "sass": "^1.80.0",
        "sass-loader": "^17.0.0",
        "webpack": "^5.82.0",
        "webpack-cli": "^6.0.0 || ^7.0.0"
    },
    "scripts": {
        "dev": "encore dev",
        "watch": "encore dev --watch",
        "build": "encore production --progress"
    }
}
```

```js
// webpack.config.mjs of the project
import path from "node:path";
import Encore from "@symfony/webpack-encore";
import configureAustralAdmin from "./vendor/austral/admin-bundle/encore.mjs";

if (!Encore.isRuntimeEnvironmentConfigured())
{
  Encore.configureRuntimeEnvironment(process.env.NODE_ENV || "dev");
}

configureAustralAdmin(Encore)          // entry "austral-admin": design system + admin
  .setOutputPath("public/build/")
  .setPublicPath("/build")
  .splitEntryChunks()
  .enableSingleRuntimeChunk()
  .cleanupOutputBeforeBuild()
  .enableSourceMaps(!Encore.isProduction())
  .enableVersioning(Encore.isProduction());

const config = await Encore.getWebpackConfig();
// the packages imported by the bundles are installed in the node_modules of the project
config.resolve.modules = [path.resolve("node_modules"), "node_modules"];

export default config;
```

```bash
npm install
npm run build       # npm run watch while developing
```

npm installs the libraries of the components (`dependencies` of `@austral/admin`), not its `peerDependencies`:
that is why Encore, webpack, Babel, `sass` and `sass-loader` are declared by the project. Node.js 22.18 or 24.11 and
higher. A `webpack.config.js` is read before `webpack.config.mjs`: keep only one of them. Add the entries of the
project to the same configuration, after `configureAustralAdmin()`.

#### Scripts of the other Austral bundles

The `encore.mjs` of admin-bundle detects the `encore.mjs` of the other Austral bundles installed in the project
(`vendor/austral/<bundle>/encore.mjs` of the working directory, where Encore runs; admin-bundle and design-bundle
excluded), in alphabetical order. `configureAustralAdmin()` calls each of them after the design system, and adds the
files they return to the entry `austral-admin`, after `admin.js` of admin-bundle: a bundle that brings scripts or
styles to the admin (the selector of graphic-items-bundle, for example) needs nothing in `webpack.config.mjs`.

Contract of the `encore.mjs` of a bundle:

```js
// vendor/austral/<bundle>/encore.mjs
import path from "node:path";
import { fileURLToPath } from "node:url";

const __dirname = path.dirname(fileURLToPath(import.meta.url));

export default function (Encore, { options })  // options: the options given to configureAustralAdmin()
{
  return {
    admin: [path.resolve(__dirname, "assets/admin.js")]  // absolute paths added to the entry of the admin
  };
}
```

The function returns `{admin?: string[]}` or nothing. It may configure Encore (aliases, plugins…), but adds no entry
of its own and does not change the output of the build. The file is loaded with `require()` (Node.js 22.12 and
higher, to keep `configureAustralAdmin()` synchronous): no top-level `await`.

The option `bundles` of `configureAustralAdmin()` chooses the bundles whose `encore.mjs` is called: `true` (default,
all of them), `false` (none) or a list of names of folders in `vendor/austral`:

```js
configureAustralAdmin(Encore, { bundles: ["graphic-items-bundle"] })
```

The named export `australBundles` gives the paths of the detected files by name of folder. The bundles are found in
`vendor/austral` of the working directory: a Composer `vendor-dir` elsewhere is not seen.

The layout includes the build with `austral_admin_styles()` and `austral_admin_scripts()`, which read the
`entrypoints.json` of the option `austral_admin.build` (`%kernel.project_dir%/public/build/entrypoints.json` by
default). Without build, the admin stops with "The build of the administration is missing".

## Configuration

```yaml
# config/packages/austral_admin.yaml
austral_admin:
    path:                   /austral-admin   # prefix of the URLs, "/" only with a host
    host:                   ~                # host of the admin (admin.example.com), null for every host
    name:                   Austral          # name of the project in the admin
    build:                  '%kernel.project_dir%/public/build/entrypoints.json'   # build of the project
    languages:
        interface:          [ en, fr ]       # languages of the interface, the first by default
        content:            [ ]              # languages of the content: the URLs of the forms end with /{language}
    reload_trigger:
        enabled:            true             # forms and rows sent in ajax by the ReloadTrigger module
    list:
        per_page:           30               # 0 for no pagination
    batch_actions:          false            # actions on the rows selected in the lists, for every entity module
    object_rights:          false            # rights by object, for every entity module (see Rights by object)
    export:
        csv_delimiter:      ','
    mail:                                    # sender of the security mails (symfony/mailer), no mail when null
        from:               ~
        from_name:          ~
    security:
        password_reset:     false            # pages "password forgotten" and "reset"
        login_link:         false            # page "login link", needs login_link in the firewall austral_admin
        two_factor:         false            # two-factor authentication, needs two_factor in the firewall austral_admin
        background:         /bundles/australdesign/images/austral.jpg   # image of the login pages, null for none
        website_url:        /                # link "Back to the website", null to hide it
        credits:                             # line at the bottom of the login pages, hidden when label is null
            label:          Powered by
            link_entitled:  Austral
            link_url:       https://austral.dev
    modules:                                 # see below
```

The interface is in the language of the user (`UserInterface::getLanguage()`), or the preferred language of the
browser among `languages.interface`.

## Modules

A module is described in YAML, by key. A bundle adds its modules with `AdminModulesPrepender` (see Bridges); the
application adds its own and changes or disables the others:

```yaml
austral_admin:
    modules:
        pages:
            name:               Pages
            picto:              austral-picto/file
            class:              App\Admin\PageAdmin              # Admin service (or class)
            entity_manager:     app.entity_manager.page          # service id of an Austral entity manager
            sortable:           true                             # field "position" (or the name of the field)
            truncate:           true                             # action "delete all"
            downloadFormats:    [ csv, json, xlsx ]              # xlsx needs phpoffice/phpspreadsheet
            extendActions:
                publish:        publish                          # action on an entity => method of the Admin
                preview:                                         # long form: the buttons of the action
                    method:     preview
                    picto:      austral-picto/eye
                    target:     _blank                           # a new tab, never loaded by the ReloadTrigger module
                archive:
                    method:     archive
                    picto:      austral-picto/trash
                    post:       true                             # POST only, with the CSRF token of the admin
                    confirm:    confirm.archive                  # question of the confirmation modal
            disabledActions:    [ duplicate ]
            navigation:
                position:       10
            tile:
                position:       5
        security:
            children:
                user:           { enabled: false }               # a module of a bundle, disabled (its key, not its route)
```

| Key | Default | |
|---|---|---|
| `enabled` | `true` | `false` removes the module and its children |
| `name` | the key | Name of the module (roles, logs); the translations are `pages.names.<key>.singular` / `.plural`, the key being the path in camel case (`securityAdminUsers`) |
| `picto` | `null` | Picto of the navigation and of the headband, with its folder (`austral-picto/file`) |
| `pictoTile` | the `picto` | Picto of the tile: an illustration of design-bundle without folder (`folder`, `cart`), or a picto with its folder |
| `route` | the key | Segment of the URL; the path of a module is the routes of its parents and its route (`security/admin-users`). At the root, `login`, `logout`, `me`, `password` and `two-factor` are refused: they are pages of the admin |
| `class` | `null` | Admin class (service id or class) |
| `entity_manager` | `null` | Service id of an entity manager (`EntityManagerORMInterface`) |
| `entity` | from the entity manager | Entity class, when the entity manager does not give it (`$class` argument) |
| `navigation` | `{ enabled: true, position: 0 }` | Item of the menu: `enabled: false` hides it, the lowest position first |
| `tile` | `{ enabled: true, position: 0 }` | Tile on the dashboard (a module at the root shown in the menu) or in its container: `enabled: false` hides it; `position` orders the tiles of the dashboard, those of a container follow `navigation.position` |
| `translate` | `null` | Gender of the translations (`male_v`, `female_c`...), parameter `%module_gender%` |
| `sortable` | `false` | `true` (field `position`) or the position field: the list gets a column of handles and its rows are sorted by drag and drop (the new order is sent at each move; the entities of the module are renumbered 1, 2, 3..., a page keeping its place among the others; right to edit) |
| `truncate` | `false` | |
| `batchActions` | `null` | Entity module: actions on the rows selected in the list (see Batch actions); `null` for `austral_admin.batch_actions` |
| `batchConfirm` | `[]` | Entity module: batch action => `true`, `false` or the list of its values to confirm (see Batch actions) |
| `objectRights` | `null` | Entity module: rights by object (see Rights by object); `null` for `austral_admin.object_rights` |
| `objectRightsSharing` | `false` | Entity module with rights by object: the owner of an object shares it with his groups (rule of security-bundle) |
| `actions` | `[]` | Page module: action => method of the Admin, `index` for the page of the module |
| `extendActions` | `[]` | Entity module: action on an entity => method of the Admin, or its long form (see below) |
| `disabledActions` | `[]` | `create`, `edit`, `duplicate`, `delete`, `truncate`, `toggle` (`change`), `sort`, `export` (`download`), an extra action |
| `downloadFormats` | `[]` | `csv`, `json`, `xlsx`: no export without format |
| `security_key` | the path | Base of the roles |
| `roles` | `{}` | Other roles, which are not those of an action: role => name, `false` to remove one (see [Rights](#rights)) |
| `children` | `[]` | Modules under this one (4 levels) |

Three kinds of modules:

- **entity module**: `entity_manager` and `class`, a list, a form and the actions on the entities;
- **page module**: `class` without `entity_manager`, its `actions` are methods of the Admin;
- **container module**: neither, it shows the tiles of its children.

The configuration is read once, when the container is compiled: an unknown entity manager, a missing Admin, an
unknown action or format, a route used by a page of the admin fails there. An action of the project (`actions`,
`extendActions`) cannot have the name of an action of the admin (`create`, `edit`, `export`...), nor its name of the 3.1
(`change`, `download`, `sortable`).

### Extra actions

An extra action (`extendActions`) is a method of the Admin, with a route `/{id}/<action>` and a role (see Rights). The admin adds its buttons to the rows of the list and to the headband of the form of an
existing entity, when the user has its role; its label is `actions.<action>` (domain `austral`). The short form
`name: method` gives the default buttons; the long form gives their options:

| Key | Default | |
|---|---|---|
| `method` | — | Method of the Admin, required |
| `picto` | `null` | Picto of the buttons (`austral-picto/eye`) |
| `target` | `null` | `_self`, `_blank`, `_parent` or `_top`; `_blank` opens a new tab and is never loaded by the ReloadTrigger module (`is_internal` false) |
| `is_internal` | `true` | `false`: a normal link, not loaded by the ReloadTrigger module |
| `post` | `false` | `true`: a button sending a form in POST with the CSRF token of the admin, not a link (no `target`); the route only answers to a POST, with this token |
| `confirm` | `null` | Translation key of the question of the confirmation modal (domain `austral`); needs `post: true` |

The compilation of the container fails for `post: true` with a `target` (a POST action is the button of a form, not
a link), for `confirm` without `post: true` (the confirmation modal sends a form in POST), and for an unknown key or a
wrong type, also in `#[AsAdminModule]`. Only `_blank` makes an action external: an action to another site with
another target needs `is_internal: false`. An action that changes data needs `post: true`: its route refuses a GET (405)
and a POST without the token (403). Without `post`, the route also answers to a GET, without token: the method must not
change anything on a GET. `ModuleDefinition::getExtendActionOptions()` gives these options by
action (`picto`, `target`, `is_internal`, `post`, `confirm`); `getExtendActions()` gives the methods.

### Modules declared by attribute

A module of the application can be declared on its Admin class instead of YAML:

```php
use Austral\AdminBundle\Attribute\AsAdminModule;

#[AsAdminModule(parent: 'catalog', entityManager: 'app.entity_manager.category', sortable: true, downloadFormats: ['csv'])]
final class CategoryAdmin extends Admin
{
}
```

- The arguments are the keys of the YAML (`entityManager` for `entity_manager`, `securityKey` for
  `security_key`), checked the same way; `class` is the service of the Admin. An extra action in its long form:
  `extendActions: ['preview' => ['method' => 'preview', 'picto' => 'austral-picto/eye', 'target' => '_blank']]`.
- `key` defaults to the class name without `Admin`, in kebab case (`ProductCategoryAdmin`: `product-category`).
- `parent` gives the keys of the parent module joined by `/` (`catalog`, `security`, `catalog/products`): it must
  be a module of the YAML or of another attribute. Without `parent`, the module is at the root.
- The YAML wins: the modules of the bundles and the configuration of the application change or disable a module
  of an attribute (`catalog: { children: { category: { enabled: false } } }`).
- The attribute can be repeated: one Admin for several modules.
- The class must be a service tagged `austral.admin` (automatic with autoconfigure). The bundles declare their
  modules in YAML (see Bridges), so that the application sees and changes them.

## Admin classes

```php
namespace App\Admin;

use App\Entity\Page;
use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\FilterAdminEvent;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\PageAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\FormBundle\Field;
use Austral\ListBundle\Column;

final class PageAdmin extends Admin
{
    public function __construct(private readonly PagePublisher $publisher)
    {
    }

    public function getEvents(): array
    {
        return [AdminEvents::FORM_SAVE_BEFORE => 'beforeSave'];
    }

    public function configureQuery(QueryAdminEvent $event): void
    {
        // list, edit, delete, toggle, export, truncate: an entity outside the restrictions is a 404
        $event->getQueryBuilder()->andWhere($event->getRootAlias().'.isArchived = false');
    }

    public function configureListMapper(ListAdminEvent $event): void
    {
        $event->getMapper()
            ->add(new Column\ValueColumn('name'))
            ->add(new Column\SwitchColumn('isPublished', $event->toggle('isPublished')))
            ->add(new Column\ChoicesColumn('status', ['choices' => ['draft' => 'Draft', 'online' => 'Online']] + $event->toggle('status')))
            ->add(new Column\DateColumn('updated'));
        $event->addSection('homepage', 'sections.homepage', static fn ($qb, string $alias) => $qb->andWhere("{$alias}.isHomepage = true"))
            ->addSection('default', false, static fn ($qb, string $alias) => $qb->andWhere("{$alias}.isHomepage = false"));
    }

    public function configureFilterMapper(FilterAdminEvent $event): void
    {
        $event->getMapper()->filter()->add(new SearchFilter('search', ['properties' => ['name']]));
    }

    public function configureFormMapper(FormAdminEvent $event): void
    {
        $event->getMapper()->addFieldset('general')
            ->add(Field\TextField::create('name', ['required' => true]))
            ->add(Field\SwitchField::create('isPublished'));
    }

    protected function beforeSave(FormAdminEvent $event): void
    {
    }

    public function publish(PageAdminEvent $event): void
    {
        if ($event->getRequest()->isMethod('POST')) { // CSRF checked by the admin
            $this->publisher->publish($event->getObject());
        }
    }
}
```

> The admin checks the CSRF token of the extra actions (`extendActions`), not the one of the pages of a page module
> (`actions`), which may have a Symfony form with its own token. A page that changes data without such a form checks the
> token of the admin itself, with `CsrfGuard` (injected in the constructor), and does nothing on a GET:

```php
public function purge(PageAdminEvent $event): void
{
    if ($event->getRequest()->isMethod('POST')) {
        $this->csrf->check($event->getRequest()); // Austral\AdminBundle\Security\CsrfGuard: 403 without the token
        // ...
    }
}
```

```twig
<form method="post" action="{{ austral_admin_module_url(module, 'purge') }}">
    <input type="hidden" name="_token" value="{{ austral_admin_csrf_token() }}">
    <button>{{ 'actions.purge'|trans({}, 'austral') }}</button>
</form>
```

An Admin is a service tagged `austral.admin` (automatic for the classes of the application that extend `Admin`):
it receives its dependencies in its constructor and keeps no state of a request, everything comes with the
events. A class that is not a service is registered without arguments.

The `configure*` methods are called for the events of `Admin::DEFAULT_EVENTS`. `getEvents()` adds methods to the
other events: `event => method`, `[method, priority]` or a list of them; protected methods are allowed.

- **List** (`ListAdminEvent`): the list mapper of list-bundle, the default actions already added (create,
  export, delete all, edit, extra actions, duplicate, delete; remove them with `removeAction()` /
  `removeRowAction()`), the sections (`addSection()`, one query, pagination and filter group each) and the number
  by page (`setPerPage()`). Without column, the entities are shown as strings. The label of a section is its title,
  above its number of elements. The identifier of the entity is added as last order of the query, so that an entity is not
  on two pages; not to a query with `DISTINCT` or `GROUP BY`, nor for a composite identifier.
- **Export** (`downloadFormats`): the entities of every section, without pagination. The buttons send the filters of the
  list to the export, the group `default` only: the filters of a section are not applied.
- **Sort** (`sortable`): the handles are a first column `sort` (`ListConfigurator::SORT_COLUMN`) added to the list,
  sortable through its `body_attr`. A list with children is sortable in the layout `list` of list-bundle only, level by
  level (never a table with children). An Admin can give its own column `sort` (its own handles, with the class
  `austral-list-sort-handle` and `data-sortable-id`): it is kept as is. Its own attributes in `body_attr`
  (`data-sortable-group`, `data-sortable-form-values`...) are kept, the ones of the admin are added when missing.
- **Toggle**: `$event->toggle('field')` gives the `url` and `granted` options of a `SwitchColumn` or a
  `ChoicesColumn`. Only these columns can be changed from the list, with their values only, in a POST with the
  CSRF token; without the right the column is displayed only.
- **Filters** (`FilterAdminEvent`): the filter mapper of filter-bundle; the group of a section's name filters the
  section, the group `default` the other ones.
- **Form** (`FormAdminEvent`): the form mapper of form-bundle, the entity and `isCreate()`. The form is handled
  by the FormHandler of form-bundle and saved by the entity manager. For an existing entity, the actions of the
  headband are already in the mapper (see below).
- **Query** (`QueryAdminEvent`): root alias `root`, `getContext()` tells which query (`list`, `object`, `export`,
  `truncate`, `sort`).

### Actions of the form

The headband of the form of an existing entity shows actions of the `FormMapper` of form-bundle. Before
`AdminEvents::FORM_CONFIGURE`, the admin adds a `FormAction` (`Austral\AdminBundle\Page\FormAction`) for each action
granted to the user: the extra actions with the options of their configuration, `create` (GET), `duplicate` (POST,
confirmed) and `delete` (POST, its modal). The page of a new entity has none. `configureFormMapper()` (and the
listeners) can then remove, replace or add actions: the PHP wins over the defaults.

```php
use Austral\AdminBundle\Page\FormAction;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\Contracts\Action\Action;

public function __construct(private readonly AdminUrlGenerator $urls)
{
}

public function configureFormMapper(FormAdminEvent $event): void
{
    $mapper = $event->getMapper();
    $mapper->addFieldset('general')->add(Field\TextField::create('name'));
    if ($event->isCreate()) {
        return;
    }
    $module = $event->getModule();
    $page = $event->getObject();
    $mapper
        ->removeAction('duplicate')
        // replaces the default action "publish" (the same name), here sent in POST and confirmed
        ->addAction(new FormAction('publish', [
            'url' => $this->urls->object($module, 'publish', $page),
            'method' => FormAction::METHOD_POST,
            'picto' => 'austral-picto/check',
            'attr' => ['data-confirm' => 'confirm.publish'],
            'granted' => $module->isGranted('publish'),
        ]))
        // adds a link to another site, after the others
        ->addAction(new Action('website', [
            'url' => 'https://example.com/pages/'.$page->getId(),
            'picto' => 'austral-picto/eye',
            'target' => '_blank',
        ]), 10);
}
```

- The mapper checks no right: an action added in PHP is shown whenever its option `granted` is true (the default).
  Give it the right of the module: `'granted' => $module->isGranted('publish')`.
- An action is sent in POST when its `method` is `post` (`FormAction`) or its attribute `data-method` is `post`: a
  button of a form with the CSRF token of the admin, outside of the form of the entity; `data-confirm` (translation
  key), `data-confirm-text` and `data-confirm-color` of its `attr` go to the confirmation modal. A POST action whose
  URL is not of the site (a relative URL starting with a single `/`, or the scheme and host of the request) is not
  rendered.
- A GET action is a link, loaded by the ReloadTrigger module unless it has `is_internal` false or the target `_blank`.
- An `ActionGroup` is not a menu in the headband: its actions are rendered one after the other.
- The template receives the views of the actions (variable `actions`), see Templates.

### Create or edit a related entity in a modal

An `EntityField` of form-bundle (a select, not `expanded`) can create its entity or edit the selected one in a
modal, without leaving the page. During a page of the admin only, `EntityFieldModalListener` (event
`austral.form.field.build`) gives the field the URLs of the form of the module of its entity:

- the module is the one of `admin_module` (key of the module in `austral_admin.modules`), else the only entity
  module of the class of the field; no URL when several modules manage the class, nor for a module with variants
  (the variant cannot be chosen from another form). An `admin_module` that does not exist or does not manage the
  class of the field throws a `\LogicException`;
- `create_url` only with `allow.create` and the right `create` of the module, `edit_url` only with `allow.edit` and
  the right `edit` (`/{id}/edit` with the token `__id__`, replaced by the id of the selected option); the URLs keep
  the language of the page;
- nothing outside the admin; the filters of filter-bundle (`EntityFilter`) never have them.

```php
$mapper->add(Field\EntityField::create('category', Category::class));
$mapper->add(Field\EntityField::create('author', User::class, ['admin_module' => 'editors', 'allow' => ['create' => false]]));
```

The buttons and the script that updates the select are rendered by design-bundle. The URLs are the actions `create`
and `edit` of the module with `view=modal` (any other value of `view` gives the page); the rights and the CSRF token
are checked as for the page. The answers are the JSON of the modals and of `data-form-ajax` of design-bundle:

| Request | Answer |
|---|---|
| GET, or POST with errors (HTTP 422) | `{status: "success", templateHtml}`: the form alone, `@AustralAdmin/module/form-modal.html.twig` |
| POST saved | `{status: "success", modalClose: true, events: [{name: "entity-field::saved", values: {id, label, create}}]}` |
| Entity without translation in the language | `{status: "success", templateHtml}`: the message only (HTTP 409 for a POST) |

`label` is the label of the entity in the lists (`ListConfigurator::label()`), `create` is true for a new entity. A
save in a modal gives no flash message. The form of a modal is named `form_modal_<key of the module>_<8 hex>` (the
suffix comes back in the query parameter `modal` of its action), so that its ids are not those of the page under it
nor of another modal; its CSRF token id is `form_modal_<key of the module>`.

### Batch actions

The list can have a checkbox by row, one that selects all the rows of the list, and a bar with the actions on the
selection. It is disabled by default. Enable it for every entity module, then change it by module:

```yaml
austral_admin:
    batch_actions:          true
    modules:
        pages:
            batchActions:   false     # not for this module; true enables it here only
```

With `#[AsAdminModule]`: `batchActions: true`. A module with the option has these actions, without any code:

| Name | Action | Right |
|---|---|---|
| `delete` | Deletes the selection (see Deletion of an entity) | `_DELETE` |
| `change.<column>` | Gives a value to a `SwitchColumn` or a `ChoicesColumn` that has `$event->toggle()`, e.g. a status | `_CHANGE` |

The deletion is always confirmed. By default, a value of a `ChoicesColumn` is confirmed when its choice has `confirm: true`,
as from its cell, and a `SwitchColumn` is not. `batchConfirm` changes it, for these actions and for those of an Admin class:

```yaml
austral_admin:
    modules:
        pages:
            batchConfirm:
                change.status:      [ archived, draft ]   # these values only
                change.enabled:     true                  # every value; for a switch, [ false ] confirms "off" only
                send:               false                 # never
```

With `#[AsAdminModule]`: `batchConfirm: ['change.status' => ['archived']]`. It is only for the selection: a change from the cell
of the list keeps its own `confirm`. A name or a value that the list does not have is ignored: check the list after a change.

A user sees only the actions that he can do. Without any action, the list has no checkbox. The selection is limited to the
rows of the page shown, 500 at most by request (`BatchActions::MAX_OBJECTS`).

An Admin class adds its own actions in `configureListMapper()`, and removes the others:

```php
use Austral\AdminBundle\Event\BatchAdminEvent;
use Austral\AdminBundle\Page\BatchAction;

public function configureListMapper(ListAdminEvent $event): void
{
    $module = $event->getModule();
    $event->addBatchAction(new BatchAction('archive', [
        'label' => 'actions.archive',
        'picto' => 'austral-picto/trash',
        'confirm' => 'confirm.batch_archive',
        'flash' => 'flash.batch_archived',
        'granted' => static fn (?object $page = null): bool => $module->isGranted('archive', $page),
        'handler' => static function (BatchAdminEvent $event): void {
            foreach ($event->getObjects() as $page) {
                if ($page->isHomepage()) {
                    $event->refuse($page, 'pages.refused.homepage', ['%name%' => (string) $page]);
                    continue;
                }
                $page->setStatus('archived');
            }
        },
    ]));
    $event->removeBatchAction('delete')->removeBatchAction('change.status');
}
```

| Option | Default | |
|---|---|---|
| `granted` | required | bool or `Closure(?object): bool`. Called without entity for the button, then with each entity: one that is refused is left unchanged. Here `archive` is an extra action of the module, which gives the role |
| `handler` | required | `Closure(BatchAdminEvent): void`, called with 100 entities at most. The admin saves after each call, no `flush()` is needed |
| `confirm`, `confirm_text`, `confirm_parameters` | `null`, `null`, `[]` | Question of the confirmation modal, text after it, parameters of both |
| `choices` | `[]` | The action needs a value: value => label, or `{ label, picto, confirm }`. The handler reads it with `$event->getValue()` |
| `flash`, `flash_parameters` | `flash.batch`, `[]` | Message once it is done, with `%count%` |

The other options are those of `Action` (`label`, `picto`, `color`...). The texts are translation keys of the domain
`austral`. `refuse()` leaves an entity unchanged: call it before you change the entity. The user gets the number of
entities done, the number left unchanged and the first three reasons.

> A message with `%count%` must not start with a word and a colon: in `Archived: %count% pages`, Symfony reads `Archived:`
> as the label of a plural form and removes it. Write `%count% pages are archived.`, or use the forms
> `{1} 1 page is archived.|]1,Inf[ %count% pages are archived.`

The entities are read with the query of the module (`QueryAdminEvent::CONTEXT_BATCH`): an entity outside its restrictions
is never changed. `AdminEvents::BATCH` is dispatched once the whole action is saved, with the entities processed
(also when a group of 100 fails, for the entities of the groups already saved, before the error is thrown); the events of the
deletion and of the toggle are also dispatched for each entity.

### Deletion of an entity

The actions delete, delete all and batch delete use the same service, `Austral\AdminBundle\Deletion\ObjectDeleter`
(`austral.admin.object_deleter`). Before the entity is removed, it dispatches `AdminEvents::DELETE`. A listener (or the
Admin of the module) can refuse the deletion or do it its own way:

```php
use Austral\AdminBundle\Event\DeleteAdminEvent;

public function getEvents(): array
{
    return [AdminEvents::DELETE => 'onDelete'];
}

protected function onDelete(DeleteAdminEvent $event): void
{
    if ($event->getObject()->isHomepage()) {
        $event->refuse('pages.refused.homepage');   // translation key (austral), parameters as second argument
    }
}
```

- `refuse($message, $parameters)`: nothing is deleted, the user gets the message (HTTP 409 in JSON). In a deletion of
  several entities, the others are deleted and the refused ones are counted.
- `replace($status)`: the listener did the deletion, the entity is not removed. It saves its own changes.
  trash-bundle uses it with the status `trashed`.
- Both stop the propagation: the next listeners are not called.
- `ObjectAdminEvent::getDeletion()` gives the result in `AdminEvents::DELETE_AFTER`: `deleted`, or the status given to
  `replace()`. It is `null` in the other events. `DELETE_AFTER` is not dispatched for a refused deletion.

`AdminEvents::DELETE_MESSAGES` gives the texts of the confirmations and of the messages (`DeleteMessagesEvent`), for the
row, the page of the form, delete all and the batch:

```php
use Austral\AdminBundle\Event\DeleteMessagesEvent;

protected function deleteMessages(DeleteMessagesEvent $event): void
{
    $event->setQuestion('pages.confirm.delete')
        ->setText('pages.confirm.delete_text')
        ->setFlash('pages.flash.deleted');
}
```

It has the same setters for delete all (`setTruncateQuestion()`, `setTruncateText()`, `setTruncateFlash()`) and for the batch
(`setBatchQuestion()`, `setBatchText()`, `setBatchFlash()`), and `setParameters()` for the parameters of all these texts.

## Variants

A variant is a filtered version of an entity module: the products of a category, the pages of a domain. A
provider gives the variants of the modules it supports:

```php
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleDefinition;
use Austral\AdminBundle\Variant\ModuleVariant;
use Austral\AdminBundle\Variant\ModuleVariantProviderInterface;

final class CategoryVariantProvider implements ModuleVariantProviderInterface
{
    public function __construct(private readonly CategoryRepository $categories)
    {
    }

    public static function supports(ModuleDefinition $definition): bool
    {
        return Product::class === $definition->getEntityClass();   // called once, at the compilation
    }

    public function variants(Module $module, array $parents): iterable
    {
        foreach ($this->categories->findAll() as $category) {
            yield new ModuleVariant(
                $category->getSlug(),
                $category->getName(),
                query: static fn ($qb, string $alias) => $qb->andWhere("{$alias}.category = :category")->setParameter('category', $category),
                create: static fn (Product $product) => $product->setCategory($category),
            );
        }
    }
}
```

The provider is a service tagged `austral.admin.module_variants` (automatic with autoconfigure); the priority of
the tag orders the levels, the highest first. The URLs get a segment by level: `/products` shows the tiles of
the categories, `/products/{category}` the list, `/products/{category}/{id}/edit` the form. When a level has one
variant only, its tiles page redirects to it. An unknown key is a 404; the rights stay those of the module, the
URLs of a page keep its variants.

## Rights

The roles keep the names of 3.1: `ROLE_` and the security key (the path by default) in upper snake case, then
the suffix of the action.

| Action | Role (module `security/users`) |
|---|---|
| list, page of a page module | `ROLE_SECURITY_USERS` |
| create, edit, duplicate, delete, truncate | `ROLE_SECURITY_USERS_CREATE`, `_EDIT`, `_DUPLICATE`, `_DELETE`, `_TRUNCATE` |
| toggle (change a value from the list) | `ROLE_SECURITY_USERS_CHANGE` |
| sort, quick edit from the website | `ROLE_SECURITY_USERS_EDIT` |
| see and change every object (module with `objectRights`) | `ROLE_SECURITY_USERS_ALL_OBJECTS` |
| export | `ROLE_SECURITY_USERS_DOWNLOAD` |
| extra action `publish`, action `refresh` of a page module | `ROLE_SECURITY_USERS_PUBLISH`, `..._REFRESH` |

An action also needs the role of its module. A container module is open to the users of one of its children. The
dashboard needs `ROLE_ADMIN_ACCESS`; a root user has every right (`RootVoter` of security-bundle). The rights are
evaluated when they are asked, not for every module on every request.

`php bin/console austral:admin:roles` creates the roles of the modules missing in the database (`--dry-run` to
list them); the form of the groups also creates a role when it is given.

A role that is not the one of an action (a right checked by the code of a bundle or of the project) is declared by a
module, in YAML or with the argument `roles` of `#[AsAdminModule]`:

```yaml
austral_admin:
    modules:
        shop:
            roles:
                ROLE_SHOP_VIP: vip-access       # role: name
```

The command creates it with the others (name "Shop - vip-access"), and the form of the groups shows it with the actions
of the module, with the label `roles.vip-access` (domain `austral`). `ROLE_SHOP_VIP: false` removes the role declared by
a bundle; a disabled module declares none. A role that is already the one of an action, or declared by another module,
is given once. The compilation fails for a role that is not `ROLE_` followed by capital letters, digits and `_`, and for
the roles of the types of users (`ROLE_ROOT`, `ROLE_ADMIN_ACCESS`, `ROLE_USER_ACCESS`).

### Rights by object

A role opens a whole module. With the rights by object, a user works only on some of its entities. It is disabled by
default. Enable it for one module:

```yaml
austral_admin:
    modules:
        pages:
            objectRights:   true
```

By default, only the users with the role `_ALL_OBJECTS` give an object to a group. With `objectRightsSharing: true` on the
module (`#[AsAdminModule(objectRightsSharing: true)]`), the owner of an object does it himself, with his own groups. The
option is read by the rule of security-bundle; without `objectRights`, the container does not compile.

With `#[AsAdminModule]`: `objectRights: true`. The option needs a rule, otherwise the container does not compile.
security-bundle gives one: the owner of an object and the groups that have access to it (see its README, "Rights by
object").

- The user still needs the roles of the module: a rule only takes rights away.
- The module gets the role `_ALL_OBJECTS` (`ROLE_PAGES_ALL_OBJECTS`). A user who has it sees every object, the rules are not
  asked. A root user always has it. Give it to the groups that must keep the access they have today.
- An object outside the rule does not exist for the user: not in the list nor the export, 404 for its form and its actions.
- An object that he sees, but on which the rule refuses the action, has no button; the action answers 403.
- mcp-bundle reads the entities the same way: the rules apply to the AI of the user.

Your own rule is a service that implements `ObjectRightRuleInterface` (tag `austral.admin.object_right`, automatic with
autoconfigure):

```php
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Security\ObjectRightRuleInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

final class AuthorRule implements ObjectRightRuleInterface
{
    public function __construct(private readonly Security $security)
    {
    }

    public function restrict(Module $module, QueryBuilder $queryBuilder, string $rootAlias, string $context): void
    {
        if (Article::class !== $module->getEntityClass()) {
            return; // not for this rule
        }
        $queryBuilder->andWhere("{$rootAlias}.author = :author_rule")
            ->setParameter('author_rule', $this->security->getUser()?->getUserIdentifier());
    }

    public function isGranted(Module $module, string $action, object $object): bool
    {
        return !$object instanceof Article || $object->getAuthor() === $this->security->getUser()?->getUserIdentifier();
    }
}
```

- `restrict()` limits the queries, with `andWhere()` only. `isGranted()` answers for one object and one action
  (`ModuleAction`). Keep both consistent.
- Every rule is a veto: an action needs the agreement of all of them. This is why it is not a Symfony voter: with the default
  strategy, a voter that refuses is ignored when another one accepts.
- The rules are asked for every module with the option: a rule returns early for the entities it does not know, as above.
- `$module->isGranted('publish', $object)` checks the role and the rules. Give the object in your own actions.

**Enabling it for every module** (`austral_admin.object_rights: true`) concerns ALL the entity modules, those of the bundles
too: users, groups, roles, email templates, domains... A user without `_ALL_OBJECTS` then sees almost nothing in them. Set
`objectRights: false` where you do not want it:

```yaml
austral_admin:
    object_rights:          true
    modules:
        security:
            children:
                admin-user: { objectRights: false }
                user:       { objectRights: false }
                group:      { objectRights: false }
                role:       { objectRights: false }
```

My account (`account`) does not follow the default: a user always opens his own account.

Limits:

- Only the queries of `EntityQuery` are restricted. The choices of an `EntityField` or of an `EntityFilter`, the numbers of
  the dashboard and your own queries are not: they can show the name of an object that the user does not see in its module.
  Restrict them with their option `query_builder`, or in your code.
- In a list with children, a child whose parent is hidden is not shown, even when the user has the right on it.
- The sort is refused without `_ALL_OBJECTS`: it changes the position of every entity of the module.

## URLs

| Route | Path | Method |
|---|---|---|
| `austral_admin_index` | `/` | GET |
| `austral_admin_security_login` | `/login` | GET, POST (form_login) |
| `austral_admin_security_logout` | `/logout` | firewall |
| `austral_admin_security_login_link` | `/login/link` | GET, POST |
| `austral_admin_security_login_link_check` | `/login/link/check` | GET (confirmation), POST (login) |
| `austral_admin_security_password_forgot` | `/password/forgot` | GET, POST |
| `austral_admin_security_password_reset` | `/password/reset/{token}` | GET, POST |
| `austral_admin_security_two_factor` | `/login/2fa` | GET |
| `austral_admin_security_two_factor_check` | `/login/2fa/check` | POST (firewall) |
| `austral_admin_security_two_factor_resend` | `/login/2fa/resend` | POST + CSRF |
| `austral_admin_two_factor_reset` | `/two-factor/{id}/reset` | POST + CSRF (root) |
| `austral_admin_my_account` | `/me` | GET, POST |
| `austral_admin.module.<path>.list` | `/pages` | GET |
| `….create` | `/pages/new` | GET, POST |
| `….edit` | `/pages/{id}/edit` | GET, POST |
| `….quick-edit` | `/pages/{id}/quick-edit` | GET, POST |
| `….duplicate`, `….delete` | `/pages/{id}/duplicate`, `/pages/{id}/delete` | POST + CSRF |
| `….truncate` | `/pages/delete-all` | POST + CSRF |
| `….toggle` | `/pages/{id}/toggle/{field}?value=…` | POST + CSRF |
| `….sort` | `/pages/sort` (`ids[]` in the new order) | POST + CSRF |
| `….batch` | `/pages/batch` (`action`, `ids[]`, `value` for an action with choices), with `batchActions` | POST + CSRF |
| `….export` | `/pages/export.{format}` | GET |
| `….<extra action>` | `/pages/{id}/publish` | GET, POST (+ CSRF); POST + CSRF only with `post: true` |
| `….variants<level>` | `/products`, `/products/{variant0}` | GET |

In a route name the `/` of the path is a `.` (`austral_admin.module.security.users.edit`). With
`languages.content`, the list and the forms end with an optional `/{language}`. Only the available actions have
a route. The CSRF token has the id `austral_admin`, in the field `_token` or the header `X-CSRF-Token`; the
layout gives it in `<meta name="austral-admin-csrf-token">` and the Twig function `austral_admin_csrf_token()`.
An asynchronous request (`X-Requested-With` or `Accept: application/json`) gets a JSON answer.

`AdminUrlGenerator` (`austral.admin.url_generator`) builds the URLs of a module with its variants and its
language.

## Admin on a subdomain

`host` serves the admin on its own host, for example `admin.example.com`, with the website on
`www.example.com`. Without `host` (the default), nothing changes: the admin answers on every host.

```yaml
# config/packages/austral_admin.yaml
austral_admin:
    host:                   admin.example.com
    path:                   /                # the admin at the root of its host (only allowed with a host)
    security:
        website_url:        https://www.example.com/   # "/" would be the admin itself
```

- Every route of the admin (pages, modules, login, logout, login link, password reset) gets this host: on another
  host, the admin answers 404. The router generates its URLs on it: from another host (the website, a command), a
  link to the admin is an absolute URL, and the links of the mails (password reset, login link) are on the host of
  the admin.
- `host` is a host name in lower case: no scheme, port, path, wildcard or route placeholder (`{domain}`). One host
  only; for several hosts, keep `host` null and route them with the web server.
- With `path: /`, the parameter `%austral_admin.path%` is empty: `^%austral_admin.path%` and
  `^%austral_admin.path%/login` stay valid patterns.
- The parameter `%austral_admin.host%` is the host, or empty without `host` (every host): it can be used in a
  string of `security.yaml` or of a route.

Add the host to the firewall and to the access rules of the admin (`config/packages/security.yaml`): with
`path: /`, `^%austral_admin.path%` matches every URL, the host keeps the firewall and the rules on the admin.

```yaml
security:
    firewalls:
        austral_admin:
            pattern:        ^%austral_admin.path%
            host:           '%austral_admin.host%'
            # ... (unchanged)
    access_control:
        - { path: '^%austral_admin.path%/(login|logout|password)', host: '%austral_admin.host%', roles: PUBLIC_ACCESS }
        - { path: '^%austral_admin.path%', host: '%austral_admin.host%', roles: ROLE_ADMIN_ACCESS }
```

With the two-factor authentication, its rule comes first, with the same `host`:

```yaml
        - { path: '^%austral_admin.path%/login/2fa', host: '%austral_admin.host%', roles: IS_AUTHENTICATED_2FA_IN_PROGRESS }
```

`host` in `security.yaml` is a regular expression that is not anchored: `admin.example.com` also matches
`admin.example.com.other.net`. It only makes the firewall of the admin wider, never the admin reachable without it;
set `framework.trusted_hosts` in production, so that the application only answers on its own hosts:

```yaml
# config/packages/framework.yaml
framework:
    trusted_hosts: [ '^admin\.example\.com$', '^www\.example\.com$' ]
```

The routes of the website do not get a host: on `admin.example.com`, a URL that is not a page of the admin may
still be a page of the website. Give them `host: www.example.com` (or a condition) when the admin host should only
serve the admin.

### Sharing the login with the website

By default, the admin and the website have separate sessions: the session cookie belongs to the host that set it
(`admin.example.com`), and the website does not see the user of the admin. The bundle does not change this. To
show something to a user logged in to the admin on the website (the [quick edit](#quick-edit-from-the-website)), share the
session cookie between the subdomains and the security context between the firewalls:

```yaml
# config/packages/framework.yaml
framework:
    session:
        cookie_domain:      .example.com     # the session cookie is sent to every subdomain of example.com
        cookie_secure:      true
        cookie_httponly:    true
        cookie_samesite:    lax

# config/packages/security.yaml
security:
    firewalls:
        austral_admin:
            host:           '%austral_admin.host%'
            context:        austral          # same context: the user of one firewall is known by the other
            # ...
        main:
            context:        austral
            # ...
```

Before doing it:

- The session cookie is sent to **every** subdomain of `example.com`: only share it when all of them are yours and
  trusted (no user content, no third-party service on a subdomain). A cross-site scripting flaw on any of them can
  use the session of the admin.
- Keep `cookie_secure`, `cookie_httponly` and `cookie_samesite: lax` (`strict` would drop the session on the
  links from another site, `none` sends it to the requests of other sites).
- A firewall `context` shares the user, not the rights: the access rules of the admin stay on its host, and the
  website checks the roles itself (`is_granted('ROLE_ADMIN_ACCESS')`).
- After changing `cookie_domain`, the old host-only cookies stay in the browsers until they expire: the users may
  have two session cookies and appear logged out once; log out and in again, or rename the cookie
  (`framework.session.name`) to start clean.
- The remember-me cookie (`remember_me` of the firewall) has its own `domain` option; leave it on the host of the
  admin unless the website needs it.
- **Two-factor authentication**: a login on `main` opens the admin without the code when `main` has no `two_factor`. With
  `austral_admin.security.two_factor: true`, the container does not compile in this case: add `two_factor` to every
  firewall of the same `context` that logs users in, or give it another `context`. A firewall with `remember_me` only is
  accepted. The "remember me" cookies of the admin are signed with a secret of their own: the cookie of another firewall
  does not open the admin. With `token_provider` or `service`, the cookies are not signed: the container does not
  compile when the admin and a firewall without `two_factor` both use one of them.

## Quick edit from the website

A user logged in to the admin changes the main fields of the page displayed without leaving the website. Add the
component at the end of the `<body>` of the layout of the website:

```twig
  <twig:Austral:QuickEdit/>
</body>
```

It renders a button and a modal; the modal shows a short form of the admin in a frame, so that the styles of the admin
and of the website do not mix. After the save, the page is loaded again. Nothing is rendered, and no file is loaded, for
the other visitors and on a page without entity. An error of the admin is logged, and the page is shown without button.

On a website that replaces its content without loading the page again, put the component **in the part replaced**: outside,
the button would stay the one of the first page.

**The entity** is the one of the first `QuickEdit\QuickEditObjectProviderInterface` that knows the page: seo-bundle has
one for the pages with a URL. For another page, give the entity to the component:

```twig
<twig:Austral:QuickEdit object="{{ project }}"/>
```

or write a provider (tag `austral.admin.quick_edit_object`, automatic with autoconfiguration). It gives the entity, the
language of the page, and parameters added to the query of the form.

**The fields** come from `configureQuickFormMapper()` of the Admin class, and from the listeners of
`AdminEvents::FORM_QUICK_CONFIGURE` (`austral.admin.form.quick_configure`); website-bundle gives the name and the H1 of
the pages, seo-bundle the SEO of the URL displayed. The button does not know the fields: a module without field shows an
error 404 in the modal:

```php
public function configureQuickFormMapper(FormAdminEvent $event): void
{
    $event->getMapper()->addFieldset('general')
        ->add(TextField::create('name', ['required' => true]))
        ->add(SwitchField::create('isPublished'));
}
```

The save is the one of the page "edit": same `save_before` and `save_after` events. A translated entity is edited in the
language of the page; when the form cannot open in this language (not one of `languages.content`, or, without them, not
the default language of the site), there is no button. Only add fields that do not need the
rest of the form.

**Rights**: those of the edition (`ROLE_…_EDIT`, restrictions of `configureQuery()`, variants, rights by object), for the
button and for the form. The first module of the class where the user can edit the entity is used. A module whose action
`edit` is disabled has no quick edit.

**Installation**:

- `php bin/console assets:install` (the style and the script of the button are in `public/`, without build), then build
  the administration again (`npm run build`).
- The firewall of the website must know the user of the admin: same `context` (see
  [Sharing the login with the website](#sharing-the-login-with-the-website)).
- Keep the component out of a page or a fragment saved in a cache shared by the users.
- With the admin on its own host (`austral_admin.host`), share the session cookie too, and let the website show the frame:

```yaml
# config/packages/austral_http.yaml
austral_http:
  content_security_policy:
    website:
      directives:
        frame-src: [ "'self'", "https://admin.example.com" ]
    admin:
      directives:
        frame-ancestors: [ "'self'", "https://www.example.com" ]
```

`frame-ancestors` applies to every page of the admin: list only the hosts of your own websites. A header
`X-Frame-Options` set in `austral_http.security_headers` must be removed for the context `admin` (`~`): it refuses
another host.

The web server can add this header too: `australproject/nginx` sends `X-Frame-Options: DENY`, which refuses every frame, the
quick edit and the previews of the admin included. Set `X_FRAME_OPTIONS: SAMEORIGIN` in its environment, or an empty value
when the admin has its own host (`frame-ancestors` then protects the pages, once `report_only` is `false`).

**Style**: the website changes the variables `--austral-quick-edit-color`, `--austral-quick-edit-background`,
`--austral-quick-edit-font` and `--austral-quick-edit-z-index` of `.austral-quick-edit`, or overrides the template
`templates/bundles/AustralAdminBundle/components/quick-edit/quick-edit.html.twig`.

## Security screens

- **Login** with `form_login` (CSRF id `authenticate`), links to the login link and the password reset when they
  are enabled.
- **Login link** (`security.login_link: true`, with `login_link` in the firewall `austral_admin`, the container
  does not compile without it): the request page answers the same way whether the account exists or not; the link opens a
  confirmation page whose POST logs in (`check_post_only`).
- **Password forgotten / reset** (`security.password_reset: true`): `PasswordResetManager` of security-bundle,
  the new password at least 8 characters with a lowercase, an uppercase and a digit.
- **Two-factor authentication** (`security.two_factor: true`): see the next section.
- **Mails**: with symfony/mailer and `mail.from`, the links are sent by mail (templates `email/*.html.twig`).
  Without, listen to `SecurityEvents::PASSWORD_RESET_REQUESTED` and `LOGIN_LINK_REQUESTED`. A link that cannot be sent is
  logged (level `error`): the page gives the same answer, it does not reveal that the account exists.
- **Theme of the interface**: the account menu of the header has a switcher (automatic, light, dark) that applies
  the theme at once and saves it for the user of the session (`POST /me/theme`, CSRF token of the admin).
- **My account** (`/me`): name, email, username, language, theme and password, the current password required to change it. It is
  the form of the module `account` of the bridge of security-bundle (`AccountAdmin`), drawn by `FormPage` as any
  form: every user of the admin opens it without a role (the roles of the module guard its own routes `/account`
  only), every query of the module is restricted to his account. Change its fields with an Admin class of your own:

  ```yaml
  # config/packages/austral_admin.yaml
  austral_admin:
    modules:
      account:
        class: App\Admin\AccountAdmin   # extends Austral\SecurityBundle\Bridge\Admin\AccountAdmin
  ```

  `FormPage::handle()` takes the options `url` (where the save redirects) and `cancel_url`;
  `module/form.html.twig` takes `heading` (translation key of the title), `cancel_url`, `save_back` (the button
  "save and go back"), `save` (false: no button "save" nor "save and go back", a form read only) and `languages`
  (false: no languages of the content). A page module rendering a form with it gives the status code of a form with
  errors with `PageAdminEvent::setStatus(Response::HTTP_UNPROCESSABLE_ENTITY)` (200 by default).
  The current password is also required to change the email, which must be a valid address.
- **Modules** `security/admin-users`, `security/users`, `security/groups`, `security/roles`: in the bridge of
  security-bundle (`Austral\SecurityBundle\Bridge\Admin`), loaded with admin-bundle. The form of the groups uses
  `RoleTree` of this bundle (the roles of the modules, in navigation order).

## Two-factor authentication

After the password or the login link, the user gives the code of an authenticator application or a code received by email.
He chooses one of the two, never both. security-bundle has the mechanism and its full configuration (section "Two-factor
authentication" of its README); this bundle has the pages. It is disabled by default.

### Enable it

1. Run the migration of the columns `two_factor_*` (`doctrine:migrations:diff`, then `doctrine:migrations:migrate`).
2. Enable the bundle in `config/bundles.php`. If Flex created `config/routes/scheb_2fa.yaml`, delete it: the pages are
   those of the admin.

   ```php
   Scheb\TwoFactorBundle\SchebTwoFactorBundle::class => ['all' => true],
   ```

3. Put the result of `openssl rand -base64 32` in `AUSTRAL_TWO_FACTOR_KEY` (`.env.local` or the secrets of the server, never
   in the repository). `APP_SECRET` must be set too: it signs the trusted devices.
4. Configure both bundles:

   ```yaml
   # config/packages/austral_security.yaml
   austral_security:
       two_factor:
           issuer:             Austral          # name of the account in the application
           encryption_key:     '%env(default::AUSTRAL_TWO_FACTOR_KEY)%'
           # required_roles:   [ ROLE_ADMIN_ACCESS ]   # these users must enable a method

   # config/packages/austral_admin.yaml
   austral_admin:
       mail:
           from:               admin@example.com   # needed for the codes by email, with symfony/mailer
       security:
           two_factor:         true
   ```

5. Add `two_factor` to the firewall and its rule to `access_control`. Only the first matching rule is used: `/login/2fa`
   must come **before** `/(login|logout|password)`.

   ```yaml
   # config/packages/security.yaml
   security:
       firewalls:
           austral_admin:
               # ...
               two_factor:
                   auth_form_path:         austral_admin_security_two_factor
                   check_path:             austral_admin_security_two_factor_check
                   default_target_path:    austral_admin_index
                   enable_csrf:            true
               remember_me:
                   # ...
                   signature_properties:   [ password, isActive, trustedTokenVersion ]

       access_control:
           - { path: '^%austral_admin.path%/login/2fa', roles: IS_AUTHENTICATED_2FA_IN_PROGRESS }
           - { path: '^%austral_admin.path%/(login|logout|password)', roles: PUBLIC_ACCESS }
           - { path: '^%austral_admin.path%', roles: ROLE_ADMIN_ACCESS }
   ```

The container does not compile when `SchebTwoFactorBundle` or `two_factor` of the firewall is missing, or when
`remember_me` of this firewall has no `trustedTokenVersion` in `signature_properties`. Enabling the option cancels the
existing "remember me" cookies of the admin once.

### Screens

- **Code** (`/login/2fa`), between the login and the admin: the code or a recovery code, "Trust this device" (30 days) and,
  for the codes by email, "Send the code again" (one code by minute).
- **Forget the trusted devices**: box "Forget my trusted devices" in "my account" and on the password reset page, not checked
  by default, only for a user with a method. Every device asks for the code again, the other sessions are closed.
- **My account** (`/me`), fieldset "Two-factor authentication": the method and the number of recovery codes left. The user
  chooses an operation and gives his current password: use an application, receive a code by email, create new
  recovery codes, disable. A new method is enabled with its first code, within 10 minutes: the QR code (or the key to
  type) for an application, the code just sent for the email. The previous method works until then.
- **Recovery codes**: shown once, in a modal of my account, after a method is enabled or when they are created again.
- **Page of a user** (security-bundle), for a root user: "Remove the two-factor authentication", for another user who has
  a method. A root user who lost his own access uses `austral:security:two-factor --email=... --reset`.
- **Mails**: the code (`email/two-factor-code.html.twig`), and a notice when the method is enabled, changed or removed
  (`email/two-factor-changed.html.twig`).

With `required_roles`, a user without method is redirected to `/me` from every URL of the firewall
`austral_admin`, the routes of the other bundles included; only my account, the logout and the theme switcher stay open. He cannot
disable his method. If `email` is the only method, set `mail.from`: without it, he has no method to choose.

### Limits

- **Login link and codes by email use the same mailbox**: whoever reads it has both steps. To avoid it, set
  `austral_admin.security.login_link: false` or `austral_security.two_factor.methods: [ totp ]`. The users who already
  have the method `email` keep it: remove it with the command, or make a method required.
- **The tokens of mcp-bundle do not go through the two-factor authentication**: a token gives access to the MCP server
  without code.
- **New application just after a login**: a code of the same 30 seconds as the last code used is refused. The first code
  of the new application can be refused for up to 30 seconds: wait for the next one.
- **A shared firewall `context`** can open the admin without code: see "Sharing the login with the website".

## Dashboard and configuration

The dashboard shows the values of `AdminEvents::DASHBOARD`, as in 3.1: the tiles (`DashboardEvent::addTile()`, a
number with its link, or a tile of information without url) and the statuses (`addStatus()`, a setting, "Yes" or
"No") side by side, the actions under them (`addAction()`, a shortcut: add it only when the user is granted it). Each
value has a keyname (the same keyname replaces it) and a position; the entitled is a translation key of the domain
`austral`. A content that is none of them is a block (`addBlock(name, template, vars, position)`, e.g. an alert),
shown under them; the tiles of the modules come last (block `modules`, position 1000). The admin adds the status
`https`.

```php
use Austral\AdminBundle\Dashboard\Action;
use Austral\AdminBundle\Dashboard\Status;
use Austral\AdminBundle\Dashboard\Tile;

public function dashboard(DashboardEvent $event): void
{
    $event->addTile(new Tile('orders', 'dashboard.tiles.orders', $count, $ordersUrl, 'cart', 4, ['%count%' => $count]))
        ->addStatus(new Status('payments', 'dashboard.statuses.payments', $this->payments->isEnabled()))
        ->addAction(new Action('order', 'dashboard.actions.order', $createOrderUrl, 'austral-picto/plus'));
}
```

The parameters of the texts are written between `%`, as in the translation (`%count%`). They also work in an ICU file
(`austral+intl-icu.en.yaml`), where the text has `{count}`.

The page module `status-configuration` shows the checks of
`AdminEvents::CONFIGURATION_CHECK` (`ConfigurationCheck`: HTTPS, environment, debug, mails, login link, and the
checks of the other bundles). The checks are shown by category, then by group: a group is a card
(`Austral:Details` of design-bundle), each check a line with its value (a text or a list) and its status
(`success`, `warning`, `error`, `info`, or none).

```php
$event->add(new ConfigurationCheck(
    category: 'uploads',
    key: 'image.max_size',
    status: ConfigurationCheck::STATUS_SUCCESS,
    label: 'configuration.checks.max_size',
    value: '5M',
    group: 'Page.image',          // checks of the same group share a card
    translateGroup: false,
));
```

The template receives `categories` (`ConfigurationCheckEvent::getGroupsByCategory()`).

## Events

| Event | Object | |
|---|---|---|
| `austral.admin.query` | `QueryAdminEvent` | every query of an entity module |
| `austral.admin.list.configure` | `ListAdminEvent` | |
| `austral.admin.filter.configure` | `FilterAdminEvent` | |
| `austral.admin.form.configure` | `FormAdminEvent` | |
| `austral.admin.form.quick_configure` | `FormAdminEvent` | fields of the quick edit from the website |
| `austral.admin.form.save_before`, `.save_after` | `FormAdminEvent` | with the form, also for the quick edit |
| `austral.admin.export.configure` | `ExportAdminEvent` | columns and file name |
| `austral.admin.object.delete_before`, `.delete_after` | `ObjectAdminEvent` | also for each entity of the truncate |
| `austral.admin.object.delete` | `DeleteAdminEvent` | before the removal: `refuse()` or `replace()` |
| `austral.admin.object.delete_messages` | `DeleteMessagesEvent` | texts of the confirmations and of the messages of a deletion |
| `austral.admin.object.duplicate` | `ObjectAdminEvent` | the copy, before it is saved, with its source |
| `austral.admin.object.toggle` | `ObjectAdminEvent` | field and value, before the save |
| `austral.admin.object.sort` | `SortAdminEvent` | |
| `austral.admin.object.batch` | `BatchAdminEvent` | an action on a selection is saved, with the entities processed |
| `austral.admin.page.render` | `PageRenderEvent` | template and variables of every page |
| `austral.admin.dashboard` | `DashboardEvent` | |
| `austral.admin.configuration_check` | `ConfigurationCheckEvent` | |

The module events go to the methods of the Admin of the module first (`getEvents()`), then to the listeners of
the application: a bridge listens to them for every module (`$event->getModule()->getEntityClass()`).

## HTTP pipeline

Every route of the admin, the pages of the firewall included, has `_austral_http_event: AdminHttpEvent`: the
`HttpListener` of http-bundle dispatches its events (`austral.event.http.*`) for the main request.

1. `HttpAdminEventSubscriber::onRequestInitialise()`: compression of the response, `austral_http.compression_gzip.admin`
   (else `default`).
2. `HttpAdminEventSubscriber::onRequest()`, after the firewall: language of the interface (the user, else the
   browser), template parameters `user` and `language` (`interface`, `current`, `default`, `list`), module of the
   route resolved and granted (404 / 403 before the controller), then the `AdminHandler` on the event.
3. `AdminController` (dashboard, my account, modules) or `SecurityController` (firewall) receives the handler and
   calls the method of the page: `AdminHandler::view(AdminView)` fills the template parameters (after
   `austral.admin.page.render`), or the handler sets the response (redirection, JSON, export).
4. The controller renders the template parameters with their status code.

A bundle adds its own template parameters from its bridge, after `HttpAdminEventSubscriber::PRIORITY`:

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

The `austral.event.http.*` events are shared with website-bundle: always check the class of the event.

## Bridges

A bundle adds its modules from a YAML file in the `prepend()` of its extension; nothing happens when admin-bundle
is not enabled:

```php
use Austral\AdminBundle\DependencyInjection\AdminModulesPrepender;

public function prepend(ContainerBuilder $container): void
{
    AdminModulesPrepender::prepend($container, __DIR__.'/../Bridge/Admin/austral_admin.yaml');
}
```

## Templates

`@AustralAdmin/layout.html.twig` loads the build of the project (`austral_admin_styles()`, `austral_admin_scripts()`,
entry `austral-admin` by default); the forms use the theme `@AustralDesign/form/austral-layout.html.twig` of
design-bundle.
The pages are `module/list`, `module/form`, `module/quick-edit`, `module/tiles`, `module/page`, `dashboard`, `configuration`,
`security/*` and `email/*`. To add scripts, components or styles to the administration, or to change its theme,
add them to the build of the project (`webpack.config.mjs`, after `configureAustralAdmin()`); a file of
`assets/theme` in the project overrides the theme of design-bundle. The list theme `@AustralAdmin/list/austral-admin-list.html.twig` extends the list theme of design-bundle and renders the actions
with `data-method="post"`, the switches and the choices as forms with the CSRF token (the choices in the menu of
`Austral:SelectStatus` of design-bundle: the color of a choice is its `status`, `confirm: true` asks for a
confirmation, keys of a choice of `ChoicesColumn`). A form that changes data
asks for a confirmation (`data-confirm`, component `confirm` of design-bundle): the deletion and the truncate have
a text after the question (`confirm.delete_text`, `confirm.truncate_text`) and their confirm button in the danger
color (`tertiary`); an action of an Admin class does the same with its `attr`:

```php
$mapper->addRowAction(new Action('archive', [
    'url' => fn (Page $page): string => $urls->object($module, 'archive', $page),
    'attr' => ['data-method' => 'post', 'data-confirm' => 'confirm.archive', 'data-confirm-text' => 'confirm.archive_text', 'data-confirm-color' => 'tertiary'],
]));
```

A link of an action is loaded by the ReloadTrigger module; `'is_internal' => false` makes it a normal link (in the same
tab without `target`), `'target' => '_blank'` a link in a new tab, never loaded by the module (options of list-bundle);
another target keeps it internal. `module/form.html.twig` receives in `actions` the views of the actions of the
`FormMapper` (`name`, `label`, `label_parameters`, `translation_domain`, `url`, `picto`, `class`, `theme`, `color`,
`is_internal`, `target`, `attr`, and `method` for a `FormAction`): an override reads `action.method ?? 'get'`. No template has inline style,
script or `on*=` attribute, for a strict Content Security Policy: the only inline `<style>`, the color of the user,
is signed with the nonce of http-bundle (`austral_csp_nonce()`). Override them in
`templates/bundles/AustralAdminBundle/`. Globals: `austral_admin` (name, path, languages); functions: `austral_admin_navigation()`,
`austral_admin_csrf_token()`, `austral_admin_module_url()`, `austral_admin_object_url()`,
`austral_admin_language_url()`, `austral_admin_styles()`, `austral_admin_scripts()`. The translations are in the
domain `austral`.

## Structure

The bundle follows the structure recommended by Symfony, at the root of the package:

| Folder | Content |
|--------|---------|
| `assets/` | Styles and scripts of the admin (entry `admin.js`), package `@austral/admin` built by the project |
| `config/` | Services (`services.yaml`) and modules of the bundle (`austral_admin.yaml`) |
| `src/` | PHP classes |
| `templates/` | Templates, namespace `@AustralAdmin` (`layout.html.twig`, `module/`, `security/`, `email/`…) |
| `translations/` | Translations, domain `austral` |


## Services

| Id | Class |
|----|-------|
| `austral.admin.module_registry` | `ModuleRegistry` (the definitions) |
| `austral.admin.module_factory` | `ModuleFactory` (the module of a request, its variants) |
| `austral.admin.url_generator` | `AdminUrlGenerator` |
| `austral.admin.event_dispatcher` | `AdminEventDispatcher` |
| `austral.admin.object_deleter` | `ObjectDeleter` (deletion of an entity, with its events) |
| `austral.admin.handler` | `AdminHandler` (the pages; reset between two requests) |
| `austral.admin.template` | `TemplateParameters` (template, variables and status code of the page; reset between two requests) |

## Documentation

The full documentation is available at https://austral.dev.

## Versions

| Bundle | Symfony | PHP | Branch |
|--------|---------|-----|---------|
| 4.x    | 7.4     | ≥ 8.4 | `4.x` |
| 3.1    | 5.4 / 6.4 | ≥ 8.0 | `3.1` (maintenance) |

See the [CHANGELOG](CHANGELOG.md) and, to upgrade from 3.1, [UPGRADE-4.0](UPGRADE-4.0.md).

## Contributing

Contributions are welcome: see the [contributing guide](https://github.com/austral-project/.github/blob/master/CONTRIBUTING.md). To report a security issue, follow the [security policy](https://github.com/austral-project/.github/blob/master/SECURITY.md).

## License

MIT, see [LICENSE](LICENSE).

## Credits

Created by [Matthieu Beurel](https://www.mbeurel.com). Sponsored by [Yipikai Studio](https://yipikai.studio).
