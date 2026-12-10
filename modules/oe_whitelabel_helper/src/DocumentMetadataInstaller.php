<?php

declare(strict_types=1);

namespace Drupal\oe_whitelabel_helper;

use Drupal\Core\Config\FileStorage;
use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Datetime\Entity\DateFormat;
use Drupal\field\Entity\FieldConfig;
use Drupal\media\Entity\MediaType;
use Drupal\oe_bootstrap_theme\ConfigImporter;

/**
 * Installs optional document metadata and adds widgets to the document form.
 */
final class DocumentMetadataInstaller {

  /**
   * Installs missing configuration while preserving existing customisations.
   */
  public static function install(): void {
    if (!\Drupal::moduleHandler()->moduleExists('oe_media') || !\Drupal::moduleHandler()->moduleExists('datetime') || !MediaType::load('document')) {
      return;
    }

    if (!DateFormat::load('oe_whitelabel_document')) {
      ConfigImporter::importSingle('module', 'oe_whitelabel_helper', '/config/install', 'core.date_format.oe_whitelabel_document');
    }

    $path = \Drupal::service('extension.list.module')->getPath('oe_whitelabel_helper');
    \Drupal::service('config.installer')->installOptionalConfig(new FileStorage($path . '/config/optional'));

    $display = EntityFormDisplay::load('media.document.default');
    if (!$display) {
      return;
    }
    $initialized = $display->getThirdPartySetting('oe_whitelabel_helper', 'document_metadata_initialized', FALSE);
    $hidden = $display->get('hidden') ?? [];
    $widgets = [
      'oe_w_document_description' => 'string_textarea',
      'oe_w_document_reference' => 'string_textfield',
      'oe_w_document_first_published' => 'datetime_default',
      'oe_w_document_last_updated' => 'datetime_default',
    ];
    $changed = FALSE;
    $weight = $display->getHighestWeight();
    foreach ($widgets as $field => $widget) {
      if (!FieldConfig::load('media.document.' . $field) || $display->getComponent($field) || ($initialized && isset($hidden[$field]))) {
        continue;
      }
      $display->setComponent($field, ['type' => $widget, 'weight' => ++$weight]);
      $changed = TRUE;
    }
    if ($changed || !$initialized) {
      // Drupal initially hides new fields until widgets are configured.
      $display->setThirdPartySetting('oe_whitelabel_helper', 'document_metadata_initialized', TRUE)->save();
    }
  }

}
