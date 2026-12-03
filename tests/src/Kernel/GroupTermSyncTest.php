<?php

namespace Drupal\Tests\islandora_group\Kernel;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that groups keep a same-named term in their access vocabulary.
 *
 * @group islandora_group
 */
#[RunTestsInSeparateProcesses]
class GroupTermSyncTest extends IslandoraGroupKernelTestBase {

  /**
   * Creating, re-saving and deleting a group creates and deletes its term.
   */
  public function testGroupLifecycle(): void {
    $this->assertSame([], $this->loadTerms('Staff'));

    $group = $this->createAccessGroup('Staff');
    $this->assertCount(1, $this->loadTerms('Staff'));

    // Saving the group again doesn't create a second term.
    $group->save();
    $this->assertCount(1, $this->loadTerms('Staff'));

    // Another group gets its own term.
    $this->createAccessGroup('Faculty');
    $this->assertCount(1, $this->loadTerms('Faculty'));

    $group->delete();
    $this->assertSame([], $this->loadTerms('Staff'));
    $this->assertCount(1, $this->loadTerms('Faculty'));
  }

  /**
   * An existing term with the group's name is reused.
   */
  public function testExistingTermReused(): void {
    $this->createOrphanTerm('Library');
    $this->createAccessGroup('Library');
    $this->assertCount(1, $this->loadTerms('Library'));
  }

  /**
   * A group of a type without a configured vocabulary creates no term.
   *
   * The settings form only lists group types that exist when it is saved,
   * so a group type added later has no vocabulary until an admin saves the
   * form again. Creating a group of it must still work.
   */
  public function testGroupTypeWithoutVocabulary(): void {
    $other_type = $this->createGroupType([
      'id' => 'project',
      'label' => 'Project',
      'creator_membership' => FALSE,
    ]);
    $group = $this->createGroup([
      'type' => $other_type->id(),
      'label' => 'Unconfigured',
    ]);
    $this->assertNotNull($group->id());
    $this->assertSame([], $this->entityTypeManager
      ->getStorage('taxonomy_term')
      ->loadByProperties(['name' => 'Unconfigured']));

    $group->set('label', 'Renamed')->save();
    $group->delete();
  }

  /**
   * Other entities saved and deleted don't touch the vocabulary.
   */
  public function testOtherEntitiesIgnored(): void {
    $node = $this->createObject();
    $node->delete();
    $this->assertSame([], $this->entityTypeManager
      ->getStorage('taxonomy_term')
      ->loadMultiple());
  }

}
