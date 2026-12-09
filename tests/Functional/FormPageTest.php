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

namespace Austral\AdminBundle\Tests\Functional;

use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Page\ListConfigurator;
use Austral\AdminBundle\Tests\Fixtures\Admin\PageAdmin;
use Austral\AdminBundle\Tests\Fixtures\Entity\Page;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * FormPage::createForm() and FormPage::save() outside the page of the admin (as mcp-bundle calls them): the form
 * of the module and the save with the events of the admin.
 */
final class FormPageTest extends AdminWebTestCase
{
  public function testCreateFormBuildsTheFormOfTheModule(): void
  {
    $page = $this->page('Alpha');

    $form = $this->formPage()->createForm($this->module(), new Request(), $page, false, ['method' => 'PATCH']);

    self::assertSame(FormPage::FORM_NAME, $form->getName());
    self::assertSame($page, $form->getData());
    self::assertTrue($form->has('name') && $form->has('category') && $form->has('isPublished'), 'The fields of PageAdmin::configureFormMapper().');
    self::assertSame('PATCH', $form->getConfig()->getMethod(), 'The options are given to the form type.');
    $mapper = $form->getConfig()->getOption('mapper');
    self::assertInstanceOf(FormMapper::class, $mapper);
    self::assertSame(ListConfigurator::TRANSLATION_DOMAIN, $mapper->getTranslationDomain());
  }

  public function testSaveDispatchesTheEventsOfTheAdminAndUpdatesTheEntity(): void
  {
    $page = $this->page('Alpha');
    $module = $this->module();
    $after = [];
    $this->eventDispatcher()->addListener(AdminEvents::FORM_SAVE_AFTER, static function (FormAdminEvent $event) use (&$after): void {
      $after[] = $event;
    });

    $form = $this->formPage()->createForm($module, new Request(), $page, false, ['csrf_protection' => false]);
    $form->submit(['name' => 'Beta'], false);
    self::assertTrue($form->isValid());
    $this->formPage()->save($module, new Request(), $form, $page);

    $admin = static::getContainer()->get(PageAdmin::class);
    self::assertInstanceOf(PageAdmin::class, $admin);
    self::assertContains('beforeSave', $admin->calls, 'AdminEvents::FORM_SAVE_BEFORE to the Admin of the module.');
    self::assertCount(1, $after);
    self::assertSame($page, $after[0]->getObject());
    self::assertSame($form, $after[0]->getForm());
    self::assertFalse($after[0]->isCreate());
    self::assertSame('Beta', $this->reload($page)?->getName(), 'Saved by the entity manager of the module.');
  }

  public function testSaveOfANewEntity(): void
  {
    $module = $this->module();
    $page = $this->formPage()->newObject($module);
    $created = null;
    $this->eventDispatcher()->addListener(AdminEvents::FORM_SAVE_AFTER, static function (FormAdminEvent $event) use (&$created): void {
      $created = $event->isCreate();
    });

    $form = $this->formPage()->createForm($module, new Request(), $page, true, ['csrf_protection' => false]);
    $form->submit(['name' => 'New', 'category' => 'news']);
    self::assertTrue($form->isValid());
    $this->formPage()->save($module, new Request(), $form, $page, true);

    self::assertTrue($created);
    $this->doctrine()->clear();
    self::assertCount(1, $this->doctrine()->getRepository(Page::class)->findBy(['name' => 'New']));
  }

  public function testSaveRefusesAFormNotBuiltByCreateForm(): void
  {
    $page = $this->page('Alpha');
    $formFactory = static::getContainer()->get('form.factory');
    self::assertInstanceOf(FormFactoryInterface::class, $formFactory);
    /** @var FormInterface<mixed> $form */
    $form = $formFactory->createNamed('other', FormType::class);

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('was not built by');
    $this->formPage()->save($this->module(), new Request(), $form, $page);
  }

  private function formPage(): FormPage
  {
    $formPage = static::getContainer()->get(FormPage::class);
    self::assertInstanceOf(FormPage::class, $formPage);

    return $formPage;
  }

  private function module(): Module
  {
    $factory = static::getContainer()->get('austral.admin.module_factory');
    self::assertInstanceOf(ModuleFactory::class, $factory);

    return $factory->create('pages');
  }

  private function eventDispatcher(): EventDispatcherInterface
  {
    $dispatcher = static::getContainer()->get('event_dispatcher');
    self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

    return $dispatcher;
  }
}
