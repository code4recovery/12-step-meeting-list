<?php

/**
 * Tests which Meetings submenu items each role sees.
 */
class AdminMenuTest extends WP_UnitTestCase
{
    public static function set_up_before_class()
    {
        parent::set_up_before_class();
        // add_submenu_page() and the plugin's menu only load in wp-admin
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        require_once dirname(__DIR__) . '/includes/admin_menu.php';
    }

    public function tear_down()
    {
        global $submenu, $_wp_submenu_nopriv;
        $submenu = [];
        $_wp_submenu_nopriv = [];
        parent::tear_down();
    }

    private function submenu_slugs_for($role)
    {
        global $submenu, $_wp_submenu_nopriv;
        $submenu = [];
        $_wp_submenu_nopriv = [];

        wp_set_current_user(self::factory()->user->create(['role' => $role]));
        do_action('admin_menu');

        return array_column(isset($submenu['edit.php?post_type=tsml_meeting']) ? $submenu['edit.php?post_type=tsml_meeting'] : [], 2);
    }

    public function test_authors_do_not_see_regions_or_districts()
    {
        $slugs = $this->submenu_slugs_for('author');

        $this->assertNotContains('edit-tags.php?taxonomy=tsml_region&post_type=tsml_location', $slugs);
        $this->assertNotContains('edit-tags.php?taxonomy=tsml_district&post_type=tsml_group', $slugs);
    }

    public function test_editors_see_regions_and_districts()
    {
        $slugs = $this->submenu_slugs_for('editor');

        $this->assertContains('edit-tags.php?taxonomy=tsml_region&post_type=tsml_location', $slugs);
        $this->assertContains('edit-tags.php?taxonomy=tsml_district&post_type=tsml_group', $slugs);
    }
}
