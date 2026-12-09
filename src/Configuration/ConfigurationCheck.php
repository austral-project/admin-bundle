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

namespace Austral\AdminBundle\Configuration;

/**
 * Austral Configuration Check.
 *
 * A line of the configuration page: its label and explanation (translation keys, domain austral), its status and its
 * value. The lines of a category are shown in cards, one by group (a service, a folder, a file field...); the lines
 * without group are in the first card, without title.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ConfigurationCheck
{
  public const string STATUS_SUCCESS = 'success';
  public const string STATUS_WARNING = 'warning';
  public const string STATUS_ERROR = 'error';
  public const string STATUS_INFO = 'info';

  /**
   * @param string                   $category       Section of the page (security, environment...)
   * @param string                   $key
   * @param string|null              $status         One of the STATUS_ constants, null for a line with a value only
   * @param string                   $label          Translation key, or the text shown as it is when translateLabel is false
   * @param string|null              $description    Translation key
   * @param string|list<string>|null $value          Displayed as it is; a list: one value by line (MIME types...)
   * @param bool                     $translateLabel The label is a translation key
   * @param string|null              $group          Card of the line in its category: translation key, or the text shown as it is when translateGroup is false
   * @param bool                     $translateGroup The group is a translation key
   */
  public function __construct(
    public readonly string $category,
    public readonly string $key,
    public readonly ?string $status,
    public readonly string $label,
    public readonly ?string $description = null,
    public readonly string|array|null $value = null,
    public readonly bool $translateLabel = true,
    public readonly ?string $group = null,
    public readonly bool $translateGroup = true,
  ) {
    if (null !== $status && !\in_array($status, [self::STATUS_SUCCESS, self::STATUS_WARNING, self::STATUS_ERROR, self::STATUS_INFO], true))
    {
      throw new \InvalidArgumentException(\sprintf('Unknown status "%s" for the configuration check "%s".', $status, $key));
    }
  }

  /**
   * @param string      $category
   * @param string      $key
   * @param bool        $success
   * @param string      $label
   * @param string|null $description
   * @param string      $failure     Status when the check fails
   *
   * @return self
   */
  public static function check(string $category, string $key, bool $success, string $label, ?string $description = null, string $failure = self::STATUS_WARNING): self
  {
    return new self($category, $key, $success ? self::STATUS_SUCCESS : $failure, $label, $description);
  }
}
