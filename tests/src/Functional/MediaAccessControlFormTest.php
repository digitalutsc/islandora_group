<?php

namespace Drupal\Tests\islandora_group\Functional;

use Drupal\media\MediaInterface;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the "Access Control with Group" form of a media item.
 *
 * @group islandora_group
 */
#[RunTestsInSeparateProcesses]
class MediaAccessControlFormTest extends IslandoraGroupBrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->createAccessGroup('Alpha');
    $this->createAccessGroup('Beta');
  }

  /**
   * Only site administrators get the form; it lists the groups.
   */
  public function testAccessAndListing(): void {
    $media = $this->createMediaItem(['Alpha']);
    $path = 'media/' . $media->id() . '/access-control';

    $this->drupalGet($path);
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalLogin($this->drupalCreateUser(['administer media']));
    $this->drupalGet($path);
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->admin);
    $this->drupalGet($path);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains($media->getName() . ' Media Access Control');
    $this->assertSession()->checkboxChecked($this->checkboxName('Alpha'));
    $this->assertSession()->checkboxNotChecked($this->checkboxName('Beta'));
  }

  /**
   * Applying groups tags the media item and puts it in exactly those groups.
   */
  public function testApplyGroups(): void {
    $media = $this->createMediaItem();
    $this->drupalLogin($this->admin);

    $this->applyMediaAccessControl($media, ['Alpha']);
    $this->assertTerms(['Alpha'], $media);
    $this->assertGroups(['Alpha'], $media);

    $this->applyMediaAccessControl($media, ['Alpha', 'Beta']);
    $this->assertTerms(['Alpha', 'Beta'], $media);
    $this->assertGroups(['Alpha', 'Beta'], $media);

    $this->applyMediaAccessControl($media, ['Beta']);
    $this->assertTerms(['Beta'], $media);
    $this->assertGroups(['Beta'], $media);

    $this->applyMediaAccessControl($media, []);
    $this->assertTerms([], $media);
    $this->assertGroups([], $media);
  }

  /**
   * A media type without an access control field gets a warning.
   */
  public function testMediaTypeWithoutAccessField(): void {
    $this->createOtherMediaType('audio', FALSE);
    $media = $this->createMediaItem([], 'audio');
    $this->drupalLogin($this->admin);
    $this->drupalGet('media/' . $media->id() . '/access-control');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('does not have an access control field');
    $this->assertSession()->buttonNotExists('Apply');
  }

  /**
   * The media name is shown as text.
   */
  public function testNameEscaped(): void {
    $media = $this->createMediaItem();
    $media->setName('<em id="xss-media">media</em>')->save();
    $this->drupalLogin($this->admin);
    $this->drupalGet('media/' . $media->id() . '/access-control');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementNotExists('css', '#xss-media');
    $this->assertSession()->pageTextContains('<em id="xss-media">media</em> Media Access Control');
  }

  /**
   * Returns the name of a group's checkbox.
   *
   * @param string $group_name
   *   The group name.
   *
   * @return string
   *   The checkbox name.
   */
  protected function checkboxName(string $group_name): string {
    return 'access-control[media][access-control][' . $this->termId($group_name) . ']';
  }

  /**
   * Opens a media item's access control form and submits it.
   *
   * @param \Drupal\media\MediaInterface $media
   *   The media item.
   * @param string[] $group_names
   *   The groups to select.
   */
  protected function applyMediaAccessControl(MediaInterface $media, array $group_names): void {
    $this->drupalGet('media/' . $media->id() . '/access-control');
    $this->assertSession()->statusCodeEquals(200);
    $edit = [];
    foreach (['Alpha', 'Beta'] as $name) {
      $edit[$this->checkboxName($name)] = in_array($name, $group_names);
    }
    $this->submitForm($edit, 'Apply');
    $this->assertSession()->statusCodeEquals(200);
  }

}
