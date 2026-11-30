<?php

namespace Drupal\Tests\islandora_group\Kernel;

use Drupal\Core\Logger\RfcLogLevel;
use Drupal\group\PermissionScopeInterface;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that group membership of content follows its access terms.
 *
 * Saving a node or media item through the API (node form, Islandora
 * Workbench, migrations) puts it in the groups named by its access terms.
 *
 * @group islandora_group
 */
#[RunTestsInSeparateProcesses]
class AccessTermSyncTest extends IslandoraGroupKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['dblog'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('dblog', ['watchdog']);
    $this->createAccessGroup('Alpha');
    $this->createAccessGroup('Beta');
  }

  /**
   * A node is in exactly the groups named by its terms after each save.
   */
  public function testNodeFollowsTerms(): void {
    $node = $this->createObject(['Alpha']);
    $this->assertGroups(['Alpha'], $node);

    // Saving again doesn't add a second relationship.
    $node = $this->retag($node, ['Alpha']);
    $this->assertGroups(['Alpha'], $node);

    $node = $this->retag($node, ['Alpha', 'Beta']);
    $this->assertGroups(['Alpha', 'Beta'], $node);

    // Removing one term removes the node from that group only.
    $node = $this->retag($node, ['Beta']);
    $this->assertGroups(['Beta'], $node);

    // Moving the node to another group.
    $node = $this->retag($node, ['Alpha']);
    $this->assertGroups(['Alpha'], $node);

    $node = $this->retag($node, []);
    $this->assertGroups([], $node);
  }

  /**
   * A node saved with a title change only keeps its relationships.
   */
  public function testNodeResaveKeepsRelationships(): void {
    $node = $this->createObject(['Alpha', 'Beta']);
    $relationships = $this->relationshipIds($node);
    $this->assertCount(2, $relationships);

    $node->setTitle('Changed')->save();
    $node->save();
    $this->assertSame($relationships, $this->relationshipIds($node));
  }

  /**
   * A media item is in exactly the groups named by its terms after each save.
   */
  public function testMediaFollowsTerms(): void {
    $media = $this->createMediaItem(['Alpha']);
    $this->assertGroups(['Alpha'], $media);

    $media = $this->retag($media, ['Alpha']);
    $this->assertGroups(['Alpha'], $media);

    $media = $this->retag($media, ['Alpha', 'Beta']);
    $this->assertGroups(['Alpha', 'Beta'], $media);

    $media = $this->retag($media, ['Beta']);
    $this->assertGroups(['Beta'], $media);

    $media = $this->retag($media, []);
    $this->assertGroups([], $media);
  }

  /**
   * Terms that don't name a group are ignored.
   */
  public function testTermWithoutGroup(): void {
    $this->createOrphanTerm('Nobody');
    $node = $this->createObject(['Nobody', 'Beta']);
    $this->assertGroups(['Beta'], $node);
    $media = $this->createMediaItem(['Nobody']);
    $this->assertGroups([], $media);
  }

  /**
   * Content of a type without a configured access field is left alone.
   */
  public function testUnconfiguredContentType(): void {
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    $node = Node::create(['type' => 'page', 'title' => 'Plain']);
    $node->save();
    $node->setTitle('Plain again')->save();
    $this->assertGroups([], $node);
  }

  /**
   * Media of a type the group type doesn't relate is not added, no error.
   *
   * The site has an access field on the "audio" media type, but the
   * group type has no "group_media:audio" relation installed.
   */
  public function testMediaTypeNotInstalledInGroupType(): void {
    $this->createOtherMediaType('audio', TRUE);
    $media = $this->createMediaItem(['Alpha'], 'audio');
    $this->assertTerms(['Alpha'], $media);
    $this->assertGroups([], $media);

    $media = $this->retag($media, ['Alpha', 'Beta']);
    $this->assertGroups([], $media);
  }

  /**
   * Deleting content deletes its relationships.
   */
  public function testDelete(): void {
    $node = $this->createObject(['Alpha', 'Beta']);
    $media = $this->createMediaItem(['Alpha']);
    $storage = $this->entityTypeManager->getStorage('group_relationship');
    $this->assertCount(3, $storage->loadMultiple());

    $node->delete();
    $media->delete();
    $storage->resetCache();
    $this->assertSame([], $storage->loadMultiple());
  }

  /**
   * Saving content logs nothing and prints nothing.
   *
   * The PHPUnit child process fails a test that writes to stderr, which is
   * where error_log() goes on the command line.
   */
  public function testSavingLogsNoErrors(): void {
    $node = $this->createObject(['Alpha']);
    $node->save();
    $media = $this->createMediaItem(['Alpha']);
    $media->save();
    $messages = $this->container->get('database')
      ->select('watchdog', 'w')
      ->fields('w', ['type', 'message'])
      ->condition('severity', RfcLogLevel::WARNING, '<=')
      ->execute()
      ->fetchAll();
    $this->assertSame([], $messages);
  }

  /**
   * Who can view a node follows the groups its terms name.
   */
  public function testViewAccess(): void {
    $this->createRole(['access content'], RoleInterface::AUTHENTICATED_ID);
    $this->createGroupRole([
      'group_type' => $this->groupType->id(),
      'scope' => PermissionScopeInterface::INSIDER_ID,
      'global_role' => RoleInterface::AUTHENTICATED_ID,
      'permissions' => ['view group_node:islandora_object entity'],
    ]);
    $groups = $this->entityTypeManager->getStorage('group')
      ->loadByProperties(['label' => 'Alpha']);
    $alpha = reset($groups);
    $groups = $this->entityTypeManager->getStorage('group')
      ->loadByProperties(['label' => 'Beta']);
    $beta = reset($groups);

    $alpha_member = $this->createUser();
    $alpha->addMember($alpha_member);
    $beta_member = $this->createUser();
    $beta->addMember($beta_member);
    $outsider = $this->createUser();

    $node = $this->createObject();
    $this->assertViewers($node, [$alpha_member, $beta_member, $outsider], []);

    $node = $this->retag($node, ['Alpha']);
    $this->assertViewers($node, [$alpha_member], [$beta_member, $outsider]);

    // Moved to Beta: Alpha members lose access.
    $node = $this->retag($node, ['Beta']);
    $this->assertViewers($node, [$beta_member], [$alpha_member, $outsider]);

    $node = $this->retag($node, []);
    $this->assertViewers($node, [$alpha_member, $beta_member, $outsider], []);
  }

  /**
   * Asserts who can and cannot view a node.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   * @param \Drupal\Core\Session\AccountInterface[] $allowed
   *   Accounts that can view it.
   * @param \Drupal\Core\Session\AccountInterface[] $denied
   *   Accounts that cannot.
   */
  protected function assertViewers($node, array $allowed, array $denied): void {
    $handler = $this->entityTypeManager->getAccessControlHandler('node');
    $handler->resetCache();
    foreach ($allowed as $account) {
      $this->assertTrue($handler->access($node, 'view', $account), sprintf('%s can view the node.', $account->getAccountName()));
    }
    foreach ($denied as $account) {
      $this->assertFalse($handler->access($node, 'view', $account), sprintf('%s cannot view the node.', $account->getAccountName()));
    }
  }

  /**
   * Returns the IDs of an entity's group relationships.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity.
   *
   * @return array
   *   Relationship IDs, sorted.
   */
  protected function relationshipIds($entity): array {
    $storage = $this->entityTypeManager->getStorage('group_relationship');
    $storage->resetCache();
    $ids = array_keys($storage->loadByEntity($entity));
    sort($ids);
    return $ids;
  }

}
