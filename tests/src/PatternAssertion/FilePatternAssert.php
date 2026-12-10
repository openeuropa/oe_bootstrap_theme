<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_bootstrap_theme\PatternAssertion;

use Symfony\Component\DomCrawler\Crawler;

/**
 * Assertions for the file pattern.
 */
class FilePatternAssert extends BasePatternAssert {

  /**
   * {@inheritdoc}
   */
  protected function getAssertions(string $variant): array {
    return [
      'file' => [
        [$this, 'assertFile'],
      ],
      'translations' => [
        [$this, 'assertTranslations'],
      ],
      'link_label' => [
        [$this, 'assertDownloadLinksLabel'],
      ],
      'title' => [
        [$this, 'assertElementText'],
        '.bcl-heading',
      ],
      'title_tag' => [
        [$this, 'assertElementTag'],
        '.bcl-heading',
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function assertBaseElements(string $html, string $variant): void {
    $crawler = new Crawler($html);
    // Only one icon should be rendered. The type will be asserted in the file
    // assert.
    $this->assertElementExists('svg.icon--file.icon--2xl', $crawler);
    // Only one wrapper element is present.
    $this->assertCount(1, $crawler->filter('.bcl-file-container'));
    // Only one wrapper element is present within bcl-file-container.
    $this->assertCount(1, $crawler->filter('.bcl-file-container > .bcl-file.border.rounded'));
  }

  /**
   * Asserts the main file section of the pattern.
   *
   * @param array $expected
   *   The expected file section values.
   * @param \Symfony\Component\DomCrawler\Crawler $crawler
   *   The crawler.
   */
  protected function assertFile(array $expected, Crawler $crawler): void {
    $file = $crawler->filter('.bcl-file > .border-top');
    self::assertCount(1, $file);

    (new IconPatternAssert())->assertPattern([
      'name' => $expected['icon'],
      'size' => '2xl',
    ], $crawler->filter('svg.icon--file')->outerHtml());

    $this->assertDownloadLink($expected, $file);
    $header = $crawler->filter('.bcl-file > div:first-child');
    self::assertEquals($expected['title'], $header->filter('p')->first()->text());
    $this->assertElementText($expected['text'] ?? NULL, 'p.mb-3', $header);
    $reference = empty($expected['reference_number']) ? NULL : 'Reference number: ' . $expected['reference_number'];
    $this->assertElementText($reference, 'p.text-muted', $header);
    $this->assertItemData($expected, $file);
  }

  /**
   * Asserts the translations section of the pattern.
   *
   * @param array|null $expected
   *   The expected translation section values, or NULL if no translations are
   *   expected.
   * @param \Symfony\Component\DomCrawler\Crawler $crawler
   *   The crawler.
   */
  protected function assertTranslations(?array $expected, Crawler $crawler): void {
    if ($expected === NULL) {
      $this->assertElementNotExists('.collapse', $crawler);
      return;
    }

    $this->assertElementText(sprintf('Other languages (%s)', count($expected)), '.bcl-file > div:last-child > div:first-child .text-not-collapsed', $crawler);
    $this->assertElementText(sprintf('Close translations: (%s)', count($expected)), '.bcl-file > div:last-child > div:first-child .text-collapsed', $crawler);

    // The final panel row is the second close button, not a translation.
    $translation_nodes = $crawler->filter('.collapse > div')->reduce(
      static fn (Crawler $row): bool => $row->filter('a[download]')->count() > 0,
    );
    self::assertSameSize($expected, $translation_nodes);
    foreach ($expected as $index => $translation) {
      $this->assertTranslationItem($translation, $translation_nodes->eq($index));
    }
  }

  /**
   * Asserts the label used for the download links.
   *
   * @param string $expected
   *   The expected label.
   * @param \Symfony\Component\DomCrawler\Crawler $crawler
   *   The crawler.
   */
  protected function assertDownloadLinksLabel(string $expected, Crawler $crawler): void {
    $this->assertElementText($expected, '.bcl-file > .border-top a[download]', $crawler);
    foreach ($crawler->filter('.collapse a[download]') as $node) {
      self::assertEquals($expected, $node->textContent);
    }
  }

  /**
   * Asserts elements from the translation sections.
   *
   * @param array $expected
   *   The expected values.
   * @param \Symfony\Component\DomCrawler\Crawler $crawler
   *   The crawler.
   */
  protected function assertTranslationItem(array $expected, Crawler $crawler): void {
    $this->assertDownloadLink($expected, $crawler);
    $this->assertElementText($expected['title'], 'p.fw-bold', $crawler);
    $this->assertItemData($expected, $crawler);
  }

  /**
   * Asserts a single item data section.
   *
   * @param array $expected
   *   The expected values.
   * @param \Symfony\Component\DomCrawler\Crawler $crawler
   *   The crawler.
   */
  protected function assertItemData(array $expected, Crawler $crawler): void {
    $values = $crawler->filter('.align-items-baseline > span, .align-items-baseline > a')->each(
      static fn (Crawler $node): string => $node->text(),
    );
    if (!empty($expected['language'])) {
      self::assertContains($expected['language'], $values);
    }
    if (!empty($expected['language_code'])) {
      self::assertContains('(' . $expected['language_code'] . ')', $values);
    }
    self::assertContains($expected['meta'], $values);

    $dates = $crawler->filter('.small > span')->each(
      static fn (Crawler $node): string => $node->text(),
    );
    $expected_dates = [];
    foreach (['first_published' => 'First published:', 'last_updated' => 'Last updated:'] as $name => $label) {
      if (!empty($expected[$name])) {
        $expected_dates[] = $label . ' ' . $expected[$name];
      }
    }
    self::assertSame($expected_dates, $dates);
  }

  /**
   * Asserts the file download link.
   *
   * @param array $expected
   *   The expected values.
   * @param \Symfony\Component\DomCrawler\Crawler $crawler
   *   The crawler.
   */
  protected function assertDownloadLink(array $expected, Crawler $crawler): void {
    $link_selector = sprintf('a[href="%s"]', $expected['url']);
    $this->assertElementExists($link_selector, $crawler);

    (new IconPatternAssert())->assertPattern([
      'name' => 'download',
      'size' => 'fluid',
    ], $crawler->filter($link_selector . ' svg')->outerHtml());
  }

}
