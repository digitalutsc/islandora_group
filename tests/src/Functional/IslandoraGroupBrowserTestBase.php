<?php

namespace Drupal\Tests\islandora_group\Functional;

use Drupal\Core\Entity\EntityInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\group\PermissionScopeInterface;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\islandora_group\Traits\IslandoraGroupTestTrait;

/**
 * Base class for islandora_group browser tests.
 */
abstract class IslandoraGroupBrowserTestBase extends BrowserTestBase {

  use IslandoraGroupTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'islandora_group',
    'gnode',
    'groupmedia',
    'group',
    'field_permissions',
    'node',
    'media',
    'media_test_source',
    'taxonomy',
    'block',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The minimal profile, so no body field or other content types get in.
   *
   * @var string
   */
  protected $profile = 'minimal';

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
   * The entity type manager, for GroupTestTrait.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * A site administrator who can use the access control forms.
   *
   * @var \Drupal\user\UserInterface
   */
  protected $admin;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->setUpAccessControl();
    $this->drupalPlaceBlock('local_tasks_block');
    $this->drupalPlaceBlock('page_title_block');
    $this->admin = $this->drupalCreateUser([
      'administer site configuration',
      'access administration pages',
      'access content',
      'bypass node access',
      'view media',
      'administer media',
      'administer group',
    ]);

    // As on the sites, the administrator role administers every group (an
    // outsider admin group role), so grouped content stays visible to them.
    $role = $this->drupalCreateRole([]);
    $this->createGroupRole([
      'group_type' => $this->groupType->id(),
      'scope' => PermissionScopeInterface::OUTSIDER_ID,
      'global_role' => $role,
      'admin' => TRUE,
    ]);
    $this->admin->addRole($role);
    $this->admin->save();
  }

  /**
   * Adds the Islandora fields used for media, members and models.
   *
   * Field_media (media of the item), field_member_of (parent items) and
   * field_model (a term; "Collection" makes the item a collection).
   */
  protected function addIslandoraFields(): void {
    $fields = [
      'field_media' => ['media', 'default:media', ['document' => 'document']],
      'field_member_of' => ['node', 'default:node', NULL],
      'field_model' => [
        'taxonomy_term',
        'default:taxonomy_term',
        ['islandora_models' => 'islandora_models'],
      ],
    ];
    Vocabulary::create(['vid' => 'islandora_models', 'name' => 'Models'])
      ->save();
    foreach ($fields as $name => [$target_type, $handler, $bundles]) {
      FieldStorageConfig::create([
        'field_name' => $name,
        'entity_type' => 'node',
        'type' => 'entity_reference',
        'cardinality' => $name === 'field_model' ? 1 : -1,
        'settings' => ['target_type' => $target_type],
      ])->save();
      FieldConfig::create([
        'field_name' => $name,
        'entity_type' => 'node',
        'bundle' => 'islandora_object',
        'label' => $name,
        'settings' => [
          'handler' => $handler,
          'handler_settings' => ['target_bundles' => $bundles],
        ],
      ])->save();
    }
  }

  /**
   * Returns the ID of a model term, creating it if needed.
   *
   * @param string $name
   *   The model name, e.g. "Collection".
   *
   * @return int|string
   *   The term ID.
   */
  protected function modelId(string $name) {
    $terms = $this->entityTypeManager()->getStorage('taxonomy_term')
      ->loadByProperties(['vid' => 'islandora_models', 'name' => $name]);
    if ($terms) {
      return reset($terms)->id();
    }
    $term = Term::create(['vid' => 'islandora_models', 'name' => $name]);
    $term->save();
    return $term->id();
  }

  /**
   * Reloads a node or media item from storage.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity.
   *
   * @return \Drupal\Core\Entity\EntityInterface
   *   The fresh entity.
   */
  protected function reload(EntityInterface $entity): EntityInterface {
    $storage = $this->entityTypeManager()
      ->getStorage($entity->getEntityTypeId());
    $storage->resetCache([$entity->id()]);
    return $storage->load($entity->id());
  }

  /**
   * Opens a node's access control form and submits it.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   * @param string[] $group_names
   *   The groups to select.
   * @param array $edit
   *   (optional) Other form values.
   */
  protected function applyNodeAccessControl(NodeInterface $node, array $group_names, array $edit = []): void {
    $this->drupalGet('node/' . $node->id() . '/access-control');
    $this->assertSession()->statusCodeEquals(200);
    $groups = $this->entityTypeManager()->getStorage('group')->loadMultiple();
    foreach ($groups as $group) {
      $name = 'access-control[node][access-control][' . $this->termId($group->label()) . ']';
      $edit[$name] = in_array($group->label(), $group_names);
    }
    $this->submitForm($edit, 'Apply');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Access control applied successfully.');
  }

}
