<?php

namespace Drupal\Tests\islandora_group\Functional;

use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the "Access Control with Group" form of a repository item.
 *
 * @group islandora_group
 */
#[RunTestsInSeparateProcesses]
class NodeAccessControlFormTest extends IslandoraGroupBrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->addIslandoraFields();
    $this->createAccessGroup('Alpha');
    $this->createAccessGroup('Beta');
  }

  /**
   * Only site administrators get the form; it lists the groups.
   */
  public function testAccessAndListing(): void {
    $node = $this->createObject(['Beta']);
    $path = 'node/' . $node->id() . '/access-control';

    $this->drupalGet($path);
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalLogin($this->drupalCreateUser([
      'access content',
      'bypass node access',
    ]));
    $this->drupalGet($path);
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->admin);
    $this->drupalGet('node/' . $node->id());
    $this->assertSession()->linkExists('Access Control with Group');
    $this->drupalGet($path);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains($node->getTitle() . ' Repository Item Access Control');
    $this->assertSession()->pageTextContains('Alpha');
    $this->assertSession()->checkboxNotChecked('access-control[node][access-control][' . $this->termId('Alpha') . ']');
    $this->assertSession()->checkboxChecked('access-control[node][access-control][' . $this->termId('Beta') . ']');
  }

  /**
   * Applying groups tags the node and puts it in exactly those groups.
   */
  public function testApplyGroups(): void {
    $node = $this->createObject();
    $this->drupalLogin($this->admin);

    $this->applyNodeAccessControl($node, ['Alpha']);
    $this->assertTerms(['Alpha'], $node);
    $this->assertGroups(['Alpha'], $node);

    $this->applyNodeAccessControl($node, ['Alpha', 'Beta']);
    $this->assertTerms(['Alpha', 'Beta'], $node);
    $this->assertGroups(['Alpha', 'Beta'], $node);

    $this->applyNodeAccessControl($node, ['Beta']);
    $this->assertTerms(['Beta'], $node);
    $this->assertGroups(['Beta'], $node);

    $this->applyNodeAccessControl($node, []);
    $this->assertTerms([], $node);
    $this->assertGroups([], $node);
  }

  /**
   * Visitors outside the group lose access to a node put in a group.
   */
  public function testAnonymousAccessFollowsGroups(): void {
    $node = $this->createObject();
    $this->drupalGet('node/' . $node->id());
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalLogin($this->admin);
    $this->applyNodeAccessControl($node, ['Alpha']);
    $this->drupalLogout();
    $this->drupalGet('node/' . $node->id());
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->admin);
    $this->applyNodeAccessControl($node, []);
    $this->drupalLogout();
    $this->drupalGet('node/' . $node->id());
    $this->assertSession()->statusCodeEquals(200);
  }

  /**
   * Selected media get the node's groups; others only with "Override".
   */
  public function testMedia(): void {
    $free = $this->createMediaItem();
    $controlled = $this->createMediaItem(['Beta']);
    $untouched = $this->createMediaItem();
    $node = Node::create([
      'type' => 'islandora_object',
      'title' => 'With media',
      'field_media' => [$free->id(), $controlled->id(), $untouched->id()],
    ]);
    $node->save();
    $this->drupalLogin($this->admin);

    $this->drupalGet('node/' . $node->id() . '/access-control');
    $this->assertSession()->fieldExists('access-control[media][access-control][' . $free->id() . ']');
    $this->assertSession()->fieldNotExists('access-control[media][access-control][' . $controlled->id() . ']');
    $this->assertSession()->pageTextContains('The following already have access control');
    $this->assertSession()->linkExists($controlled->getName());

    $this->applyNodeAccessControl($node, ['Alpha'], [
      'access-control[media][access-control][' . $free->id() . ']' => TRUE,
    ]);
    $this->assertTerms(['Alpha'], $free);
    $this->assertGroups(['Alpha'], $free);
    $this->assertTerms(['Beta'], $controlled);
    $this->assertGroups(['Beta'], $controlled);
    $this->assertTerms([], $untouched);
    $this->assertGroups([], $untouched);

    // Override: media that already have access control get the node's.
    $this->applyNodeAccessControl($node, ['Alpha'], [
      'access-control[media][<strong>Override</strong>]' => TRUE,
    ]);
    $this->assertTerms(['Alpha'], $controlled);
    $this->assertGroups(['Alpha'], $controlled);
    $this->assertTerms(['Alpha'], $free);
    $this->assertGroups(['Alpha'], $free);
  }

  /**
   * Children of a collection can be put in the collection's groups.
   */
  public function testCollectionChildren(): void {
    $collection = Node::create([
      'type' => 'islandora_object',
      'title' => 'Collection',
      'field_model' => $this->modelId('Collection'),
    ]);
    $collection->save();
    $child_media = $this->createMediaItem();
    $selected = Node::create([
      'type' => 'islandora_object',
      'title' => 'Selected child',
      'field_member_of' => $collection->id(),
      'field_media' => $child_media->id(),
      'field_model' => $this->modelId('Image'),
    ]);
    $selected->save();
    $other = Node::create([
      'type' => 'islandora_object',
      'title' => 'Other child',
      'field_member_of' => $collection->id(),
    ]);
    $other->save();
    $tagged = $this->createObject(['Beta']);
    $tagged->set('field_member_of', $collection->id())->save();
    $this->drupalLogin($this->admin);

    $this->drupalGet('node/' . $collection->id() . '/access-control');
    $this->assertSession()->pageTextContains('Children Nodes');
    $this->assertSession()->fieldExists('access-control[children-nodes][access-control][' . $selected->id() . ']');
    $this->assertSession()->fieldNotExists('access-control[children-nodes][access-control][' . $tagged->id() . ']');

    $this->applyNodeAccessControl($collection, ['Alpha'], [
      'access-control[children-nodes][access-control][' . $selected->id() . ']' => TRUE,
    ]);
    $this->assertGroups(['Alpha'], $collection);
    $this->assertGroups(['Alpha'], $selected);
    $this->assertGroups(['Alpha'], $child_media);
    $this->assertGroups([], $other);
    $this->assertGroups(['Beta'], $tagged);

    // Override children that already have access control.
    $this->applyNodeAccessControl($collection, ['Alpha'], [
      'access-control[children-nodes][<strong>Override</strong>]' => TRUE,
    ]);
    $this->assertGroups(['Alpha'], $tagged);
    $this->assertGroups([], $other);
  }

  /**
   * Items without a model, or with a deleted model, get the form.
   */
  public function testItemWithoutModel(): void {
    $node = $this->createObject(['Alpha']);
    $this->drupalLogin($this->admin);
    $this->drupalGet('node/' . $node->id() . '/access-control');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Select which group(s) to add this node to');

    $model = $this->modelId('Gone');
    $node->set('field_model', $model)->save();
    $this->entityTypeManager()->getStorage('taxonomy_term')
      ->load($model)->delete();
    $this->drupalGet('node/' . $node->id() . '/access-control');
    $this->assertSession()->statusCodeEquals(200);
  }

  /**
   * An item that references a deleted media item gets the form.
   */
  public function testDeletedMedia(): void {
    $gone = $this->createMediaItem();
    $kept = $this->createMediaItem();
    $node = Node::create([
      'type' => 'islandora_object',
      'title' => 'Deleted media',
      'field_media' => [$gone->id(), $kept->id()],
    ]);
    $node->save();
    $gone->delete();
    $this->drupalLogin($this->admin);

    $this->drupalGet('node/' . $node->id() . '/access-control');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldExists('access-control[media][access-control][' . $kept->id() . ']');
  }

  /**
   * A content type without an access control field gets a warning.
   */
  public function testContentTypeWithoutAccessField(): void {
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    $node = Node::create(['type' => 'page', 'title' => 'Plain page']);
    $node->save();
    $this->drupalLogin($this->admin);
    $this->drupalGet('node/' . $node->id() . '/access-control');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('does not have an access control field');
    $this->assertSession()->buttonNotExists('Apply');
  }

  /**
   * Titles of the node, its media and its children are shown as text.
   */
  public function testTitlesEscaped(): void {
    $media = $this->createMediaItem();
    $media->setName('<em id="xss-media">media</em>')->save();
    $collection = Node::create([
      'type' => 'islandora_object',
      'title' => '<em id="xss-node">node</em>',
      'field_model' => $this->modelId('Collection'),
      'field_media' => $media->id(),
    ]);
    $collection->save();
    Node::create([
      'type' => 'islandora_object',
      'title' => '<em id="xss-child">child</em>',
      'field_member_of' => $collection->id(),
    ])->save();
    $this->drupalLogin($this->admin);

    $this->drupalGet('node/' . $collection->id() . '/access-control');
    $this->assertSession()->statusCodeEquals(200);
    foreach (['xss-node', 'xss-media', 'xss-child'] as $id) {
      $this->assertSession()->elementNotExists('css', '#' . $id);
    }
    $this->assertSession()->pageTextContains('<em id="xss-node">node</em> Repository Item Access Control');
    $this->assertSession()->linkExists('<em id="xss-media">media</em>');
    $this->assertSession()->linkExists('<em id="xss-child">child</em>');
  }

}
