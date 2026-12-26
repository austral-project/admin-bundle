<?php

/*
 * This file is part of the Austral Admin Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\AdminBundle\DependencyInjection;

use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Security\ModuleRoles;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\NodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * Austral Admin Configuration.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class Configuration implements ConfigurationInterface
{
  /**
   * Levels of children of a module.
   */
  public const int MAX_DEPTH = 4;

  /**
   * Host name of "host": labels of letters, digits and hyphens separated by dots, 253 characters at most; no
   * scheme, port, path, placeholder ({domain}) or trailing dot.
   */
  public const string HOST_PATTERN = '/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/D';

  /**
   * getConfigTreeBuilder
   *
   * @return TreeBuilder
   */
  public function getConfigTreeBuilder(): TreeBuilder
  {
    $treeBuilder = new TreeBuilder('austral_admin');
    $treeBuilder->getRootNode()
      ->addDefaultsIfNotSet()
      ->validate()
        ->ifTrue(static fn (array $config): bool => null === $config['host'] && '' === self::normalizePath((string) $config['path']))
        ->thenInvalid('The path of the admin "austral_admin.path" can only be "/" when the admin has its own host ("austral_admin.host").')
      ->end()
      ->children()
        ->scalarNode('path')->cannotBeEmpty()->defaultValue('/austral-admin')->info('Prefix of the URLs of the admin, "/" only with a host')->end()
        ->scalarNode('host')
          ->defaultNull()
          ->info('Host of the admin (admin.example.com): its routes only match this host and their URLs are generated on it; null for every host')
          ->beforeNormalization()
            ->ifString()
            ->then(static fn (string $value): string => strtolower(trim($value)))
          ->end()
          ->validate()
            ->ifTrue(static fn (mixed $value): bool => null !== $value && (!\is_string($value) || 1 !== preg_match(self::HOST_PATTERN, $value)))
            ->thenInvalid('The host of the admin must be a host name without scheme, port, path or placeholder (admin.example.com), or null, %s given.')
          ->end()
        ->end()
        ->scalarNode('name')->cannotBeEmpty()->defaultValue('Austral')->info('Name of the project in the admin')->end()
        ->scalarNode('build')
          ->defaultValue('%kernel.project_dir%/public/build/entrypoints.json')
          ->info('entrypoints.json of the build of the project (Webpack Encore, encore.mjs), read by austral_admin_styles() and austral_admin_scripts()')
          ->validate()
            ->ifTrue(static fn (mixed $value): bool => !\is_string($value) || '' === trim($value))
            ->thenInvalid('The build must be the path of an entrypoints.json file, %s given.')
          ->end()
        ->end()
        ->arrayNode('languages')
          ->addDefaultsIfNotSet()
          ->children()
            ->arrayNode('interface')
              ->info('Languages of the interface, the first one by default')
              ->performNoDeepMerging()
              ->scalarPrototype()->end()
              ->defaultValue(['en', 'fr'])
              ->requiresAtLeastOneElement()
            ->end()
            ->arrayNode('content')
              ->info('Languages of the content (translated entities): the URLs of the forms end with the language')
              ->performNoDeepMerging()
              ->scalarPrototype()->end()
              ->defaultValue([])
            ->end()
          ->end()
        ->end()
        ->arrayNode('reload_trigger')
          ->addDefaultsIfNotSet()
          ->children()
            ->booleanNode('enabled')->defaultTrue()->info('Enable reload trigger interface')->end()
          ->end()
        ->end()
        ->arrayNode('list')
          ->addDefaultsIfNotSet()
          ->children()
            ->integerNode('per_page')->min(0)->defaultValue(30)->info('Entities by page, 0 for no pagination')->end()
          ->end()
        ->end()
        ->booleanNode('batch_actions')->defaultFalse()->info('Actions on the entities selected in the lists, for every entity module (a module changes it with "batchActions")')->end()
        ->booleanNode('object_rights')->defaultFalse()->info('Rights by object, for every entity module (a module changes it with "objectRights"); needs a rule (service tagged "austral.admin.object_right", e.g. austral/security-bundle)')->end()
        ->arrayNode('export')
          ->addDefaultsIfNotSet()
          ->children()
            ->scalarNode('csv_delimiter')->defaultValue(',')->end()
          ->end()
        ->end()
        ->arrayNode('mail')
          ->addDefaultsIfNotSet()
          ->info('Sender of the password reset, login link and two-factor code mails (symfony/mailer), no mail when null')
          ->children()
            ->scalarNode('from')->defaultNull()->end()
            ->scalarNode('from_name')->defaultNull()->end()
          ->end()
        ->end()
        ->arrayNode('security')
          ->addDefaultsIfNotSet()
          ->children()
            ->booleanNode('password_reset')->defaultFalse()->info('Pages "password forgotten" and "reset", the mails need "mail.from"')->end()
            ->booleanNode('login_link')->defaultFalse()->info('Page "login link", needs "login_link" in the firewall austral_admin of security.yaml, the mails need "mail.from"')->end()
            ->booleanNode('two_factor')->defaultFalse()->info('Pages of the two-factor authentication, needs SchebTwoFactorBundle, "austral_security.two_factor.encryption_key" and "two_factor" in the firewall austral_admin of security.yaml; the codes by email need "mail.from"')->end()
            ->scalarNode('background')
              ->defaultValue('/bundles/australdesign/images/austral.jpg')
              ->info('Image of the right column of the login pages (path or URL, given to asset()), null for no image')
              ->validate()
                ->ifTrue(static fn (mixed $value): bool => null !== $value && (!\is_string($value) || '' === trim($value)))
                ->thenInvalid('The background must be a path or a URL, or null for no image, %s given.')
              ->end()
            ->end()
            ->scalarNode('website_url')
              ->defaultValue('/')
              ->info('URL of the link "Back to the website" of the login pages, null to hide the link')
              ->validate()
                ->ifTrue(static fn (mixed $value): bool => null !== $value && (!\is_string($value) || '' === trim($value)))
                ->thenInvalid('The website URL must be a URL, or null to hide the link, %s given.')
              ->end()
            ->end()
            ->arrayNode('credits')
              ->addDefaultsIfNotSet()
              ->info('Credits line at the bottom of the login pages, hidden when the label is null')
              ->children()
                ->scalarNode('label')->defaultValue('Powered by')->info('Text of the credits')->end()
                ->scalarNode('link_entitled')->defaultValue('Austral')->info('Link entitled of the credits')->end()
                ->scalarNode('link_url')->defaultValue('https://austral.dev')->info('Link of the credits')->end()
              ->end()
            ->end()
          ->end()
        ->end()
        ->append($this->modulesNode('modules', 0))
      ->end();

    return $treeBuilder;
  }

  /**
   * normalizePath
   * The path of the admin with a leading "/" and without a trailing "/": "" for the root ("/"), so that
   * "%austral_admin.path%/login" and "^%austral_admin.path%" stay valid paths and patterns.
   *
   * @param string $path
   *
   * @return string
   */
  public static function normalizePath(string $path): string
  {
    $path = trim($path, '/');

    return '' === $path ? '' : '/'.$path;
  }

  /**
   * @param string $name
   * @param int    $depth
   *
   * @return NodeDefinition
   */
  private function modulesNode(string $name, int $depth): NodeDefinition
  {
    $node = new ArrayNodeDefinition($name);
    $node->info(0 === $depth ? 'Modules of the admin, by key (a bundle adds its own with prepend())' : 'Children of the module');
    $node->useAttributeAsKey('key')->normalizeKeys(false);

    $module = $node->arrayPrototype();
    $module
      ->children()
        ->booleanNode('enabled')->defaultTrue()->end()
        ->scalarNode('name')->defaultNull()->info('Name of the module (the translations are pages.names.<path in camel case>)')->end()
        ->scalarNode('picto')->defaultNull()->end()
        ->scalarNode('pictoTile')->defaultNull()->end()
        ->scalarNode('route')->defaultNull()->info('Segment of the URL, the key by default')->end()
        ->scalarNode('class')->defaultNull()->info('Admin class (service id)')->end()
        ->scalarNode('entity_manager')->defaultNull()->info('Service id of the entity manager of an entity module')->end()
        ->scalarNode('entity')->defaultNull()->info('Entity class, when the entity manager does not give it')->end()
        ->arrayNode('navigation')
          ->addDefaultsIfNotSet()
          ->children()
            ->booleanNode('enabled')->defaultTrue()->end()
            ->integerNode('position')->defaultValue(0)->end()
          ->end()
        ->end()
        ->arrayNode('tile')
          ->addDefaultsIfNotSet()
          ->children()
            ->booleanNode('enabled')->defaultTrue()->end()
            ->integerNode('position')->defaultValue(0)->end()
          ->end()
        ->end()
        ->scalarNode('translate')->defaultNull()->info('Gender of the translations (male_v, female_c...)')->end()
        ->scalarNode('sortable')->defaultFalse()->info('true (field "position") or the position field')->end()
        ->booleanNode('truncate')->defaultFalse()->info('Action "delete all"')->end()
        ->enumNode('batchActions')->values([null, true, false])->defaultNull()->info('Entity module: actions on the entities selected in the list, null for austral_admin.batch_actions')->end()
        ->arrayNode('batchConfirm')
          ->info('Entity module: batch action ("change.<column>" or one added) => true (confirmed), false (not confirmed) or the list of the values to confirm. The deletion is always confirmed')
          ->useAttributeAsKey('name')
          ->normalizeKeys(false)
          ->validate()
            ->ifTrue(static fn (array $actions): bool => \array_key_exists(ModuleAction::DELETE, $actions))
            ->thenInvalid('The batch action "delete" is always confirmed: remove it from "batchConfirm".')
          ->end()
          ->variablePrototype()
            ->validate()
              ->ifTrue(static fn (mixed $confirm): bool => !\is_bool($confirm) && (!\is_array($confirm) || !array_is_list($confirm) || array_any($confirm, static fn (mixed $value): bool => !\is_scalar($value))))
              ->thenInvalid('A batch action of "batchConfirm" needs true, false or a list of values, %s given.')
            ->end()
          ->end()
        ->end()
        ->enumNode('objectRights')->values([null, true, false])->defaultNull()->info('Entity module: rights by object, null for austral_admin.object_rights')->end()
        ->booleanNode('objectRightsSharing')->defaultFalse()->info('Entity module with rights by object: the owner of an object shares it with his groups (security-bundle)')->end()
        ->arrayNode('actions')
          ->info('Page module: action => method of the Admin, "index" for the module')
          ->useAttributeAsKey('name')
          ->normalizeKeys(false)
          ->scalarPrototype()->end()
        ->end()
        ->arrayNode('extendActions')
          ->info('Entity module: action on an entity => method of the Admin, or { method, picto, target, is_internal, post, confirm } for its buttons (rows of the list, page of the form)')
          ->useAttributeAsKey('name')
          ->normalizeKeys(false)
          ->arrayPrototype()
            ->beforeNormalization()
              ->ifString()
              ->then(static fn (string $method): array => ['method' => $method])
            ->end()
            ->validate()
              ->ifTrue(static fn (array $action): bool => $action['post'] && null !== $action['target'])
              ->thenInvalid('An action sent in POST is the button of a form, not a link: it has no "target" (%s).')
            ->end()
            ->validate()
              ->ifTrue(static fn (array $action): bool => !$action['post'] && null !== $action['confirm'])
              ->thenInvalid('The confirmation of an action ("confirm") needs "post: true": the confirmation modal sends a form in POST (%s).')
            ->end()
            ->children()
              ->scalarNode('method')->defaultNull()->info('Method of the Admin')->end()
              ->scalarNode('picto')->defaultNull()->info('Picto of the buttons of the action')->end()
              ->enumNode('target')->values([null, '_self', '_blank', '_parent', '_top'])->defaultNull()->info('Target of the link: _blank opens it in a new tab (never internal)')->end()
              ->booleanNode('is_internal')->defaultTrue()->info('false: a normal link, not loaded by the ReloadTrigger module')->end()
              ->booleanNode('post')->defaultFalse()->info('true: a button sending a form in POST with the CSRF token of the admin, not a link (no target)')->end()
              ->scalarNode('confirm')
                ->defaultNull()
                ->info('Translation key of the question of the confirmation modal (domain of the admin), null for no confirmation; needs post: true')
                ->validate()
                  ->ifTrue(static fn (mixed $value): bool => null !== $value && (!\is_string($value) || '' === trim($value)))
                  ->thenInvalid('The confirmation of an action must be a translation key, or null, %s given.')
                ->end()
              ->end()
            ->end()
          ->end()
        ->end()
        ->arrayNode('disabledActions')
          ->performNoDeepMerging()
          ->scalarPrototype()->end()
        ->end()
        ->arrayNode('downloadFormats')
          ->info('Export formats: csv, json, xlsx (phpoffice/phpspreadsheet)')
          ->performNoDeepMerging()
          ->scalarPrototype()->end()
        ->end()
        ->scalarNode('security_key')->defaultNull()->info('Base of the roles, the path by default')->end()
        ->arrayNode('roles')
          ->info('Other roles, which are not those of an action: role => name (label "roles.<name>" in the form of the groups), false to remove one')
          ->useAttributeAsKey('role')
          ->normalizeKeys(false)
          ->validate()
            ->ifTrue(static fn (array $roles): bool => [] !== array_filter(array_keys($roles), static fn (int|string $role): bool => !ModuleRoles::isDeclarable((string) $role)))
            ->thenInvalid('A role of a module must be "ROLE_" followed by capital letters, digits and "_", and not the role of a type of user (%s).')
          ->end()
          ->scalarPrototype()
            ->validate()
              ->ifTrue(static fn (mixed $value): bool => false !== $value && (!\is_string($value) || 1 !== preg_match('/^[a-z][a-z0-9_-]*$/D', $value)))
              ->thenInvalid('The name of a role must contain only lowercase letters, digits, "_" and "-", or be false to remove the role, %s given.')
            ->end()
          ->end()
        ->end()
      ->end();
    if ($depth < self::MAX_DEPTH)
    {
      $module->children()->append($this->modulesNode('children', $depth + 1))->end();
    }

    return $node;
  }
}
