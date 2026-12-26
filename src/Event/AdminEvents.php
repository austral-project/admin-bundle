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

namespace Austral\AdminBundle\Event;

/**
 * Austral Admin Events.
 *
 * The module events are given to the methods of the Admin of the module (Admin::getEvents()), then dispatched
 * with the event dispatcher: a bridge of another bundle listens to them for every module.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AdminEvents
{
  /**
   * A query of an entity module (list, object, export, truncate, sort, toggle, batch): restrictions go here, they apply
   * to the list and to the loading of a single entity. QueryAdminEvent.
   */
  public const string QUERY = 'austral.admin.query';

  /**
   * Columns, actions and sections of the list. ListAdminEvent.
   */
  public const string LIST_CONFIGURE = 'austral.admin.list.configure';

  /**
   * Filters of the list. FilterAdminEvent.
   */
  public const string FILTER_CONFIGURE = 'austral.admin.filter.configure';

  /**
   * Fields of the form. FormAdminEvent.
   */
  public const string FORM_CONFIGURE = 'austral.admin.form.configure';

  /**
   * Fields of the quick edit, opened from the website (component Austral:QuickEdit); its save has the events of the form.
   * FormAdminEvent.
   */
  public const string FORM_QUICK_CONFIGURE = 'austral.admin.form.quick_configure';

  /**
   * The form is valid, before the entity is saved. FormAdminEvent.
   */
  public const string FORM_SAVE_BEFORE = 'austral.admin.form.save_before';

  /**
   * After the entity of the form is saved. FormAdminEvent.
   */
  public const string FORM_SAVE_AFTER = 'austral.admin.form.save_after';

  /**
   * Columns of the export, a copy of the list mapper. ExportAdminEvent.
   */
  public const string EXPORT_CONFIGURE = 'austral.admin.export.configure';

  /**
   * Before an entity is deleted. ObjectAdminEvent.
   */
  public const string DELETE_BEFORE = 'austral.admin.object.delete_before';

  /**
   * The deletion of an entity, after DELETE_BEFORE: a listener refuses it or does it its own way (a trash).
   * DeleteAdminEvent.
   */
  public const string DELETE = 'austral.admin.object.delete';

  /**
   * After an entity is deleted, or its deletion is replaced (ObjectAdminEvent::getDeletion()); not after a refusal.
   * ObjectAdminEvent.
   */
  public const string DELETE_AFTER = 'austral.admin.object.delete_after';

  /**
   * Texts of the deletion: confirmations and messages. DeleteMessagesEvent.
   */
  public const string DELETE_MESSAGES = 'austral.admin.object.delete_messages';

  /**
   * The copy of an entity, before it is saved. ObjectAdminEvent (source: the entity copied).
   */
  public const string DUPLICATE = 'austral.admin.object.duplicate';

  /**
   * The value of a switch or choices column is changed, before it is saved. ObjectAdminEvent.
   */
  public const string TOGGLE = 'austral.admin.object.toggle';

  /**
   * The positions are changed, before they are saved. SortAdminEvent.
   */
  public const string SORT = 'austral.admin.object.sort';

  /**
   * An action on the entities selected in the list is done and saved, with the entities processed. DELETE_* and TOGGLE
   * are also dispatched for each entity by the actions of the admin. BatchAdminEvent.
   */
  public const string BATCH = 'austral.admin.object.batch';

  /**
   * Before a page of the admin is rendered (template and variables can change). PageRenderEvent.
   */
  public const string PAGE_RENDER = 'austral.admin.page.render';

  /**
   * Blocks of the dashboard. DashboardEvent.
   */
  public const string DASHBOARD = 'austral.admin.dashboard';

  /**
   * Checks of the configuration page. ConfigurationCheckEvent.
   */
  public const string CONFIGURATION_CHECK = 'austral.admin.configuration_check';
}
