<?php

namespace Drupal\Tests\islandora_group\Kernel;

use Drupal\KernelTests\Core\Entity\EntityKernelTestBase;
use Drupal\Tests\islandora_group\Traits\IslandoraGroupTestTrait;

/**
 * Base class for islandora_group kernel tests.
 */
abstract class IslandoraGroupKernelTestBase extends EntityKernelTestBase {

  use IslandoraGroupTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'entity',
    'flexible_permissions',
    'options',
    'group',
    'gnode',
    'groupmedia',
    'node',
    'file',
    'image',
    'media',
    'media_test_source',
    'taxonomy',
    'islandora_group',
  ];

  /**
   * The module's settings have no schema.
   *
   * Islandora_group.config keys its top level by group type ID, which a
   * config schema mapping can't describe.
   *
   * @var bool
   */
  // phpcs:ignore -- Do not disable strict config schema checking in tests.
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('node');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('group');
    $this->installEntitySchema('group_relationship');
    $this->installEntitySchema('group_config_wrapper');
    $this->installSchema('node', ['node_access']);
    $this->installSchema('file', ['file_usage']);
    $this->installConfig([
      'system',
      'field',
      'file',
      'image',
      'media',
      'node',
      'taxonomy',
      'group',
      'islandora_group',
    ]);

    $this->setUpAccessControl();

    // Make sure we do not use user 1.
    $this->createUser();
    $this->setCurrentUser($this->createUser());
  }

}
