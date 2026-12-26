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

namespace Austral\AdminBundle\Twig\Components\QuickEdit;

use Austral\AdminBundle\QuickEdit\QuickEditObject;
use Austral\AdminBundle\QuickEdit\QuickEditObjectProviderInterface;
use Austral\AdminBundle\QuickEdit\QuickEditUrlGenerator;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Austral:QuickEdit.
 *
 * The button and the modal of the quick edit, on the website, for a user of the admin who can edit the entity displayed;
 * nothing for the other visitors. In the layout of the website, at the end of the <body>:
 *
 *   <twig:Austral:QuickEdit/>
 *
 * The entity is given by the providers (QuickEditObjectProviderInterface), or by the page:
 *
 *   <twig:Austral:QuickEdit object="{{ project }}"/>
 *
 * The template is overridden in templates/bundles/AustralAdminBundle/components/quick-edit/quick-edit.html.twig.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class QuickEdit
{
  /**
   * @var object|null The entity to edit, the one of the page by default
   */
  public ?object $object = null;

  /**
   * QuickEdit constructor
   *
   * @param RequestStack                               $requestStack
   * @param iterable<QuickEditObjectProviderInterface> $providers
   * @param QuickEditUrlGenerator                      $urlGenerator
   * @param LoggerInterface|null                       $logger
   */
  public function __construct(
    private readonly RequestStack $requestStack,
    private readonly iterable $providers,
    private readonly QuickEditUrlGenerator $urlGenerator,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * getUrl
   * The URL of the form (this.url in the template), null when the component renders nothing. An error of the admin is
   * logged: the page of the website is shown without the button.
   *
   * @return string|null
   */
  public function getUrl(): ?string
  {
    $request = $this->requestStack->getMainRequest();
    if (null === $request)
    {
      return null;
    }
    try
    {
      $quickEditObject = $this->quickEditObject($request);

      return null !== $quickEditObject ? $this->urlGenerator->generate($quickEditObject, $request) : null;
    }
    catch (\Throwable $exception)
    {
      $this->logger?->error('The quick edit is not shown: {message}', ['message' => $exception->getMessage(), 'exception' => $exception]);

      return null;
    }
  }

  /**
   * quickEditObject
   *
   * @param Request $request
   *
   * @return QuickEditObject|null
   */
  private function quickEditObject(Request $request): ?QuickEditObject
  {
    foreach ($this->providers as $provider)
    {
      $quickEditObject = $provider->getQuickEditObject($request);
      // The language and the parameters of the page are the ones of its own entity only
      if (null !== $quickEditObject && (null === $this->object || $this->object === $quickEditObject->object))
      {
        return $quickEditObject;
      }
    }

    return null !== $this->object ? new QuickEditObject($this->object, $request->getLocale()) : null;
  }
}
