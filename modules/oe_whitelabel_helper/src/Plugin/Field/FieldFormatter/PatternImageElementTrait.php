<?php

declare(strict_types=1);

namespace Drupal\oe_whitelabel_helper\Plugin\Field\FieldFormatter;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\file\FileInterface;
use Drupal\image\ImageStyleInterface;

/**
 * Builds an image render array that patterns can also use as {src, alt}.
 *
 * The data is in #pattern_image, see oe_whitelabel_helper_preprocess().
 * Needs a $fileUrlGenerator property.
 */
trait PatternImageElementTrait {

  /**
   * Builds the image render array of a file.
   *
   * @param \Drupal\file\FileInterface $file
   *   The image file.
   * @param string $alt
   *   The alternative text.
   * @param int|null $width
   *   The width of the original image, if known.
   * @param int|null $height
   *   The height of the original image, if known.
   * @param \Drupal\image\ImageStyleInterface|null $image_style
   *   The image style, or NULL for the original image.
   *
   * @return array
   *   The render array, with the pattern data in #pattern_image.
   */
  protected function buildPatternImageElement(FileInterface $file, string $alt, ?int $width, ?int $height, ?ImageStyleInterface $image_style): array {
    $uri = $file->getFileUri();
    $image_style = $file->getMimeType() !== 'image/svg+xml' ? $image_style : NULL;

    // A normal image render array: the field displays everywhere.
    $element = [
      '#theme' => $image_style ? 'image_style' : 'image',
      '#uri' => $uri,
      '#alt' => $alt,
      '#width' => $width,
      '#height' => $height,
    ];

    // The same image as data, for patterns that expect {src, alt}.
    $pattern_image = [
      'src' => $image_style ? $this->fileUrlGenerator->transformRelative($image_style->buildUrl($uri)) : $this->fileUrlGenerator->generateString($uri),
      'alt' => $alt,
    ];
    if ($width && $height) {
      $dimensions = ['width' => $width, 'height' => $height];
      $image_style?->transformDimensions($dimensions, $uri);
      $pattern_image += $dimensions;
    }
    $element['#pattern_image'] = $pattern_image;

    $cacheability = CacheableMetadata::createFromObject($file);
    if ($image_style) {
      $element['#style_name'] = $image_style->id();
      $cacheability->addCacheableDependency($image_style);
    }
    $cacheability->applyTo($element);

    return $element;
  }

}
