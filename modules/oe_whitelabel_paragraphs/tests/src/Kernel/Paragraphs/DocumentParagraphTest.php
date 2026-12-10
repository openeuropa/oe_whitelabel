<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_whitelabel_paragraphs\Kernel\Paragraphs;

use Drupal\Core\Site\Settings;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Datetime\Entity\DateFormat;
use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\oe_whitelabel\DocumentMediaWrapper;
use Drupal\oe_whitelabel_helper\DocumentMetadataInstaller;
use Drupal\Tests\oe_bootstrap_theme\PatternAssertion\FilePatternAssert;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\file\Entity\File;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\user\Entity\User;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Tests the document paragraph.
 */
class DocumentParagraphTest extends ParagraphsTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'content_translation',
    'file_link_test',
    'language',
    'node',
    'oe_paragraphs_document',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // The node dependency is wrongfully forced by oe_media_media_access().
    $this->installEntitySchema('node');
    $this->installEntitySchema('media');
    $this->installConfig([
      'content_translation',
      'language',
      'media',
      'oe_media',
    ]);

    DocumentMetadataInstaller::install();

    $this->installConfig([
      'oe_paragraphs_media_field_storage',
      'oe_paragraphs_document',
    ]);

    ConfigurableLanguage::createFromLangcode('it')->save();
    ConfigurableLanguage::createFromLangcode('es')->save();

    // Enable translations for the document media bundle.
    $this->container->get('content_translation.manager')->setEnabled('media', 'document', TRUE);
    // Make fields translatable.
    $field_ids = [
      'media.document.oe_media_file_type',
      'media.document.oe_media_remote_file',
      'media.document.oe_media_file',
    ];
    foreach ($field_ids as $field_id) {
      $field_config = $this->container->get('entity_type.manager')->getStorage('field_config')->load($field_id);
      $field_config->set('translatable', TRUE)->save();
    }
    $this->container->get('router.builder')->rebuild();

    // Simulate the presence of test remote files. This avoids real requests to
    // external websites.
    $settings = Settings::getAll();
    $settings['file_link_test_middleware'] = [
      'http://oe_whitelabel.drupal/spanish-document.txt' => [
        'status' => 200,
        'headers' => [
          'Content-Type' => 'text/plain',
          'Content-Length' => 45187,
        ],
      ],
      'http://oe_whitelabel.drupal/spreadsheet.xls' => [
        'status' => 200,
        'headers' => [
          'Content-Type' => 'application/vnd.ms-excel',
          'Content-Length' => 78459784,
        ],
      ],
    ];
    new Settings($settings);

    // Tests need to run with user 1 as access checks prevent entity reference
    // rendering otherwise.
    $this->setCurrentUser(User::load(1));
  }

  /**
   * Tests the file paragraph rendering.
   */
  public function testRendering(): void {
    $uri_en = $this->container->get('file_system')->copy(
      $this->container->get('extension.list.module')->getPath('oe_media') . '/tests/fixtures/sample.pdf',
      'public://test.pdf'
    );
    $pdf_en = File::create(['uri' => $uri_en]);
    $pdf_en->save();

    $local_media = Media::create([
      'bundle' => 'document',
      'name' => 'Local PDF file',
      'oe_media_file_type' => 'local',
      'oe_media_file' => [
        'target_id' => $pdf_en->id(),
      ],
    ]);
    $local_media->save();

    $paragraph = Paragraph::create([
      'type' => 'oe_document',
      'field_oe_media' => [
        'target_id' => $local_media->id(),
      ],
    ]);
    $paragraph->save();

    $html = $this->renderParagraph($paragraph);
    $crawler = new Crawler($html);
    $paragraph_wrapper = $crawler->filter('.paragraph');
    $this->assertCount(1, $paragraph_wrapper);

    $expected = [
      'file' => [
        'title' => 'Local PDF file',
        'language' => 'English',
        'url' => \Drupal::service('file_url_generator')->generateAbsoluteString($uri_en),
        'meta' => '(2.96 KB - PDF)',
        'icon' => 'file-pdf-fill',
      ],
      'translations' => NULL,
      'link_label' => 'Download',
    ];
    $assert = new FilePatternAssert();
    $assert->assertPattern($expected, $paragraph_wrapper->html());

    // Add an Italian translation for the media.
    $uri_it = $this->container->get('file_system')->copy(
      $this->container->get('extension.list.module')->getPath('oe_media') . '/tests/fixtures/sample.pdf',
      'public://test_it.pdf'
    );
    $pdf_it = File::create(['uri' => $uri_it]);
    $pdf_it->save();
    $local_media->addTranslation('it', [
      'name' => 'Italian translation',
      'oe_media_file_type' => 'local',
      'oe_media_file' => [
        'target_id' => $pdf_it->id(),
      ],
    ]);
    $local_media->save();

    $html = $this->renderParagraph($paragraph);
    $crawler = new Crawler($html);
    $paragraph_wrapper = $crawler->filter('.paragraph');
    $this->assertCount(1, $paragraph_wrapper);
    $expected['translations'] = [
      [
        'title' => 'Italian translation',
        'language' => 'Italian',
        'url' => \Drupal::service('file_url_generator')->generateAbsoluteString($uri_it),
        'meta' => '(2.96 KB - PDF)',
      ],
    ];
    $assert->assertPattern($expected, $paragraph_wrapper->html());

    // Add a Spanish translation that points to a remote file.
    $local_media->addTranslation('es', [
      'name' => 'Spanish translation',
      'oe_media_file_type' => 'remote',
      'oe_media_remote_file' => 'http://oe_whitelabel.drupal/spanish-document.txt',
    ]);
    $local_media->save();

    $html = $this->renderParagraph($paragraph);
    $crawler = new Crawler($html);
    $paragraph_wrapper = $crawler->filter('.paragraph');
    $this->assertCount(1, $paragraph_wrapper);
    $expected['translations'][] = [
      'title' => 'Spanish translation',
      'language' => 'Spanish',
      'url' => 'http://oe_whitelabel.drupal/spanish-document.txt',
      'meta' => '(44.13 KB - TXT)',
    ];
    $assert->assertPattern($expected, $paragraph_wrapper->html());

    // Test a remote document as main file, to make sure that the
    // DocumentMediaWrapper class is tested in all scenarios.
    $remote_media = Media::create([
      'bundle' => 'document',
      'name' => 'Remote XLS file',
      'oe_media_file_type' => 'remote',
      'oe_media_remote_file' => 'http://oe_whitelabel.drupal/spreadsheet.xls',
    ]);
    $remote_media->save();

    $paragraph = Paragraph::create([
      'type' => 'oe_document',
      'field_oe_media' => [
        'target_id' => $remote_media->id(),
      ],
    ]);
    $paragraph->save();

    $html = $this->renderParagraph($paragraph);
    $crawler = new Crawler($html);
    $paragraph_wrapper = $crawler->filter('.paragraph');
    $this->assertCount(1, $paragraph_wrapper);

    $expected = [
      'file' => [
        'title' => 'Remote XLS file',
        'language' => 'English',
        'url' => 'http://oe_whitelabel.drupal/spreadsheet.xls',
        'meta' => '(74.83 MB - XLS)',
        'icon' => 'file-excel-fill',
      ],
      'translations' => NULL,
      'link_label' => 'Download',
    ];
    $assert = new FilePatternAssert();
    $assert->assertPattern($expected, $paragraph_wrapper->html());
  }

  /**
   * Tests metadata for the active document and each translation.
   */
  public function testDocumentMetadata(): void {
    $this->config('system.date')->set('timezone.default', 'America/Los_Angeles')->save();
    $media = $this->createMetadataDocument([
      'oe_w_document_description' => 'Stakeholder relations framework.',
      'oe_w_document_reference' => 'EMA/48651/2016',
      'oe_w_document_first_published' => '2022-12-01',
      'oe_w_document_last_updated' => '2023-09-01',
    ]);
    $media->addTranslation('it', [
      'name' => 'Italian framework',
      'oe_media_file_type' => 'local',
      'oe_media_file' => $media->get('oe_media_file')->getValue(),
      'oe_w_document_first_published' => '2022-12-02',
      'oe_w_document_last_updated' => '2023-09-02',
    ]);
    $media->save();
    $paragraph = Paragraph::create(['type' => 'oe_document', 'field_oe_media' => ['target_id' => $media->id()]]);
    $paragraph->save();

    $expected = [
      'file' => [
        'title' => 'Metadata document',
        'language' => 'English',
        'language_code' => 'en',
        'url' => $media->get('oe_media_file')->entity->createFileUrl(FALSE),
        'meta' => '(2.96 KB - PDF)',
        'icon' => 'file-pdf-fill',
        'text' => 'Stakeholder relations framework.',
        'reference_number' => 'EMA/48651/2016',
        'first_published' => '01/12/2022',
        'last_updated' => '01/09/2023',
      ],
      'translations' => [[
        'title' => 'Italian framework',
        'language' => 'Italian',
        'language_code' => 'it',
        'url' => $media->get('oe_media_file')->entity->createFileUrl(FALSE),
        'meta' => '(2.96 KB - PDF)',
        'first_published' => '02/12/2022',
        'last_updated' => '02/09/2023',
      ],
      ],
      'link_label' => 'Download',
    ];
    (new FilePatternAssert())->assertPattern($expected, $this->renderParagraph($paragraph));

    $build = $this->container->get('entity_type.manager')->getViewBuilder('media')->view($media, 'default');
    $this->container->get('renderer')->renderRoot($build);
    self::assertContains('config:core.date_format.oe_whitelabel_document', CacheableMetadata::createFromRenderArray($build)->getCacheTags());

    $cacheability = new CacheableMetadata();
    $metadata = (new DocumentMediaWrapper($media))->getMetadata($cacheability);
    self::assertSame('01/12/2022', $metadata['first_published']);
    self::assertContains('media:' . $media->id(), $cacheability->getCacheTags());
    self::assertContains('config:core.date_format.oe_whitelabel_document', $cacheability->getCacheTags());

    $this->config('core.date_format.oe_whitelabel_document')->set('pattern', 'Y-m-d')->save();
    $this->container->get('entity_type.manager')->getStorage('date_format')->resetCache(['oe_whitelabel_document']);
    $this->container->set('date.formatter', NULL);
    $metadata = (new DocumentMediaWrapper($media))->getMetadata(new CacheableMetadata());
    self::assertSame('2022-12-01', $metadata['first_published']);
  }

  /**
   * Tests optional editor inputs and the idempotent existing-site update.
   */
  public function testDocumentMetadataEditorInputs(): void {
    $media = $this->createMetadataDocument();
    $display = EntityFormDisplay::load('media.document.default');
    $form = $this->container->get('entity.form_builder')->getForm($media);
    $fields = [
      'oe_w_document_description' => 'string_textarea',
      'oe_w_document_reference' => 'string_textfield',
      'oe_w_document_first_published' => 'datetime_default',
      'oe_w_document_last_updated' => 'datetime_default',
    ];
    foreach ($fields as $name => $widget) {
      $field = FieldConfig::load('media.document.' . $name);
      self::assertFalse($field->isRequired());
      self::assertTrue($field->isTranslatable());
      self::assertSame($widget, $display->getComponent($name)['type']);
      self::assertArrayHasKey($name, $form);
    }

    // The existing-site update preserves customised widgets and hidden fields.
    $display->setComponent('name', ['type' => 'string_textfield', 'weight' => 42]);
    $display->removeComponent('oe_w_document_description')->save();
    $this->container->get('module_handler')->loadInclude('oe_whitelabel_helper', 'post_update.php');
    oe_whitelabel_helper_post_update_00006();
    oe_whitelabel_helper_post_update_00006();
    $display = EntityFormDisplay::load('media.document.default');
    self::assertSame(42, $display->getComponent('name')['weight']);
    self::assertNull($display->getComponent('oe_w_document_description'));
  }

  /**
   * Tests the update on a site which does not yet have metadata fields.
   */
  public function testDocumentMetadataUpgrade(): void {
    $media = $this->createMetadataDocument();
    $display = EntityFormDisplay::load('media.document.default');
    $fields = [
      'oe_w_document_description',
      'oe_w_document_reference',
      'oe_w_document_first_published',
      'oe_w_document_last_updated',
    ];
    foreach ($fields as $field) {
      $display->removeComponent($field);
      FieldConfig::load('media.document.' . $field)->delete();
    }
    $display->unsetThirdPartySetting('oe_whitelabel_helper', 'document_metadata_initialized');
    $display->setComponent('name', ['type' => 'string_textfield', 'weight' => 42])->save();
    DateFormat::load('oe_whitelabel_document')->delete();

    $this->container->get('module_handler')->loadInclude('oe_whitelabel_helper', 'post_update.php');
    oe_whitelabel_helper_post_update_00006();

    $display = EntityFormDisplay::load('media.document.default');
    foreach ($fields as $field) {
      self::assertNotNull(FieldConfig::load('media.document.' . $field));
      self::assertNotNull($display->getComponent($field));
    }
    self::assertSame(42, $display->getComponent('name')['weight']);
    $this->container->get('entity_type.manager')->getStorage('media')->resetCache([$media->id()]);
    $media = Media::load($media->id());
    $metadata = (new DocumentMediaWrapper($media))->getMetadata(new CacheableMetadata());
    self::assertSame(['text' => '', 'reference_number' => '', 'first_published' => '', 'last_updated' => ''], $metadata);
  }

  /**
   * Tests that descriptions are rendered as text rather than executable markup.
   */
  public function testDocumentMetadataEscaping(): void {
    $description = '<script>alert("description")</script>';
    $media = $this->createMetadataDocument(['oe_w_document_description' => $description]);
    $paragraph = Paragraph::create(['type' => 'oe_document', 'field_oe_media' => ['target_id' => $media->id()]]);
    $paragraph->save();
    $crawler = new Crawler($this->renderParagraph($paragraph));
    self::assertSame($description, $crawler->filter('.bcl-file p.mb-3')->text());
    self::assertCount(0, $crawler->filter('.bcl-file script'));
  }

  /**
   * Creates a local document with optional metadata.
   *
   * @param array $values
   *   Optional media field values.
   *
   * @return \Drupal\media\MediaInterface
   *   The saved document media entity.
   */
  private function createMetadataDocument(array $values = []): MediaInterface {
    $uri = $this->container->get('file_system')->copy(
      $this->container->get('extension.list.module')->getPath('oe_media') . '/tests/fixtures/sample.pdf',
      'public://metadata.pdf',
    );
    $file = File::create(['uri' => $uri]);
    $file->save();
    $media = Media::create($values + [
      'bundle' => 'document',
      'name' => 'Metadata document',
      'oe_media_file_type' => 'local',
      'oe_media_file' => ['target_id' => $file->id()],
    ]);
    $media->save();
    return $media;
  }

}
