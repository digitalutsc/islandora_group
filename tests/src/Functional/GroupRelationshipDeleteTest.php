<?php

namespace Drupal\Tests\islandora_group\Functional;

use Drupal\Core\Entity\EntityInterface;
use Drupal\group\Entity\GroupInterface;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests removing content from a group with Group's own delete form.
 *
 * @group islandora_group
 */
#[RunTestsInSeparateProcesses]
class GroupRelationshipDeleteTest extends IslandoraGroupBrowserTestBase {

  /**
   * The Alpha group.
   *
   * @var \Drupal\group\Entity\GroupInterface
   */
  protected $alpha;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->alpha = $this->createAccessGroup('Alpha');
    $this->createAccessGroup('Beta');
  }

  /**
   * Removing a node from a group removes the group's term from the node.
   */
  public function testRemoveNode(): void {
    $node = $this->createObject(['Alpha', 'Beta']);
    $this->drupalLogin($this->admin);
    $this->deleteRelationship($this->alpha, $node);
    $this->assertTerms(['Beta'], $node);
    $this->assertGroups(['Beta'], $node);
  }

  /**
   * Removing a media item from a group removes the group's term from it.
   */
  public function testRemoveMedia(): void {
    $media = $this->createMediaItem(['Alpha', 'Beta']);
    $this->drupalLogin($this->admin);
    $this->deleteRelationship($this->alpha, $media);
    $this->assertTerms(['Beta'], $media);
    $this->assertGroups(['Beta'], $media);
  }

  /**
   * Deletes an entity's relationship with a group through the UI.
   *
   * @param \Drupal\group\Entity\GroupInterface $group
   *   The group.
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The node or media item.
   */
  protected function deleteRelationship(GroupInterface $group, EntityInterface $entity): void {
    $this->entityTypeManager()->getStorage('group_relationship')->resetCache();
    $relationships = $group->getRelationshipsByEntity($entity);
    $this->assertNotEmpty($relationships);
    $relationship = reset($relationships);
    $this->drupalGet($relationship->toUrl('delete-form'));
    $this->assertSession()->statusCodeEquals(200);
    $this->submitForm([], 'Delete');
    $this->assertSession()->statusCodeEquals(200);
  }

}
