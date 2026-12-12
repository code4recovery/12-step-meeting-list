<?php

/**
 * Tests the Meetings column on the Regions taxonomy admin screen.
 */
class AdminRegionsColumnTest extends WP_UnitTestCase
{
    public static function set_up_before_class()
    {
        parent::set_up_before_class();
        // The admin listings only load in wp-admin, and these callbacks live there.
        if (!has_filter('manage_edit-tsml_region_columns')) {
            require_once dirname(__DIR__) . '/includes/admin_lists.php';
        }
    }

    private function region_with_meetings(int $count): int
    {
        $region = self::factory()->term->create([
            'taxonomy' => 'tsml_region',
            'name' => 'Cape Town',
        ]);
        $location = self::factory()->post->create(['post_type' => 'tsml_location']);
        wp_set_object_terms($location, [$region], 'tsml_region');
        for ($i = 0; $i < $count; $i++) {
            self::factory()->post->create([
                'post_type' => 'tsml_meeting',
                'post_parent' => $location,
            ]);
        }
        return $region;
    }

    public function test_meetings_column_counts_the_meetings_in_a_region()
    {
        $region = $this->region_with_meetings(2);

        $columns = apply_filters('manage_edit-tsml_region_columns', []);
        $this->assertArrayHasKey('meetings', $columns);
        $this->assertArrayNotHasKey('posts', $columns);

        $html = apply_filters('manage_tsml_region_custom_column', '', 'meetings', $region);
        $this->assertStringContainsString('>2</a>', $html);
    }

    public function test_meetings_column_shows_zero_for_a_region_without_meetings()
    {
        $region = self::factory()->term->create([
            'taxonomy' => 'tsml_region',
            'name' => 'Empty',
        ]);

        apply_filters('manage_edit-tsml_region_columns', []);
        $html = apply_filters('manage_tsml_region_custom_column', '', 'meetings', $region);
        $this->assertStringContainsString('>0</a>', $html);
    }
}
