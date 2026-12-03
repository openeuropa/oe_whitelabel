<?php

declare(strict_types=1);

namespace Drupal\oe_whitelabel_helper\Plugin\Field\FieldFormatter;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem;
use Drupal\file\FileInterface;
use Drupal\media\Entity\Media;
use Drupal\media\Plugin\media\Source\Image;
use Drupal\media_avportal\Plugin\media\Source\MediaAvPortalPhotoSource;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders a featured media image, with the image data for patterns.
 *
 * @FieldFormatter(
 *   id = "oe_whitelabel_helper_oefeaturedmedia_imageobjectvalue",
 *   label = @Translation("ImageValueObject for pattern"),
 *   description = @Translation("Render the image, also usable as {src,alt,width,height} in a pattern."),
 *   field_types = {
 *     "oe_featured_media"
 *   }
 * )
 */
class FeaturedMediaImageValueObjectFormatter extends FeaturedMediaFormatterBase {

  use PatternImageElementTrait;

  /**
   * The entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode = NULL) {
    $elements = [];
    $image_style = NULL;
    if ($this->getSetting('image_style')) {
      $image_style = $this->entityTypeManager->getStorage('image_style')->load($this->getSetting('image_style'));
    }

    foreach ($items as $delta => $item) {
      $media = $item->get('target_id')->getValue() ? Media::load($item->get('target_id')->getValue()) : NULL;
      if (!$media) {
        continue;
      }
      $media = $this->entityRepository->getTranslationFromContext($media, $langcode);

      // Only image based media, with a thumbnail file.
      $source = $media->getSource();
      if (!($source instanceof MediaAvPortalPhotoSource || $source instanceof Image)) {
        continue;
      }
      $thumbnail = $media->hasField('thumbnail') ? $media->get('thumbnail')->first() : NULL;
      if (!$thumbnail || !$thumbnail->entity instanceof FileInterface) {
        continue;
      }

      $width = $thumbnail->width ? (int) $thumbnail->width : NULL;
      $height = $thumbnail->height ? (int) $thumbnail->height : NULL;
      $elements[$delta] = $this->buildPatternImageElement($thumbnail->entity, (string) ($thumbnail->alt ?? ''), $width, $height, $image_style);
      CacheableMetadata::createFromRenderArray($elements[$delta])
        ->addCacheableDependency($media)
        ->applyTo($elements[$delta]);
    }

    return $elements;
  }

  /**
   * Avoid loading unsaved entities.
   */
  protected function needsEntityLoad(EntityReferenceItem $item) {
    return !$item->hasNewEntity();
  }

}
