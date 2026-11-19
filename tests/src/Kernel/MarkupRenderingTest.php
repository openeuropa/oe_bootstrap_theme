<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_bootstrap_theme\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Render\Element;
use Drupal\Core\Render\Markup;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Template\AttributeHelper;
use Drupal\Core\Theme\ComponentPluginManager;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\oe_bootstrap_theme\Helper\HtmlSnapshotFormatter;
use Drupal\Tests\oe_bootstrap_theme\Helper\HtmlSnapshotNormalizer;
use Drupal\Tests\oe_bootstrap_theme\Helper\HtmlSnapshotStabilizer;
use Drupal\Tests\oe_bootstrap_theme\Kernel\fixtures\PatternTestDataMassager;
use Drupal\Tests\oe_bootstrap_theme\Traits\BackwardCompatibilityTrait;
use Drupal\ui_patterns\UiPatternsManagerInterface;
use PHPUnit\Framework\ExpectationFailedException;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Markup as TwigMarkup;

/**
 * Tests components and patterns markup.
 *
 * This kernel test is heavily inspired by OpenEuropa Theme (oe_theme) similar
 * test: \Drupal\Tests\oe_theme\Kernel\RenderingTest.
 *
 * @see https://github.com/openeuropa/oe_theme/blob/HEAD/tests/Kernel/RenderingTest.php
 *
 * @group oe_bootstrap_theme
 */
class MarkupRenderingTest extends KernelTestBase {

  use BackwardCompatibilityTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'filter',
    'oe_bootstrap_theme_helper',
    'oe_bootstrap_theme_strict_sdc_validation',
    'system',
    'ui_patterns',
    'ui_patterns_library',
    'ui_patterns_settings',
  ];

  /**
   * List of patterns to be tested.
   *
   * @var string[]
   */
  private static $patternList = [
    'accordion',
    'alert',
    'badge',
    'banner',
    'blockquote',
    'breadcrumb',
    'button',
    'card',
    'card_v2',
    'card_layout',
    'carousel',
    'carousel_v2',
    'columns',
    'content_banner',
    'date_block',
    'description_list',
    'dropdown',
    'fact_figures',
    'featured_media',
    'file',
    'icon',
    'gallery',
    'inpage_navigation',
    'link',
    'links_block',
    'list_group',
    'listing',
    'modal',
    'navigation',
    'navbar',
    'offcanvas',
    'pagination',
    'pagination_v2',
    'progress',
    'section',
    'timeline',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Replicate 'file_scan_ignore_directories' from settings.php.
    $settings = Settings::getAll();
    $settings['file_scan_ignore_directories'] = [
      'node_modules',
      'bower_components',
      'vendor',
      'build',
    ];
    new Settings($settings);

    $this->container->get('theme_installer')->install(['oe_bootstrap_theme']);
    $this->config('system.theme')->set('default', 'oe_bootstrap_theme')->save();
    $this->container->set('theme.registry', NULL);

    // Prevent NotFoundHttpException in PathProcessorFront.
    $system_site_config = \Drupal::configFactory()->getEditable('system.site');
    $system_site_config->set('page.front', '/')->save();
  }

  /**
   * Tests whether attributes are applied to patterns or components.
   *
   * @param 'components'|'patterns' $mode
   *   Whether to render patterns or components.
   *
   * @testWith ["components"]
   *           ["patterns"]
   */
  public function testPatternAttributes(string $mode): void {
    // Some patterns currently don't pass attributes to the BCL template.
    $known_non_attributes_passing_patterns = [
      'dropdown',
      'inpage_navigation',
      'modal',
    ];
    $problems = [];
    foreach (static::$patternList as $pattern_name) {
      // Set minimal required parameters per pattern, so that the output won't
      // be empty and no errors occur.
      $values = match ($pattern_name) {
        // Some patterns are ok with an empty list of items.
        'dropdown',
        'card_layout',
        'description_list',
        'fact_figures',
        'columns' => ['items' => []],
        // Some patterns need at least one item, but it can be empty.
        'accordion',
        'carousel_v2',
        'breadcrumb' => ['items' => [[]]],
        // Some patterns need at least one item, with minimum data.
        'listing',
        'navigation' => ['items' => [['title' => 'Item title']]],
        'gallery' => ['items' => [['media' => 'The media']]],
        // Some patterns have different required parameters.
        'links_block' => ['links' => [[]]],
        'file' => [
          'file' => [
            'url' => 'https://example.com/download.pdf',
            'language_code' => 'en',
            'extension' => 'pdf',
          ],
        ],
        default => [],
      };
      $render = [
        '#type' => 'inline_template',
        '#template' => match ($mode) {
          'components' => "{{ include_only('oe_bootstrap_theme:$pattern_name', values) }}",
          'patterns' => "{{ pattern('$pattern_name', values) }}"
        },
        '#context' => [
          'values' => [
            ...$values,
            'attributes' => ['class' => ['custom-class-abc']],
          ],
        ],
      ];
      Html::resetSeenIds();
      set_error_handler(static function (int $type, string $message, string $file, int $line) {
        if ($type === E_USER_DEPRECATED || $type === E_DEPRECATED || !(error_reporting() & $type)) {
          return;
        }
        throw new \ErrorException($type . ': ' . $message, 0, $type, $file, $line);
      });
      try {
        $html = (string) $this->container->get(RendererInterface::class)->renderRoot($render);
      }
      catch (\ErrorException $e) {
        $problems['error'][$pattern_name] = $e->getSeverity() . ': ' . $e->getMessage();
        continue;
      }
      catch (\Throwable $e) {
        $problems['exception'][$pattern_name] = get_class($e) . ': ' . $e->getMessage();
        continue;
      }
      finally {
        restore_error_handler();
      }
      if (trim($html) === '') {
        $problems['Output is empty'][] = $pattern_name;
        continue;
      }
      $crawler = new Crawler($html);
      $count = $crawler->filter('.custom-class-abc')->count();
      if ($count === 1) {
        if (in_array($pattern_name, $known_non_attributes_passing_patterns)) {
          $problems['Attributes were applied unexpectedly'][] = $pattern_name;
        }
      }
      elseif ($count === 0) {
        if (!in_array($pattern_name, $known_non_attributes_passing_patterns)) {
          $problems["Attributes were not applied."][] = $pattern_name;
        }
      }
      else {
        $problems["Attributes were applied more than once"][$pattern_name] = $count;
      }
    }
    ksort($problems);
    if ($problems) {
      $this->fail(Yaml::encode($problems));
    }
    $this->addToAssertionCount(1);
  }

  /**
   * Tests rendering of elements.
   *
   * @param array $render
   *   A render array.
   * @param array $assertions
   *   Test assertion expectations.
   * @param array $backward_compatibility
   *   A list of backward compatibility settings and their values.
   *
   * @dataProvider markupRenderingProvider
   */
  public function testMarkupRendering(array $render, array $assertions, array $backward_compatibility = []): void {
    $render = PatternTestDataMassager::massageDataRecursive($render);
    if (!empty($backward_compatibility)) {
      foreach ($backward_compatibility as $name => $value) {
        $this->setBackwardCompatibilitySetting($name, $value);
      }
    }

    $html = RenderWrapperForm::renderInFormContext($render, $this->container);
    $this->assertMarkupRendering($assertions, $html);
  }

  /**
   * Provides test data for testAllCases().
   *
   * @return array<string, array>
   *   Argument combinations for the test method.
   */
  public static function allCasesProvider(): array {
    return [
      // Named parameters in data providers are not supported in PhpUnit 9.
      // This is needed for patterns, until we drop Drupal 10.
      'patterns, objects, render array' => ['patterns'],
      'patterns, raw values, drupal markup' => ['patterns', FALSE, FALSE, 'drupal'],
      'patterns, fill nulls, twig markup' => ['patterns', TRUE, TRUE, 'twig'],
      'patterns, include, objects' => ['patterns', TRUE, FALSE, 'render', TRUE],
      'patterns, include, raw values, twig markup' => ['patterns', FALSE, FALSE, 'twig', TRUE],
      // Named parameters are ok in later PhpUnit versions.
      ...version_compare(\Drupal::VERSION, '11.3.0', '>=') ? [
        'components, objects, render array' => ['components'],
        'components, raw values, drupal markup' => ['components', FALSE, 'markup_shape' => 'drupal'],
        // Twig Markup reaches pattern render elements via pattern(), but
        // component render elements only via include.
        'components, fill nulls' => ['components', 'fill_nulls' => TRUE],
        'components, include, objects' => ['components', 'use_template_include' => TRUE],
        'components, include, raw values, twig markup' => [
          'mode' => 'components',
          'use_objects' => FALSE,
          'markup_shape' => 'twig',
          'use_template_include' => TRUE,
        ],
      ] : [],
      'other' => ['other'],
    ];
  }

  /**
   * Tests all components in a single pass.
   *
   * @param 'patterns'|'components'|'other' $mode
   *   Pass 'patterns' to test all cases with patterns.
   *   Pass 'components' to test all pattern cases, but with the pattern
   *   converted to a component.
   *   Pass 'other' to test all cases which don't use a pattern.
   * @param bool $use_objects
   *   TRUE to use objects like Attribute, ImageValueObject etc.
   *   FALSE to use string or array representations instead.
   * @param bool $fill_nulls
   *   TRUE to fill all remaining optional parameters with NULL.
   *   FALSE to leave them empty (not passing them).
   * @param 'render'|'drupal'|'twig' $markup_shape
   *   Shape for simple '#markup' values in pattern fields.
   *   See ::varyMarkupFields().
   * @param bool $use_template_include
   *   TRUE to render the pattern/component as template include.
   *   FALSE to use render array as in the fixture.
   *
   * @dataProvider allCasesProvider
   */
  public function testAllCases(string $mode, bool $use_objects = TRUE, bool $fill_nulls = FALSE, string $markup_shape = 'render', bool $use_template_include = FALSE): void {
    $cases = static::markupRenderingProvider();
    $n = count($cases);
    foreach (array_keys($cases) as $i => $case_name) {
      try {
        $this->doTestOneCase(
          $cases[$case_name],
          $case_name,
          $mode,
          $use_objects,
          $fill_nulls,
          $markup_shape,
          $use_template_include,
        );
      }
      catch (ExpectationFailedException $e) {
        // Keep the comparison failure, so that PHPUnit prints the diff.
        // The original message and trace are printed for the previous
        // exception.
        throw new ExpectationFailedException(
          "Failure in '$case_name' ($i of $n).",
          $e->getComparisonFailure(),
          $e,
        );
      }
      catch (\Throwable $e) {
        throw new \Exception("Failure in '$case_name' ($i of $n).", previous: $e);
      }
    }
  }

  /**
   * Tests a single case.
   *
   * @param array $case
   *   The test case.
   * @param string $case_name
   *   The test case name.
   * @param 'patterns'|'components'|'other' $mode
   *   Pass 'patterns' to test all test cases with patterns.
   *   Pass 'components' to test all pattern cases, but with the pattern
   *   converted to a component.
   *   Pass 'other' to test all cases which don't use a pattern.
   * @param bool $use_objects
   *   TRUE to use objects like Attribute, ImageValueObject etc.
   *   FALSE to use string or array representations instead.
   * @param bool $fill_nulls
   *   TRUE to fill all remaining optional parameters with NULL.
   *   FALSE to leave them empty (not passing them).
   * @param 'render'|'drupal'|'twig' $markup_shape
   *   Shape for simple '#markup' values in pattern fields.
   *   See ::varyMarkupFields().
   * @param bool $use_template_include
   *   TRUE to render the pattern/component as template include.
   *   FALSE to use render array as in the fixture.
   */
  protected function doTestOneCase(
    array $case,
    string $case_name,
    string $mode,
    bool $use_objects = TRUE,
    bool $fill_nulls = FALSE,
    string $markup_shape = 'render',
    bool $use_template_include = FALSE,
  ): void {
    $render = $case['render'];
    $render = PatternTestDataMassager::massageDataRecursive($render, $use_objects);
    $render = $this->varyMarkupFields($render, $markup_shape);
    $assertions = $case['assertions'];
    // No support for BC in 'components' mode.
    if (!empty($case['backward_compatibility']) && $mode === 'components') {
      return;
    }

    // Skip pattern case when in 'other' mode.
    // Skip non-pattern case when not in 'other' mode.
    if ($mode === 'other' xor ($render['#type'] ?? NULL) !== 'pattern') {
      return;
    }

    if ($mode === 'components') {
      $render = $this->replacePatternsWithComponents($render, $use_objects, $use_template_include);
      $assertions = $this->replacePatternAssertionsWithComponentAssertions($assertions);
    }

    if ($fill_nulls) {
      $render = $this->fillNulls($render);
    }

    if ($use_template_include) {
      $render = $this->replaceWithInlineTemplates($render, $use_objects);
      $assertions = $this->removeDataDrupalSelectorAssertions($assertions);
    }

    $do_render = function () use ($render): string {
      Html::resetSeenIds();
      return RenderWrapperForm::renderInFormContext($render, $this->container);
    };

    if (!empty($case['backward_compatibility'])) {
      $do_render = fn () => $this->withBackwardCompatibilitySettings(
        $case['backward_compatibility'] ?? [],
        $do_render,
      );
    }

    $html = $do_render();

    // Use UPDATE_TESTS=2 to skip assertions and only generate snapshots.
    if ((string) getenv('UPDATE_TESTS') !== '2') {
      $this->assertMarkupRendering($assertions, $html);
    }

    $variation_html = $do_render();

    $this->assertHtmlSnapshot($case_name, $html, $variation_html);
  }

  /**
   * Replaces simple '#markup' render arrays in pattern fields with Markup.
   *
   * This tests that patterns accept the same content as Drupal Markup or Twig
   * Markup, without cluttering the fixtures with yaml tags.
   *
   * Only values that are exactly ['#markup' => string] are replaced. Other
   * render arrays would need to be rendered first, which would lose cache
   * metadata and could change generated ids.
   *
   * Values deeper inside '#fields' are not replaced, e.g. in 'items' or in
   * nested patterns. Nested patterns have their own test cases.
   *
   * @param array $render
   *   A render element from a fixture.
   * @param 'render'|'drupal'|'twig' $markup_shape
   *   One of:
   *   - 'render': Keep the render array.
   *   - 'drupal': Drupal Markup.
   *   - 'twig': Twig Markup.
   *
   * @return array
   *   A processed render element.
   */
  protected function varyMarkupFields(array $render, string $markup_shape): array {
    // No fixture wraps a pattern in another render element, so only the
    // top-level element needs to be checked.
    if ($markup_shape === 'render' || ($render['#type'] ?? NULL) !== 'pattern') {
      return $render;
    }
    foreach ($render['#fields'] ?? [] as $name => $value) {
      if (is_array($value) && array_keys($value) === ['#markup'] && is_string($value['#markup'])) {
        $render['#fields'][$name] = match ($markup_shape) {
          'drupal' => Markup::create($value['#markup']),
          'twig' => new TwigMarkup($value['#markup'], 'UTF-8'),
        };
      }
    }
    return $render;
  }

  /**
   * Replaces patterns with components in a render array, recursively.
   *
   * @param array $render
   *   Original render array with pattern.
   * @param bool $use_objects
   *   TRUE, to pass attributes as Attribute object.
   *   FALSE, to pass attributes as array.
   * @param bool $for_include
   *   TRUE if the component will be rendered as template include, which
   *   accepts any slot value.
   *
   * @return array
   *   Modified render array.
   */
  protected function replacePatternsWithComponents(array $render, bool $use_objects, bool $for_include = FALSE): array {
    if (($render['#type'] ?? NULL) === 'pattern') {
      $render = $this->convertPatternToComponent($render, $use_objects, $for_include);
    }
    foreach (Element::children($render) as $key) {
      $render[$key] = $this->replacePatternsWithComponents($render[$key], $use_objects, $for_include);
    }
    return $render;
  }

  /**
   * Converts a pattern render element to a component render element.
   *
   * @param array $pattern_element
   *   Render element with '#type' => 'pattern'.
   * @param bool $use_objects
   *   TRUE, to pass attributes as Attribute object.
   *   FALSE, to pass attributes as array.
   * @param bool $for_include
   *   TRUE if the component will be rendered as template include, which
   *   accepts any slot value.
   *
   * @return array
   *   Render element with '#type' => 'component'.
   */
  protected function convertPatternToComponent(array $pattern_element, bool $use_objects, bool $for_include = FALSE): array {
    $component_id = 'oe_bootstrap_theme:' . $pattern_element['#id'];
    $arguments = [
      ...$pattern_element['#fields']['settings'] ?? [],
      ...$pattern_element['#settings'] ?? [],
      ...$pattern_element['#fields'] ?? [],
    ];
    unset($arguments['settings']);
    // Pass slot values in '#slots', as e.g. ui_patterns 2.x or Canvas would.
    // The render element treats these differently from '#props', so this
    // reveals values that should not be slots.
    $slot_definitions = $this->container->get(ComponentPluginManager::class)
      ->getDefinition($component_id)['slots'] ?? [];
    $slots = array_intersect_key($arguments, $slot_definitions);
    // The render element does not accept NULL or [] for '#slots'.
    // Calling code needs to omit these in '#slots'.
    $slots = array_filter(
      $slots,
      static fn (mixed $value): bool => $value !== NULL && $value !== [],
    );
    // Only the render element restricts slot values.
    if (!$for_include) {
      foreach ($slots as $slot_name => $value) {
        if ($value instanceof MarkupInterface) {
          // The render element only accepts render arrays or scalars.
          $slots[$slot_name] = ['#markup' => $value];
          continue;
        }
        $this->assertTrue(
          // Booleans would be accepted by the render element, but a boolean
          // value indicates that this should be a prop.
          is_string($value) || is_int($value) || is_float($value) || Element::isRenderArray($value),
          sprintf(
            "Value for slot '%s' in '%s' is not a string, number or render array: %s",
            $slot_name,
            $component_id,
            get_debug_type($value),
          ),
        );
      }
    }
    $props = array_diff_key($arguments, $slot_definitions);
    // Convert attribute-like props to Attribute object or array.
    $props = $this->convertFixtureAttributes($props, $use_objects);
    return [
      ...array_diff_key($pattern_element, array_flip(['#id', '#fields', '#settings'])),
      // phpcs:ignore Squiz.Arrays.ArrayDeclaration.KeySpecified
      '#type' => 'component',
      '#component' => $component_id,
      '#props' => $props,
      '#slots' => $slots,
    ];
  }

  /**
   * Converts different attribute values from fixtures to object or array.
   *
   * @param array $values
   *   Arguments for a pattern or component, which may contain '(*_)attributes'
   *   keys. Each attributes property could be a string, array or Attribute
   *   object.
   * @param bool $use_objects
   *   TRUE to convert to Attribute object, FALSE to convert to array.
   *
   * @return array
   *   Modified arguments, with attributes replaced.
   */
  protected function convertFixtureAttributes(array $values, bool $use_objects): array {
    // Support string attributes in fixtures.
    foreach (preg_grep('#^([a-z]+_|)attributes$#', array_keys($values)) as $key) {
      $value = $values[$key];
      if (is_string($value)) {
        $parse_html = '<div ' . $value . '></div>';
        $attributes = [];
        foreach (Html::load($parse_html)->getElementsByTagName('div') as $div) {
          foreach ($div->attributes as $attr) {
            $attributes[$attr->nodeName] = $attr->nodeValue;
          }
        }
        $attributes_object = new Attribute($attributes);
        $values[$key] = $use_objects ? $attributes_object : $attributes_object->toArray();
      }
      elseif (is_array($value) && $use_objects) {
        $values[$key] = new Attribute($value);
      }
      elseif ($value instanceof Attribute && !$use_objects) {
        $values[$key] = $value->toArray();
      }
    }
    return $values;
  }

  /**
   * Replaces assertions that were built for patterns, to work for components.
   *
   * @param array $assertions
   *   Original assertions from a test fixture.
   *
   * @return array
   *   Processed assertions.
   */
  protected function replacePatternAssertionsWithComponentAssertions(array $assertions): array {
    foreach ($assertions as $type => $type_assertions) {
      if ($type === 'pattern') {
        continue;
      }
      $selectors = array_keys($type_assertions);
      // Use the array form of preg_replace_callback(), which applies the
      // transformation to every array value.
      $selectors = preg_replace_callback(
        '#\[data-drupal-selector\="?([\w\-]+)"?\]#',
        fn (array $match) => '[data-component-id="oe_bootstrap_theme:' . str_replace('-', '_', $match[1]) . '"]',
        $selectors,
      );
      $assertions[$type] = array_combine($selectors, $type_assertions);
    }
    return $assertions;
  }

  /**
   * Populates optional pattern and component parameters with NULL.
   *
   * @param array $render
   *   A render element which may contain component or pattern elements.
   *
   * @return array
   *   A processed render element.
   */
  protected function fillNulls(array $render): array {
    $fn_fill_nulls = fn (array $array) => array_map(fn () => NULL, $array);
    if (($render['#type'] ?? NULL) === 'pattern') {
      $manager = $this->container->get('plugin.manager.ui_patterns');
      assert($manager instanceof UiPatternsManagerInterface);
      $pattern_definition = $manager->getDefinition($render['#id']);
      assert($pattern_definition !== NULL);
      $render['#fields'] ??= [];
      $render['#settings'] ??= [];
      $render['#fields'] += $fn_fill_nulls($pattern_definition->getFields());
      $render['#settings'] += $fn_fill_nulls($pattern_definition['settings'] ?? []);
    }
    elseif (($render['#type'] ?? NULL) === 'component') {
      $manager = $this->container->get(ComponentPluginManager::class);
      $component_definition = $manager->getDefinition($render['#component']);
      assert(is_array($component_definition));
      // Only props can be NULL, slots cannot.
      $render += [
        '#props' => [],
      ];
      $render['#props'] += $fn_fill_nulls($component_definition['props']['properties'] ?? []);
    }
    foreach (Element::children($render) as $key) {
      $render[$key] = $this->fillNulls($render[$key]);
    }
    return $render;
  }

  /**
   * Converts a render array to use template includes for patterns and sdc.
   *
   * @param array $render
   *   Render array from the fixture.
   * @param bool $use_objects
   *   TRUE to have attributes as Attribute object.
   *   FALSE to have attributes as arrays.
   *
   * @return array
   *   Modified render array.
   */
  protected function replaceWithInlineTemplates(array $render, bool $use_objects): array {
    $merge_render_attributes = function (array $values) use ($render, $use_objects): array {
      $values = $this->convertFixtureAttributes($values, $use_objects);
      if (isset($render['#attributes'])) {
        if (isset($values['attributes'])) {
          $values['attributes'] = AttributeHelper::mergeCollections($render['#attributes'], $values['attributes']);
        }
        else {
          $values['attributes'] = $render['#attributes'];
        }
      }
      if (isset($values['attributes'])) {
        if ($use_objects && is_array($values['attributes'])) {
          $values['attributes'] = new Attribute($values['attributes']);
        }
        elseif (!$use_objects && !is_array($values['attributes'])) {
          assert($values['attributes'] instanceof Attribute);
          $values['attributes'] = $values['attributes']->toArray();
        }
      }
      return $values;
    };
    if (($render['#type'] ?? NULL) === 'pattern') {
      $values = [
        ...$render['#fields'] ?? [],
        'settings' => [
          ...$render['#settings'] ?? [],
          ...$render['#fields']['settings'] ?? [],
        ],
        ...isset($render['#variant']) ? [
          'variant' => $render['#variant'],
        ] : [],
      ];
      if (is_string($values['attributes'] ?? NULL)) {
        $parse_html = '<div ' . $values['attributes'] . '></div>';
        $attributes = [];
        foreach (Html::load($parse_html)->getElementsByTagName('div') as $div) {
          foreach ($div->attributes as $attr) {
            $attributes[$attr->nodeName] = $attr->nodeValue;
          }
        }
        $values['attributes'] = new Attribute($attributes);
      }
      $values = $merge_render_attributes($values);
      assert(!is_string($values['attributes'] ?? NULL));
      return [
        '#type' => 'inline_template',
        '#template' => sprintf(
          '{{ pattern(%s, values) }}',
          var_export($render['#id'], TRUE),
        ),
        '#context' => [
          'values' => $values,
        ],
      ];
    }
    elseif (($render['#type'] ?? NULL) === 'component') {
      $values = [
        ...$render['#props'] ?? [],
        ...$render['#slots'] ?? [],
        ...isset($render['#variant']) ? [
          'variant' => $render['#variant'],
        ] : [],
      ];
      $values = $merge_render_attributes($values);
      assert(!is_string($values['attributes'] ?? NULL));
      return [
        '#type' => 'inline_template',
        '#template' => sprintf(
          '{{ include_only(%s, values) }}',
          var_export($render['#component'], TRUE),
        ),
        '#context' => [
          'values' => $values,
        ],
      ];
    }
    foreach (Element::children($render) as $key) {
      $render[$key] = $this->replaceWithInlineTemplates($render[$key], $use_objects);
    }
    return $render;
  }

  /**
   * Replaces assertions that use [data-drupal-selector=..] selector.
   *
   * @param array $assertions
   *   Original assertions from a test fixture.
   *
   * @return array
   *   Processed assertions.
   */
  protected function removeDataDrupalSelectorAssertions(array $assertions): array {
    foreach ($assertions as $type => $type_assertions) {
      if ($type === 'pattern') {
        continue;
      }
      $assertions[$type] = array_filter(
        $type_assertions,
        fn ($key) => !str_contains($key, '[data-drupal-selector='),
        ARRAY_FILTER_USE_KEY,
      );
    }
    return $assertions;
  }

  /**
   * Data provider for markup rendering tests.
   *
   * @return array
   *   A set of dump data for testing.
   *
   * @see self::testMarkupRendering()
   * @see tests/fixtures/markup_rendering.yml
   */
  public static function markupRenderingProvider(): array {
    $path = __DIR__ . '/fixtures';
    $patterns_path = "{$path}/markup_rendering_patterns";
    $test_cases = Yaml::decode(file_get_contents("{$path}/markup_rendering.yml"));
    foreach (self::$patternList as $pattern) {
      foreach (Yaml::decode(file_get_contents("{$patterns_path}/{$pattern}.yml")) as $key => $test_case) {
        // Ensure a unique test case key as the two files might share same keys.
        $suffix = 0;
        do {
          $candidate_key = $key . ($suffix ? sprintf(' (%s)', $suffix) : '');
          $suffix++;
        } while (isset($test_cases[$candidate_key]));
        $key = $candidate_key;
        $test_cases[$key] = $test_case;
      }
    }

    return $test_cases;
  }

  /**
   * Runs various assertion on given HTML string via CSS selectors.
   *
   * @param array $assertions
   *   A HTML rendered markup.
   * @param string $html
   *   Test assertions. Associative array with having any of the following keys:
   *   - count: assert how many times the given HTML elements occur.
   *   - equals: assert content of given HTML elements.
   *   - contains: assert content contained in given HTML elements.
   *   - pattern: it will use a pattern assertion class to run the assertions.
   *   For the pattern key syntax, see ::assertPatternMarkup().
   *   Assertions array has to be provided in the following format:
   *
   *   @code
   *   [
   *     'count' => [
   *        "button[data-drupal-selector="button"]" => 1,
   *        "button svg" => 1,
   *     ],
   *     'equals' => [
   *        "button label" => "Button label",
   *     ],
   *     'contains' => [
   *        "button.btn-secondary" => "Button label",
   *     ],
   *   ]
   *   @endcode
   */
  protected function assertMarkupRendering(array $assertions, string $html): void {
    $crawler = new Crawler($html);
    $assertions += array_fill_keys(['count', 'equals', 'contains', 'pattern'], []);

    // Catch any unexpected assertion keys. Compare with an empty array to show
    // only the unexpected keys in the exception message.
    $this->assertEquals([], array_diff(array_keys($assertions), [
      'count',
      'equals',
      'contains',
      'pattern',
    ]));

    if (!empty($assertions['pattern'])) {
      // Pattern assertion key should be the only one present.
      $this->assertEquals(['pattern'], array_keys(array_filter($assertions)));

      $this->assertPatternMarkup($assertions['pattern'], $html);
      return;
    }

    // Assert presence of given strings.
    foreach ($assertions['contains'] as $selector => $string) {
      $element = $crawler->filter($selector);
      $this->assertNotEmpty($element, sprintf('No elements found with selector "%s" in:%s%s', $selector, PHP_EOL, $html));
      $this->assertStringContainsString($string, $element->html(), sprintf('Failed assertion for selector "%s".', $selector));
    }

    // Assert occurrences of given elements.
    foreach ($assertions['count'] as $selector => $expected) {
      $this->assertCount($expected, $crawler->filter($selector), sprintf('Wrong count for selector "%s" in:%s%s', $selector, PHP_EOL, $html));
    }

    // Assert that a given element content equals a given string.
    foreach ($assertions['equals'] as $selector => $expected) {
      $element = $crawler->filter($selector);
      $this->assertNotEmpty($element, sprintf('No elements found with selector "%s" in:%s%s.', $selector, PHP_EOL, $html));
      $this->assertSame($expected, trim($element->html()), sprintf('Failed assertion for selector "%s".', $selector));
    }
  }

  /**
   * Executes the pattern assertion class specified in the test data.
   *
   * @param array $assertions
   *   An associative array with the following keys:
   *   - class: A pattern assertion qualified class name.
   *   - expected: the expectation array to pass to the assertion class.
   * @param string $html
   *   The HTML markup.
   */
  protected function assertPatternMarkup(array $assertions, string $html): void {
    $this->assertEquals([], array_diff(array_keys($assertions), [
      'class',
      'expected',
    ]));

    $crawler = new Crawler($html);
    $pattern_html = $crawler->filter('body > form')->html();

    /** @var \Drupal\Tests\oe_bootstrap_theme\PatternAssertion\PatternAssertInterface $pattern_assert */
    $pattern_assert = new $assertions['class']();
    $pattern_assert->assertPattern($assertions['expected'], $pattern_html);
  }

  /**
   * Asserts or saves a html snapshot.
   *
   * @param string $case_name
   *   The case name, identifying a snapshot file.
   * @param string $html
   *   The html to export.
   * @param string $variation_html
   *   A variation of the html from the same test case, for noise removal.
   *   Any differences between the two pieces of html are assumed to be random
   *   noise, e.g. a dynamic id suffix, or the current date/time.
   */
  protected function assertHtmlSnapshot(string $case_name, string $html, string $variation_html) {
    $stabilized_html = $this->stabilizeHtml($html, $variation_html);
    $formatted_html = (new HtmlSnapshotFormatter())->format($stabilized_html);
    $file = __DIR__ . '/snapshots/markup_rendering/' . $case_name . '.snapshot.html';
    if (getenv('UPDATE_TESTS')) {
      if (!is_dir(dirname($file))) {
        mkdir(dirname($file), recursive: TRUE);
      }
      file_put_contents($file, $formatted_html);
    }
    else {
      $this->assertFileExists($file);
      $expected_formatted_html = file_get_contents($file);
      $this->assertSame($expected_formatted_html, $formatted_html);
    }
  }

  /**
   * Stabilizes and normalizes html.
   *
   * @param string $html
   *   Original html.
   * @param string $variation_html
   *   Alternative version of the same html, which differs in "noisy" parts.
   *
   * @return string
   *   Stabilized html.
   */
  protected function stabilizeHtml(string $html, string $variation_html): string {
    $normalized_html = $this->normalizeHtml($html);
    $normalized_variation_html = $this->normalizeHtml($variation_html);
    $stabilized_html = (new HtmlSnapshotStabilizer())->stabilize($normalized_html, $normalized_variation_html);
    return $stabilized_html;
  }

  /**
   * Normalizes html between pattern and component.
   *
   * @param string $html
   *   The html to normalize.
   *
   * @return string
   *   The normalized html.
   */
  protected function normalizeHtml(string $html): string {
    $relevant_html = RenderWrapperForm::extractRenderedFormContent($html);
    $normalized_html = (new HtmlSnapshotNormalizer())
      ->withElementCallback(function (\DOMElement $element): void {
        // Remove attributes where pattern and component are different.
        $element->removeAttribute('data-component-id');
        $element->removeAttribute('data-component-variant');
        $element->removeAttribute('data-drupal-selector');
        // Remove a class which is not added in Drupal 10.
        if ($element->tagName === 'textarea') {
          $element->setAttribute('class', implode(' ', array_diff(
            explode(' ', $element->getAttribute('class')),
            ['resize-vertical'],
          )));
        }
      })
      ->normalize($relevant_html);
    return $normalized_html;
  }

}
