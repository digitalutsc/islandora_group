<?php

namespace Drupal\Tests\islandora_group\Functional;

use Drupal\node\Entity\Node;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the form that adds a collection's children to its groups.
 *
 * @group islandora_group
 */
#[RunTestsInSeparateProcesses]
class ConfirmCollectionAccessTermsFormTest extends IslandoraGroupBrowserTestBase {

  /**
   * Checked children get the collection's group; unchecked ones don't.
   */
  public function testAddChildren(): void {
    $this->addIslandoraFields();
    $this->createAccessGroup('Alpha');
    $this->createAccessGroup('Beta');
    $collection = $this->createObject(['Alpha']);
    $children = [];
    foreach (['First', 'Second'] as $title) {
      $child = Node::create([
        'type' => 'islandora_object',
        'title' => $title,
        'field_member_of' => $collection->id(),
      ]);
      $child->save();
      $children[$title] = $child;
    }
    $path = 'admin/node/' . $collection->id() . '/access-control/children';

    $this->drupalGet($path);
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->admin);
    $this->drupalGet($path);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Group: Alpha');
    $alpha = $this->termId('Alpha');
    $this->assertSession()->checkboxNotChecked("groups[$alpha][select-nodes][{$children['First']->id()}]");
    $this->submitForm([
      "groups[$alpha][select-nodes][{$children['First']->id()}]" => TRUE,
    ], 'Confirm');
    $this->assertSession()->statusCodeEquals(200);

    $this->assertTerms(['Alpha'], $children['First']);
    $this->assertGroups(['Alpha'], $children['First']);
    $this->assertTerms([], $children['Second']);
    $this->assertGroups([], $children['Second']);

    // The form shows the child that is in the group as checked. Confirming
    // again doesn't tag it twice.
    $this->drupalGet($path);
    $this->assertSession()->checkboxChecked("groups[$alpha][select-nodes][{$children['First']->id()}]");
    $this->submitForm([], 'Confirm');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertTerms(['Alpha'], $children['First']);
    $this->assertGroups(['Alpha'], $children['First']);
    $this->assertTerms([], $children['Second']);
  }

  /**
   * The page of a node that doesn't exist is "not found", not an error.
   */
  public function testMissingCollection(): void {
    $this->drupalLogin($this->admin);
    $this->drupalGet('admin/node/999999/access-control/children');
    $this->assertSession()->statusCodeEquals(404);
    // The route only accepts numeric IDs.
    $this->drupalGet('admin/node/abc/access-control/children');
    $this->assertSession()->statusCodeEquals(404);
  }

}
