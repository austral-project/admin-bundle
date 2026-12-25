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

namespace Austral\AdminBundle\Page;

use Austral\AdminBundle\Module\Module;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Action Responder.
 *
 * The answer of the actions that change data (EntityActions, BatchActions): the messages, then JSON for an asynchronous
 * request, else a redirection.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ActionResponder
{
  /**
   * Distinct reasons shown for the entities left by an action on several entities.
   */
  public const int MAX_REASONS = 3;

  /**
   * __construct
   *
   * @param ListUrlStore        $listUrls
   * @param TranslatorInterface $translator
   */
  public function __construct(
    private readonly ListUrlStore $listUrls,
    private readonly TranslatorInterface $translator,
  ) {
  }

  /**
   * flash
   * A message of the next page. The layout translates a message without its parameters: a message with parameters is
   * translated here.
   *
   * @param Request              $request
   * @param string               $type       success, warning or error
   * @param string               $message    Translation key (domain austral)
   * @param array<string, mixed> $parameters
   *
   * @return void
   */
  public function flash(Request $request, string $type, string $message, array $parameters = []): void
  {
    FormPage::flash($request, $type, $parameters ? $this->message($message, $parameters) : $message);
  }

  /**
   * message
   *
   * @param string               $message    Translation key (domain austral)
   * @param array<string, mixed> $parameters
   *
   * @return string
   */
  public function message(string $message, array $parameters = []): string
  {
    return $this->translator->trans($message, $parameters, ListConfigurator::TRANSLATION_DOMAIN);
  }

  /**
   * reasons
   * The first distinct reasons of the refusals, translated.
   *
   * @param list<array{message: string, parameters: array<string, mixed>}> $reasons
   *
   * @return list<string> MAX_REASONS at most
   */
  public function reasons(array $reasons): array
  {
    $messages = [];
    foreach ($reasons as $reason)
    {
      $messages[$this->message($reason['message'], $reason['parameters'])] = true;
      if (\count($messages) >= self::MAX_REASONS)
      {
        break;
      }
    }

    return array_map(strval(...), array_keys($messages));
  }

  /**
   * flashSkipped
   * The message of the entities left by an action on several entities: their number, then the reasons.
   *
   * @param Request      $request
   * @param int          $count
   * @param list<string> $reasons Translated (reasons()), escaped by the layout; none: the usual ones
   *
   * @return void
   */
  public function flashSkipped(Request $request, int $count, array $reasons = []): void
  {
    $message = $this->message($reasons ? 'flash.batch_refused' : 'flash.batch_skipped', ['%count%' => $count]);
    FormPage::flash($request, 'warning', implode(' ', [$message, ...$reasons]));
  }

  /**
   * respond
   * JSON for an asynchronous request, otherwise the URL given in "_back" (a path of this site) or the last URL of the
   * list (ListUrlStore::back()).
   *
   * @param Module               $module
   * @param Request              $request
   * @param array<string, mixed> $data
   * @param int                  $status  Status code of the JSON
   *
   * @return Response
   */
  public function respond(Module $module, Request $request, array $data, int $status = Response::HTTP_OK): Response
  {
    if ($request->isXmlHttpRequest() || 'json' === $request->getPreferredFormat())
    {
      return new JsonResponse($data, $status);
    }

    return new RedirectResponse($this->listUrls->back($module, $request));
  }
}
