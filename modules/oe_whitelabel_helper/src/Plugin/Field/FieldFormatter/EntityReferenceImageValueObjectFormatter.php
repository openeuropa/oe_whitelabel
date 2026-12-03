<?php

declare(strict_types=1);

namespace Drupal\oe_whitelabel_helper\Plugin\Field\FieldFormatter;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\EntityReferenceFieldItemListInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\file\Plugin\Field\FieldType\FileItem;
use Drupal\image\Plugin\Field\FieldFormatter\ImageFormatterBase;
use Drupal\media\MediaInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders a media image, with the image data for patterns in #pattern_image.
 *
 * @FieldFormatter(
 *   id = "oe_whitelabel_helper_entityreference_imageobjectvalue",
 *   label = @Translation("ImageValueObject for pattern"),
 *   description = @Translation("Render the image, also usable as {src,alt,width,height} in a pattern."),
 *   field_types = {
 *     "entity_reference"
 *   }
 * )
 */
class EntityReferenceImageValueObjectFormatter extends ImageFormatterBase implements ContainerFactoryPluginInterface {

  use PatternImageElementTrait;

  /**
   * The file URL generator.
   */
  protected FileUrlGeneratorInterface $fileUrlGenerator;

  /**
   * The entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->fileUrlGenerator = $container->get('file_url_generator');
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public static function defaultSettings() {
    return [
      'image_style' => '',
    ] + parent::defaultSettings();
  }

  /**
   * {@inheritdoc}
   */
  public function settingsForm(array $form, FormStateInterface $form_state) {
    $image_styles = image_style_options(FALSE);
    return [
      'image_style' => [
        '#title' => $this->t('Image style'),
        '#type' => 'select',
        '#default_value' => $this->getSetting('image_style'),
        '#empty_option' => $this->t('None (original image)'),
        '#options' => $image_styles,
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function settingsSummary() {
    $summary = [];

    $image_styles = image_style_options(FALSE);
    // Unset possible 'No defined styles' option.
    unset($image_styles['']);
    // Styles could be lost because of enabled/disabled modules that defines
    // their styles in code.
    $image_style_setting = $this->getSetting('image_style');
    if (isset($image_styles[$image_style_setting])) {
      $summary[] = $this->t('URL for Image style: @style', ['@style' => $image_styles[$image_style_setting]]);
    }
    else {
      $summary[] = $this->t('Original image');
    }

    return $summary;
  }

  /**
   * {@inheritdoc}
   */
  public function calculateDependencies() {
    $dependencies = parent::calculateDependencies();
    $style_id = $this->getSetting('image_style');
    if ($style_id && $style = $this->entityTypeManager->getStorage('image_style')->load($style_id)) {
      $dependencies[$style->getConfigDependencyKey()][] = $style->getConfigDependencyName();
    }

    return $dependencies;
  }

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode) {
    assert($items instanceof EntityReferenceFieldItemListInterface);
    $elements = [];
    $image_style = NULL;
    if ($this->getSetting('image_style')) {
      $image_style = $this->entityTypeManager->getStorage('image_style')->load($this->getSetting('image_style'));
    }

    /** @var \Drupal\media\MediaInterface $media */
    foreach ($this->getEntitiesToView($items, $langcode) as $delta => $media) {
      $file_item = $this->getFileItem($media);
      if (!$file_item?->entity) {
        continue;
      }

      $width = isset($file_item->width) ? (int) $file_item->width : NULL;
      $height = isset($file_item->height) ? (int) $file_item->height : NULL;
      $elements[$delta] = $this->buildPatternImageElement($file_item->entity, (string) ($file_item->alt ?? ''), $width, $height, $image_style);
      CacheableMetadata::createFromRenderArray($elements[$delta])
        ->addCacheableDependency($media)
        ->applyTo($elements[$delta]);
    }

    return $elements;
  }

  /**
   * Gets the file item of a media: its source field, else the first file field.
   *
   * @param \Drupal\media\MediaInterface $media
   *   The media.
   *
   * @return \Drupal\file\Plugin\Field\FieldType\FileItem|null
   *   The file item, or NULL if the media has none.
   */
  protected function getFileItem(MediaInterface $media): ?FileItem {
    $field_names = [$media->getSource()->getConfiguration()['source_field'] ?? ''];
    foreach ($media->getFieldDefinitions() as $field_name => $field_definition) {
      if (in_array($field_definition->getType(), ['file', 'image'], TRUE)) {
        $field_names[] = $field_name;
      }
    }

    foreach ($field_names as $field_name) {
      if ($field_name && $media->hasField($field_name) && $media->get($field_name)->first() instanceof FileItem) {
        return $media->get($field_name)->first();
      }
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   *
   * Only manage Media.
   */
  public static function isApplicable(FieldDefinitionInterface $field_definition) {
    return ($field_definition->getFieldStorageDefinition()->getSetting('target_type') == 'media');
  }

  /**
   * {@inheritdoc}
   *
   * One step back to have both image and file ER plugins extend this, because
   * EntityReferenceItem::isDisplayed() doesn't exist, except for ImageItem
   * which is always TRUE anyway for type image and file ER.
   */
  protected function needsEntityLoad(EntityReferenceItem $item) {
    return !$item->hasNewEntity();
  }

}
