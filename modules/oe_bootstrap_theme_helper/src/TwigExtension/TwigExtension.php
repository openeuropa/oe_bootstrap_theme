<?php

declare(strict_types=1);

namespace Drupal\oe_bootstrap_theme_helper\TwigExtension;

use Drupal\Component\Utility\Html;
use Drupal\Core\Extension\ThemeExtensionList;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Link;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\Element;
use Drupal\Core\Render\Markup;
use Drupal\Core\Render\RenderableInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Template\TwigEnvironment;
use Drupal\Core\Template\TwigExtension as CoreTwigExtension;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Core\Url;
use Drupal\oe_bootstrap_theme\DrupalCompatibility;
use Drupal\oe_bootstrap_theme\ValueObject\FileValueObject;
use Drupal\oe_bootstrap_theme\ValueObject\ImageValueObject;
use Drupal\oe_bootstrap_theme\ValueObject\ImageValueObjectInterface;
use Drupal\oe_bootstrap_theme_helper\EuropeanUnionLanguages;
use Drupal\oe_bootstrap_theme_helper\Value\NamedParametersOnly;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Extension\AbstractExtension;
use Twig\Markup as TwigMarkup;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Collection of extra Twig extensions as filters and functions.
 *
 * Names of filters and functions loosely follow this pattern:
 * - The 'bcl_' prefix indicates that the filter or function prepares parameter
 *   values sent to a BCL template.
 * - The 'oe_bt__' prefix is used for general-purpose filters and functions,
 *   which are not tied to the BCL parameter structure.
 * - Some older filters and functions don't have a prefix.
 */
class TwigExtension extends AbstractExtension {

  public function __construct(
    protected readonly LanguageManagerInterface $languageManager,
    protected readonly TwigEnvironment $twigEnvironment,
    protected readonly RendererInterface $renderer,
    protected readonly ThemeExtensionList $themeList,
    protected readonly ThemeManagerInterface $themeManager,
  ) {}

  /**
   * BCL icon paths, keyed by active theme name.
   *
   * @var array<string, string>
   */
  protected array $bclIconPathsByThemeName = [];

  /**
   * {@inheritdoc}
   */
  public function getFilters(): array {
    return [
      new TwigFilter('bcl_card_list', [$this, 'bclCardList']),
      new TwigFilter('format_size', 'Drupal\Core\StringTranslation\ByteSizeMarkup::create'),
      new TwigFilter('to_file_icon', [$this, 'toFileIcon']),
      new TwigFilter('to_native_language', [
        $this,
        'toNativeLanguageName',
      ]),
      new TwigFilter('to_internal_language_id', [
        $this,
        'toInternalLanguageId',
      ]),
      new TwigFilter('element_children', [$this, 'elementChildren']),
      new TwigFilter('bcl_icon', [$this, 'bclIcon']),
      new TwigFilter('bcl_expand_icon', [$this, 'bclExpandIcon']),
      new TwigFilter('bcl_expand_attributes', [$this, 'bclExpandAttributes']),
      new TwigFilter('oe_bt__to_image_value_object', [$this, 'toImageValueObject']),
      new TwigFilter('oe_bt__to_file_value_object', [$this, 'toFileValueObject']),
      new TwigFilter('oe_bt__to_render_array', [$this, 'toRenderArray']),
      new TwigFilter('oe_bt__render', [$this, 'render'], [
        'needs_environment' => TRUE,
      ]),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getFunctions(): array {
    return [
      new TwigFunction('bcl_link', [$this, 'bclLink'], [
        'needs_environment' => TRUE,
      ]),
      new TwigFunction('bcl_gallery_items', [$this, 'bclGalleryItems']),
      new TwigFunction('bcl_icon_path', [$this, 'getBclIconPath']),
      new TwigFunction('oe_bt__theme_setting', [DrupalCompatibility::class, 'themeGetSetting']),
    ];
  }

  /**
   * Twig filter callback for 'bcl_card_list'.
   *
   * This is meant to be called in pattern templates, to convert items from
   * pattern space to BCL component space.
   * Most of the conversion mimicks the logic from pattern-card.html.twig, but
   * there are a few differences.
   *
   * @param array $items
   *   Lists of items, as sent to e.g. 'card_layout' pattern.
   *
   * @return array
   *   Converted items, where each item is suitable for bcl-card.html.twig.
   */
  public function bclCardList(array $items): array {
    $bcl_cards = [];
    foreach ($items as $item) {
      // Copy most of the fields.
      $bcl_card = $item;
      // Some fields need to be rewritten.
      if (isset($item['title'])) {
        $title = $item['title'];
        // Allow to specify the item url in a separate key, as an Url object.
        // Unfortunately this cannot be covered in yml-based tests and previews.
        // Alternatively, the 'title' key can already contain a rendered link,
        // but then the calling template must add the 'text-underline-hover'
        // class.
        if (!empty($item['url']) && $item['url'] instanceof Url) {
          // Use clone, to not pollute the original object with attributes.
          $url = clone $item['url'];
          $url->mergeOptions(['attributes' => ['class' => 'standalone']]);
          $title = Link::fromTextAndUrl($title, $url);
        }
        $bcl_card['title'] = $title;
      }
      if (isset($item['subtitle'])) {
        $bcl_card['subtitle'] = [
          'content' => $item['subtitle'],
          'classes' => 'mb-2',
        ];
      }
      if (isset($item['text'])) {
        $bcl_card['text'] = [
          'content' => $item['text'],
          'classes' => 'mb-2',
          'tag' => 'div',
        ];
      }
      $bcl_card['badges'] = [];
      foreach ($item['badges'] ?? [] as $badge) {
        $bcl_card['badges'][] = [
          'label' => $badge,
          'background' => 'primary',
        ];
      }
      if (isset($item['image'])) {
        $bcl_card['image'] = [
          'path' => $item['image']->getSource(),
          'alt' => $item['image']->getAlt(),
        ];
      }

      $bcl_cards[] = $bcl_card;
    }

    return $bcl_cards;
  }

  /**
   * Get file icon class given its extension.
   *
   * @param string $extension
   *   File extension.
   *
   * @return string
   *   File icon class name.
   */
  public function toFileIcon(string $extension): string {
    $extension = strtolower($extension);
    $extension_mapping = [
      'image' => [
        'jpg',
        'jpeg',
        'gif',
        'png',
        'webp',
      ],
      'presentation' => [
        'ppt',
        'pptx',
        'pps',
        'ppsx',
        'odp',
      ],
      'file-excel-fill' => [
        'xls',
        'xlsx',
        'ods',
      ],
      'video' => [
        'mp4',
        'mp4',
        'mpeg',
        'avi',
        'm4v',
        'webm',
      ],
      'file-text-fill' => [
        'txt',
      ],
      'file-pdf-fill' => [
        'pdf',
        'application/pdf',
      ],
      'file-word-fill' => [
        'word',
        'odt',
      ],
    ];

    foreach ($extension_mapping as $icon => $extensions) {
      if (in_array($extension, $extensions)) {
        return $icon;
      }
    }

    return 'file-earmark';
  }

  /**
   * Get a native language name given its code.
   *
   * @param string $language_code
   *   The language code as defined by the W3C language tags document.
   *
   * @return string
   *   The native language name.
   *
   * @throws \InvalidArgumentException
   *   Thrown when the passed in language code does not exist.
   */
  public function toNativeLanguageName($language_code): string {
    $languages = $this->languageManager->getNativeLanguages();
    if (!empty($languages[$language_code])) {
      return $languages[$language_code]->getName();
    }
    // The fallback implemented in case we don't have enabled language.
    $predefined = EuropeanUnionLanguages::getLanguageList() + $this->languageManager::getStandardLanguageList();
    if (!empty($predefined[$language_code][1])) {
      return $predefined[$language_code][1];
    }

    throw new \InvalidArgumentException('The language code ' . $language_code . ' does not exist.');
  }

  /**
   * Get an internal language ID given its code.
   *
   * @param string $language_code
   *   The language code as defined by the W3C language tags document.
   *
   * @return string
   *   The internal language ID, or the given language code if none found.
   */
  public function toInternalLanguageId(string $language_code): string {
    if (EuropeanUnionLanguages::hasLanguage($language_code)) {
      return EuropeanUnionLanguages::getInternalLanguageCode($language_code);
    }

    return $language_code;
  }

  /**
   * Alter a link with BCL logic.
   *
   * @param \Twig\Environment $env
   *   The env.
   * @param string $label
   *   The link text for the anchor tag as a translated string.
   * @param \Drupal\Core\Url|string $path
   *   The URL object or string used for the link.
   * @param \Drupal\Core\Template\Attribute $attributes
   *   An optional array or Attribute object of link attributes.
   *
   * @return array
   *   The link render array.
   */
  public function bclLink(Environment $env, $label, $path, Attribute $attributes): array {
    if (is_string($path)) {
      // The text has been processed by twig already, convert it to a safe
      // object for the render system.
      if ($label instanceof TwigMarkup) {
        $label = Markup::create($label);
      }
      elseif (is_array($label)) {
        // @see \Drupal\Core\Utility\LinkGenerator::generate()
        $label = $this->renderer->render($label);
      }
      return [
        '#type' => 'html_tag',
        '#tag' => 'a',
        '#value' => $label,
        '#attributes' => $attributes->setAttribute('href', $path),
      ];
    }

    return $env->getExtension(CoreTwigExtension::class)->getLink($label, $path, $attributes);
  }

  /**
   * Processes the items for the gallery pattern.
   *
   * @param array $items
   *   The gallery items.
   *
   * @return array
   *   The process gallery items.
   */
  public function bclGalleryItems(array $items): array {
    foreach ($items as &$item) {
      // Use inline templates to take care of all possible types at once, and to
      // receive a Markup class as output.
      $rendered = $this->twigEnvironment->renderInline('{{ value }}', [
        'value' => $item['media'],
      ]);
      $document = Html::load((string) $rendered);
      $xpath = new \DOMXPath($document);
      $is_iframe = (bool) $xpath->query('//iframe')->count();
      $is_video = (bool) $xpath->query('//video')->count();
      $is_image = (bool) $xpath->query('//img')->count();

      // Playable medias show an icon.
      $item['is_playable'] = $is_iframe || $is_video;

      if (!$is_iframe && !$is_image) {
        $item['image'] = $item['media'];
        continue;
      }

      $item['image'] = Markup::create(str_replace(' src=', ' data-src=', (string) $rendered));
    }

    return $items;
  }

  /**
   * Returns the URL to the BCL icons SVG file for the active theme.
   *
   * The active theme or one of its base themes can override the path with
   * 'openeuropa.bootstrap_component_library.icon_path' in its info file.
   * The closest theme in the chain wins.
   *
   * This mirrors the logic for the 'bcl_icon_path' variable in
   * oe_bootstrap_theme_preprocess().
   *
   * @return string
   *   The relative URL to the BCL icons SVG file.
   *
   * @see oe_bootstrap_theme_preprocess()
   */
  public function getBclIconPath(): string {
    $active_theme = $this->themeManager->getActiveTheme();
    return $this->bclIconPathsByThemeName[$active_theme->getName()] ??= (function () use ($active_theme): string {
      $extensions = [
        $active_theme->getExtension(),
        ...array_values($active_theme->getBaseThemeExtensions()),
      ];
      foreach ($extensions as $extension) {
        $icon_path = $extension->info['openeuropa']['bootstrap_component_library']['icon_path'] ?? NULL;
        if ($icon_path) {
          return base_path() . $extension->getPath() . '/' . $icon_path;
        }
      }
      $theme = $this->themeList->get('oe_bootstrap_theme');
      return base_path() . $theme->getPath() . '/assets/icons/bcl-default-icons.svg';
    })();
  }

  /**
   * Returns the children of an element array, optionally sorted by weight.
   *
   * This method does not return the keys, but the elements themselves.
   * The method will make sure that bubbleable metadata is propagated.
   *
   * @param array $elements
   *   The element array whose children are to be identified. Passed by
   *    reference.
   * @param bool $sort
   *   Boolean to indicate whether the children should be sorted by weight.
   *   Defaults to TRUE to mimic Drupal renderer.
   *
   * @return array
   *   A new array with the element's children.
   */
  public function elementChildren(array $elements, bool $sort = TRUE): array {
    $children = [];

    foreach (Element::children($elements, $sort) as $key) {
      $children[$key] = $elements[$key];
    }

    // Make sure to bubble all cache and metadata information, like libraries.
    $bubbleable = [];
    BubbleableMetadata::createFromRenderArray($elements)->applyTo($bubbleable);
    $this->renderer->render($bubbleable);

    return $children;
  }

  /**
   * Prepares parameters for the 'bcl-icon' template.
   *
   * @param mixed $argument
   *   The input, which should be one of:
   *     - The icon name, as a string.
   *     - An array with icon name, and optionally path, size and attributes.
   *     - NULL, empty string or empty array, for no icon.
   * @param mixed $_
   *   A placeholder parameter to begin named parameters.
   *   This parameter should never be passed, and all subsequent parameters
   *   should be passed by name only.
   * @param string|null $size
   *   A fallback/default for the icon size.
   *   Example values are '2xs', 'xs', 'm', 'l', 'xl' etc.
   *   This argument must be passed by name, so that it will be distinguishable
   *   from other arguments added in the future.
   *
   * @return array|null
   *   Arguments suitable for 'bcl-icon', or NULL for no icon.
   *   The array always has 'name' and 'path'. It has 'size' if a size was
   *   provided, and 'attributes' as an Attribute object if attributes were
   *   provided. Other keys from an input array are kept as they are.
   */
  public function bclIcon(
    mixed $argument,
    mixed $_ = NamedParametersOnly::SENTINEL,
    ?string $size = NULL,
  ): ?array {
    NamedParametersOnly::checkForTwig($_);
    if ($argument === NULL || $argument === [] || $argument === '') {
      return NULL;
    }
    if (is_string($argument)) {
      $icon = ['name' => $argument];
    }
    elseif (is_array($argument)) {
      if (!isset($argument['name'])) {
        throw new RuntimeError('Missing icon name in non-empty icon array.');
      }
      $icon = $argument;
    }
    else {
      throw new RuntimeError(sprintf('Expected an array, string or NULL, found %s', get_debug_type($argument)));
    }
    if (!empty($icon['attributes'])) {
      $icon['attributes'] = $this->toAttribute($icon['attributes']);
    }
    else {
      unset($icon['attributes']);
    }
    $icon['path'] ??= $this->getBclIconPath();
    if ($size !== NULL) {
      $icon['size'] ??= $size;
    }
    return $icon;
  }

  /**
   * Populates the 'icon' array key for use in the 'bcl-icon' template.
   *
   * @param array $argument
   *   An associative array which may or may not have an 'icon' key.
   *   If $argument['icon'] is present, it should be either a string holding the
   *   icon name, or an array where ['name'] holds the icon name.
   * @param mixed $_
   *   Internal parameter used for named parameters validation.
   *   Must not be explicitly provided.
   * @param string|null $size
   *   A fallback/default for the icon size.
   *   Example values are '2xs', 'xs', 'm', 'l', 'xl' etc.
   *
   * @return array|null
   *   One of:
   *     - The (modified) array, where the 'icon' key is populated with icon
   *       data, if an icon name was provided in $argument['icon'].
   *     - The (modified) array, where the 'icon' key was removed, if no icon
   *       name was provided.
   */
  public function bclExpandIcon(
    array $argument,
    mixed $_ = NamedParametersOnly::SENTINEL,
    ?string $size = NULL,
  ): ?array {
    NamedParametersOnly::checkForTwig($_);
    if (isset($argument['icon'])) {
      $argument['icon'] = $this->bclIcon($argument['icon'], size: $size);
    }
    if (($argument['icon'] ?? NULL) === NULL) {
      unset($argument['icon']);
    }
    return $argument;
  }

  /**
   * Populates the 'attributes' key with an Attribute object.
   *
   * @param array $argument
   *   An array which may have an 'attributes' key.
   *   If $argument['attributes'] is present, it should hold an attributes
   *   array, or an Attribute object, or NULL.
   *   An Attribute object passed in is not modified. A copy is used instead.
   * @param array|null $defaults
   *   Default attribute values to merge, or NULL to ignore.
   *   Classes are added to existing classes. Other attributes are only set if
   *   they don't exist yet. Values that are NULL are ignored.
   *   If this is an empty array, an empty Attribute object will always be
   *   created.
   *   If this is NULL, and $argument['attributes'] is NULL, nothing will be
   *   set.
   *
   * @return array|null
   *   One of:
   *     - The modified array, with 'attributes' populated.
   *     - NULL, if the original argument was NULL.
   *     - The unmodified array, if both $argument['attributes'] and $defaults
   *       are NULL or not provided.
   */
  public function bclExpandAttributes(array $argument, ?array $defaults = NULL): ?array {
    $attributes = $argument['attributes'] ?? NULL;
    if ($attributes === NULL && $defaults === NULL) {
      return $argument;
    }
    if ($attributes === NULL || $attributes === []) {
      $argument['attributes'] = new Attribute($defaults ?? []);
      return $argument;
    }
    if (is_array($attributes)) {
      $attributes = new Attribute($attributes);
    }
    elseif ($attributes instanceof Attribute) {
      // Don't modify the object that was passed in. It might be shared with
      // other elements, e.g. other items in a list.
      $attributes = clone $attributes;
    }
    else {
      throw new RuntimeError(sprintf(
        "Expected an array, an Attribute object, or NULL at 'attributes'. Found %s.",
        get_debug_type($attributes),
      ));
    }
    foreach ($defaults ?? [] as $name => $value) {
      if ($value === NULL) {
        continue;
      }
      if ($name === 'class') {
        $attributes->addClass($value);
      }
      elseif (!$attributes->hasAttribute($name)) {
        $attributes->setAttribute($name, $value);
      }
    }
    $argument['attributes'] = $attributes;
    return $argument;
  }

  /**
   * Creates an Attribute object from input.
   *
   * For now this is used internally and not exposed as a twig filter.
   *
   * @param mixed $argument
   *   The filter argument.
   *
   * @return \Drupal\Core\Template\Attribute
   *   The new attributes object.
   */
  protected function toAttribute(mixed $argument): Attribute {
    if ($argument instanceof Attribute) {
      return $argument;
    }
    if ($argument === NULL) {
      return new Attribute();
    }
    if (is_array($argument)) {
      return new Attribute($argument);
    }
    throw new RuntimeError(sprintf('Expected an array, an Attribute object, or NULL. Found %s.', get_debug_type($argument)));
  }

  /**
   * Converts an array to an ImageValueObject instance.
   *
   * @param mixed $argument
   *   The argument, which should be an array or ImageValueObjectInterface.
   *
   * @return \Drupal\oe_bootstrap_theme\ValueObject\ImageValueObject
   *   The ImageValueObject instance.
   *   If the value was already an ImageValueObjectInterface object, it will be
   *   copied as an ImageValueObject, including its cacheability metadata.
   */
  public function toImageValueObject(mixed $argument): ImageValueObject {
    if (is_array($argument)) {
      if ($argument === []) {
        throw new RuntimeError("The image array is empty.");
      }
      elseif (!isset($argument['src'])) {
        throw new RuntimeError("Missing array key 'src'.");
      }
      return ImageValueObject::fromArray($argument);
    }
    // Convert other implementations of the interface.
    if ($argument instanceof ImageValueObjectInterface) {
      $image = ImageValueObject::fromArray($argument->getArray());
      $image->addCacheableDependency($argument);
      return $image;
    }
    throw new RuntimeError(sprintf(
      'Expected ImageValueObjectInterface|array, found %s',
      get_debug_type($argument),
    ));
  }

  /**
   * Converts an array to a FileValueObject instance.
   *
   * @param mixed $argument
   *   The argument, which should be an array or a FileValueObject.
   *
   * @return \Drupal\oe_bootstrap_theme\ValueObject\FileValueObject
   *   The FileValueObject instance.
   *   If the value was already a FileValueObject, a clone is returned.
   */
  public function toFileValueObject(mixed $argument): FileValueObject {
    if (is_array($argument)) {
      if ($argument === []) {
        throw new RuntimeError("The file array is empty.");
      }
      foreach (['name', 'url', 'mime', 'size'] as $key) {
        if (!isset($argument[$key])) {
          throw new RuntimeError("Missing array key '$key'.");
        }
      }
      return FileValueObject::fromArray($argument);
    }
    if ($argument instanceof FileValueObject) {
      return clone $argument;
    }
    throw new RuntimeError(sprintf(
      'Expected FileValueObject|array, found %s',
      get_debug_type($argument),
    ));
  }

  /**
   * Gets a render array from a RenderableInterface object.
   *
   * This allows using twig filters like `|add_class` from Drupal core, which
   * operate on render arrays.
   *
   * @param mixed $argument
   *   A RenderableInterface object.
   *
   * @return array
   *   A render array.
   *
   * @see \Drupal\Core\Template\TwigExtension::addClass()
   * @see \Drupal\Core\Template\TwigExtension::setAttribute()
   */
  public function toRenderArray(mixed $argument): array {
    // Validate in a way that will report the line number in the template.
    if (!$argument instanceof RenderableInterface) {
      throw new RuntimeError(sprintf(
        "Expected a RenderableInterface instance. Found %s",
        get_debug_type($argument),
      ));
    }
    return $argument->toRenderable();
  }

  /**
   * Twig filter callback for 'oe_bt__render'.
   *
   * Renders a value the same way as output capturing, so these are equivalent:
   * - `{% set rendered %}{{ value }}{% endset %}`
   * - `{% set rendered = value|oe_bt__render %}`
   *
   * Unlike core's '|render' filter, this keeps \Twig\Markup objects safe, so
   * they are not escaped again when printed. It also escapes strings, like
   * printing does.
   *
   * Inside `{% autoescape false %}` the two forms differ: output capturing
   * does not escape, but this filter still does.
   *
   * @param \Twig\Environment $env
   *   The Twig environment.
   * @param mixed $value
   *   Any value that can be printed in a template.
   *
   * @return \Twig\Markup|string
   *   An empty string if the output is empty, safe markup otherwise.
   *
   * @see \Drupal\Core\Template\TwigExtension::renderVar()
   */
  public function render(Environment $env, mixed $value): TwigMarkup|string {
    // Printing a variable with autoescape on compiles to this call.
    $output = (string) $env->getExtension(CoreTwigExtension::class)
      ->escapeFilter($env, $value, 'html', NULL, TRUE);
    // Output capturing creates the same return value.
    return $output === '' ? '' : new TwigMarkup($output, $env->getCharset());
  }

}
