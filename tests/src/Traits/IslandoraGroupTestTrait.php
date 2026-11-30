<?php

namespace Drupal\Tests\islandora_group\Traits;

use Drupal\Core\Entity\EntityInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\group\Entity\GroupInterface;
use Drupal\group\Entity\GroupRelationship;
use Drupal\group\Entity\GroupTypeInterface;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\media\MediaTypeInterface;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Tests\group\Traits\GroupTestTrait;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;

/**
 * Sets up access control with groups like the sites that use the module.
 *
 * An "islandora_object" content type and a "document" media type, each with
 * a field_access_terms field that references the "islandora_access"
 * vocabulary, and a group type whose groups get a term of the same name in
 * that vocabulary.
 */
trait IslandoraGroupTestTrait {

  use GroupTestTrait;
  use MediaTypeCreationTrait;

  /**
   * The group type whose groups control access.
   *
   * @var \Drupal\group\Entity\GroupTypeInterface
   */
  protected $groupType;

  /**
   * The media type with an access control field.
   *
   * @var \Drupal\media\MediaTypeInterface
   */
  protected $mediaType;

  /**
   * Creates the content type, media type, group type and module settings.
   */
  protected function setUpAccessControl(): void {
    // The module's optional config provides the vocabulary.
    $this->assertNotNull(Vocabulary::load('islandora_access'));

    NodeType::create([
      'type' => 'islandora_object',
      'name' => 'Repository Item',
    ])->save();
    $this->addAccessField('node', 'islandora_object');

    $this->mediaType = $this->createMediaType('test', ['id' => 'document']);
    $this->addAccessField('media', 'document');

    $this->groupType = $this->createAccessGroupType('islandora_access');

    $this->config('islandora_group.config')
      ->set('islandora_access', 'islandora_access')
      ->set('node-type-access-fields', ['islandora_object' => 'field_access_terms'])
      ->set('media-type-access-fields', ['document' => 'field_access_terms'])
      ->save();
  }

  /**
   * Adds field_access_terms to a bundle, creating the storage if needed.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $bundle
   *   The bundle.
   */
  protected function addAccessField(string $entity_type_id, string $bundle): void {
    if (!FieldStorageConfig::loadByName($entity_type_id, 'field_access_terms')) {
      FieldStorageConfig::create([
        'field_name' => 'field_access_terms',
        'entity_type' => $entity_type_id,
        'type' => 'entity_reference',
        'cardinality' => -1,
        'settings' => ['target_type' => 'taxonomy_term'],
      ])->save();
    }
    FieldConfig::create([
      'field_name' => 'field_access_terms',
      'entity_type' => $entity_type_id,
      'bundle' => $bundle,
      'label' => 'Access Terms',
      'settings' => [
        'handler' => 'default:taxonomy_term',
        'handler_settings' => [
          'target_bundles' => ['islandora_access' => 'islandora_access'],
        ],
      ],
    ])->save();
  }

  /**
   * Creates a group type with the node and media relations installed.
   *
   * @param string $id
   *   The group type ID.
   *
   * @return \Drupal\group\Entity\GroupTypeInterface
   *   The group type.
   */
  protected function createAccessGroupType(string $id): GroupTypeInterface {
    $group_type = $this->createGroupType([
      'id' => $id,
      'label' => $id,
      'creator_membership' => FALSE,
    ]);
    $storage = $this->entityTypeManager()->getStorage('group_relationship_type');
    $storage->createFromPlugin($group_type, 'group_node:islandora_object')
      ->save();
    $storage->createFromPlugin($group_type, 'group_media:document')->save();
    return $group_type;
  }

  /**
   * Creates a group of the access group type.
   *
   * @param string $label
   *   The group name.
   *
   * @return \Drupal\group\Entity\GroupInterface
   *   The group.
   */
  protected function createAccessGroup(string $label): GroupInterface {
    return $this->createGroup([
      'type' => $this->groupType->id(),
      'label' => $label,
    ]);
  }

  /**
   * Loads the access terms with a name.
   *
   * @param string $name
   *   The term name.
   *
   * @return \Drupal\taxonomy\TermInterface[]
   *   The terms in islandora_access with that name.
   */
  protected function loadTerms(string $name): array {
    return $this->entityTypeManager()->getStorage('taxonomy_term')
      ->loadByProperties(['vid' => 'islandora_access', 'name' => $name]);
  }

  /**
   * Returns the ID of the only access term with a name.
   *
   * @param string $name
   *   The term name.
   *
   * @return int|string
   *   The term ID.
   */
  protected function termId(string $name) {
    $terms = $this->loadTerms($name);
    $this->assertCount(1, $terms, "One access term named $name.");
    return reset($terms)->id();
  }

  /**
   * Creates an access term that no group is named after.
   *
   * @param string $name
   *   The term name.
   *
   * @return int|string
   *   The term ID.
   */
  protected function createOrphanTerm(string $name) {
    $term = Term::create(['vid' => 'islandora_access', 'name' => $name]);
    $term->save();
    return $term->id();
  }

  /**
   * Creates a repository item tagged with access terms.
   *
   * @param string[] $group_names
   *   Names of the access terms to tag it with.
   * @param string $bundle
   *   (optional) The content type.
   *
   * @return \Drupal\node\NodeInterface
   *   The saved node.
   */
  protected function createObject(array $group_names = [], string $bundle = 'islandora_object'): NodeInterface {
    $values = ['type' => $bundle, 'title' => $this->randomMachineName()];
    if ($group_names) {
      $values['field_access_terms'] = $this->termIds($group_names);
    }
    $node = Node::create($values);
    $node->save();
    return $node;
  }

  /**
   * Creates a media item tagged with access terms.
   *
   * @param string[] $group_names
   *   Names of the access terms to tag it with.
   * @param string $bundle
   *   (optional) The media type.
   *
   * @return \Drupal\media\MediaInterface
   *   The saved media item.
   */
  protected function createMediaItem(array $group_names = [], string $bundle = 'document'): MediaInterface {
    $values = [
      'bundle' => $bundle,
      'name' => $this->randomMachineName(),
    ];
    if ($group_names) {
      $values['field_access_terms'] = $this->termIds($group_names);
    }
    $media = Media::create($values);
    $media->save();
    return $media;
  }

  /**
   * Re-tags an entity with access terms and saves it.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The node or media item.
   * @param string[] $group_names
   *   Names of the access terms to tag it with.
   *
   * @return \Drupal\Core\Entity\EntityInterface
   *   The entity, freshly loaded after saving.
   */
  protected function retag(EntityInterface $entity, array $group_names): EntityInterface {
    $storage = $this->entityTypeManager()->getStorage($entity->getEntityTypeId());
    $entity = $storage->load($entity->id());
    $entity->set('field_access_terms', $this->termIds($group_names));
    $entity->save();
    $storage->resetCache([$entity->id()]);
    return $storage->load($entity->id());
  }

  /**
   * Maps access term names to entity reference values.
   *
   * @param string[] $names
   *   The term names.
   *
   * @return array
   *   Field values.
   */
  protected function termIds(array $names): array {
    $values = [];
    foreach ($names as $name) {
      $values[] = ['target_id' => $this->termId($name)];
    }
    return $values;
  }

  /**
   * Returns the names of the groups an entity belongs to, one per relation.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The node or media item.
   *
   * @return string[]
   *   Group labels, sorted; a label appears once per relationship.
   */
  protected function groupNames(EntityInterface $entity): array {
    $this->entityTypeManager()->getStorage('group_relationship')->resetCache();
    $names = [];
    foreach (GroupRelationship::loadByEntity($entity) as $relationship) {
      $names[] = $relationship->getGroup()->label();
    }
    sort($names);
    return $names;
  }

  /**
   * Asserts the groups an entity is in, one entry per relationship.
   *
   * @param string[] $expected
   *   The expected group names, sorted.
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The node or media item.
   */
  protected function assertGroups(array $expected, EntityInterface $entity): void {
    $actual = $this->groupNames($entity);
    $this->assertSame($expected, $actual, sprintf('In groups [%s], expected [%s].', implode(', ', $actual), implode(', ', $expected)));
  }

  /**
   * Asserts the access terms on an entity.
   *
   * @param string[] $expected
   *   The expected term names, sorted.
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The node or media item.
   */
  protected function assertTerms(array $expected, EntityInterface $entity): void {
    $actual = $this->termNames($entity);
    $this->assertSame($expected, $actual, sprintf('Tagged [%s], expected [%s].', implode(', ', $actual), implode(', ', $expected)));
  }

  /**
   * Returns the names of the access terms on an entity.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The node or media item.
   *
   * @return string[]
   *   Term names, sorted.
   */
  protected function termNames(EntityInterface $entity): array {
    $storage = $this->entityTypeManager()->getStorage($entity->getEntityTypeId());
    $storage->resetCache([$entity->id()]);
    $names = [];
    foreach ($storage->load($entity->id())->get('field_access_terms')->referencedEntities() as $term) {
      $names[] = $term->label();
    }
    sort($names);
    return $names;
  }

  /**
   * Creates a second media type, optionally with an access field.
   *
   * @param string $id
   *   The media type ID.
   * @param bool $access_field
   *   Whether to add and configure field_access_terms.
   *
   * @return \Drupal\media\MediaTypeInterface
   *   The media type.
   */
  protected function createOtherMediaType(string $id, bool $access_field): MediaTypeInterface {
    $media_type = $this->createMediaType('test', ['id' => $id]);
    if ($access_field) {
      $this->addAccessField('media', $id);
      $config = $this->config('islandora_group.config');
      $fields = $config->get('media-type-access-fields');
      $fields[$id] = 'field_access_terms';
      $config->set('media-type-access-fields', $fields)->save();
    }
    return $media_type;
  }

}
