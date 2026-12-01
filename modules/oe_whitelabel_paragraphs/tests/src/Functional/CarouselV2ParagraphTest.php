<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_whitelabel_paragraphs\Functional;

use Drupal\Core\Cache\Cache;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\oe_whitelabel\Traits\MediaCreationTrait;

/**
 * Tests editing and displaying both Carousel V2 layouts.
 *
 * @group batch1
 */
class CarouselV2ParagraphTest extends BrowserTestBase {

  use MediaCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'oe_whitelabel_paragraphs',
    'oe_whitelabel_carousel_v2_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'oe_whitelabel';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalCreateContentType(['type' => 'carousel_test']);
    $storage = FieldStorageConfig::create([
      'field_name' => 'oe_w_paragraphs',
      'entity_type' => 'node',
      'type' => 'entity_reference_revisions',
      'cardinality' => -1,
      'settings' => ['target_type' => 'paragraph'],
    ]);
    $storage->save();
    FieldConfig::create([
      'field_storage' => $storage,
      'bundle' => 'carousel_test',
      'settings' => [
        'handler' => 'default:paragraph',
        'handler_settings' => ['target_bundles' => ['oe_carousel_v2' => 'oe_carousel_v2']],
      ],
    ])->save();
    $displays = \Drupal::service('entity_display.repository');
    // The test adds V2 explicitly; do not also create it as the default type.
    $displays->getFormDisplay('node', 'carousel_test')
      ->setComponent('oe_w_paragraphs', [
        'type' => 'oe_paragraphs_variants',
        'settings' => ['default_paragraph_type' => '_none'],
      ])->save();
    $displays->getViewDisplay('node', 'carousel_test')
      ->setComponent('oe_w_paragraphs', ['type' => 'entity_reference_revisions_entity_view'])->save();
    $this->drupalLogin($this->drupalCreateUser([], '', TRUE));
  }

  /**
   * Tests the type radios, minimum items, saved values and pattern rendering.
   */
  public function testLayouts(): void {
    $media = $this->createImageMedia(['name' => 'Carousel image']);
    foreach ([['split', FALSE], ['split', TRUE], ['full_width', FALSE], ['full_width', TRUE]] as [$layout, $full_bleed]) {
      $this->drupalGet('/node/add/carousel_test');
      $this->submitForm([], 'Add Carousel V2');
      $prefix = 'oe_w_paragraphs[0][subform]';
      $image = $this->assertSession()->fieldExists('Carousel image');
      $hero = $this->assertSession()->fieldExists('Carousel hero');
      $this->assertSame('radio', $image->getAttribute('type'));
      $this->assertSame('radio', $hero->getAttribute('type'));
      $this->assertTrue($image->isChecked());
      $this->assertFalse($hero->isChecked());
      $this->assertFalse($this->assertSession()->fieldExists('Full width')->isChecked());
      $title = 'Carousel ' . $layout . ($full_bleed ? ' page width' : ' contained');
      $this->assertSession()->fieldNotExists('Heading level');
      $values = [
        'title[0][value]' => $title,
        $prefix . '[oe_w_carousel_hero]' => $layout === 'full_width' ? '1' : '0',
        $prefix . '[oe_w_carousel_full_bleed][value]' => $full_bleed,
        $prefix . '[field_oe_carousel_items][0][subform][field_oe_title][0][value]' => 'First slide',
        $prefix . '[field_oe_carousel_items][0][subform][field_oe_text][0][value]' => 'First caption',
        $prefix . '[field_oe_carousel_items][0][subform][field_oe_media][0][target_id]' => $media->label() . ' (' . $media->id() . ')',
      ];
      $this->submitForm($values, 'Save');
      $this->assertSession()->pageTextContains('The Carousel paragraph should contain at least 2 items.');
      $this->submitForm([], 'Add Carousel item');
      $values += [
        $prefix . '[field_oe_carousel_items][1][subform][field_oe_title][0][value]' => 'Second slide',
        $prefix . '[field_oe_carousel_items][1][subform][field_oe_media][0][target_id]' => $media->label() . ' (' . $media->id() . ')',
      ];
      $this->submitForm($values, 'Save');
      // Success messages also use role="alert"; only reject error messages.
      $errors = $this->getSession()->getPage()->findAll('css', '[data-drupal-messages] .alert-danger');
      $this->assertCount(0, $errors, implode("\n", array_map(static fn($error) => $error->getText(), $errors)));
      $node = $this->drupalGetNodeByTitle($title);
      $this->assertNotNull($node, 'The carousel test node was saved.');
      $this->assertSame($layout === 'full_width', (bool) $node->get('oe_w_paragraphs')->entity->get('oe_w_carousel_hero')->value);
      $this->assertSame($full_bleed, (bool) $node->get('oe_w_paragraphs')->entity->get('oe_w_carousel_full_bleed')->value);
      $this->drupalGet($node->toUrl());
      $this->assertSession()->statusCodeEquals(200);
      $this->assertSession()->elementExists('css', '.bcl-carousel-v2--' . $layout);
      $this->assertSession()->elementsCount('css', '.bcl-carousel-v2--full-bleed', $full_bleed ? 1 : 0);
      $this->assertSession()->elementsCount('css', 'p.bcl-carousel-v2__title', 2);
      $this->assertSession()->elementsCount('css', '.bcl-carousel-v2 .carousel-item', 2);
      $this->assertSession()->pageTextContains('First slide');
      $this->assertSession()->pageTextContains('Second slide');
    }

    // A preprocess hook can set the heading level of the slide titles.
    \Drupal::state()->set('oe_whitelabel_carousel_v2_test.title_tag', 'h2');
    Cache::invalidateTags(['rendered']);
    $this->drupalGet($node->toUrl());
    $this->assertSession()->elementsCount('css', 'h2.bcl-carousel-v2__title', 2);
    $this->assertSession()->elementNotExists('css', 'p.bcl-carousel-v2__title');
  }

}
