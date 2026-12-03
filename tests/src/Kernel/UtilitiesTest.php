<?php

namespace Drupal\Tests\islandora_group\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\islandora_group\Utilities;
use Drupal\node\Entity\Node;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the helpers in Utilities that the forms and batches use.
 *
 * @group islandora_group
 */
#[RunTestsInSeparateProcesses]
class UtilitiesTest extends IslandoraGroupKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->createAccessGroup('Alpha');
    $this->createAccessGroup('Beta');
    $this->setCurrentUser($this->createUser(['administer group']));
  }

  /**
   * The access field lookups read the module's settings per bundle.
   */
  public function testAccessControlFieldLookup(): void {
    $node = $this->createObject();
    $media = $this->createMediaItem();
    $this->assertSame('field_access_terms', Utilities::getAccessControlFieldinNode($node));
    $this->assertSame('field_access_terms', Utilities::getAccessControlFieldinMedia($media));

    $this->createOtherMediaType('audio', FALSE);
    $this->assertNull(Utilities::getAccessControlFieldinMedia($this->createMediaItem([], 'audio')));
  }

  /**
   * The batch operation for a node replaces its terms and groups.
   */
  public function testTaggingFieldAccessTermsNode(): void {
    $node = $this->createObject(['Alpha']);

    Utilities::taggingFieldAccessTermsNode($node->id(), $this->termIds(['Beta']));
    $this->assertTerms(['Beta'], $node);
    $this->assertGroups(['Beta'], $node);

    Utilities::taggingFieldAccessTermsNode($node->id(), $this->termIds(['Alpha', 'Beta']));
    $this->assertTerms(['Alpha', 'Beta'], $node);
    $this->assertGroups(['Alpha', 'Beta'], $node);

    Utilities::taggingFieldAccessTermsNode($node->id(), []);
    $this->assertTerms([], $node);
    $this->assertGroups([], $node);
  }

  /**
   * The batch operation for a media item replaces its terms and groups.
   */
  public function testTaggingFieldAccessTermMedia(): void {
    $media = $this->createMediaItem(['Alpha']);

    Utilities::taggingFieldAccessTermMedia($media, $this->termIds(['Beta']));
    $this->assertTerms(['Beta'], $media);
    $this->assertGroups(['Beta'], $media);

    Utilities::taggingFieldAccessTermMedia($media, $this->termIds(['Alpha', 'Beta']));
    $this->assertTerms(['Alpha', 'Beta'], $media);
    $this->assertGroups(['Alpha', 'Beta'], $media);

    Utilities::taggingFieldAccessTermMedia($media, []);
    $this->assertTerms([], $media);
    $this->assertGroups([], $media);
  }

  /**
   * A media item gets the terms and groups of its parent node.
   */
  public function testAddingMediaOfIslandoraObjectToGroup(): void {
    $node = $this->createObject(['Alpha', 'Beta']);
    $media = $this->createMediaItem();

    Utilities::adding_media_of_islandora_object_to_group($node, $media);
    $this->assertTerms(['Alpha', 'Beta'], $media);
    $this->assertGroups(['Alpha', 'Beta'], $media);

    // Without a parent node, the media keeps its own terms.
    $media = $this->retag($media, ['Beta']);
    Utilities::adding_media_of_islandora_object_to_group(NULL, $media);
    $this->assertGroups(['Beta'], $media);
  }

  /**
   * Removing a group's term leaves the other terms in place.
   */
  public function testClearTermInFieldAccessTerms(): void {
    $node = $this->createObject(['Alpha', 'Beta']);
    Utilities::clear_term_in_field_access_terms($node, 'Alpha');
    $this->assertTerms(['Beta'], $node);

    $media = $this->createMediaItem(['Alpha', 'Beta']);
    Utilities::clear_term_in_field_access_terms($media, 'Beta');
    $this->assertTerms(['Alpha'], $media);
  }

  /**
   * A reference to a deleted term doesn't make the wrong term go.
   *
   * Deleting a group deletes its term, but content keeps the reference.
   */
  public function testClearTermWithDeletedTermReference(): void {
    $this->createAccessGroup('Gone');
    $node = $this->createObject(['Gone', 'Alpha', 'Beta']);
    $groups = $this->entityTypeManager->getStorage('group')
      ->loadByProperties(['label' => 'Gone']);
    reset($groups)->delete();
    $node = Node::load($node->id());

    Utilities::clear_term_in_field_access_terms($node, 'Alpha');
    $this->assertTerms(['Beta'], $node);
  }

  /**
   * The group lists name the groups an entity is in, whoever asks.
   *
   * Group_solr indexes this list for search access control, during cron or
   * when an editor saves, so it must not depend on the current user.
   */
  public function testGetGroupsByEntity(): void {
    $node = $this->createObject(['Alpha', 'Beta']);
    $media = $this->createMediaItem(['Beta']);
    foreach ([$this->createUser(['administer group']), $this->createUser()] as $account) {
      $this->setCurrentUser($account);
      $groups = Utilities::getGroupsByNode($node->id());
      sort($groups);
      $this->assertSame(['Alpha', 'Beta'], $groups, 'Node groups: ' . implode(', ', $groups));
      $groups = array_values(Utilities::getGroupsByMedia($media->id()));
      $this->assertSame(['Beta'], $groups, 'Media groups: ' . implode(', ', $groups));
    }
  }

  /**
   * The group lists skip relationships whose content was deleted.
   *
   * Relationships of every type share the entity_id column, so a leftover
   * relationship of a deleted media item can have the ID of a live node.
   * Loading its entity gives NULL, which used to end the request (and the
   * group_solr indexing run) with an error.
   */
  public function testGetGroupsSkipsStaleRelationships(): void {
    // Unrelated nodes first, so node IDs run ahead of media IDs.
    $this->createObject();
    $this->createObject();
    $this->createObject();
    $node = $this->createObject(['Alpha']);
    $media = $this->createMediaItem(['Alpha']);
    $moved_media = $this->createMediaItem(['Beta']);
    $gone_media = $this->createMediaItem(['Beta']);
    $gone_node = $this->createObject(['Beta']);
    $db = \Drupal::database();

    // Delete three items without their hooks, so their relationships stay.
    foreach ([$moved_media, $gone_media] as $item) {
      foreach (['media', 'media_field_data'] as $table) {
        $db->delete($table)->condition('mid', $item->id())->execute();
      }
    }
    foreach (['node', 'node_field_data'] as $table) {
      $db->delete($table)->condition('nid', $gone_node->id())->execute();
    }
    // A leftover media relationship with the ID of a live node.
    $this->assertNull(\Drupal::entityTypeManager()->getStorage('media')->load($node->id()));
    $db->update('group_relationship_field_data')
      ->fields(['entity_id' => $node->id()])
      ->condition('entity_id', $moved_media->id())
      ->condition('plugin_id', 'group_media:%', 'LIKE')
      ->execute();
    foreach (['node', 'media', 'group_relationship'] as $type) {
      \Drupal::entityTypeManager()->getStorage($type)->resetCache();
    }

    $this->assertSame(['Alpha'], array_values(Utilities::getGroupsByNode($node->id())));
    $this->assertSame(['Alpha'], array_values(Utilities::getGroupsByMedia($media->id())));
    $this->assertSame([], Utilities::getGroupsByNode($gone_node->id()));
    $this->assertSame([], Utilities::getGroupsByMedia($gone_media->id()));
  }

  /**
   * The access term options list terms that name a group.
   */
  public function testIslandoraAccessTerms(): void {
    $this->createOrphanTerm('Nobody');
    $expected = [$this->termId('Alpha'), $this->termId('Beta')];
    $options = Utilities::getIslandoraAccessTermsinTable();
    $this->assertEquals($expected, array_keys($options));
    $this->assertSame('Alpha', $options[$this->termId('Alpha')]['group_name']);
    $this->assertEquals($expected, array_keys(Utilities::getIslandoraAccessTerms()));
  }

  /**
   * Members whose account no longer exists are left out of the members list.
   *
   * The access control forms list each group's members. A membership whose
   * account was removed without its hooks (directly in the database, or a
   * database copied without its accounts) loads no user, which used to end
   * the forms with "Call to a member function getAccountName() on null".
   */
  public function testGroupMembersWithoutAccount(): void {
    $group = $this->entityTypeManager()->getStorage('group')->loadByProperties(['label' => 'Alpha']);
    $group = reset($group);
    $kept = $this->createUser([], 'kept_member');
    $gone = $this->createUser([], 'gone_member');
    $group->addMember($kept);
    $group->addMember($gone);
    $db = \Drupal::database();
    foreach (['users', 'users_field_data'] as $table) {
      $db->delete($table)->condition('uid', $gone->id())->execute();
    }
    foreach (['user', 'group', 'group_relationship'] as $type) {
      \Drupal::entityTypeManager()->getStorage($type)->resetCache();
    }

    $members = Utilities::getGroupMembers()[$group->id()];
    $this->assertStringContainsString('kept_member, ', $members);
    $this->assertStringNotContainsString('gone_member', $members);
    $this->assertArrayHasKey($this->termId('Alpha'), Utilities::getIslandoraAccessTermsinTable());
  }

  /**
   * The media of a node: referenced media, skipping deleted ones.
   */
  public function testGetMedia(): void {
    $this->addMediaField('field_media', ['document' => 'document']);
    $first = $this->createMediaItem();
    $second = $this->createMediaItem();
    $node = Node::create([
      'type' => 'islandora_object',
      'title' => 'With media',
      'field_media' => [$first->id(), $second->id()],
    ]);
    $node->save();
    $this->assertSame(
      [$first->id(), $second->id()],
      array_map(fn($media) => $media->id(), Utilities::getMedia($node)),
    );

    // A reference to a deleted media item is skipped.
    $first->delete();
    $node = Node::load($node->id());
    $this->assertSame(
      [$second->id()],
      array_map(fn($media) => $media->id(), Utilities::getMedia($node)),
    );
  }

  /**
   * A media field that allows every media type is read too.
   */
  public function testGetMediaAllMediaTypes(): void {
    $this->addMediaField('field_any_media', NULL);
    $media = $this->createMediaItem();
    $node = Node::create([
      'type' => 'islandora_object',
      'title' => 'With media',
      'field_any_media' => [$media->id()],
    ]);
    $node->save();
    $this->assertSame(
      [$media->id()],
      array_map(fn($media) => $media->id(), Utilities::getMedia($node)),
    );
  }

  /**
   * A node is a collection when its model term is "Collection".
   */
  public function testIsCollection(): void {
    Vocabulary::create(['vid' => 'islandora_models', 'name' => 'Models'])
      ->save();
    FieldStorageConfig::create([
      'field_name' => 'field_model',
      'entity_type' => 'node',
      'type' => 'entity_reference',
      'settings' => ['target_type' => 'taxonomy_term'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_model',
      'entity_type' => 'node',
      'bundle' => 'islandora_object',
      'label' => 'Model',
    ])->save();
    $collection = Term::create(['vid' => 'islandora_models', 'name' => 'Collection']);
    $collection->save();
    $image = Term::create(['vid' => 'islandora_models', 'name' => 'Image']);
    $image->save();

    $node = Node::create(['type' => 'islandora_object', 'title' => 'C']);
    $node->set('field_model', $collection->id());
    $this->assertTrue(Utilities::isCollection($node));
    $node->set('field_model', $image->id());
    $this->assertFalse(Utilities::isCollection($node));

    // No model, or a deleted one: not a collection, and no error.
    $node->set('field_model', []);
    $this->assertFalse(Utilities::isCollection($node));
    $node->set('field_model', $image->id());
    $image->delete();
    $this->assertFalse(Utilities::isCollection($node));
  }

  /**
   * Adds a media reference field to the repository item type.
   *
   * @param string $name
   *   The field name.
   * @param array|null $target_bundles
   *   The allowed media types, or NULL for all.
   */
  protected function addMediaField(string $name, ?array $target_bundles): void {
    FieldStorageConfig::create([
      'field_name' => $name,
      'entity_type' => 'node',
      'type' => 'entity_reference',
      'cardinality' => -1,
      'settings' => ['target_type' => 'media'],
    ])->save();
    FieldConfig::create([
      'field_name' => $name,
      'entity_type' => 'node',
      'bundle' => 'islandora_object',
      'label' => $name,
      'settings' => [
        'handler' => 'default:media',
        'handler_settings' => ['target_bundles' => $target_bundles],
      ],
    ])->save();
  }

}
