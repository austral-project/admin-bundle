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

namespace Austral\AdminBundle\Tests\Fixtures\Admin;

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\PageAdminEvent;
use Austral\AdminBundle\Page\FormPage;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\FormBundle\Mapper\FormMapperFactory;
use Symfony\Component\Form\FormFactoryInterface;

/**
 * Admin of the page module "statuses", added by the tests that need it (PageStatusTest): its pages give their status
 * code (?status=) and render the template of the forms with the options of the query (?save=, ?save_back=).
 */
final class FormStatusAdmin extends Admin
{
  public function __construct(
    private readonly FormMapperFactory $mapperFactory,
    private readonly FormFactoryInterface $formFactory,
  ) {
  }

  public function index(PageAdminEvent $event): void
  {
    $event->addVars(['content' => 'Statuses of the pages']);
    $status = $event->getRequest()->query->getInt('status');
    if ($status > 0)
    {
      $event->setStatus($status);
    }
  }

  public function form(PageAdminEvent $event): void
  {
    $mapper = $this->mapperFactory->create('settings', null, null, static function (FormMapper $mapper): void {
      $mapper->addFieldset('general')->add(TextField::create('name', ['required' => false]));
    });
    $form = $this->formFactory->createNamed($mapper->getName(), AustralFormType::class, ['name' => 'Settings'], ['mapper' => $mapper]);
    $query = $event->getRequest()->query;
    $vars = [
      'form' => $form->createView(),
      'object' => null,
      'create' => false,
      'title' => 'Settings',
      'actions' => [],
      'cancel_url' => null,
      'languages' => false,
    ];
    foreach (['save', 'save_back'] as $name)
    {
      if ($query->has($name))
      {
        $vars[$name] = $query->getBoolean($name);
      }
    }
    $status = $query->getInt('status');
    if ($status > 0)
    {
      $event->setStatus($status);
    }
    $event->setTemplate(FormPage::TEMPLATE)->addVars($vars);
  }
}
