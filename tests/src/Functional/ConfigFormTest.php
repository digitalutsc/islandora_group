<?php

namespace Drupal\Tests\islandora_group\Functional;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the settings form at /admin/config/access-control/islandora_group.
 *
 * @group islandora_group
 */
#[RunTestsInSeparateProcesses]
class ConfigFormTest extends IslandoraGroupBrowserTestBase {

  /**
   * The settings form path.
   */
  const PATH = 'admin/config/access-control/islandora_group';

  /**
   * Anonymous users can't open the form.
   */
  public function testAccess(): void {
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalLogin($this->admin);
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Group Configuration');
  }

  /**
   * First configuration: vocabulary first, then the access fields.
   */
  public function testConfigure(): void {
    $this->config('islandora_group.config')
      ->clear('islandora_access')
      ->clear('node-type-access-fields')
      ->clear('media-type-access-fields')
      ->save();
    $this->drupalLogin($this->admin);

    // Only the vocabulary can be chosen before one is saved.
    $this->drupalGet(self::PATH);
    $this->assertSession()->fieldExists('islandora_access');
    $this->assertSession()->fieldNotExists('content-type[islandora_object][access-control-field]');
    $this->submitForm(['islandora_access' => 'islandora_access'], 'Save configuration');
    $this->assertSession()->pageTextContains('The configuration options have been saved.');
    $config = $this->config('islandora_group.config');
    $this->assertSame('islandora_access', $config->get('islandora_access'));
    $this->assertSame([], $config->get('node-type-access-fields'));
    $this->assertSame([], $config->get('media-type-access-fields'));

    // Then the access control field of each content and media type.
    $this->assertSession()->optionExists('content-type[islandora_object][access-control-field]', 'field_access_terms');
    $this->assertSession()->optionExists('media[document][access-control-field]', 'field_access_terms');
    $this->submitForm([
      'content-type[islandora_object][access-control-field]' => 'field_access_terms',
      'media[document][access-control-field]' => 'field_access_terms',
    ], 'Save configuration');
    $config = $this->config('islandora_group.config');
    $this->assertSame(['islandora_object' => 'field_access_terms'], $config->get('node-type-access-fields'));
    $this->assertSame(['document' => 'field_access_terms'], $config->get('media-type-access-fields'));
    $this->assertSession()->fieldValueEquals('content-type[islandora_object][access-control-field]', 'field_access_terms');

    // Clearing a field removes the type from the settings.
    $this->submitForm([
      'media[document][access-control-field]' => '',
    ], 'Save configuration');
    $config = $this->config('islandora_group.config');
    $this->assertSame(['islandora_object' => 'field_access_terms'], $config->get('node-type-access-fields'));
    $this->assertSame([], $config->get('media-type-access-fields'));
  }

  /**
   * A group type can be left without a vocabulary.
   *
   * The settings form used to require a vocabulary for every group type, so
   * a site with a group type used for memberships only could not save it. The
   * field lists come from every group type's vocabulary, not only the last
   * group type's.
   */
  public function testOptionalVocabulary(): void {
    // Sorted after islandora_access, so it is the last group type.
    $this->createGroupType(['id' => 'zz_members_only', 'label' => 'Members only']);
    $this->drupalLogin($this->admin);
    $this->drupalGet(self::PATH);
    $this->assertSession()->fieldValueEquals('zz_members_only', '');
    $this->assertSession()->optionExists('content-type[islandora_object][access-control-field]', 'field_access_terms');

    // Saving without a vocabulary for the new type keeps the settings.
    $this->submitForm([], 'Save configuration');
    $this->assertSession()->pageTextContains('The configuration options have been saved.');
    $config = $this->config('islandora_group.config');
    $this->assertNull($config->get('zz_members_only'));
    $this->assertSame('islandora_access', $config->get('islandora_access'));
    $this->assertSame(['islandora_object' => 'field_access_terms'], $config->get('node-type-access-fields'));
    $this->assertSame(['document' => 'field_access_terms'], $config->get('media-type-access-fields'));

    // A vocabulary can be chosen, then removed again.
    $this->submitForm(['zz_members_only' => 'islandora_access'], 'Save configuration');
    $this->assertSame('islandora_access', $this->config('islandora_group.config')->get('zz_members_only'));
    $this->submitForm(['zz_members_only' => ''], 'Save configuration');
    $this->assertNull($this->config('islandora_group.config')->get('zz_members_only'));
    $this->assertSame(['islandora_object' => 'field_access_terms'], $this->config('islandora_group.config')->get('node-type-access-fields'));
  }

}
